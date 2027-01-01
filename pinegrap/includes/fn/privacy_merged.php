<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A personal data request and the contacts that were merged. The address of
 * a contact merged away leads to the contact that was kept, through later
 * merges to the last of them. Where all of them carry one name its records
 * are the person's. With different names "Who is meant?" is asked, for the
 * one's request as for the other's, and each record under the kept contact
 * goes by the name it carries; one without a name waits for the tick of the
 * records that carry only the address. A caller that cannot ask takes
 * nothing that came with another name.
 *
 * The tie is read from the audit trail and lasts as long as its lines: the
 * merge writes a delete line for each contact merged away and, in the same
 * request, a merge line for the one that stays (pg_contact_merge_audit()).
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
 * A delete line of the trail as pg_privacy_old_lines() gives it. Pure.
 *
 * @param array $row  id, created_at, request_id, entity_id, label, before_json
 * @return array  id, contact_id, at, email, first_name, last_name, company, request,
 *                merged (false), erased (the line says nothing of its contact
 *                any more: that person was erased)
 */
function pg_privacy_merged_line(array $row)
{
    $before = json_decode((string) $row['before_json'], true);
    $before = is_array($before) ? $before : array();
    // An erasure puts a word in place of the name and a token of the address.
    $erased = ((string) $row['label'] === '') && (!$before || (trim((string) ($before['first_name'] ?? '')) !== '') || pg_privacy_is_person_token((string) ($before['email_address'] ?? '')));

    return array(
        'id'         => (int) $row['id'],
        'contact_id' => (int) $row['entity_id'],
        'at'         => (int) $row['created_at'],
        'email'      => (strpos((string) $row['label'], '@') !== false) ? pg_privacy_normalize_email($row['label']) : '',
        'first_name' => $erased ? '' : (string) ($before['first_name'] ?? ''),
        'last_name'  => $erased ? '' : (string) ($before['last_name'] ?? ''),
        'company'    => $erased ? '' : (string) ($before['company'] ?? ''),
        'request'    => (string) $row['request_id'],
        'merged'     => false,
        'erased'     => $erased,
    );
}

/**
 * The delete and merge lines of some contact numbers, an erasure's among
 * them, the oldest first. By the index on type and id.
 *
 * @param int[] $numbers
 * @return array[]
 */
function pg_privacy_merged_trail(array $numbers)
{
    $where = _pg_privacy_export_in('entity_id', _pg_privacy_export_ids($numbers));

    if (($where === '') || !pg_audit_ready()) {
        return array();
    }

    $rows = array_merge((array) db_items("SELECT id, created_at, request_id, entity_id, action, label, before_json, after_json FROM audit_log WHERE (entity_type = 'contact') AND (action IN ('delete', 'merge')) AND " . $where), pg_contact_since_erased($numbers));
    array_multisort(array_map('intval', array_column($rows, 'id')), $rows);

    return $rows;
}

/**
 * The contact a merged one ended in: through each merge that followed, ten
 * at most. Pure but for the callbacks.
 *
 * @param array    $line   the delete line of the one merged away
 * @param callable $merges request id => its merge lines (entity_id, after_json)
 * @param callable $trail  numbers => pg_privacy_merged_trail()
 * @return array|null  contact_id, line (its delete line, null while nothing
 *                     says it is gone); null when it was not merged
 */
function pg_privacy_merged_end(array $line, $merges, $trail)
{
    $end = null;

    for ($steps = 0; $steps < 10; $steps++) {
        $into = ($line['request'] !== '') ? pg_contact_merged_into_pick($line['contact_id'], $merges($line['request'])) : 0;

        if (($into <= 0) || ($into === $line['contact_id'])) {
            return $end;
        }

        $end = array('contact_id' => $into, 'line' => null);

        foreach ($trail(array($into)) as $row) {
            if (($row['action'] === 'delete') && ((int) $row['id'] > $line['id'])) {
                $end['line'] = pg_privacy_merged_line($row);
                break;
            }
        }

        if ($end['line'] === null) {
            return $end;
        }

        $line = $end['line'];
    }

    return null;
}

/**
 * Everybody who was merged into a contact, also into one merged into it, ten
 * merges deep. Of a number somebody had before, only what its holder took in.
 * Pure but for the callback.
 *
 * @param int      $contact_id
 * @param int      $until  the id of its delete line, PHP_INT_MAX for a contact
 *                         that is there
 * @param callable $trail  numbers => pg_privacy_merged_trail()
 * @return array[]  pg_privacy_merged_line()
 */
function pg_privacy_merged_members($contact_id, $until, $trail)
{
    $members = array();
    $level = array((int) $contact_id => $until);
    $seen = $level;
    $rows = $trail(array((int) $contact_id));

    for ($steps = 0; $steps < 10; $steps++) {
        $next = array();

        foreach ($level as $number => $last) {
            $after = 0;

            foreach ($rows as $row) {
                if (((int) $row['entity_id'] !== $number) || ((int) $row['id'] >= $last)) {
                    continue;
                }

                // The oldest first: a holder before took these in.
                if ($row['action'] === 'delete') {
                    $next = array_filter($next, function ($one) use ($number) {
                        return $one['into'] !== $number;
                    });
                    continue;
                }

                $says = json_decode((string) $row['after_json'], true);

                foreach (is_array($says) ? array_filter(array_map('intval', explode(',', (string) ($says['merged_ids'] ?? '')))) : array() as $id) {
                    $next[$id] = array('into' => $number, 'request' => (string) $row['request_id']);
                }
            }
        }

        $next = array_diff_key($next, $seen);

        if (!$next) {
            break;
        }

        $seen += $next;
        $rows = $trail(array_keys($next));
        $level = array();

        foreach ($rows as $row) {
            $number = (int) $row['entity_id'];

            if (($row['action'] === 'delete') && isset($next[$number]) && ($next[$number]['request'] !== '') && ((string) $row['request_id'] === $next[$number]['request'])) {
                $members[] = pg_privacy_merged_line($row);
                $level[$number] = (int) $row['id'];
            }
        }
    }

    return $members;
}

/**
 * Whether the contacts that became one are of more than one person: their
 * names differ, or one of them was erased as somebody else. One that carried
 * the kept contact's own address is no second person, by staff's word. Pure.
 *
 * @param array   $kept     email, first_name, last_name, erased
 * @param array[] $members  pg_privacy_merged_members()
 * @return bool
 */
function pg_privacy_merged_mixed(array $kept, array $members)
{
    $members = array_filter($members, function ($member) use ($kept) {
        return ($member['email'] === '') || ($member['email'] !== $kept['email']);
    });

    return $members && (!empty($kept['erased']) || array_filter(array_column($members, 'erased')) || pg_privacy_people_shared(array_merge(array($kept), $members)));
}

/**
 * The person found, with the contacts that were kept in a merge: one of the
 * same name joins them, with its accounts and addresses. Those of several
 * people are answered for "Who is meant?".
 *
 * @param array $found  person, users, contacts
 * @return array  $found with lines (pg_privacy_old_lines() of every address,
 *                those of a deleted contact that was kept among them) and
 *                merged, the merges of several people: list of contact_id,
 *                line (null for one that is there), kept (its email and
 *                names), row (the contact), members; merged_found, whether
 *                one of the same name led to records; merged_emails, the
 *                addresses those of the same name had: list of contact_id (0
 *                for one that is gone), name (folded), emails
 */
function pg_privacy_merged_add(array $found)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_into.php');

    $trail_of = array();
    $merges_of = array();
    $trail = function (array $numbers) use (&$trail_of) {
        $key = implode(',', $numbers);

        return $trail_of[$key] = $trail_of[$key] ?? pg_privacy_merged_trail($numbers);
    };
    $merges = function ($request) use (&$merges_of) {
        return $merges_of[$request] = $merges_of[$request] ?? (array) db_items("SELECT entity_id, after_json FROM audit_log WHERE (request_id = '" . e($request) . "') AND (entity_type = 'contact') AND (action = 'merge')");
    };
    $groups = array();
    $lines = array();
    $asked = array();
    $moved = array();
    $led = false;

    for ($round = 0; $round < 10; $round++) {
        $ends = array();

        foreach (array_diff(array_keys($found['contacts']), array_column($groups, 'contact_id')) as $id) {
            $ends[$id . ':0'] = array('contact_id' => (int) $id, 'line' => null, 'asked' => '');
        }

        $emails = array_values(array_diff($found['person']['emails'], $asked));
        $asked = array_merge($asked, $emails);

        foreach (pg_privacy_old_lines($emails, array()) as $line) {
            $lines[$line['id']] = $line;
            // One deleted by itself may have been the kept one of a merge.
            $end = $line['merged'] ? pg_privacy_merged_end($line, $merges, $trail) : array('contact_id' => $line['contact_id'], 'line' => $line + array('erased' => false));

            if ($end !== null) {
                $ends[$end['contact_id'] . ':' . ($end['line']['id'] ?? 0)] = array('asked' => $line['email']) + $end;
            }
        }

        $rows = pg_privacy_merged_contacts(array_diff(array_column($ends, 'contact_id'), array_keys($found['contacts']))) + $found['contacts'];
        $join = array();

        foreach ($ends as $key => $end) {
            $is_there = ($end['line'] === null);

            // Known from the round before, or gone without a line that says so.
            if (isset($groups[$key]) || ($is_there && !isset($rows[$end['contact_id']]))) {
                continue;
            }

            $kept = $is_there ? array('email' => pg_privacy_normalize_email((string) $rows[$end['contact_id']]['email_address']), 'erased' => false) + $rows[$end['contact_id']] : $end['line'];
            $members = pg_privacy_merged_members($end['contact_id'], $is_there ? PHP_INT_MAX : $end['line']['id'], $trail);
            $groups[$key] = array('contact_id' => $end['contact_id'], 'line' => $end['line'], 'kept' => $kept, 'row' => $rows[$end['contact_id']] ?? array(), 'members' => $members, 'mixed' => pg_privacy_merged_mixed($kept, $members));

            if ($groups[$key]['mixed']) {
                unset($lines[$end['line']['id'] ?? 0]);
                continue;
            }

            // What carries only an address one of them had is the person's too.
            $had = array_values(array_unique(array_filter(array_column($members, 'email'), 'strlen')));

            if ($had) {
                $moved[] = array('contact_id' => $is_there ? $end['contact_id'] : 0, 'name' => pg_privacy_name_fold(pg_privacy_contact_name($kept)), 'emails' => $had);
                $new = array_values(array_diff($had, $found['person']['emails']));
                $found['person']['emails'] = array_merge($found['person']['emails'], $new);
                $join += array_diff_key(pg_privacy_merged_holders($new), $found['contacts']);
            }

            if ($is_there) {
                $join += array_diff_key(array($end['contact_id'] => $rows[$end['contact_id']]), $found['contacts']);
            } elseif (!isset($lines[$end['line']['id']])) {
                // Its records are found as those of a contact deleted before.
                $lines[$end['line']['id']] = array('email' => $end['asked']) + $end['line'];
                $led = $led || pg_privacy_merged_under($groups[$key], array(), array())['rows'];
            }
        }

        if (!$join && !array_diff($found['person']['emails'], $asked)) {
            break;
        }

        $led = $led || $join;
        $users = _pg_privacy_export_users(_pg_privacy_export_in('user_contact', array_keys($join)));
        $found['contacts'] += $join;
        $found['users'] += $users;
        ksort($found['contacts']);
        ksort($found['users']);
        $found['person'] = pg_privacy_export_merge($found['person'], $users, $join);
    }

    return $found + array('lines' => array_values($lines), 'merged_found' => (bool) $led, 'merged_emails' => $moved, 'merged' => array_values(array_filter($groups, function ($group) {
        return $group['mixed'];
    })));
}

/**
 * The contacts that have some addresses now.
 *
 * @param string[] $emails
 * @return array  id => row
 */
function pg_privacy_merged_holders(array $emails)
{
    $where = _pg_privacy_export_in('email_address', $emails);

    return ($where !== '') ? array_column((array) db_items("SELECT * FROM contacts WHERE " . $where . " ORDER BY id LIMIT 500"), null, 'id') : array();
}

/**
 * The person narrowed to who is meant, with the addresses the contacts merged
 * into theirs had: none is one only they have, as somebody else shares one
 * of the addresses. Pure.
 *
 * @param array   $found  pg_privacy_people_narrow()
 * @param array[] $moved  merged_emails of pg_privacy_merged_add()
 * @return array  $found
 */
function pg_privacy_merged_emails(array $found, array $moved)
{
    foreach (empty($found['choose']) ? $moved : array() as $one) {
        $is = ($one['contact_id'] > 0) ? in_array($one['contact_id'], $found['person']['contact_ids'], true) : in_array($one['name'], $found['meant']['names'], true);

        if ($is) {
            $found['person']['emails'] = array_values(array_unique(array_merge($found['person']['emails'], $one['emails'])));
        }
    }

    return $found;
}

/**
 * Contact rows by number.
 *
 * @param int[] $ids
 * @return array  id => row
 */
function pg_privacy_merged_contacts(array $ids)
{
    $where = _pg_privacy_export_in('id', _pg_privacy_export_ids($ids));

    return ($where !== '') ? array_column((array) db_items("SELECT * FROM contacts WHERE " . $where), null, 'id') : array();
}

/**
 * The names on an address, with those of the contacts that became one: they
 * are listed under "Who is meant?" and make the address shared. Pure.
 *
 * @param array[]  $names   pg_privacy_address_names()
 * @param array[]  $groups  merged of pg_privacy_merged_add()
 * @return array[]
 */
function pg_privacy_merged_names(array $names, array $groups)
{
    foreach ($groups as $group) {
        foreach (array_merge(($group['line'] !== null) ? array($group['kept']) : array(), $group['members']) as $one) {
            $name = pg_privacy_contact_name($one);
            $key = pg_privacy_name_fold($name);

            if ($key !== '') {
                $was = $names[$key] ?? array('name' => $name, 'emails' => array());
                $names[$key] = array('name' => $was['name'], 'emails' => array_values(array_unique(array_merge($was['emails'], array_filter(array($one['email']), 'strlen')))), 'counts' => true);
            }
        }
    }

    return $names;
}

/**
 * The mark of an address (pg_privacy_address_kept()) where the names on it no
 * longer show that a merge brought another person's records: that person was
 * erased since. Pure.
 *
 * @param array|null $kept
 * @param array[]    $groups  merged of pg_privacy_merged_add()
 * @return array|null
 */
function pg_privacy_merged_kept($kept, array $groups)
{
    foreach ($groups as $group) {
        $erased = array_filter($group['members'], function ($member) {
            return $member['erased'];
        });

        if (($kept === null) && ($erased || !empty($group['kept']['erased']))) {
            $kept = array('emails' => array(), 'at' => $erased ? max(array_column($erased, 'at')) : $group['line']['at'], 'by' => 'leave', 'left' => 0);
        }
    }

    return $kept;
}

/**
 * The people staff choose from, with an account that came with a merged
 * contact under that one's name: it still has its address. Pure.
 *
 * @param array   $people  pg_privacy_people()
 * @param array[] $groups  merged of pg_privacy_merged_add()
 * @param array[] $users
 * @return array
 */
function pg_privacy_merged_people(array $people, array $groups, array $users)
{
    foreach ($groups as $group) {
        $names = array();

        foreach ($group['members'] as $member) {
            if (($member['email'] !== '') && ($member['email'] !== $group['kept']['email'])) {
                $names[$member['email']] = pg_privacy_name_fold(pg_privacy_contact_name($member));
            }
        }

        foreach (($group['line'] === null) ? $users : array() as $user) {
            $name = $names[pg_privacy_normalize_email((string) $user['user_email'])] ?? '';

            if (((int) $user['user_contact'] !== $group['contact_id']) || ($name === '')) {
                continue;
            }

            foreach ($people['people'] as $key => $person) {
                $others = array_values(array_diff($person['user_ids'], array((int) $user['user_id'])));
                $is = (((string) $key)[0] === 'n') && (pg_privacy_name_fold($person['name']) === $name);
                $people['people'][$key]['user_ids'] = $is ? array_merge($others, array((int) $user['user_id'])) : $others;
            }
        }

        // An account that stood by itself has gone to a name.
        foreach ($people['people'] as $key => $person) {
            if ((((string) $key)[0] === 'u') && !$person['user_ids']) {
                unset($people['people'][$key]);
            }
        }
    }

    return $people;
}

/**
 * Whose the records of one table under a kept contact are.
 *
 * @param string $table
 * @param int[]  $ids
 * @param array  $asks  meant (pg_privacy_people_choice() with own), names
 *                      (folded, of everybody who became this contact), others
 *                      (the addresses of those not meant), kept (the contact
 *                      itself is meant)
 * @return array  ids (the person's), left (in doubt, or in the name of
 *                somebody not meant)
 */
function pg_privacy_merged_sort($table, array $ids, array $asks)
{
    list(, , $counted) = pg_privacy_old_tables()[$table];

    // Worked out again every night, about whoever has the number.
    if (!$counted) {
        return array('ids' => $asks['kept'] ? $ids : array(), 'left' => array());
    }

    $rows = ($table === 'forms') ? _pg_privacy_form_rows($ids) : _pg_privacy_address_rows($table, 'id', $ids);
    $column = pg_privacy_old_addresses()[$table] ?? '';
    $where = _pg_privacy_export_in('id', $ids);
    $emails = (($column !== '') && ($where !== '') && pg_schema_has($table, $column)) ? array_column((array) db_items("SELECT id, " . $column . " AS email FROM `" . $table . "` WHERE " . $where), 'email', 'id') : array();
    $live = array('contacts' => array(), 'users' => _pg_privacy_people_live('user', 'user_id', array_column($rows, 'user_id')));
    $own = pg_email_spellings($asks['meant']['own']);
    $out = array('ids' => array(), 'left' => array());

    foreach ($rows as $row) {
        // The title of an account is mostly a company's, and a name nobody of
        // them has tells nobody apart.
        $name = ($table === 'erp_accounts') ? '' : pg_privacy_name_fold($row['name']);
        $name = in_array($name, $asks['names'], true) ? $name : '';
        $is = pg_privacy_row_is_meant(0, (int) $row['user_id'], $name, array('address_only' => false) + $asks['meant'], $live);
        $email = mb_strtolower(trim((string) ($emails[(int) $row['id']] ?? '')), 'UTF-8');
        $profile = pg_privacy_name_fold($row['profile'] ?? '');

        if (($is === null) && in_array($profile, $asks['names'], true)) {
            $is = in_array($profile, $asks['meant']['names'], true);
        }

        if (($is === null) && ($email !== '') && (in_array($email, $own, true) || in_array($email, $asks['others'], true))) {
            $is = in_array($email, $own, true);
        }

        // A current account goes with the contact's card, never by a tick.
        if (($is === null) && $asks['meant']['address_only']) {
            $is = $asks['kept'] || ($table !== 'erp_accounts');
        }

        $out[$is ? 'ids' : 'left'][] = (int) $row['id'];
    }

    return $out;
}

/**
 * The person found, with the records under the contacts that were merged from
 * several people: those of the people meant alone, by their row ids. Until it
 * is chosen who is meant only the contact asked for by id takes any, those in
 * its own name.
 *
 * @param array   $found   pg_privacy_people_narrow(), old of pg_privacy_old_add()
 * @param array[] $groups  merged of pg_privacy_merged_add()
 * @param array[] $held    pg_privacy_held_numbers()
 * @return array  $found
 */
function pg_privacy_merged_rows(array $found, array $groups, array $held)
{
    foreach ($groups as $group) {
        $id = $group['contact_id'];
        $is_there = ($group['line'] === null);
        $all = array_merge(array($group['kept']), $group['members']);
        $name_of = function ($one) {
            return pg_privacy_name_fold(pg_privacy_contact_name($one));
        };
        $meant = $found['meant'];
        $is_kept = $is_there ? in_array($id, $found['person']['contact_ids'], true) : in_array($name_of($group['kept']), $meant['names'], true);

        // Nobody was asked: what is in the name of the contact itself is its.
        if (!empty($found['choose']) && $is_there && $is_kept) {
            $meant['names'] = array_filter(array($name_of($group['kept'])), 'strlen');
        }

        $mine = array_filter($all, function ($one) use ($name_of, $meant) {
            return ($name_of($one) !== '') && in_array($name_of($one), $meant['names'], true);
        });
        $emails = array_values(array_filter(array_unique(array_column($mine, 'email')), 'strlen'));
        $others = array_values(array_diff(array_filter(array_unique(array_column($all, 'email')), 'strlen'), $emails, $is_kept ? array($group['kept']['email']) : array()));

        // The address a person ticked had then may be somebody else's now: it
        // is never one only they have.
        if (empty($found['choose'])) {
            $found['person']['emails'] = array_values(array_unique(array_merge($found['person']['emails'], $emails)));
        }

        $asks = array('meant' => $meant, 'names' => array_values(array_filter(array_unique(array_map($name_of, $all)), 'strlen')), 'others' => pg_email_spellings($others), 'kept' => $is_kept);
        $takes = $mine || $is_kept || $meant['address_only'];
        $old = ($found['old'] ?? array()) + array('rows' => array(), 'numbers' => array(), 'held' => array(), 'left' => 0);
        $under = pg_privacy_merged_under($group, $held, $found['person']['emails']);
        $found['merged_found'] = !empty($found['merged_found']) || (bool) $under['rows'];
        $old['left'] += ($takes && !($is_there && $is_kept)) ? $under['left'] : 0;

        foreach ($under['rows'] as $table => $ids) {
            $sorted = $takes ? pg_privacy_merged_sort($table, $ids, $asks) : array('ids' => array(), 'left' => array());
            $rows = _pg_privacy_export_ids(array_merge(array_diff($old['rows'][$table] ?? array(), $ids), $sorted['ids']));
            $old['rows'] = array_filter(array($table => $rows) + $old['rows']);

            if ($sorted['left']) {
                pg_privacy_address_left($table, $sorted['left']);
                pg_privacy_address_left_by($found['person']['emails']);
            }
        }

        // Their own number before the merge, or before they were deleted, for
        // the lines and the texts that name them by it.
        if ($mine && empty($found['choose'])) {
            $gone = array_values(array_filter($mine, function ($one) {
                return isset($one['contact_id']);
            }));
            $old['numbers'] = _pg_privacy_export_ids(array_merge($old['numbers'], $gone ? pg_privacy_old_records($gone, array(), $found['person']['emails'])['numbers'] : array()));
        }

        // The number alone says nothing of a record any more; one of those
        // found that names it is the person's.
        if ($is_there) {
            $old['held'] += array($id => array('line' => 0, 'at' => 0, 'live' => true));
            $found['meant']['contact_ids'] = _pg_privacy_export_ids(array_merge($found['meant']['contact_ids'], array($id)));
        }

        $found['old'] = $old;
        $found['meant'] = pg_privacy_held_meant($found['meant'], $found);
    }

    return $found;
}

/**
 * Every record under a kept contact: by its number, of one that somebody had
 * before or that was deleted since those of its days.
 *
 * @param array    $group   merged of pg_privacy_merged_add()
 * @param array[]  $held    pg_privacy_held_numbers()
 * @param string[] $emails
 * @return array  rows (table => ids), left
 */
function pg_privacy_merged_under(array $group, array $held, array $emails)
{
    $id = $group['contact_id'];
    $held = ($group['line'] !== null) ? array() : (isset($held[$id]) ? array($id => $held[$id]) : pg_privacy_held_numbers(array($id), array($id)));

    if (($group['line'] !== null) || $held) {
        $old = pg_privacy_old_records(($group['line'] !== null) ? array($group['line']) : array(), $held, $emails);

        // Only they themselves had the number before.
        if (($group['line'] !== null) || $old['held']) {
            return $old;
        }
    }

    $rows = array();

    foreach (pg_privacy_old_tables() as $table => $columns) {
        if (pg_schema_has($table, 'contact_id')) {
            $rows[$table] = _pg_privacy_export_ids((array) db_values("SELECT " . $columns[0] . " FROM `" . $table . "` WHERE contact_id = '" . (int) $id . "'"));
        }
    }

    return array('rows' => array_filter($rows), 'left' => 0);
}

/**
 * The line of the screens where a merge led to records; '' for none. Names
 * nobody. Pure but for lang().
 *
 * @param array $found  pg_privacy_export_find()
 * @return string
 */
function pg_privacy_merged_text(array $found)
{
    return empty($found['merged_found']) ? '' : lang('Records were found through a merged contact.');
}
