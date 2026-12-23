<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Who a personal data request is about when several people share an
 * address: a request answered for one person never hands out or erases
 * another person's records. Staff tick the people meant
 * (pg_privacy_people_choice()); each record found by the address is then
 * taken by its own contact or account, else by the name it carries, and one
 * that carries neither only with a tick of its own
 * (pg_privacy_address_where()).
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
 * A name as two of them are compared: without letter case and repeated
 * spaces. Accents tell names apart: staff tick both. Pure.
 *
 * @param mixed $name
 * @return string
 */
function pg_privacy_name_fold($name)
{
    $name = is_scalar($name) ? str_replace(array('İ', 'I', 'ı'), 'i', (string) $name) : '';

    return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($name, 'UTF-8')));
}

/**
 * A contact's own name, '' when it has none. Pure.
 *
 * @param array $contact  first_name, last_name
 * @return string
 */
function pg_privacy_contact_name(array $contact)
{
    return trim((string) preg_replace('/\s+/u', ' ', ($contact['first_name'] ?? '') . ' ' . ($contact['last_name'] ?? '')));
}

/**
 * Whether the contacts of an address carry different names. Pure.
 *
 * @param array[] $contacts
 * @return bool
 */
function pg_privacy_people_shared(array $contacts)
{
    $names = array();

    foreach ($contacts as $contact) {
        $name = pg_privacy_name_fold(pg_privacy_contact_name($contact));

        if ($name !== '') {
            $names[$name] = true;
        }
    }

    return count($names) > 1;
}

/**
 * The people staff choose from: one line a name, with its contacts and
 * accounts, an account whose contact is not among them by its username, and
 * the names records of the address carry without a contact or an account.
 * Pure.
 *
 * @param array[]  $contacts
 * @param array[]  $users
 * @param string[] $names     of records that no contact and no account holds
 * @return array  people (key => name, contact_ids, user_ids), nameless_ids
 *                (contacts without a name)
 */
function pg_privacy_people(array $contacts, array $users, array $names)
{
    $people = array();
    $nameless = array();
    $key_of = array();

    $add = function ($name) use (&$people) {
        $key = 'n' . substr(hash('sha256', pg_privacy_name_fold($name)), 0, 24);

        if (!isset($people[$key])) {
            $people[$key] = array('name' => trim((string) preg_replace('/\s+/u', ' ', (string) $name)), 'contact_ids' => array(), 'user_ids' => array());
        }

        return $key;
    };

    foreach ($contacts as $contact) {
        $name = pg_privacy_contact_name($contact);

        if ($name === '') {
            $nameless[] = (int) $contact['id'];
            continue;
        }

        $key = $add($name);
        $people[$key]['contact_ids'][] = (int) $contact['id'];
        $key_of[(int) $contact['id']] = $key;
    }

    foreach ($users as $user) {
        $key = $key_of[(int) ($user['user_contact'] ?? 0)] ?? '';

        if ($key === '') {
            $key = 'u' . (int) $user['user_id'];
            $people[$key] = array('name' => (string) ($user['user_username'] ?? ''), 'contact_ids' => array(), 'user_ids' => array());
        }

        $people[$key]['user_ids'][] = (int) $user['user_id'];
    }

    foreach ($names as $name) {
        if (pg_privacy_name_fold($name) !== '') {
            $add($name);
        }
    }

    return array('people' => $people, 'nameless_ids' => $nameless);
}

/**
 * What the ticks of a form take. A key that is not on the list counts as
 * not ticked. Pure.
 *
 * @param array $people        pg_privacy_people()
 * @param mixed $ticked        keys, null when the form was not sent yet
 * @param bool  $address_only  the tick of the records without a name
 * @return array|null  contact_ids, user_ids, names (folded), address_only;
 *                     null when nothing is ticked
 */
function pg_privacy_people_choice(array $people, $ticked, $address_only)
{
    $meant = array('contact_ids' => array(), 'user_ids' => array(), 'names' => array(), 'address_only' => (bool) $address_only);
    $any = (bool) $address_only;

    foreach ($people['people'] as $key => $person) {
        if (!is_array($ticked) || !in_array((string) $key, array_filter($ticked, 'is_string'), true)) {
            continue;
        }

        $any = true;
        $meant['contact_ids'] = array_merge($meant['contact_ids'], $person['contact_ids']);
        $meant['user_ids'] = array_merge($meant['user_ids'], $person['user_ids']);

        // A username is no name a record carries.
        if (((string) $key)[0] === 'n') {
            $meant['names'][] = pg_privacy_name_fold($person['name']);
        }
    }

    if ($address_only) {
        $meant['contact_ids'] = array_merge($meant['contact_ids'], $people['nameless_ids']);
    }

    return $any ? $meant : null;
}

/**
 * Whether a record found by a shared address is about the people meant: by
 * its contact or account; one of somebody else is not, whatever it says;
 * then by the name it carries; one without a name only with its own tick.
 * Pure.
 *
 * @param int    $contact_id
 * @param int    $user_id
 * @param string $name
 * @param array  $meant       pg_privacy_people_choice()
 * @param array  $live        contacts, users: ids that still exist
 * @return bool
 */
function pg_privacy_row_is_meant($contact_id, $user_id, $name, array $meant, array $live)
{
    if (in_array((int) $contact_id, $meant['contact_ids'], true) || in_array((int) $user_id, $meant['user_ids'], true)) {
        return true;
    }

    if (in_array((int) $contact_id, $live['contacts'], true) || in_array((int) $user_id, $live['users'], true)) {
        return false;
    }

    $name = pg_privacy_name_fold($name);

    return ($name !== '') ? in_array($name, $meant['names'], true) : (bool) $meant['address_only'];
}

/**
 * The phone numbers messages are looked up by: one that somebody not meant
 * has too is no more than a shared address. Pure.
 *
 * @param string[] $phones        of the people meant
 * @param string[] $others        of the others of the address
 * @param bool     $address_only
 * @return string[]
 */
function pg_privacy_people_phones(array $phones, array $others, $address_only)
{
    return $address_only ? $phones : array_values(array_diff($phones, $others));
}
