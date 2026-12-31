<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Contacts that share an e-mail address or a phone number: the groups of the
 * contacts list's All Duplicate Contacts view, and the groups "Merge
 * Selected" makes of the contacts a person ticked.
 *
 * A phone number is compared by its country code and its digits
 * (pg_contact_phone_key()), so the spelling does not matter and equal last
 * digits in two countries are not one number. A number is shared by a
 * family, an office or a switchboard, so it shows contacts and never merges
 * them by itself: a merge of the whole view pairs by address alone
 * (pg_contact_duplicates_by_address()).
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ad_conversions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/typed_date.php');

/** Groups of one phone number a single "Merge Selected" takes. */
const PG_CONTACT_PHONE_GROUPS_MOST = 10;

/** Contacts such a group may have. */
const PG_CONTACT_PHONE_GROUP_CONTACTS_MOST = 10;

/** Contacts one page of the duplicates view prints: each row is about 3.4 KB. */
const PG_CONTACT_DUPLICATES_PAGE = 2000;

/**
 * The phone boxes of a contact, each with the countries that read a number
 * written without a country code, the nearest first.
 *
 * @return array column => country columns
 */
function pg_contact_phone_boxes()
{
    return array(
        'mobile_phone'   => array('home_country', 'business_country'),
        'business_phone' => array('business_country', 'home_country'),
        'home_phone'     => array('home_country', 'business_country'),
    );
}

/**
 * A stored phone number split into the number and its extension. What
 * stands before the first digit ("Tel:") and a word after the number
 * ("(home)") are left out; the digits after a word, "#", "," or ";" are the
 * extension, whatever the language of the word. Pure.
 *
 * @param mixed $text
 * @return array array(number, extension), the number without separators
 */
function pg_contact_phone_parts($text)
{
    $text = is_scalar($text) ? trim((string) $text) : '';

    // Digits of other keyboards (full-width, Arabic) and their dashes.
    if (preg_match('/[^\x00-\x7F]/', $text)) {
        $text = pg_typed_date_fold(pg_phone_number_pasted($text));
    }

    if (!preg_match('/^\D*?([+(\s]*\d[\d\s().\/+\-]*)(.*)$/s', str_replace(array_diff(pg_sms_number_separators(), array('(', ')', '.', '/', '-', ' ')), ' ', $text), $match)) {
        return array('', '');
    }

    $extension = preg_match('/^\D*(\d{1,6})\D*$/', $match[2], $after) ? $after[1] : '';

    // More than one number in the box, or an extension too long to be one.
    if (($extension === '') && preg_match('/\d/', $match[2])) {
        return array('', '');
    }

    return array(str_replace(pg_sms_number_separators(), '', pg_sms_number_bracket_zero(trim($match[1]))), $extension);
}

/**
 * The digits after the + of a number written with its country code, without
 * the leading 0 people keep after the code. '' when no country has the code
 * or the number is too short or too long for one. Pure.
 *
 * @param string $digits
 * @return string
 */
function pg_contact_phone_international($digits)
{
    static $codes = null;

    if ($codes === null) {
        $codes = array();

        foreach (pg_ad_conversion_calling_codes() as $entry) {
            list($code, $trunks) = pg_sms_calling_entry($entry);
            $codes[$code] = array_merge($codes[$code] ?? array(), $trunks);
        }
    }

    foreach (array(3, 2, 1) as $length) {
        $code = substr($digits, 0, $length);

        if (!isset($codes[$code])) {
            continue;
        }

        $national = substr($digits, $length);

        if ($code === '1') {
            return preg_match('/^[2-9]\d{9}$/D', $national) ? $digits : '';
        }

        // A country whose numbers keep their 0 (Italy) names no trunk.
        foreach ($codes[$code] as $trunk) {
            if (($trunk[0] === '0') && (strpos($national, $trunk) === 0)) {
                $national = substr($national, strlen($trunk));
                break;
            }
        }

        // One digit less than a number without its code may have: the code
        // written out says that the number is whole.
        return ((strlen($national) >= pg_sms_number_shortest($code) - 1) && (strlen($code . $national) <= 15)) ? $code . $national : '';
    }

    return '';
}

/**
 * A stored phone number as the one form two spellings of it share: its
 * country code and digits, and its extension when it has one. '' when the
 * box holds no phone number: "0", "-", a short code, one digit repeated,
 * 1234567890.
 *
 * A number without a country code is read by the first of the countries that
 * is known. When none is, it can only equal a number written without a code
 * too, so its key starts with "?".
 *
 * @param mixed $text      the stored number
 * @param array $countries countries as contacts store them, the nearest first
 * @param string $site     the shop's country, '' when not known
 * @return string
 */
function pg_contact_phone_key($text, array $countries, $site = '')
{
    list($number, $extension) = pg_contact_phone_parts($text);

    if (!preg_match('/^\+?\d{7,20}$/D', $number)) {
        return '';
    }

    $country = pg_sms_country($countries);
    $country = ($country !== '') ? $country : (string) $site;
    $north_america = ($country !== '') && ((pg_ad_conversion_calling_codes()[$country] ?? '') === '1/1');

    if ($number[0] === '+') {
        $key = pg_contact_phone_international(substr($number, 1));
    } elseif ($north_america && preg_match('/^011([2-9]\d{6,})$/D', $number, $match)) {
        $key = pg_contact_phone_international($match[1]);
    } elseif (($country === 'AU') && preg_match('/^0011([1-9]\d{6,})$/D', $number, $match)) {
        $key = pg_contact_phone_international($match[1]);
    } elseif (($country === 'JP') && preg_match('/^010([1-9]\d{8,})$/D', $number, $match)) {
        $key = pg_contact_phone_international($match[1]);
    } elseif (strpos($number, '00') === 0) {
        $key = pg_contact_phone_international(substr($number, 2));
    } elseif ($country === '') {
        $key = ltrim($number, '0');
        $key = ((strlen($key) >= 8) && (strlen($key) <= 15)) ? '?' . $key : '';
    } else {
        $key = pg_sms_number_local($number, $country);

        // The leading 0 says that the area code is there, so a number one
        // digit shorter than usual is whole as well (Stockholm, small towns).
        if (($key === '') && !$north_america && preg_match('/^0[1-9]/', $number)) {
            list($code) = pg_sms_calling_entry(pg_ad_conversion_calling_codes()[$country]);
            $key = pg_contact_phone_international($code . $number);
        }
    }

    if (($key === '') || (strlen($key) > 16) || preg_match('/(\d)\1{7}$/D', $key) || preg_match('/^0?1234567(?:8(?:90?)?)?$/D', $number)) {
        return '';
    }

    return $key . (($extension !== '') ? 'x' . $extension : '');
}

/**
 * The phone numbers of one contact, each once.
 *
 * @param array  $contact a row with the phone and country columns
 * @param string $site    the shop's country
 * @return array keys (pg_contact_phone_key())
 */
function pg_contact_phone_keys(array $contact, $site)
{
    $keys = array();

    foreach (pg_contact_phone_boxes() as $box => $countries) {
        if (trim((string) ($contact[$box] ?? '')) === '') {
            continue;
        }

        $key = pg_contact_phone_key($contact[$box], array($contact[$countries[0]] ?? '', $contact[$countries[1]] ?? ''), $site);

        if ($key !== '') {
            $keys[$key] = $key;
        }
    }

    return array_values($keys);
}

/**
 * A phone key as a person reads it: +49301234567, with the extension after
 * "#". Pure.
 *
 * @param string $key pg_contact_phone_key()
 * @return string
 */
function pg_contact_phone_key_shown($key)
{
    return str_replace('x', ' #', ($key[0] === '?') ? substr($key, 1) : '+' . $key);
}

/**
 * The groups contacts make when each shared address and each shared phone
 * number joins its contacts: A and B by the address, B and C by the number
 * are one group. Each contact is in one group at most. Pure but for the
 * country names the shop knows.
 *
 * @param iterable $contacts rows with id, email_address, the three phones and
 *                           the two countries; walked twice
 * @param string   $site     the shop's country
 * @return array contact id => array('group' => first contact id of the group,
 *               'email' => whether its address is shared,
 *               'phones' => the shared numbers of the contact)
 */
function pg_contact_duplicate_groups($contacts, $site)
{
    $tails = array();
    $address_first = array();
    $address_shared = array();
    $boxes = array_keys(pg_contact_phone_boxes());

    // Two spellings of one number end in the same six digits. Only contacts
    // whose last digits somebody else has are read in full.
    foreach ($contacts as $contact) {
        $own = array();

        foreach ($boxes as $box) {
            $tail = pg_contact_phone_tail($contact[$box] ?? '');

            if ($tail !== '') {
                $own['t' . $tail] = true;
            }
        }

        foreach ($own as $tail => $unused) {
            $tails[$tail] = isset($tails[$tail]);
        }
    }

    $parents = array();
    $phone_first = array();
    $phone_shared = array();
    $keys_of = array();
    $address_of = array();
    $candidates = array();

    foreach ($contacts as $contact) {
        $id = (int) $contact['id'];
        $address = pg_contact_duplicate_address($contact);

        if ($address !== '') {
            if (isset($address_first[$address])) {
                $address_shared[$address] = true;
                pg_contact_duplicate_join($parents, $address_first[$address], $id);
                $address_of[$address_first[$address]] = $address;
                $address_of[$id] = $address;
            } else {
                $address_first[$address] = $id;
            }
        }

        $shares_tail = false;

        foreach ($boxes as $box) {
            $tail = pg_contact_phone_tail($contact[$box] ?? '');

            if (($tail !== '') && $tails['t' . $tail]) {
                $shares_tail = true;
                break;
            }
        }

        if (!$shares_tail) {
            continue;
        }

        $candidates[$id] = $address;

        foreach (pg_contact_phone_keys($contact, $site) as $key) {
            $keys_of[$id][] = $key;

            if (isset($phone_first[$key])) {
                $phone_shared[$key] = true;
                pg_contact_duplicate_join($parents, $phone_first[$key], $id);
            } else {
                $phone_first[$key] = $id;
            }
        }
    }

    $groups = array();
    $first = array();

    foreach (array_keys($parents) as $id) {
        $root = pg_contact_duplicate_root($parents, $id);
        $address = $address_of[$id] ?? ($candidates[$id] ?? '');

        if (($address !== '') && (!isset($first[$root]) || (strcmp($address, $first[$root]) < 0))) {
            $first[$root] = $address;
        }

        $groups[$id] = array(
            'group' => $root,
            'email' => isset($address_of[$id]),
            'phones' => array_values(array_filter($keys_of[$id] ?? array(), function ($key) use ($phone_shared) {
                return isset($phone_shared[$key]);
            })),
        );
    }

    foreach ($groups as $id => $group) {
        $groups[$id]['first'] = $first[$group['group']] ?? '';
    }

    return $groups;
}

/**
 * The last six digits of a stored number, '' when it has fewer. A number
 * with an extension ends in the extension's digits, which its copy has too.
 * Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_contact_phone_tail($text)
{
    $text = (string) $text;

    if ($text === '') {
        return '';
    }

    if (preg_match('/[^\x00-\x7F]/', $text)) {
        $text = pg_typed_date_fold(pg_phone_number_pasted($text));
    }

    $digits = preg_replace('/\D+/', '', $text);

    return (strlen($digits) >= 7) ? substr($digits, -6) : '';
}

/**
 * A contact's e-mail address as the merge compares it, '' when it has none.
 * Pure.
 *
 * @param array $contact
 * @return string
 */
function pg_contact_duplicate_address(array $contact)
{
    $address = (string) ($contact['email_address'] ?? '');

    return (trim($address) === '') ? '' : mb_strtolower($address);
}

/**
 * The contact that stands for a contact's group. Pure.
 *
 * @param array $parents contact id => contact id nearer to the group's own
 * @param int   $id
 * @return int
 */
function pg_contact_duplicate_root(array &$parents, $id)
{
    $root = $id;

    while ($parents[$root] !== $root) {
        $root = $parents[$root];
    }

    while ($parents[$id] !== $root) {
        $next = $parents[$id];
        $parents[$id] = $root;
        $id = $next;
    }

    return $root;
}

/**
 * Makes one group of two contacts' groups. Pure.
 *
 * @param array $parents
 * @param int   $one
 * @param int   $other
 * @return void
 */
function pg_contact_duplicate_join(array &$parents, $one, $other)
{
    $parents += array($one => $one, $other => $other);
    $one = pg_contact_duplicate_root($parents, $one);
    $other = pg_contact_duplicate_root($parents, $other);

    if ($one !== $other) {
        $parents[max($one, $other)] = min($one, $other);
    }
}

/**
 * The groups of every contact of the site.
 *
 * @return array|false pg_contact_duplicate_groups(), false when the query failed
 */
function pg_contact_duplicates_read()
{
    $result = db_q("SELECT id, email_address, mobile_phone, business_phone, home_phone, business_country, home_country
        FROM contacts
        WHERE (email_address != '') OR (mobile_phone != '') OR (business_phone != '') OR (home_phone != '')");

    if (!$result) {
        return false;
    }

    // mysqli_result starts again from its first row on each walk.
    $groups = pg_contact_duplicate_groups($result, pg_sms_site_country());
    mysqli_free_result($result);

    return $groups;
}

/**
 * One page of the duplicates view. The groups go in the view's order (by
 * their first address, those without one last) and a group is never cut in
 * two, unless it alone is larger than a page. A page past the last one is
 * the last one. Pure.
 *
 * @param array $duplicates pg_contact_duplicate_groups()
 * @param int   $page       from 1
 * @param int   $size       contacts a page holds
 * @return array array('ids', 'page', 'pages', 'first', 'last', 'total')
 */
function pg_contact_duplicates_page(array $duplicates, $page, $size = PG_CONTACT_DUPLICATES_PAGE)
{
    $size = max(1, (int) $size);
    $groups = array();
    $firsts = array();

    foreach ($duplicates as $id => $found) {
        $groups['g' . $found['group']][] = (int) $id;
        $firsts['g' . $found['group']] = array(((string) $found['first'] === '') ? 1 : 0, (string) $found['first'], (int) $found['group']);
    }

    uasort($firsts, function ($one, $other) {
        return ($one[0] - $other[0]) ?: strcmp($one[1], $other[1]) ?: ($one[2] - $other[2]);
    });

    $pages = array(array());

    foreach ($firsts as $group => $unused) {
        foreach (array_chunk($groups[$group], $size) as $ids) {
            $at = count($pages) - 1;

            if ($pages[$at] && (count($pages[$at]) + count($ids) > $size)) {
                $at++;
            }

            $pages[$at] = array_merge($pages[$at] ?? array(), $ids);
        }
    }

    $page = max(1, min(count($pages), (int) $page));
    $before = array_sum(array_map('count', array_slice($pages, 0, $page - 1)));
    $ids = $pages[$page - 1];

    return array(
        'ids' => $ids,
        'page' => $page,
        'pages' => count($pages),
        'first' => $ids ? ($before + 1) : 0,
        'last' => $before + count($ids),
        'total' => count($duplicates),
    );
}

/**
 * "1–2,000 of 12,000" with Previous and Next over the duplicates view, with
 * a line that says what the page leaves out; '' when the view is one page.
 *
 * @param array  $page     pg_contact_duplicates_page()
 * @param string $list_tab the page's filters (includes/fn/list_tab.php)
 * @return string
 */
function pg_contact_duplicates_pager_html(array $page, $list_tab)
{
    if ($page['pages'] < 2) {
        return '';
    }

    $link = function ($number, $label, $icon) use ($page, $list_tab) {
        if (($number < 1) || ($number > $page['pages'])) {
            return '<span class="pg-icon-button pg-icon-button-sm disabled" aria-hidden="true"><i class="bi ' . $icon . '"></i></span>';
        }

        return '<a class="pg-icon-button pg-icon-button-sm" href="' . h('view_contacts.php?filter=all_duplicate_contacts&page=' . (int) $number . '&list_tab=' . rawurlencode((string) $list_tab)) . '" aria-label="' . h($label) . '" title="' . h($label) . '"><i class="bi ' . $icon . '" aria-hidden="true"></i></a>';
    };

    return '<nav class="d-flex flex-wrap align-items-center justify-content-end gap-2 mb-2" aria-label="' . h(lang('Pages')) . '">'
        . '<span class="pg-text-meta me-auto">' . h(lang('The search and the selection cover this page only.')) . '</span>'
        . '<span class="pg-text-meta">' . h(lang(array('string' => '{var:1}–{var:2} of {var:3}', 'vars' => array(pg_format_number($page['first'], 0), pg_format_number($page['last'], 0), pg_format_number($page['total'], 0))))) . '</span>'
        . $link($page['page'] - 1, lang('Previous page'), 'bi-chevron-left') . $link($page['page'] + 1, lang('Next page'), 'bi-chevron-right')
        . '</nav>';
}

/**
 * The contacts whose e-mail address another of them has too, as a merge of
 * the whole view pairs them; contacts that share only a phone number, or no
 * address at all, are left out. Pure.
 *
 * @param array $contacts rows with email_address
 * @return array the rows, re-indexed
 */
function pg_contact_duplicates_by_address(array $contacts)
{
    $counts = array();

    foreach ($contacts as $contact) {
        $address = pg_contact_duplicate_address($contact);

        if ($address !== '') {
            $counts['a' . $address][(int) $contact['id']] = true;
        }
    }

    return array_values(array_filter($contacts, function ($contact) use ($counts) {
        return count($counts['a' . pg_contact_duplicate_address($contact)] ?? array()) > 1;
    }));
}

/**
 * The contacts the Merge button of the duplicates view merges: every contact
 * the list's filter holds, not only the page shown, that shares its address
 * with another of them. Its question counts by the same rows.
 *
 * @param array $list_filter pg_contact_list_filter()
 * @return array rows of pg_contact_merge_select()
 */
function pg_contact_duplicates_to_merge(array $list_filter)
{
    $result = db_q(
        "SELECT " . pg_contact_merge_select(pg_contact_merge_optional_columns(pg_contact_merge_schema_columns())) . "
        " . $list_filter['from'] . "
        " . $list_filter['where'] . "
        ORDER BY contacts.email_address ASC", $list_filter['params']) or output_error(lang('Query failed.'));
    $contacts = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $contacts[] = $row;
    }

    return pg_contact_duplicates_by_address($contacts);
}

/**
 * The groups of ticked contacts that a shared phone number joins, for "Merge
 * Selected": the ones it merges, which its question names one by one, and
 * how many it leaves. A group is left when it is past the ten the question
 * has room for, has more contacts than a person can read there, or has two
 * user accounts, which are never merged, so nobody could tell whose copy the
 * others are. The addresses inside a left group are still merged.
 *
 * @param array  $contacts rows of pg_contact_merge_select()
 * @param string $site     the shop's country
 * @return array array('pairs' => contact id => group, 'groups' => group =>
 *               array('phones' => keys, 'contacts' => rows), 'left' => int)
 */
function pg_contact_merge_phone_groups(array $contacts, $site)
{
    $groups = array();

    foreach (pg_contact_duplicate_groups($contacts, $site) as $id => $found) {
        $groups[$found['group']][$id] = $found;
    }

    $rows = array_column($contacts, null, 'id');
    $answer = array('pairs' => array(), 'groups' => array(), 'left' => 0);

    foreach ($groups as $group => $members) {
        $phones = array_values(array_unique(array_merge(...array_values(array_column($members, 'phones')))));

        // Joined by one address alone: the merge pairs that by itself.
        $addresses = array();
        $accounts = 0;

        foreach (array_keys($members) as $id) {
            $addresses[pg_contact_duplicate_address($rows[$id])] = true;
            $accounts += ((string) $rows[$id]['user_id'] !== '') ? 1 : 0;
        }

        if ((count($addresses) === 1) && !isset($addresses[''])) {
            continue;
        }

        if (($accounts > 1) || (count($members) > PG_CONTACT_PHONE_GROUP_CONTACTS_MOST) || (count($answer['groups']) >= PG_CONTACT_PHONE_GROUPS_MOST)) {
            $answer['left']++;
            continue;
        }

        $answer['groups'][$group] = array('phones' => $phones, 'contacts' => array_values(array_intersect_key($rows, $members)));
        $answer['pairs'] += array_fill_keys(array_keys($members), $group);
    }

    return $answer;
}

/**
 * The rows a merge pairs, each with 'merge_key', the group it belongs to:
 * its address, or for contacts a person ticked also the group its phone
 * number makes. A contact alone in its group, or without either, is no copy
 * of another one and is left out. Pure.
 *
 * @param array $contacts     rows of pg_contact_merge_select()
 * @param array $phone_pairs  contact id => group (pg_contact_merge_phone_groups())
 * @return array rows with merge_key, re-indexed
 */
function pg_contact_merge_keyed(array $contacts, array $phone_pairs = array())
{
    $kept = array();

    foreach ($contacts as $contact) {
        $address = pg_contact_duplicate_address($contact);
        $group = $phone_pairs[(int) $contact['id']] ?? null;

        if ($group !== null) {
            $contact['merge_key'] = 'phone ' . $group;
        } elseif ($address !== '') {
            $contact['merge_key'] = 'address ' . $address;
        } else {
            continue;
        }

        $kept[] = $contact;
    }

    $sizes = array_count_values(array_column($kept, 'merge_key'));

    return array_values(array_filter($kept, function ($contact) use ($sizes) {
        return $sizes[$contact['merge_key']] > 1;
    }));
}

/**
 * The lines of the question of Merge Selected that name each phone number
 * with its contacts: name, e-mail address and user account. Pure but for
 * lang().
 *
 * @param array $phone_groups pg_contact_merge_phone_groups()
 * @return array lines of plain text
 */
function pg_contact_merge_phone_lines(array $phone_groups)
{
    $lines = array();

    foreach ($phone_groups['groups'] as $group) {
        $people = array();

        foreach ($group['contacts'] as $contact) {
            $name = pg_contact_heading_name($contact);
            $details = array();

            if ((trim((string) $contact['email_address']) !== '') && ($name !== $contact['email_address'])) {
                $details[] = $contact['email_address'];
            }

            if ((string) $contact['user_id'] !== '') {
                $details[] = lang('User account');
            }

            $people[] = (($name !== '') ? $name : lang('No name')) . ($details ? ' (' . implode(', ', $details) . ')' : '');
        }

        $lines[] = implode(', ', array_map('pg_contact_phone_key_shown', $group['phones'])) . ': ' . implode('; ', $people);
    }

    return $lines;
}

/**
 * What the list's "Same as" cell says of a contact: that its e-mail address
 * is another contact's too, and each phone number that is. Pure but for
 * lang().
 *
 * @param array $found one value of pg_contact_duplicate_groups()
 * @return string escaped markup
 */
function pg_contact_duplicate_reason_cell(array $found)
{
    $lines = array();

    if (!empty($found['email'])) {
        $lines[] = h(lang('Email address'));
    }

    foreach ($found['phones'] ?? array() as $key) {
        $lines[] = h(lang('Phone number')) . ': <bdi class="text-nowrap">' . h(pg_contact_phone_key_shown($key)) . '</bdi>';
    }

    return implode('<br />', $lines);
}
