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
 * dots and dashes, so "AYŞE Yılmaz" and "Ayse Yilmaz" are the same. Letters
 * are not read across alphabets. Pure.
 *
 * @param mixed $name
 * @param bool  $two_letters an umlaut as German spells it out ("Mueller")
 * @return string[]
 */
function pg_person_name_words($name, $two_letters = false)
{
    // Accented letters the address table (pg_transliterate_to_ascii()) lacks:
    // a server without intl knows only these and the table's.
    static $letters = array(
        'ő' => 'o', 'Ő' => 'o', 'ű' => 'u', 'Ű' => 'u', 'ů' => 'u', 'Ů' => 'u', 'ą' => 'a', 'Ą' => 'a',
        'ę' => 'e', 'Ę' => 'e', 'ė' => 'e', 'Ė' => 'e', 'ě' => 'e', 'Ě' => 'e', 'į' => 'i', 'Į' => 'i',
        'ų' => 'u', 'Ų' => 'u', 'ă' => 'a', 'Ă' => 'a', 'ș' => 's', 'Ș' => 's', 'ț' => 't', 'Ț' => 't',
        'ţ' => 't', 'Ţ' => 't', 'ľ' => 'l', 'Ľ' => 'l', 'ļ' => 'l', 'Ļ' => 'l', 'ķ' => 'k', 'Ķ' => 'k',
        'ņ' => 'n', 'Ņ' => 'n', 'ģ' => 'g', 'Ģ' => 'g', 'ð' => 'd', 'Ð' => 'd', 'þ' => 'th', 'Þ' => 'th',
        'ё' => 'е', 'Ё' => 'е', 'ά' => 'α', 'Ά' => 'α', 'έ' => 'ε', 'Έ' => 'ε', 'ή' => 'η', 'Ή' => 'η',
        'ί' => 'ι', 'Ί' => 'ι', 'ό' => 'ο', 'Ό' => 'ο', 'ύ' => 'υ', 'Ύ' => 'υ', 'ώ' => 'ω', 'Ώ' => 'ω');

    $name = is_scalar($name) ? (string) $name : '';
    $normalizer = class_exists('Normalizer');

    // One form of a letter: "é" may come as "e" and an accent after it, and
    // Japanese and Latin letters in a full and a half width.
    if ($normalizer) {
        $name = Normalizer::normalize($name, Normalizer::FORM_KC) ?: $name;
    }

    if ($two_letters) {
        $name = strtr($name, array('ä' => 'ae', 'Ä' => 'ae', 'ö' => 'oe', 'Ö' => 'oe', 'ü' => 'ue', 'Ü' => 'ue', 'ø' => 'oe', 'Ø' => 'oe', 'å' => 'aa', 'Å' => 'aa'));
    }

    $name = mb_strtolower(pg_transliterate_to_ascii(strtr($name, $letters)), 'UTF-8');

    // Greek writes the last s of a word differently.
    $name = str_replace('ς', 'σ', $name);

    // The accents of every other letter. In these alphabets a mark is left
    // out at will; elsewhere (й, Indic vowels) it is part of the letter.
    if ($normalizer) {
        $name = Normalizer::normalize($name, Normalizer::FORM_D) ?: $name;
    }

    $name = preg_replace('/[\p{Latin}\p{Greek}\p{Arabic}\p{Hebrew}]\K\p{Mn}+/u', '', $name);

    if ($normalizer) {
        $name = Normalizer::normalize((string) $name, Normalizer::FORM_C) ?: $name;
    }

    // Letters of an alphabet the table does not know stay as they are.
    return array_values(array_filter(preg_split('/[^\p{L}\p{M}\p{N}]+/u', (string) $name) ?: array(), 'strlen'));
}

/**
 * Whether one name is the other in another order or with other spaces: the
 * family name before the given one ("Nagy László"), without a space
 * ("山田太郎"), "OBrien". Pure.
 *
 * @param string[] $one   pg_person_name_words()
 * @param string[] $other pg_person_name_words()
 * @return bool
 */
function pg_person_words_turned($one, $other)
{
    foreach (array(array($one, implode('', $other)), array($other, implode('', $one))) as $pair) {
        list($words, $joined) = $pair;

        foreach (array_keys($words) as $at) {
            if (implode('', array_slice($words, $at)) . implode('', array_slice($words, 0, $at)) === $joined) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Whether every word of one name is in the other, each word once. Pure.
 *
 * @param string[] $few
 * @param string[] $many
 * @param bool     $initials whether "Q" stands for "Quincy", either way round
 * @return bool
 */
function pg_person_words_within($few, $many, $initials = false)
{
    foreach ($few as $word) {
        $at = array_search($word, $many, true);

        if (($at === false) && $initials) {
            foreach ($many as $index => $second) {
                if (((mb_strlen($word, 'UTF-8') === 1) || (mb_strlen($second, 'UTF-8') === 1))
                    && (mb_substr($word, 0, 1, 'UTF-8') === mb_substr($second, 0, 1, 'UTF-8'))) {
                    $at = $index;

                    break;
                }
            }
        }

        if ($at === false) {
            return false;
        }

        unset($many[$at]);
    }

    return true;
}

/**
 * How well two names, as words, are one person's: 4 the same words; 3 the
 * same in another order or with other spaces; 2 the same first and last word
 * with nothing between them that differs ("Ayşe Nur Yılmaz" and "Ayşe
 * Yılmaz"); 1 two words or more of one, all in the other ("María García" and
 * "María García López"); 0 none of these. Pure.
 *
 * @param string[] $one
 * @param string[] $other
 * @return int
 */
function pg_person_words_fit($one, $other)
{
    if (!$one || !$other) {
        return 0;
    }

    if ($one === $other) {
        return 4;
    }

    if (pg_person_words_turned($one, $other)) {
        return 3;
    }

    if (count($one) > count($other)) {
        list($one, $other) = array($other, $one);
    }

    if (count($one) < 2) {
        return 0;
    }

    if (($one[0] === $other[0]) && (end($one) === end($other))
        && pg_person_words_within(array_slice($one, 1, -1), array_slice($other, 1, -1), true)) {
        return 2;
    }

    return pg_person_words_within($one, $other) ? 1 : 0;
}

/**
 * How well two names are one person's (pg_person_words_fit()), an umlaut
 * read as one letter or as two on either side. Pure.
 *
 * @param mixed $one
 * @param mixed $other
 * @return int
 */
function pg_person_name_fit($one, $other)
{
    $words = pg_person_name_words($one);
    $second = pg_person_name_words($other);

    return max(
        pg_person_words_fit($words, $second),
        pg_person_words_fit(pg_person_name_words($one, true), $second),
        pg_person_words_fit($words, pg_person_name_words($other, true)));
}

/**
 * Whether two names are one person's: the same words in any usual order, or
 * the same first and last word ("Ayşe Nur Yılmaz" and "Ayşe Yılmaz"). A
 * single word, or no name at all, is the same only as itself. Pure.
 *
 * @param mixed $one
 * @param mixed $other
 * @return bool
 */
function pg_person_name_same($one, $other)
{
    return pg_person_name_fit($one, $other) >= 2;
}

/**
 * The name a contact goes by: the person's, else the company's. Pure.
 *
 * @param array $row first_name, last_name, company
 * @return string
 */
function pg_contact_of_person_name($row)
{
    $name = pg_person_name($row['first_name'] ?? '', $row['last_name'] ?? '', $row['business_country'] ?? '');

    return ($name !== '') ? $name : trim((string) ($row['company'] ?? ''));
}

/**
 * How well a name is a contact's: as pg_person_name_fit() one higher, and 1
 * for a first name alone, on the record or on the contact. A last name alone
 * is the whole family's. Pure.
 *
 * @param mixed $name
 * @param array $row  first_name, last_name, company
 * @return int 0 for not at all
 */
function pg_contact_of_person_fit($name, $row)
{
    $fit = pg_person_name_fit($name, pg_contact_of_person_name($row));

    if ($fit > 0) {
        return $fit + 1;
    }

    $words = pg_person_name_words($name);
    $first = pg_person_name_words($row['first_name'] ?? '');

    return ($words && $first && ($words[0] === $first[0])
        && ((count($words) === 1) || ((count($first) === 1) && !pg_person_name_words($row['last_name'] ?? '')))) ? 1 : 0;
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
 * The contact a person is among those of one address: the one their name
 * fits best (pg_contact_of_person_fit()), the account's own before another
 * that fits as well; else the account's own; else the first. A name that is
 * only a part of two different people's names tells nothing. Pure.
 *
 * @param mixed  $rows    contacts, the oldest first: id, first_name,
 *                        last_name, company, user_id (the account it
 *                        belongs to)
 * @param string $name    the person's name as the record holds it, '' for none
 * @param int    $user_id the account the record was made with, 0 for none
 * @return int contact id, 0 for none
 */
function pg_contact_of_person_pick($rows, $name, $user_id)
{
    $rows = is_array($rows) ? array_values($rows) : array();
    $best = array();
    $best_fit = 1;

    foreach ($rows as $row) {
        $fit = pg_contact_of_person_fit($name, $row);

        if ($fit > $best_fit) {
            $best = array();
            $best_fit = $fit;
        }

        if ($fit === $best_fit) {
            $best[] = $row;
        }
    }

    // The whole name (4 and 5) may stand on several contacts of one person; a
    // part of it, on contacts that are not one person's, is no answer.
    if ($best_fit < 4) {
        foreach ($best as $row) {
            if (!pg_person_name_same(pg_contact_of_person_name($best[0]), pg_contact_of_person_name($row))) {
                $best = array();

                break;
            }
        }
    }

    foreach (array($best, $rows) as $among) {
        foreach ($among as $row) {
            if (((int) $user_id > 0) && ((int) $row['user_id'] === (int) $user_id)) {
                return (int) $row['id'];
            }
        }

        if ($among) {
            return (int) $among[0]['id'];
        }
    }

    return 0;
}

/**
 * The contact of a record that holds a person's address and name, such as a
 * booking, a mail or a form. With one contact on the address it is that one, as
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

    return pg_contact_of_person_pick(db_items(pg_contact_of_person_sql($address)), $name, $user_id);
}

/**
 * The query for the contacts pg_contact_of_person_pick() picks from.
 *
 * @param string $address not ''
 * @return string
 */
function pg_contact_of_person_sql($address)
{
    return "SELECT contacts.id, contacts.first_name, contacts.last_name, contacts.company, user.user_id
        FROM contacts
        LEFT JOIN user ON user.user_contact = contacts.id
        WHERE " . pg_email_address_sql('contacts.email_address', $address) . "
        ORDER BY contacts.id
        LIMIT 200";
}

/**
 * The contacts pg_contact_of_person_pick() picks from, for several addresses
 * in one query: each address is asked as pg_contact_of_person() asks it.
 *
 * @param string[] $addresses
 * @return array address, trimmed => rows
 */
function pg_contact_of_person_rows(array $addresses)
{
    $addresses = array_values(array_unique(array_filter(array_map('trim', $addresses), 'strlen')));
    $rows = array();

    foreach (array_chunk($addresses, 200, true) as $chunk) {
        $parts = array();

        foreach ($chunk as $at => $address) {
            $rows[$address] = array();
            $parts[] = "SELECT " . (int) $at . " AS asked, asked_" . (int) $at . ".* FROM (" . pg_contact_of_person_sql($address) . ") AS asked_" . (int) $at;
        }

        foreach ((array) db_items(implode(' UNION ALL ', $parts)) as $row) {
            $rows[$addresses[(int) $row['asked']]][] = $row;
        }
    }

    // The order of a union's rows is not promised: the oldest contact first.
    foreach ($rows as $address => $found) {
        usort($found, function ($a, $b) {
            return (int) $a['id'] <=> (int) $b['id'];
        });
        $rows[$address] = $found;
    }

    return $rows;
}

/**
 * Whether the named contacts among these are several people: two of them are
 * told apart by their first names. Pure.
 *
 * @param array $rows contacts: first_name
 * @return bool
 */
function pg_contacts_several_people($rows)
{
    $names = array_values(array_unique(array_map(function ($row) {
        return (string) ($row['first_name'] ?? '');
    }, $rows)));

    foreach ($names as $at => $name) {
        foreach (array_slice($names, $at + 1) as $other) {
            if (pg_person_told_apart($name, $other)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The contacts that go along when one of them moves off a shared address:
 * its own person's others (guest orders and forms make a contact each), not
 * the people it is told apart from. One without a first name is told apart
 * from nobody: when the others are several people, only those without a name
 * go with it, else it would take the whole family along. Pure.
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

    $only_nameless = !pg_person_name_words($first_name) && pg_contacts_several_people($rows);

    foreach ($rows as $row) {
        $along = $only_nameless
            ? !pg_person_name_words($row['first_name'])
            : !pg_person_told_apart($first_name, $row['first_name']);

        if (((int) $row['id'] === (int) $contact_id) || $along) {
            $ids[] = (int) $row['id'];
        }
    }

    return $ids;
}
