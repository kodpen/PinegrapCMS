<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which of the contacts that share an e-mail address a person is: a family
 * or an office may use one address, so the address alone finds the oldest
 * contact (pg_contact_of_address()), who may be somebody else. Here the name
 * and the account a record holds are asked as well.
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

/**
 * The words of a name as they are compared: without accents, letter case,
 * dots and dashes, so "AYŞE Yılmaz" and "Ayse Yilmaz" are the same. Pure.
 *
 * @param mixed $name
 * @return string[]
 */
function pg_person_name_words($name)
{
    $name = is_scalar($name) ? (string) $name : '';
    $name = mb_strtolower(pg_transliterate_to_ascii(str_replace(array('İ', 'ı'), array('I', 'i'), $name)), 'UTF-8');

    // Letters of an alphabet the table does not know stay as they are.
    return array_values(array_filter(preg_split('/[^\p{L}\p{M}\p{N}]+/u', $name) ?: array(), 'strlen'));
}

/**
 * Whether two names are one person's: the same words, or the same first and
 * last word ("Ayşe Nur Yılmaz" and "Ayşe Yılmaz"). A single word, or no name
 * at all, is the same only as itself. Pure.
 *
 * @param mixed $one
 * @param mixed $other
 * @return bool
 */
function pg_person_name_same($one, $other)
{
    $one = pg_person_name_words($one);
    $other = pg_person_name_words($other);

    if (!$one || !$other) {
        return false;
    }

    return ($one === $other)
        || ((count($one) > 1) && (count($other) > 1) && ($one[0] === $other[0]) && (end($one) === end($other)));
}

/**
 * Whether two contacts of one address are told apart by their first names.
 * The last name says nothing: a family shares it and a marriage changes it.
 * A contact without a first name, an initial ("A.") and a second name
 * ("Ayşe Nur" and "Nur") are not told apart. Pure.
 *
 * @param mixed $one   first name
 * @param mixed $other first name
 * @return bool
 */
function pg_person_told_apart($one, $other)
{
    $one = pg_person_name_words($one);
    $other = pg_person_name_words($other);

    if (!$one || !$other) {
        return false;
    }

    foreach ($one as $word) {
        foreach ($other as $second) {
            if (($word === $second)
                || (((mb_strlen($word, 'UTF-8') === 1) || (mb_strlen($second, 'UTF-8') === 1))
                    && (mb_substr($word, 0, 1, 'UTF-8') === mb_substr($second, 0, 1, 'UTF-8')))) {
                return false;
            }
        }
    }

    return true;
}

/**
 * The contact a person is among those of one address: with their name, the
 * account's own before the others; else the account's own; else the first.
 * Pure.
 *
 * @param mixed  $rows    contacts, the oldest first: id, first_name,
 *                        last_name, user_id (the account it belongs to)
 * @param string $name    the person's name as the record holds it, '' for none
 * @param int    $user_id the account the record was made with, 0 for none
 * @return int contact id, 0 for none
 */
function pg_contact_of_person_pick($rows, $name, $user_id)
{
    $best = 0;
    $best_rank = -1;

    foreach (is_array($rows) ? $rows : array() as $row) {
        $rank = (pg_person_name_same($name, $row['first_name'] . ' ' . $row['last_name']) ? 2 : 0)
            + ((((int) $user_id > 0) && ((int) $row['user_id'] === (int) $user_id)) ? 1 : 0);

        if ($rank > $best_rank) {
            $best = (int) $row['id'];
            $best_rank = $rank;
        }
    }

    return $best;
}

/**
 * The contact of a record that holds a person's address and name, such as a
 * booking or a form. With one contact on the address it is that one, as
 * pg_contact_of_address() answers.
 *
 * @param string $address
 * @param string $name
 * @param int    $user_id
 * @return int contact id, 0 for none
 */
function pg_contact_of_person($address, $name = '', $user_id = 0)
{
    $address = trim((string) $address);

    if ($address === '') {
        return 0;
    }

    return pg_contact_of_person_pick(
        db_items(
            "SELECT contacts.id, contacts.first_name, contacts.last_name, user.user_id
            FROM contacts
            LEFT JOIN user ON user.user_contact = contacts.id
            WHERE contacts.email_address = '" . e($address) . "'
            ORDER BY contacts.id
            LIMIT 200"),
        $name,
        $user_id);
}

/**
 * The contacts that go along when one of them moves off a shared address:
 * its own person's others (guest orders and forms make a contact each), not
 * the people it is told apart from. Pure.
 *
 * @param mixed $rows       contacts of the address: id, first_name
 * @param int   $contact_id the one that moves
 * @return int[] contact ids, that one among them
 */
function pg_contacts_going_along($rows, $contact_id)
{
    $rows = is_array($rows) ? $rows : array();
    $first_name = '';
    $ids = array();

    foreach ($rows as $row) {
        if ((int) $row['id'] === (int) $contact_id) {
            $first_name = (string) $row['first_name'];
        }
    }

    foreach ($rows as $row) {
        if (((int) $row['id'] === (int) $contact_id) || !pg_person_told_apart($first_name, $row['first_name'])) {
            $ids[] = (int) $row['id'];
        }
    }

    return $ids;
}
