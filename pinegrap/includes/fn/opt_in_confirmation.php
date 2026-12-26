<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * With double opt-in on, a contact's opt-in follows its confirmation: only the
 * upgrade step that brings the stored contacts to that rule once calls this
 * (2026.11.0, upgrade_2026_11_0_opt_in_confirmation()). A contact is changed
 * where the consent log and the audit trail both show it and nothing speaks
 * against it; any other one stays as it is. The functions read the records as that
 * version stored them, so they stay as they are.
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
 * The opt-in of a contact whose confirmation is waited for: 'refused' where
 * its address had refused, else 'unasked'; '' leaves the contact as it is.
 * Pure.
 *
 * It stays with a yes of the person at any time, an answer since the contact
 * was made, a change of its opt-in or address or a merge in the audit trail,
 * a mailing list it is on, and another contact of the address that is opted
 * in on its own.
 *
 * @param array $contact made_at: when the site made the contact; changed,
 *                       listed, other_on: whether one of the above is there;
 *                       other_off: another contact of the address refused
 * @param array $answers the person's e-mail rows of the consent log:
 *                       created_at, status, source
 * @return string
 */
function pg_opt_in_confirmation_state(array $contact, array $answers)
{
    if ($contact['changed'] || $contact['listed'] || $contact['other_on']) {
        return '';
    }

    $refused = (bool) $contact['other_off'];

    foreach ($answers as $row) {
        // This step's own line, from a run that was cut short.
        if (($row['source'] === 'upgrade') || ($row['status'] === 'pending')) {
            continue;
        }

        if (($row['status'] !== 'refused') || ((int) $row['created_at'] >= (int) $contact['made_at'])) {
            return '';
        }

        $refused = true;
    }

    return $refused ? 'refused' : 'unasked';
}

/**
 * The opted-in contacts that both records name: the line of the audit trail
 * that made the contact and the consent log's request for a confirmation by
 * e-mail stand within a minute, and the address is the one that was asked.
 *
 * @param string $where condition on the consent_log row, as p
 * @return array[]|false  contact id => email, token, made_id, made_at
 */
function pg_opt_in_confirmation_made($where)
{
    $rows = db_items(
        "SELECT c.id, c.email_address, p.person_token, a.id AS made_id, a.created_at AS made_at, a.after_json
        FROM consent_log AS p
        INNER JOIN contacts AS c ON (c.id = p.contact_id) AND (c.opt_in = '1')
        INNER JOIN audit_log AS a ON (a.entity_type = 'contact') AND (a.entity_id = c.id)
            AND (a.action = 'create') AND (a.source = 'site')
            AND (p.created_at >= a.created_at) AND (p.created_at <= a.created_at + 60)
        WHERE
            " . $where . "
            AND (p.channel = 'email')
            AND (p.purpose LIKE 'group:%')
            AND (p.status = 'pending')
            AND (p.source = 'form')
        ORDER BY c.id");

    if (!is_array($rows)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');
    $made = array();

    foreach ($rows as $row) {
        $after = json_decode((string) $row['after_json'], true);

        if (is_array($after) && ((string) ($after['opt_in'] ?? '') === '1')
            && ($row['person_token'] !== '') && in_array($row['person_token'], pg_person_marks($row['email_address']), true)) {
            $made[(int) $row['id']] = array(
                'email'   => (string) $row['email_address'],
                'token'   => pg_privacy_person_token($row['email_address']),
                'made_id' => (int) $row['made_id'],
                'made_at' => (int) $row['made_at']);
        }
    }

    return $made;
}

/**
 * Whether the audit trail changed the contact's opt-in or address, or did
 * more than an update to it, since the line that made it, and whether it is
 * on a mailing list.
 *
 * @param int   $contact_id
 * @param array $made an entry of pg_opt_in_confirmation_made()
 * @return array changed, listed; true as well where a query failed
 */
function pg_opt_in_confirmation_since($contact_id, array $made)
{
    $changed = db_items(
        "SELECT id FROM audit_log
        WHERE
            (entity_type = 'contact')
            AND (entity_id = '" . (int) $contact_id . "')
            AND (id > '" . (int) $made['made_id'] . "')
            AND ((action <> 'update') OR (after_json LIKE '%\"opt_in\"%') OR (after_json LIKE '%\"email_address\"%'))
        LIMIT 1");
    $listed = db_items(
        "SELECT contact_groups.id
        FROM contacts_contact_groups_xref
        INNER JOIN contact_groups ON contact_groups.id = contacts_contact_groups_xref.contact_group_id
        WHERE (contacts_contact_groups_xref.contact_id = '" . (int) $contact_id . "') AND (contact_groups.email_subscription = '1')
        LIMIT 1");

    return array('changed' => ($changed !== array()), 'listed' => ($listed !== array()));
}

/**
 * Brings the contacts asked for a confirmation in one range of consent_log
 * lines to the rule (pg_opt_in_confirmation_state()), and writes one line
 * each into the consent log, source 'upgrade': 'pending', the yes to
 * marketing e-mail waits for its confirmation, or 'refused'. The line
 * has the time the contact was made, so a confirmation link that is still
 * open works. Nothing is announced or mailed.
 *
 * @param int $after  the last line read
 * @param int $to     the last line to read
 * @return int|false  contacts changed, false when a statement failed
 */
function pg_opt_in_confirmation_apply($after, $to)
{
    $made = pg_opt_in_confirmation_made("(p.id > '" . (int) $after . "') AND (p.id <= '" . (int) $to . "')");

    if ($made === false) {
        return false;
    }

    $count = 0;

    foreach ($made as $contact_id => $contact) {
        $others = db_items("SELECT id, opt_in, opt_in_unasked FROM contacts
            WHERE (" . pg_email_address_sql('email_address', $contact['email']) . ") AND (id <> '" . $contact_id . "')");
        $answers = db_items("SELECT created_at, contact_id, status, source FROM consent_log
            WHERE ((" . pg_person_marks_sql($contact['email']) . ") OR (contact_id = '" . $contact_id . "')) AND (channel = 'email')");

        if (!is_array($others) || !is_array($answers)) {
            return false;
        }

        $contact += pg_opt_in_confirmation_since($contact_id, $contact) + array('other_on' => false, 'other_off' => false);

        foreach ($others as $other) {
            if ((int) $other['opt_in'] !== 1) {
                $contact['other_off'] = $contact['other_off'] || ((int) $other['opt_in_unasked'] !== 1);
                continue;
            }

            // Opted in on its own, unless it was made the same way.
            $same = pg_opt_in_confirmation_made("(p.contact_id = '" . (int) $other['id'] . "')");
            $since = isset($same[(int) $other['id']]) ? pg_opt_in_confirmation_since((int) $other['id'], $same[(int) $other['id']]) : array('changed' => true);
            $contact['other_on'] = $contact['other_on'] || in_array(true, $since, true);
        }

        $state = pg_opt_in_confirmation_state($contact, $answers);

        if ($state === '') {
            continue;
        }

        // The line first: a run cut short between the two takes the contact again.
        $told = array_filter($answers, function ($row) use ($contact_id) {
            return ($row['source'] === 'upgrade') && ((int) $row['contact_id'] === $contact_id);
        });

        if (!$told && (pg_consent_log_record(array(
            'channel'      => 'email',
            'purpose'      => 'marketing',
            'status'       => ($state === 'refused') ? 'refused' : 'pending',
            'source'       => 'upgrade',
            'person_token' => $contact['token'],
            'contact_id'   => $contact_id,
            'created_at'   => $contact['made_at'],
            'ip'           => '',
            'user_agent'   => '',
            'announce'     => false,
        )) <= 0)) {
            return false;
        }

        if (db_q("UPDATE contacts SET opt_in = '0', opt_in_unasked = ? WHERE (id = ?) AND (opt_in = '1')", array(($state === 'refused') ? '0' : '1', (string) $contact_id)) === false) {
            return false;
        }

        $count++;
    }

    return $count;
}
