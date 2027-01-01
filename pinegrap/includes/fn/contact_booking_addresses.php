<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The addresses a contact's bookings may carry: its own and those of the
 * contacts merged into it. A booking holds no contact id, it is found by the
 * address it was made with, and a merge leaves that address on no card. The
 * merges are read from the audit trail by includes/fn/privacy_merged.php, so
 * the tie lasts as long as the trail's lines.
 *
 * An address that stands on a contact's card today is that contact's. Of
 * several people who shared an address the booking's name says whose it is;
 * one in the name of somebody who was not merged is tied to nobody.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_into.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_merged.php');

/**
 * Asks the readers of privacy_merged.php about many contacts at once. What
 * they want of the trail is noted, read in one query and asked again, so the
 * number of queries goes by the depth of the merges, not by the contacts.
 *
 * @param callable $ask (merges, trail) => the answer; the two callbacks are
 *                      those of pg_privacy_merged_end()
 * @return mixed the answer
 */
function pg_contact_booking_trail($ask)
{
    $lines = array();
    $requests = array();

    do {
        $numbers = array();
        $wanted = array();
        $merges = function ($request) use (&$requests, &$wanted) {
            if (!isset($requests[$request])) {
                $wanted[$request] = "'" . e($request) . "'";
            }

            return $requests[$request] ?? array();
        };
        $trail = function (array $ids) use (&$lines, &$numbers) {
            $found = array();

            foreach ($ids as $id) {
                if (!isset($lines[$id])) {
                    $numbers[$id] = $id;
                }

                foreach ($lines[$id] ?? array() as $row) {
                    $found[] = $row;
                }
            }

            return $found;
        };
        $answer = $ask($merges, $trail);

        if ($numbers) {
            $lines += array_fill_keys($numbers, array());

            foreach (pg_privacy_merged_trail(array_values($numbers)) as $row) {
                $lines[(int) $row['entity_id']][] = $row;
            }
        }

        if ($wanted) {
            $requests += array_fill_keys(array_keys($wanted), array());

            foreach ((array) db_items("SELECT request_id, entity_id, after_json FROM audit_log WHERE (request_id IN (" . implode(', ', $wanted) . ")) AND (entity_type = 'contact') AND (action = 'merge')") as $row) {
                $requests[$row['request_id']][] = $row;
            }
        }
    } while ($numbers || $wanted);

    return $answer;
}

/**
 * The addresses a booking of these contacts may carry: each one's own first,
 * then those of the contacts merged into it, ten merges deep, that stand on
 * nobody's card today.
 *
 * @param int[] $contact_ids
 * @return array contact id => list of email, merged (it came with a merge)
 *               and people, the rows pg_contact_booking_pick() picks from:
 *               the one who had the address and the contact that stays
 */
function pg_contact_booking_addresses(array $contact_ids)
{
    $where = _pg_privacy_export_in('contacts.id', _pg_privacy_export_ids($contact_ids));
    $cards = array();

    foreach (($where === '') ? array() : (array) db_items(
        "SELECT contacts.id, contacts.email_address, contacts.first_name, contacts.last_name, contacts.company, user.user_id
        FROM contacts
        LEFT JOIN user ON user.user_contact = contacts.id
        WHERE " . $where . "
        ORDER BY contacts.id") as $row) {
        $cards[(int) $row['id']][] = $row;
    }

    $members = pg_contact_booking_trail(function ($merges, $trail) use ($cards) {
        $members = array();

        foreach (array_keys($cards) as $id) {
            $members[$id] = array_filter(pg_privacy_merged_members($id, PHP_INT_MAX, $trail), function ($member) {
                return $member['email'] !== '';
            });
        }

        return $members;
    });
    $emails = array();

    foreach ($members as $some) {
        $emails = array_merge($emails, array_column($some, 'email'));
    }

    $taken = $emails ? pg_contact_of_person_rows($emails) : array();
    $addresses = array();

    foreach ($cards as $id => $card) {
        $own = trim((string) $card[0]['email_address']);
        $addresses[$id] = ($own !== '') ? array(array('email' => $own, 'merged' => false, 'people' => $card)) : array();

        foreach ($members[$id] as $member) {
            if (empty($taken[$member['email']])) {
                $addresses[$id][] = array('email' => $member['email'], 'merged' => true, 'people' => array_merge(array_map(function ($row) use ($member) {
                    return array_intersect_key($member, array('first_name' => 1, 'last_name' => 1, 'company' => 1)) + $row;
                }, $card), $card));
            }
        }
    }

    return $addresses;
}

/**
 * The contact a booking is of, among those its address came to by a merge:
 * as pg_contact_of_person_pick() picks, but nobody for a name that is none of
 * theirs. A contact nobody ever named is told apart from no one. Pure.
 *
 * @param array[] $people  people of pg_contact_booking_addresses()
 * @param string  $name
 * @param int     $user_id
 * @return int contact id, 0 for none
 */
function pg_contact_booking_pick(array $people, $name, $user_id)
{
    if (pg_person_name_words($name)) {
        $named = array();

        foreach ($people as $row) {
            if (pg_person_name_words(pg_contact_of_person_name($row))) {
                $named[(int) $row['id']] = true;
            }
        }

        $fitting = array_filter($people, function ($row) use ($name) {
            return pg_contact_of_person_fit($name, $row) > 0;
        });
        $people = $fitting ?: array_filter($people, function ($row) use ($named) {
            return !isset($named[(int) $row['id']]);
        });
    }

    return pg_contact_of_person_pick($people, $name, $user_id);
}

/**
 * The contacts of bookings whose address no contact has: the contact that
 * stayed when the one with the address was merged away.
 *
 * @param array[] $rows bookings: name, email, user_id
 * @return array the key of a row => contact id; one of nobody is not in it
 */
function pg_contact_booking_merged_ids(array $rows)
{
    if (!pg_audit_ready()) {
        return array();
    }

    $emails = array_filter(array_map(function ($row) {
        return pg_privacy_normalize_email((string) ($row['email'] ?? ''));
    }, $rows), 'strlen');
    $lines = array_filter($emails ? pg_privacy_old_lines(array_values(array_unique($emails)), array(), pg_contact_since_deleted()) : array(), function ($line) {
        return $line['merged'];
    });

    if (!$lines) {
        return array();
    }

    $stayed = pg_contact_booking_trail(function ($merges, $trail) use ($lines) {
        $stayed = array();

        foreach ($lines as $line) {
            $end = pg_privacy_merged_end($line, $merges, $trail);

            if (($end !== null) && ($end['line'] === null)) {
                $stayed[$end['contact_id']] = $end['contact_id'];
            }
        }

        return $stayed;
    });
    $people = array();

    foreach (pg_contact_booking_addresses($stayed) as $addresses) {
        foreach ($addresses as $address) {
            if ($address['merged']) {
                $people[$address['email']] = array_merge($people[$address['email']] ?? array(), $address['people']);
            }
        }
    }

    $ids = array();

    foreach ($emails as $key => $email) {
        $id = pg_contact_booking_pick($people[$email] ?? array(), $rows[$key]['name'] ?? '', (int) ($rows[$key]['user_id'] ?? 0));

        if ($id > 0) {
            $ids[$key] = $id;
        }
    }

    return $ids;
}

/**
 * The bookings of a kind that are a contact's by a merge, for the contact
 * group rules.
 *
 * @param string $where  a test on bookings, with ? placeholders
 * @param array  $values their values
 * @return array booking id => contact id
 */
function pg_contact_booking_merged_of($where, array $values)
{
    static $answers = array();

    $numbers = (pg_booking_ready() && pg_audit_ready()) ? pg_contact_since_deleted() : array();

    if (!$numbers) {
        return array();
    }

    // Both columns have one collation. Whether the line is a merge's is
    // asked of the trail's readers.
    $query = pg_db_bind("SELECT bookings.id, bookings.name, bookings.email, bookings.user_id FROM bookings"
        . " WHERE bookings.email <> '' AND bookings.email IN (SELECT gone.label FROM audit_log AS gone WHERE gone.entity_type = 'contact' AND gone.action = 'delete' AND gone.entity_id IN (" . implode(', ', $numbers) . "))"
        . " AND NOT EXISTS (SELECT 1 FROM contacts AS named WHERE " . pg_email_address_outer_sql('named.email_address', 'bookings.email', 'bookings.id') . ") AND " . $where, $values, 'escape');

    // A pass over the contacts asks the same for each of its pages.
    if (!isset($answers[$query])) {
        $ids = pg_contact_booking_merged_ids(array_column((array) db_items($query), null, 'id'));
        ksort($ids);
        $answers = array_slice($answers, -39, null, true) + array($query => $ids);
    }

    return $answers[$query];
}

/**
 * The bookings of the people a personal data request found that carry an
 * address merged into their contact. Where contacts of several people became
 * one, a booking goes by the name it carries, as every record of theirs.
 *
 * @param array $found pg_privacy_export_find()
 * @param array $meant pg_privacy_whose()
 * @return array all (those on the cards of the contacts) and own (the
 *               person's), booking ids
 */
function pg_contact_booking_of_found(array $found, array $meant)
{
    $contact_ids = array_map('intval', array_keys($found['contacts']));
    $emails = array();

    foreach ($contact_ids ? pg_contact_booking_addresses($contact_ids) : array() as $addresses) {
        foreach ($addresses as $address) {
            if ($address['merged']) {
                $emails[$address['email']] = $address['email'];
            }
        }
    }

    $rows = $emails ? array_column((array) db_items("SELECT id, name, email, user_id FROM bookings WHERE " . pg_email_addresses_sql('email', $emails)), null, 'id') : array();
    $all = array_map('intval', array_keys(array_intersect(pg_contact_booking_merged_ids($rows), $contact_ids)));

    if (!$all) {
        return array('all' => array(), 'own' => array());
    }

    // While nobody is ticked the contact asked for is still itself.
    foreach ($found['contacts'] as $contact) {
        $meant['names'][] = pg_privacy_name_fold(pg_privacy_contact_name($contact));
    }

    $meant['names'] = array_values(array_unique(array_filter($meant['names'], 'strlen')));
    $theirs = _pg_privacy_address_ids('bookings', array_filter(_pg_privacy_address_rows('bookings', 'email', array_values($emails)), function ($row) use ($all) {
        return in_array((int) $row['id'], $all, true);
    }), $meant);

    return array('all' => $all, 'own' => $theirs);
}
