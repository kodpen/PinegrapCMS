<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A contact stops carrying an e-mail address or a phone number: deleted,
 * merged into another, or given another one. When another contact or account
 * still carries it, and records exist that carry only it, it is marked as
 * shared on an audit line of its own, and the next personal data request for
 * it is asked as after an erasure (pg_privacy_marks_kept()). The mark is a
 * token: it names no person and holds no address or number.
 *
 * Every place that lets a contact go calls pg_contact_left_behind()
 * (includes/fn/contacts.php) after its write, with the rows read before it.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_numbers.php');

/**
 * What a contact is found by: its address and its numbers. Pure but for the
 * site's country.
 *
 * @param array $row  a contacts row
 * @return array  emails, numbers
 */
function pg_privacy_contact_values(array $row)
{
    $email = pg_privacy_normalize_email((string) ($row['email_address'] ?? ''));

    return array('emails' => ($email !== '') ? array($email) : array(), 'numbers' => pg_privacy_export_phones(array($row)));
}

/**
 * The addresses and numbers some contacts no longer carry, each with the
 * contacts that did. A merged contact lives on in the one that was kept:
 * what that one carries now is let go by neither.
 *
 * @param array $before  contact id => its row before
 * @param array $now     contact id => its row now; none for one that is gone
 * @param array $kept    merged contact id => the contact it went into
 * @return array  emails and numbers, each value => contact ids
 */
function pg_privacy_values_let_go(array $before, array $now, array $kept = array())
{
    $gone = array('emails' => array(), 'numbers' => array());

    foreach ($before as $id => $row) {
        $had = pg_privacy_contact_values((array) $row);
        $has = array('emails' => array(), 'numbers' => array());

        foreach (array_filter(array($id, $kept[$id] ?? 0)) as $still) {
            if (isset($now[$still])) {
                $has = array_merge_recursive($has, pg_privacy_contact_values($now[$still]));
            }
        }

        foreach ($gone as $kind => $values) {
            foreach (array_diff($had[$kind], $has[$kind]) as $value) {
                $gone[$kind][$value][] = (int) $id;
            }
        }
    }

    return $gone;
}

/**
 * Of some addresses, those another contact or an account still carries. An
 * account counts unless it is the own account of the only contact that let
 * the address go. Both reads go by the index of the address.
 *
 * @param array $gone  address => contact ids
 * @return string[]
 */
function pg_privacy_emails_still_held(array $gone)
{
    $held = array();

    foreach (array_chunk(array_map('strval', array_keys($gone)), 500) as $chunk) {
        // By the bytes: two addresses may differ by an accent alone.
        foreach ((array) db_values("SELECT DISTINCT CAST(email_address AS BINARY) AS email_address FROM contacts WHERE " . _pg_privacy_export_in('email_address', $chunk)) as $email) {
            $held[pg_privacy_normalize_email((string) $email)] = true;
        }

        foreach ((array) db_items("SELECT user_email, user_contact FROM user WHERE " . _pg_privacy_export_in('user_email', $chunk)) as $user) {
            $email = pg_privacy_normalize_email((string) $user['user_email']);

            if (array_diff($gone[$email] ?? array(), array((int) $user['user_contact']))) {
                $held[$email] = true;
            }
        }
    }

    return array_values(array_intersect(array_map('strval', array_keys($gone)), array_map('strval', array_keys($held))));
}

/**
 * Of some addresses, those a record carries alone: no contact and no account
 * that still exists, and no name. Looked for where a request looks.
 *
 * @param string[] $emails
 * @return string[]
 */
function pg_privacy_emails_alone(array $emails)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_forms.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');

    $nobody = array('contact_ids' => array(), 'user_ids' => array(), 'names' => array(), 'address_only' => false, 'own' => array(), 'nameless' => true);
    $places = pg_privacy_value_places(array('emails', 'tokens', 'feedback_hashes'));

    foreach (pg_privacy_address_owners() as $table => $owners) {
        if (isset($owners['email']) && pg_schema_has($table, $owners['email'])) {
            $places[] = array($table, $owners['email'], 'emails');
        }
    }

    $alone = array();

    foreach (array_chunk($emails, 500) as $chunk) {
        $values = array(
            'emails'          => $chunk,
            'tokens'          => pg_person_marks($chunk),
            'feedback_hashes' => pg_feedback_person_hashes($chunk),
        );

        pg_privacy_address_left_by(null, true);

        foreach (array_unique($places, SORT_REGULAR) as $place) {
            pg_privacy_address_where($place[0], $place[1], $values[$place[2]], $nobody);
        }

        pg_privacy_address_only_forms($chunk, array(), $nobody);
        $by = pg_privacy_address_left_by();
        $known = array_merge($values['emails'], $values['tokens'], $values['feedback_hashes']);

        // A record that writes the address another way (the database compares
        // without accents): asked one by one, it is that address's.
        $written = (bool) array_diff($by, $known);

        if ($written && (count($chunk) > 1)) {
            foreach ($chunk as $email) {
                $alone = array_merge($alone, pg_privacy_emails_alone(array($email)));
            }

            continue;
        }

        foreach ($chunk as $email) {
            if ($written || array_intersect(array_merge(array($email), pg_person_marks($email), pg_feedback_person_hashes(array($email))), $by)) {
                $alone[] = $email;
            }
        }
    }

    // What was left out here is no request's.
    pg_privacy_address_left(null, array(), true);
    pg_privacy_address_left_by(null, true);

    return $alone;
}

/**
 * Of some numbers, those a record carries alone.
 *
 * @param string[] $numbers
 * @return string[]
 */
function pg_privacy_numbers_alone(array $numbers)
{
    $alone = array();

    foreach (array_chunk($numbers, 500) as $chunk) {
        $rows = array_map(function ($row) {
            return pg_privacy_number_named($row['table'], $row);
        }, pg_privacy_number_rows($chunk));
        $live = array(
            'contacts' => _pg_privacy_people_live('contacts', 'id', array_column($rows, 'contact_id')),
            'users'    => _pg_privacy_people_live('user', 'user_id', array_column($rows, 'user_id')),
        );
        // A conversation whose contact had gone before does not speak for the
        // number.
        $rows = array_filter(pg_privacy_talks_quiet($rows, $live), function ($row) {
            return !$row['quiet'];
        });
        $sorted = pg_privacy_numbers_sort($rows, array('contact_ids' => array(), 'user_ids' => array(), 'names' => array()), $live, function (array $asked) {
            return $asked;
        });
        $alone = array_merge($alone, $sorted['only']);
    }

    return $alone;
}

/**
 * Marks what some contacts let go, asked once for all of them. For an
 * address the holders are asked first, for a number the records: each is the
 * one an index or a small table serves.
 *
 * @param array $before  contact id => its row before
 * @param array $kept    merged contact id => the contact it went into
 * @return bool  false when a line could not be written
 */
function pg_privacy_left_behind_mark(array $before, array $kept = array())
{
    $now = array();

    foreach (array_chunk(_pg_privacy_export_ids(array_merge(array_keys($before), array_values($kept))), 500) as $chunk) {
        foreach ((array) db_items("SELECT id, email_address, mobile_phone, home_phone, business_phone, home_country, business_country FROM contacts WHERE " . _pg_privacy_export_in('id', $chunk)) as $row) {
            $now[(int) $row['id']] = $row;
        }
    }

    $gone = pg_privacy_values_let_go($before, $now, $kept);
    $emails = $gone['emails'] ? pg_privacy_emails_still_held($gone['emails']) : array();
    $emails = $emails ? pg_privacy_emails_alone($emails) : array();
    $numbers = $gone['numbers'] ? pg_privacy_numbers_alone(array_map('strval', array_keys($gone['numbers']))) : array();
    $numbers = $numbers ? array_keys(pg_privacy_number_holders($numbers)) : array();

    $marks = array_values(array_unique(array_filter(array_merge(array_map('pg_privacy_person_token', $emails), array_map('pg_privacy_number_token', $numbers)), 'strlen')));
    // One side of a line has a size limit (pg_audit_limits()).
    $written = true;

    foreach (array_chunk($marks, 500) as $chunk) {
        $written = pg_audit('leave', 'person', 0, array(), array('marks' => $chunk), '') && $written;
    }

    return $written;
}

/**
 * pg_privacy_left_behind_mark() for a write that is already done: a failure
 * goes to the server's error log and the Site Log, and never stops the
 * caller.
 *
 * @param array $before
 * @param array $kept
 * @return bool
 */
function pg_privacy_left_behind(array $before, array $kept = array())
{
    return !$before || _pg_privacy_left_behind_try(function () use ($before, $kept) {
        return pg_privacy_left_behind_mark($before, $kept);
    });
}

/**
 * Marks addresses and numbers as shared whose records an erasure nobody was
 * asked about left out. Written at once, whatever batch is open; one marked
 * within the last day, as by the contact before in the same run, is not marked
 * again.
 *
 * @param string[] $marks  person tokens of one person: of addresses
 *                         (pg_privacy_address_marks()) and of numbers
 *                         (pg_privacy_number_token())
 * @param int|null $now
 * @return bool
 */
function pg_privacy_shared_mark(array $marks, $now = null)
{
    $marks = array_values(array_unique(array_filter($marks, 'strlen')));

    return !$marks || _pg_privacy_left_behind_try(function () use ($marks, $now) {
        $since = (($now === null) ? time() : (int) $now) - 86400;
        $marks = array_values(array_filter($marks, function ($mark) use ($since) {
            $kept = pg_privacy_marks_kept(array($mark => $mark));

            return !is_array($kept) || ($kept['at'] <= $since);
        }));

        return !$marks || pg_audit('leave', 'person', 0, array(), array('marks' => $marks), '');
    });
}

/**
 * Runs the writing of a mark: a failure is said and never stops the caller.
 *
 * @param callable $mark  gives whether the line was written
 * @return bool
 */
function _pg_privacy_left_behind_try($mark)
{
    if (!pg_audit_ready()) {
        return true;
    }

    $throws = pg_error_throws();
    pg_error_throws(true);

    try {
        $written = $mark();
        $why = 'the audit line was not written';
    } catch (\Throwable $error) {
        $written = false;
        $why = $error->getMessage();
    }

    if (!$written) {
        error_log('Pinegrap: a shared address or number was not marked: ' . $why);

        try {
            log_activity(lang('An e-mail address or phone number that others still use could not be marked as shared in the audit trail.'), 'UNKNOWN');
        } catch (\Throwable $error) {
            error_log('Pinegrap: the Site Log line was not written either: ' . $error->getMessage());
        }
    }

    pg_error_throws($throws);

    return $written;
}
