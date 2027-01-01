<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The contacts of submitted forms that are being deleted: what the question
 * of Delete Selected (Submitted Forms) says about them, which of them may go
 * along with the forms, why the others stay, and the delete itself.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// A submission writes its contact in its own request, a moment after its
// record: a contact last written later than this was changed by somebody.
define('PG_SUBMITTED_FORM_CONTACT_SECONDS', 120);

/**
 * The holders of pg_contact_holders() that keep no contact here: what the
 * submission itself leaves behind (its group, its opt-in, its flow run, its
 * messages, the visits it was tied to) or a figure worked out from other
 * rows, and the four asked on their own below (forms, accounts, consent). A
 * holder added to that list keeps its contacts until it is named here.
 *
 * @return string[]
 */
function pg_submitted_form_contact_traces()
{
    return array(
        'forms', 'user', 'erp_accounts', 'consent_log',
        'contacts_contact_groups_xref', 'opt_in', 'email_recipients', 'whatsapp_outbox',
        'ws_flow_runs', 'ws_flow_run_context', 'ws_flow_run_results', 'ws_scheduled_queue', 'ws_events_in',
        'lead_browsers', 'lead_visits', 'contact_journey', 'contact_scores', 'customer_rhythm',
    );
}

/**
 * Why a contact stays, in the order it is asked; the words follow
 * "stay because of:". Every reason but the last two is a record.
 *
 * @return array reason => words
 */
function pg_submitted_form_contact_reasons()
{
    return array(
        'account'    => lang('a user account in use'),
        'erp'        => lang('an ERP account'),
        'order'      => lang('an order'),
        'booking'    => lang('a booking'),
        'ticket'     => lang('a queue ticket'),
        'membership' => lang('a membership'),
        'affiliate'  => lang('an affiliate code'),
        'consent'    => lang('a consent on record'),
        'record'     => lang('another record'),
        'submission' => lang('another submission'),
        'group'      => lang('a contact group the form did not add'),
        'note'       => lang('a note'),
        'changed'    => lang('an earlier record or a change since'),
        'right'      => lang('no right to delete them'),
    );
}

/**
 * The reason of a holder's or an erased table's key. Pure.
 *
 * @param string $key pg_contact_holders() or pg_privacy_erase_tables() key
 * @return string
 */
function pg_submitted_form_contact_holder_reason($key)
{
    $reasons = array('orders' => 'order', 'bookings' => 'booking', 'waiting_tickets' => 'ticket');

    return $reasons[(string) $key] ?? 'record';
}

/**
 * The reason of a refusal every contact delete asks for. Pure.
 *
 * @param string $refusal reason of pg_contact_delete_refusals()
 * @return string
 */
function pg_submitted_form_contact_refusal_reason($refusal)
{
    return in_array($refusal, array('account', 'order'), true) ? $refusal : 'erp';
}

/**
 * What the contact's own row says against its delete, '' when nothing: a
 * membership, an affiliate code, an account in the books, or a last write
 * that is not the submission's own. A note on a row nobody wrote since came
 * with the form. Pure.
 *
 * @param array $row contacts columns, with sent_at (the newest of its
 *                   submissions being deleted) and first_sent_at
 * @return string reason, '' for none
 */
function pg_submitted_form_contact_row_reason(array $row)
{
    $filled = function ($column) use ($row) {
        return trim((string) ($row[$column] ?? '')) !== '';
    };

    if ($filled('parasut_contact_id') || ((int) ($row['erp_account_id'] ?? 0) > 0)) {
        return 'erp';
    }

    if ($filled('member_id')) {
        return 'membership';
    }

    if ($filled('affiliate_code') || ((int) ($row['affiliate_approved'] ?? 0) === 1)) {
        return 'affiliate';
    }

    $written = (int) ($row['timestamp'] ?? 0);

    if (($written < (int) ($row['first_sent_at'] ?? 0)) || ($written > (int) ($row['sent_at'] ?? 0) + PG_SUBMITTED_FORM_CONTACT_SECONDS)) {
        return $filled('description') ? 'note' : 'changed';
    }

    return '';
}

/**
 * The contacts the forms name, as their rows are now, with the time of their
 * first and last of these submissions and the groups their forms add to.
 *
 * @param int[] $form_ids
 * @return array contact id => row
 */
function pg_submitted_form_contacts_read(array $form_ids)
{
    $form_ids = array_values(array_unique(array_filter(array_map('intval', $form_ids))));
    $contacts = array();

    foreach (array_chunk($form_ids, 500) as $chunk) {
        $rows = (array) db_items(
            "SELECT contacts.id, contacts.email_address, contacts.description, contacts.timestamp, contacts.member_id,
                contacts.affiliate_code, contacts.affiliate_approved, contacts.parasut_contact_id, contacts.erp_account_id,
                MIN(forms.submitted_timestamp) AS first_sent_at, MAX(forms.submitted_timestamp) AS sent_at,
                GROUP_CONCAT(DISTINCT custom_form_pages.contact_group_id) AS group_ids
            FROM forms
            INNER JOIN contacts ON contacts.id = forms.contact_id" . pg_contact_since_sql('forms', null) . "
            LEFT JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id
            WHERE forms.id IN (" . implode(',', $chunk) . ")
            GROUP BY contacts.id");

        foreach ($rows as $row) {
            $id = (int) $row['id'];

            // One contact may have submissions in two portions.
            if (isset($contacts[$id])) {
                $row['first_sent_at'] = min((int) $row['first_sent_at'], (int) $contacts[$id]['first_sent_at']);
                $row['sent_at'] = max((int) $row['sent_at'], (int) $contacts[$id]['sent_at']);
                $row['group_ids'] .= ',' . $contacts[$id]['group_ids'];
            }

            $contacts[$id] = $row;
        }
    }

    return $contacts;
}

/**
 * The accounts of these contacts that were never used and may go with them:
 * opened by a form for its sender, no password ever set, no other way to sign
 * in, no right, no order, booking or work of their own, and below the role of
 * who deletes, as delete_users.php asks.
 *
 * @param int[] $contact_ids
 * @param array $user validate_user()
 * @return array contact id => user ids
 */
function pg_submitted_form_unused_accounts(array $contact_ids, array $user)
{
    if (!$contact_ids || ((int) $user['role'] > 2)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_left_behind.php');

    $accounts = array();
    $owned = array('orders' => 'user_id', 'bookings' => 'user_id', 'subscriptions' => 'user_id', 'gift_cards' => 'user_id',
        'user_identities' => 'user_id', 'user_passkeys' => 'user_id', 'comments' => 'created_user_id', 'wishlist_items' => 'user_id');

    foreach ((array) db_items(
        "SELECT user_id, user_contact FROM user
        WHERE (user_contact IN (" . implode(',', array_map('intval', $contact_ids)) . ")) AND (user_role = '3') AND (user_password_algo = '3') AND (user_password = '')
            AND (user_manage_contacts = 'no') AND (user_manage_emails = 'no') AND (user_manage_ecommerce = 'no') AND (user_manage_forms = 'no') AND (user_manage_calendars = 'no')") as $row) {
        $accounts[(int) $row['user_id']] = (int) $row['user_contact'];
    }

    foreach ($owned as $table => $column) {
        if ($accounts && pg_schema_has($table, $column)) {
            $accounts = array_diff_key($accounts, array_flip(array_map('intval', (array) db_values(
                "SELECT DISTINCT " . $column . " FROM " . $table . " WHERE " . $column . " IN (" . implode(',', array_keys($accounts)) . ")"))));
        }
    }

    $unused = array();

    foreach ($accounts as $user_id => $contact_id) {
        if (!array_filter(pg_user_left_behind($user_id))) {
            $unused[$contact_id][] = $user_id;
        }
    }

    return $unused;
}

/**
 * Which of the contacts stay, and why: the first reason found, in the order
 * of pg_submitted_form_contact_reasons(). What names a contact is read from
 * the lists the merge and the personal data erasure use: a holder that is no
 * trace of the submission, and a table the erasure keeps for its record and
 * finds by the address.
 *
 * @param array $contacts      pg_submitted_form_contacts_read()
 * @param int[] $form_ids      the submissions being deleted, which do not
 *                             count as another one
 * @param array $user          validate_user()
 * @param array $unused        receives the accounts that go with their
 *                             contacts, pg_submitted_form_unused_accounts()
 * @return array contact id => reason; a contact not in it may be deleted
 */
function pg_submitted_form_contacts_kept(array $contacts, array $form_ids, array $user, &$unused = array())
{
    $unused = array();
    $found = array();
    $form_ids = array_values(array_filter(array_map('intval', $form_ids)));
    $access = (validate_contacts_access($user, true) == true);
    $keep = function ($ids, $reason) use (&$found) {
        foreach ((array) $ids as $id) {
            $found[(int) $id][$reason] = true;
        }
    };

    foreach (array_chunk($contacts, 500, true) as $chunk) {
        $ids = array_keys($chunk);
        $in = implode(',', $ids);
        $addresses = array();

        foreach ($chunk as $id => $row) {
            $reason = pg_submitted_form_contact_row_reason($row);

            if ($reason !== '') {
                $keep($id, $reason);
            }

            if (!pg_can_open_contact($user, $id, $access)) {
                $keep($id, 'right');
            }

            $address = mb_strtolower(trim((string) $row['email_address']), 'UTF-8');

            if ($address !== '') {
                $addresses[$address][] = $id;
            }
        }

        // The accounts, by the rule every contact delete asks; one never
        // used goes with its contact.
        $chunk_unused = pg_submitted_form_unused_accounts($ids, $user);
        $unused += $chunk_unused;

        foreach (pg_contact_delete_refusals($ids) as $id => $refusal) {
            if (($refusal['reason'] === 'account') && isset($chunk_unused[$id])
                && ((int) db_value("SELECT COUNT(*) FROM user WHERE user_contact = '" . (int) $id . "'") === count($chunk_unused[$id]))) {
                continue;
            }

            $keep($id, pg_submitted_form_contact_refusal_reason($refusal['reason']));
        }

        if (pg_schema_has('erp_accounts')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');

            $keep(array_values(array_unique(pg_contact_account_held($ids))), 'erp');
        }

        $keep(db_values("SELECT DISTINCT contact_id FROM forms WHERE (contact_id IN (" . $in . "))"
            . ($form_ids ? " AND (id NOT IN (" . implode(',', $form_ids) . "))" : '')), 'submission');

        if (pg_schema_has('consent_log')) {
            $keep(db_values("SELECT DISTINCT contact_id FROM consent_log WHERE (contact_id IN (" . $in . ")) AND (status = 'granted')"), 'consent');
        }

        // A group nobody but a person puts a contact into: not the form's
        // own, the site's two sign-up groups or one its rules fill.
        foreach ((array) db_items("SELECT contact_id, contact_group_id FROM contacts_contact_groups_xref WHERE (contact_id IN (" . $in . "))" . (pg_audience_ready() ? " AND (source != 'rule')" : '')) as $row) {
            $own = array_map('intval', explode(',', (string) $chunk[(int) $row['contact_id']]['group_ids']));
            $own[] = defined('REGISTRATION_CONTACT_GROUP_ID') ? (int) REGISTRATION_CONTACT_GROUP_ID : 0;
            $own[] = defined('MEMBERSHIP_CONTACT_GROUP_ID') ? (int) MEMBERSHIP_CONTACT_GROUP_ID : 0;

            if (!in_array((int) $row['contact_group_id'], $own, true)) {
                $keep((int) $row['contact_id'], 'group');
            }
        }

        foreach (pg_contact_holders() as $key => $holder) {
            $table = $holder['table'] ?? $key;

            if (in_array($key, pg_submitted_form_contact_traces(), true) || !pg_schema_has($table, $holder['column'])) {
                continue;
            }

            if ($holder['merge'] === 'cells') {
                $keep(pg_submitted_form_contacts_in_cells($table, $holder['column'], $ids), 'record');
                continue;
            }

            $where = $holder['column'] . " IN (" . $in . ")";

            foreach ($holder['type'] ?? array() as $column => $value) {
                $where .= " AND " . $column . " = '" . e($value) . "'";
            }

            // A survey queued after the form is the form's; an answer is not.
            if ($table === 'feedback_responses') {
                $where .= " AND answered_at > 0";
            }

            $keep(db_values("SELECT DISTINCT " . $holder['column'] . " FROM " . $table . " WHERE " . $where), pg_submitted_form_contact_holder_reason($key));
        }

        foreach (pg_submitted_form_contact_address_tables() as $key => $place) {
            if (!$addresses || !pg_schema_has($place['table'], $place['column'])) {
                continue;
            }

            foreach ((array) db_values("SELECT DISTINCT " . $place['column'] . " FROM " . $place['table'] . "
                WHERE " . $place['column'] . " IN ('" . implode("', '", array_map('e', array_keys($addresses))) . "')") as $address) {
                $keep($addresses[mb_strtolower(trim((string) $address), 'UTF-8')] ?? array(), pg_submitted_form_contact_holder_reason($key));
            }
        }
    }

    $kept = array();

    foreach ($found as $id => $reasons) {
        foreach (array_keys(pg_submitted_form_contact_reasons()) as $reason) {
            if (isset($reasons[$reason])) {
                $kept[$id] = $reason;
                break;
            }
        }
    }

    ksort($kept);
    $unused = array_diff_key($unused, $kept);

    return $kept;
}

/**
 * The tables that name a person by the address and that the erasure keeps
 * for their record: a booking, a gift card, an answered privacy request. The
 * orders are found by their buyer's address too, as the erasure's scope does.
 *
 * @return array key => table, column
 */
function pg_submitted_form_contact_address_tables()
{
    $places = array('orders' => array('table' => 'orders', 'column' => 'billing_email_address'));

    foreach (pg_privacy_erase_tables() as $key => $entry) {
        $column = array_search('emails', $entry['find'], true);

        if (($entry['action'] === 'anonymise') && ($column !== false)) {
            $places[$key] = array('table' => $entry['table'] ?? $key, 'column' => $column);
        }
    }

    return $places;
}

/**
 * The contacts a Data table's rows link to. The links stand in the row's
 * JSON, so only rows that hold one are read.
 *
 * @param string $table
 * @param string $column
 * @param int[]  $contact_ids
 * @return int[]
 */
function pg_submitted_form_contacts_in_cells($table, $column, array $contact_ids)
{
    $linked = array();
    $last = 0;

    do {
        $rows = (array) db_items("SELECT id, " . $column . " AS cells FROM " . $table . "
            WHERE (id > '" . $last . "') AND (" . $column . " LIKE '%\"kind\":\"contact\"%') ORDER BY id LIMIT 500");

        foreach ($rows as $row) {
            $last = (int) $row['id'];

            foreach ((array) json_decode((string) $row['cells'], true) as $value) {
                if (is_array($value) && (($value['kind'] ?? '') === 'contact') && is_scalar($value['id'] ?? null)) {
                    $linked[(int) $value['id']] = true;
                }
            }
        }
    } while (count($rows) === 500);

    return array_values(array_intersect(array_map('intval', $contact_ids), array_keys($linked)));
}

/**
 * How many stay for each reason, in words: "an order (3), a note (1)". Pure.
 *
 * @param array $kept contact id => reason
 * @return string plain text
 */
function pg_submitted_form_contacts_reasons_text(array $kept)
{
    $counts = array_count_values($kept);
    $parts = array();

    foreach (pg_submitted_form_contact_reasons() as $reason => $words) {
        if (!empty($counts[$reason])) {
            $parts[] = $words . ' (' . pg_format_number($counts[$reason], 0) . ')';
        }
    }

    return implode(', ', $parts);
}

/**
 * What the question before the delete says of the contacts. Pure.
 *
 * @param int   $count   contacts the selected forms name
 * @param array $kept    pg_submitted_form_contacts_kept()
 * @param bool  $offered the viewer may delete contacts
 * @return array stay (the sentence while the switch is off), check (null, or
 *               the switch: label and the sentence while it is on)
 */
function pg_submitted_form_contacts_question($count, array $kept, $offered)
{
    $count = (int) $count;

    if ($count <= 0) {
        return array('stay' => '', 'check' => null);
    }

    $stay = lang(array('string' => 'Contacts of these forms that stay: {var:1}.', 'vars' => array(pg_format_number($count, 0))));
    $deleted = $count - count($kept);

    if (!$offered || ($deleted <= 0)) {
        return array('stay' => $stay, 'check' => null);
    }

    $on = lang(array('string' => 'Contacts deleted with them: {var:1}, an account that was never used included.', 'vars' => array(pg_format_number($deleted, 0))));

    if ($kept) {
        $on .= ' ' . lang(array('string' => 'Contacts that stay: {var:1}, because of: {var:2}.', 'vars' => array(pg_format_number(count($kept), 0), pg_submitted_form_contacts_reasons_text($kept))));
    }

    return array('stay' => $stay, 'check' => array('label' => lang('Delete them too'), 'content' => $on));
}

/**
 * Deletes the contacts of forms that were just deleted, but for those that
 * stay. What keeps a contact is asked again now: an order placed or a note
 * written since the question was shown counts. Each goes as the Contacts list
 * deletes one: for good, out of its groups, with its audit line.
 *
 * @param array $contacts pg_submitted_form_contacts_read(), read before the
 *                        forms went
 * @param array $user     validate_user()
 * @return array deleted (int), kept (contact id => reason)
 */
function pg_submitted_form_contacts_delete(array $contacts, array $user)
{
    // A contact changed since the read is read as it is now.
    foreach (array_chunk(array_keys($contacts), 500) as $chunk) {
        $now = array();

        foreach ((array) db_items("SELECT id, email_address, description, timestamp, member_id, affiliate_code, affiliate_approved, parasut_contact_id, erp_account_id
            FROM contacts WHERE id IN (" . implode(',', $chunk) . ")") as $row) {
            $now[(int) $row['id']] = $row;
        }

        foreach ($chunk as $id) {
            if (isset($now[$id])) {
                $contacts[$id] = $now[$id] + $contacts[$id];
            } else {
                unset($contacts[$id]);
            }
        }
    }

    $unused = array();
    $kept = pg_submitted_form_contacts_kept($contacts, array(), $user, $unused);
    $deleted = 0;

    if ($unused) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');
    }

    pg_contact_left_behind_batch(true);

    foreach (array_chunk(array_keys(array_diff_key($contacts, $kept)), 200) as $chunk) {
        $audit_before = pg_audit_fetch_many('contacts', $chunk);

        foreach ($chunk as $id) {
            foreach ($unused[$id] ?? array() as $user_id) {
                pg_user_delete($user_id, (int) $user['id']);
            }
        }

        $in = implode(',', $chunk);
        db_q("DELETE FROM contacts WHERE id IN (" . $in . ")") or output_error(lang('Query failed.'));
        $deleted += max(0, (int) mysqli_affected_rows(db::$con));
        db_q("DELETE FROM contacts_contact_groups_xref WHERE contact_id IN (" . $in . ")") or output_error(lang('Query failed.'));
        db_q("DELETE FROM opt_in WHERE contact_id IN (" . $in . ")") or output_error(lang('Query failed.'));
        pg_tax_exemptions_contact_deleted($chunk);

        pg_audit_record_many('delete', 'contacts', $audit_before);
        pg_contact_left_behind($audit_before);
    }

    pg_contact_left_behind_batch(false);

    return array('deleted' => $deleted, 'kept' => $kept);
}
