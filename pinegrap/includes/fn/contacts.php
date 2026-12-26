<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: Contact merging.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}
/**
 * Every place a contact's id is kept, the one list the contact merge and the
 * personal data erasure share. tests/contact_holders_test.php lays it against
 * every contact_id (and user_contact) column of the install schema and
 * against pg_privacy_erase_tables(), so a new table cannot be missed by
 * either.
 *
 * column: the column holding the contact id (table: when the key is not the
 *         table, type: column => value when the column also names other
 *         kinds of record).
 * mirror: a contacts column naming the holder's row back
 *         (contacts.erp_account_id, as erp_account_link_contact() keeps it),
 *         set on the contact that stays when a row moves to it.
 * merge:  move     merge_contacts() re-points the merged contacts' rows to
 *                  the contact that stays;
 *         one      as move, but a group of duplicates with more than one
 *                  contact holding a row is not merged (a contact has one
 *                  ERP account);
 *         cells    the column is JSON whose contact links are re-pointed
 *                  value by value (workflow table rows,
 *                  pg_contact_wtable_cells_moved());
 *         flow     the column is JSON a Workspace flow goes on with after a
 *                  wait: the ids in it that name a contact are re-pointed
 *                  while it is open (pg_contact_holders_move_flow());
 *         groups   merge_contacts()'s own contact group and opt-in step;
 *         keep     left as it is: the consent log is proof of what that
 *                  record answered;
 *         survivor never names a merged contact: a contact a user holds is
 *                  always the one that stays;
 *         drop     the merged contacts' rows are deleted: a row worked out
 *                  from the contact's other rows (contact_scores), which the
 *                  contact that stays gets again on its next pass.
 * erase:  find     pg_privacy_erase_tables() finds the rows by contact_ids;
 *         scope    found through pg_privacy_erase_scope() (orders, forms,
 *                  ERP accounts) or the person's users;
 *                  or, for what flows hold, pg_privacy_flow_scope();
 *         none     not reached by the erasure (Workspace records).
 *
 * @return array  key => column, merge, erase, optional table, type, mirror
 */
function pg_contact_holders()
{
    return array(
        'orders'                       => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'scope'),
        'forms'                        => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'scope'),
        'email_recipients'             => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'find'),
        'erp_accounts'                 => array('column' => 'contact_id', 'merge' => 'one', 'erase' => 'scope', 'mirror' => 'erp_account_id'),
        'opt_in'                       => array('column' => 'contact_id', 'merge' => 'groups', 'erase' => 'find'),
        'contacts_contact_groups_xref' => array('column' => 'contact_id', 'merge' => 'groups', 'erase' => 'find'),
        'consent_log'                  => array('column' => 'contact_id', 'merge' => 'keep', 'erase' => 'find'),
        'user'                         => array('column' => 'user_contact', 'merge' => 'survivor', 'erase' => 'scope'),
        'ws_channels'                  => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'none'),
        'ws_channels_customer'         => array('table' => 'ws_channels', 'column' => 'customer_id', 'type' => array('customer_type' => 'contact'), 'merge' => 'move', 'erase' => 'none'),
        'ws_refs'                      => array('column' => 'ref_id', 'type' => array('ref_type' => 'contact'), 'merge' => 'move', 'erase' => 'none'),
        'ws_approvals'                 => array('column' => 'record_id', 'type' => array('record_type' => 'contact'), 'merge' => 'move', 'erase' => 'none'),
        'ws_ai_changes'                => array('column' => 'record_id', 'type' => array('record_type' => 'contact'), 'merge' => 'move', 'erase' => 'none'),
        // A flow run about a contact, and what an open one goes on with: its
        // context, the values its boxes gave and the starts still queued.
        'ws_flow_runs'                 => array('column' => 'subject_id', 'type' => array('subject_type' => 'contact'), 'merge' => 'move', 'erase' => 'scope'),
        'ws_flow_run_context'          => array('table' => 'ws_flow_runs', 'column' => 'context', 'merge' => 'flow', 'erase' => 'scope'),
        'ws_flow_run_results'          => array('table' => 'ws_flow_run_steps', 'column' => 'result', 'merge' => 'flow', 'erase' => 'scope'),
        'ws_scheduled_queue'           => array('column' => 'context', 'merge' => 'flow', 'erase' => 'scope'),
        'ws_events_in'                 => array('column' => 'payload', 'merge' => 'flow', 'erase' => 'scope'),
        'ws_mail_conversations'        => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'none'),
        'ws_events'                    => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'find'),
        'ws_personal_plans'            => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'find'),
        'lead_browsers'                => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'find'),
        'lead_visits'                  => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'find'),
        'contact_journey'              => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'find'),
        'contact_scores'               => array('column' => 'contact_id', 'merge' => 'drop', 'erase' => 'find'),
        // Follows a merged contact by itself (pg_membership_activation_read()).
        'membership_activations'       => array('column' => 'contact_id', 'merge' => 'keep', 'erase' => 'find'),
        'ws_wtable_cells'              => array('table' => 'ws_wtable_rows', 'column' => 'cells', 'merge' => 'cells', 'erase' => 'scope'),
        'ws_wtable_bin_cells'          => array('table' => 'ws_wtable_row_bin', 'column' => 'cells', 'merge' => 'cells', 'erase' => 'scope'),
        'cart_quotes'                  => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'find'),
        'privacy_requests'             => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'find'),
        'whatsapp_outbox'              => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'find'),
        'whatsapp_inbox'               => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'find'),
        'feedback_responses'           => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'find'),
        'waiting_tickets'              => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'find'),
        // The nightly pass writes the contact again from the orders.
        'customer_rhythm'              => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'find'),
        // A volunteer profile follows its contact; two profiles in one
        // programme after a merge are both kept for the coordinator.
        'volunteers'                   => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'find'),
        'contact_tax_exemptions'       => array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'find'),
    );
}

/**
 * The contacts of a group of duplicates that hold a row of a holder whose
 * merge is "one"; more than one of them refuses the merge.
 *
 * @param array $contact_ids  the contact that stays and the merged ones
 * @return array  holder key => contact ids holding a row
 */
function pg_contact_merge_conflicts($contact_ids)
{
    $contact_ids = array_values(array_unique(array_map('intval', (array) $contact_ids)));
    $conflicts = array();

    foreach (pg_contact_holders() as $key => $holder) {
        $table = isset($holder['table']) ? $holder['table'] : $key;

        if (($holder['merge'] !== 'one') || !$contact_ids || !pg_schema_has($table, $holder['column'])) {
            continue;
        }

        $holding = db_values(
            "SELECT DISTINCT " . $holder['column'] . " FROM " . $table . " WHERE " . $holder['column'] . " IN (" . implode(',', $contact_ids) . ")"
        );

        if (count((array) $holding) > 1) {
            $conflicts[$key] = array_map('intval', (array) $holding);
        }
    }

    return $conflicts;
}

/**
 * Whether merging a group of duplicates would drop an affiliate code that
 * earned or still earns. A commission and a recurring commission profile
 * name their affiliate by the code (commissions.affiliate_code), and the
 * contact that stays keeps one code, so a second approved code, or a code
 * that is not approved but has commissions, would name nobody. A waiting
 * code without a commission earned nothing and may go. Pure.
 *
 * @param array $rows   id, affiliate_code, affiliate_approved of the group
 * @param array $earned codes of the group a commission or a profile names
 * @return bool
 */
function pg_contact_merge_affiliate_code_lost(array $rows, array $earned)
{
    $fold = function ($code) {
        return mb_strtolower(trim((string) $code));
    };
    $approved = array();

    foreach ($rows as $row) {
        $code = $fold($row['affiliate_code'] ?? '');

        if ($code !== '') {
            $approved[$code] = !empty($approved[$code]) || ((int) ($row['affiliate_approved'] ?? 0) === 1);
        }
    }

    if (count($approved) < 2) {
        return false;
    }

    $waiting = array_map('strval', array_keys(array_diff_key($approved, array_filter($approved))));

    return (count(array_filter($approved)) > 1) || (bool) array_intersect($waiting, array_map($fold, $earned));
}

/**
 * The notes (Description) of a group of duplicates as one: the note of the
 * contact that stays as it was typed, and under it, a blank line between,
 * each other note that does not stand in one of them already. Two notes are
 * compared without their outer blanks and whatever their line ends. Pure.
 *
 * @param array[] $rows the contact that stays first, then the merged ones, newest first
 * @return string
 */
function pg_contact_merge_note(array $rows)
{
    $notes = array();

    foreach ($rows as $row) {
        $typed = (string) ($row['description'] ?? '');
        $plain = trim(str_replace(array("\r\n", "\r"), "\n", $typed));

        if ($plain === '') {
            continue;
        }

        $within = function ($part, $whole) {
            return strpos("\n\n" . $whole . "\n\n", "\n\n" . $part . "\n\n") !== false;
        };

        foreach ($notes as $place => $note) {
            if ($within($plain, $note['plain'])) {
                continue 2;
            }

            if ($within($note['plain'], $plain)) {
                unset($notes[$place]);
            }
        }

        $notes[] = array('typed' => $typed, 'plain' => $plain);
    }

    $notes = array_values($notes);

    return (count($notes) === 1) ? $notes[0]['typed'] : implode("\n\n", array_column($notes, 'plain'));
}

/**
 * Whether the notes of a group of duplicates, kept together
 * (pg_contact_merge_note()), are longer than their column holds: a TEXT
 * counts bytes, a VARCHAR letters. Pure.
 *
 * @param array[] $rows
 * @param string  $type pg_schema_column_type('contacts', 'description')
 * @return bool
 */
function pg_contact_merge_note_too_long(array $rows, $type)
{
    $note = pg_contact_merge_note($rows);
    $bytes = array('tinytext' => 255, 'text' => 65535, 'mediumtext' => 16777215);

    if (isset($bytes[$type])) {
        return strlen($note) > $bytes[$type];
    }

    return preg_match('/^(?:var)?char\((\d+)\)$/', (string) $type, $match) && (mb_strlen($note, 'UTF-8') > (int) $match[1]);
}

/**
 * Why a group of duplicates is not merged: more than one contact with a row
 * only one may hold ("erp", pg_contact_merge_conflicts()), an affiliate
 * code that would name nobody any more ("affiliate"), or notes that do not
 * fit their column together ("note").
 *
 * @param array $contacts rows of pg_contact_merge_select(), the whole group
 * @return array reasons, empty when the group may be merged
 */
function pg_contact_merge_refused(array $contacts)
{
    $reasons = pg_contact_merge_conflicts(array_column($contacts, 'id')) ? array('erp') : array();
    $codes = array_values(array_unique(array_filter(array_map('trim', array_map('strval', array_column($contacts, 'affiliate_code'))), 'strlen')));
    $earned = array();

    if (count($codes) > 1) {
        $in = implode(', ', array_fill(0, count($codes), '?'));
        $result = db_q(
            "SELECT affiliate_code FROM commissions WHERE affiliate_code IN (" . $in . ")
            UNION SELECT affiliate_code FROM recurring_commission_profiles WHERE affiliate_code IN (" . $in . ")",
            array_merge($codes, $codes)) or output_error(lang('Query failed.'));

        while ($row = mysqli_fetch_row($result)) {
            $earned[] = $row[0];
        }
    }

    if (pg_contact_merge_affiliate_code_lost($contacts, $earned)) {
        $reasons[] = 'affiliate';
    }

    if (pg_contact_merge_note_too_long($contacts, pg_schema_column_type('contacts', 'description'))) {
        $reasons[] = 'note';
    }

    return $reasons;
}

/**
 * Whether first names of one address are more than one person's: two of them
 * are told apart (pg_person_told_apart()), or each has a word the other
 * lacks, as whole names typed in the first name field do ("Ayşe Yılmaz",
 * "Mehmet Yılmaz"). An empty name is no difference. A merge cannot be undone,
 * so a doubt (two alphabets, a short form) is a difference. Pure.
 *
 * @param array $names first names
 * @return bool
 */
function pg_contact_merge_names_differ(array $names)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');

    $names = array_values(array_unique(array_map('trim', array_map('strval', $names))));

    foreach ($names as $at => $one) {
        $one_words = pg_person_name_words($one);

        foreach (array_slice($names, $at + 1) as $other) {
            $other_words = pg_person_name_words($other);

            if (!$one_words || !$other_words) {
                continue;
            }

            if (pg_person_told_apart($one, $other)
                || (!pg_person_words_within($one_words, $other_words, true) && !pg_person_words_within($other_words, $one_words, true))) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The addresses a merge would make one contact of although their contacts
 * have different first names (pg_contact_merge_names_differ()), each with the
 * names of all its contacts. An address where every contact has a user
 * account has nothing to merge. Pure.
 *
 * @param array $contacts rows of pg_contact_merge_select()
 * @return array address in lower case => different full names
 */
function pg_contact_merge_different_names(array $contacts)
{
    $by_address = array();
    $different = array();

    foreach (pg_contact_merge_addressed($contacts) as $contact) {
        $by_address[mb_strtolower($contact['email_address'])][] = $contact;
    }

    foreach ($by_address as $address => $rows) {
        if (!in_array('', array_map('strval', array_column($rows, 'user_id')), true)
            || !pg_contact_merge_names_differ(array_column($rows, 'first_name'))) {
            continue;
        }

        $names = array();

        foreach ($rows as $row) {
            $names[] = trim($row['first_name'] . ' ' . ($row['last_name'] ?? ''));
        }

        $different[$address] = array_values(array_unique(array_filter($names, 'strlen')));
    }

    return $different;
}

/**
 * The question of Merge Selected: the button's own, then each phone number
 * whose contacts become one, with those contacts, and each address whose
 * contacts have different first names, ten at most of either. A shared
 * number proves nothing, so its contacts are always named.
 *
 * @param array $contacts the ticked rows (pg_contact_merge_select())
 * @return string plain text, '' when the button's own question is enough
 */
function pg_contact_merge_question(array $contacts)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_duplicates.php');

    $by_phone = pg_contact_merge_phone_groups($contacts, pg_sms_site_country());

    // The contacts of a number are named with it, not once more by address.
    $different = pg_contact_merge_different_names(array_filter($contacts, function ($contact) use ($by_phone) {
        return !isset($by_phone['pairs'][(int) $contact['id']]);
    }));
    $question = array(pg_contact_merge_selected_text());

    if ($by_phone['groups']) {
        $question[] = lang('Contacts with the same phone number will become one contact. A family or an office can share a number, and a merge cannot be undone. The contact that stays keeps its own e-mail address and details; only its empty fields are filled from the others:') . "\n"
            . implode("\n", pg_contact_merge_phone_lines($by_phone));
    }

    if ($by_phone['left'] > 0) {
        $question[] = pg_contact_merge_phone_left_text($by_phone['left']);
    }

    if (!$different) {
        return (count($question) > 1) ? implode("\n\n", $question) : '';
    }

    $lines = array();

    foreach (array_slice($different, 0, 10, true) as $address => $names) {
        $lines[] = $address . ': ' . implode(', ', $names);
    }

    if (count($different) > 10) {
        $lines[] = lang(array('string' => '{var:1} more address(es)', 'vars' => pg_format_number(count($different) - 10, 0)));
    }

    $question[] = lang('Contacts with different first names will become one contact. They may be different people, and a merge cannot be undone:') . "\n"
        . implode("\n", $lines);

    return implode("\n\n", $question);
}

/**
 * Why Merge Selected leaves groups of one phone number, for its question and
 * its notice.
 *
 * @param int $left number of groups
 * @return string plain text
 */
function pg_contact_merge_phone_left_text($left)
{
    return lang(array('string' => '{var:1} group(s) of contacts with the same phone number are not merged: one merge takes at most ten such groups of up to ten contacts each, with no more than one user account in a group. Select fewer contacts.', 'vars' => pg_format_number($left, 0)));
}

/**
 * The question Merge Selected asks of any selection.
 *
 * @return string plain text
 */
function pg_contact_merge_selected_text()
{
    return lang(array('string' => 'WARNING: The selected duplicate {var:1} will be merged together.', 'vars' => array(lang('contacts'))))
        . ' ' . lang('Different notes (Description) of one person are all kept, one under the other.');
}

/**
 * The notice of a merge, for both screens that start one: how many contacts
 * were merged, and why each group that was left was left. Pure.
 *
 * @param int   $merged  what merge_contacts() returned
 * @param array $refused reason => number of groups, as merge_contacts() counted
 * @return string plain text
 */
function pg_contact_merge_notice($merged, array $refused)
{
    $notice = array();

    if ((int) $merged > 0) {
        $notice[] = lang(array('string' => '{var:1} contact(s) have been merged successfully.', 'vars' => pg_format_number($merged, 0)));
    } elseif (!array_filter($refused)) {
        $notice[] = lang('No contacts were merged. Contacts tied to User accounts cannot be merged.');
    }

    if (!empty($refused['erp'])) {
        $notice[] = lang(array('string' => '{var:1} group(s) of duplicate contacts were not merged: more than one contact of the group has a current account.', 'vars' => pg_format_number($refused['erp'], 0)));
    }

    if (!empty($refused['affiliate'])) {
        $notice[] = lang(array('string' => '{var:1} group(s) of duplicate contacts were not merged: more than one contact of the group has an affiliate code of its own.', 'vars' => pg_format_number($refused['affiliate'], 0)));
    }

    if (!empty($refused['note'])) {
        $notice[] = lang(array('string' => '{var:1} group(s) of duplicate contacts were not merged: their notes (Description) together are longer than the field holds. Shorten one of them, then merge again.', 'vars' => pg_format_number($refused['note'], 0)));
    }

    if (!empty($refused['names'])) {
        $notice[] = lang(array('string' => '{var:1} group(s) of duplicate contacts were not merged: the contacts of the address have different first names, so they may be different people. To merge contacts of one person, select them and use Merge Selected.', 'vars' => pg_format_number($refused['names'], 0)));
    }

    if (!empty($refused['phone'])) {
        $notice[] = pg_contact_merge_phone_left_text($refused['phone']);
    }

    return implode(' ', $notice);
}

/**
 * Re-points the rows of every "move" and "one" holder from the merged
 * contacts to the contact that stays. Runs before the merged contacts are
 * deleted, so a merge stopped half-way leaves no row naming a deleted
 * contact that the next merge would not move.
 *
 * @param array $merged_ids  the contacts merged away
 * @param int   $keep_id     the contact that stays
 * @return void
 */
function pg_contact_holders_move($merged_ids, $keep_id)
{
    $keep_id = (int) $keep_id;
    $merged_ids = array_values(array_diff(array_unique(array_map('intval', (array) $merged_ids)), array(0, $keep_id)));

    if (($keep_id <= 0) || !$merged_ids) {
        return;
    }

    foreach (pg_contact_holders() as $key => $holder) {
        $table = isset($holder['table']) ? $holder['table'] : $key;

        if (!in_array($holder['merge'], array('move', 'one', 'cells', 'flow', 'drop'), true) || !pg_schema_has($table, $holder['column'])) {
            continue;
        }

        // One row per contact, worked out again for the contact that stays.
        // The score row is kept for it and marked for the next scoring
        // pass, which reads only contacts with something new.
        if (($holder['merge'] === 'drop') && ($table === 'contact_scores')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_score.php');
            pg_lead_score_merge($merged_ids, $keep_id) or output_error(lang('Query failed.'));
            continue;
        }

        if ($holder['merge'] === 'drop') {
            db_q("DELETE FROM " . $table . " WHERE " . $holder['column'] . " IN (" . implode(',', $merged_ids) . ")") or output_error(lang('Query failed.'));
            continue;
        }

        if ($holder['merge'] === 'cells') {
            pg_contact_holders_move_wtable_cells($merged_ids, $keep_id, $table);
            continue;
        }

        if ($holder['merge'] === 'flow') {
            pg_contact_holders_move_flow($merged_ids, $keep_id, $table, $holder['column']);
            continue;
        }

        $where = $holder['column'] . " IN (" . implode(',', $merged_ids) . ")";
        $values = array((string) $keep_id);

        foreach (isset($holder['type']) ? $holder['type'] : array() as $type_column => $type_value) {
            $where .= " AND " . $type_column . " = ?";
            $values[] = $type_value;
        }

        db_q("UPDATE " . $table . " SET " . $holder['column'] . " = ? WHERE " . $where, $values) or output_error(lang('Query failed.'));

        if (isset($holder['mirror']) && pg_schema_has('contacts', $holder['mirror'])) {
            $row_id = (int) db_value("SELECT id FROM " . $table . " WHERE " . $holder['column'] . " = '" . $keep_id . "' LIMIT 1");

            if ($row_id > 0) {
                db_q("UPDATE contacts SET " . $holder['mirror'] . " = ? WHERE id = ?", array((string) $row_id, (string) $keep_id)) or output_error(lang('Query failed.'));
            }
        }
    }
}

/**
 * A workflow table row's cells with every record link to a merged contact
 * pointed at the contact that stays. Person cells and links to user or ERP
 * accounts name accounts, not contacts, and stay. A cell of a column the
 * table no longer has stays in the JSON until the row's next write, so it is
 * read as a link (as pg_privacy_wtable_cell_hits() does). Pure.
 *
 * @param array $types       column id => type, every column the table has
 * @param array $cells       column id => value, as stored
 * @param array $merged_ids  the contacts merged away
 * @param int   $keep_id     the contact that stays
 * @return array|null  the cells, or null when none changed
 */
function pg_contact_wtable_cells_moved(array $types, array $cells, array $merged_ids, $keep_id)
{
    $merged_ids = array_map('intval', $merged_ids);
    $changed = false;

    foreach ($cells as $id => $value) {
        $type = isset($types[(string) $id]) ? (string) $types[(string) $id] : 'gone';

        if ((($type !== 'link') && ($type !== 'gone')) || !is_array($value) || !isset($value['kind'], $value['id']) || ($value['kind'] !== 'contact')) {
            continue;
        }

        $linked = (is_int($value['id']) || (is_string($value['id']) && ctype_digit($value['id']))) ? (int) $value['id'] : 0;

        if (($linked > 0) && in_array($linked, $merged_ids, true)) {
            $cells[$id]['id'] = (int) $keep_id;
            $changed = true;
        }
    }

    return $changed ? $cells : null;
}

/**
 * Whether an event's own id is a contact's, as ws_events_record_of() reads
 * it (tests/contact_holders_test.php lays the two against each other). The
 * contact screens merge without the Workspace's files. Pure.
 *
 * @param string $event
 * @return bool
 */
function pg_contact_event_names_contact($event)
{
    return (strpos((string) $event, 'customer.') === 0) || in_array((string) $event, array('contact_group.joined', 'affiliate.applied', 'affiliate.approved'), true);
}

/**
 * An event's payload with every id naming a merged contact pointed at the
 * contact that stays: contact_id, customer_id (store credit, subscriptions,
 * referrals), the event's own id when it is about a contact, a record named
 * by its type, and the links in a workflow table row's cells. A number kept
 * as text stays text. Pure.
 *
 * @param string $event
 * @param array  $payload
 * @param array  $merged_ids  the contacts merged away
 * @param int    $keep_id     the contact that stays
 * @return array|null  the payload, or null when nothing changed
 */
function pg_contact_flow_payload_moved($event, array $payload, array $merged_ids, $keep_id)
{
    $merged_ids = array_map('intval', $merged_ids);
    $keys = array('contact_id', 'customer_id');
    $changed = false;

    if (pg_contact_event_names_contact($event)) {
        $keys[] = 'id';
    }

    if (($payload['record_type'] ?? '') === 'contact') {
        $keys[] = 'record_id';
    }

    foreach ($keys as $key) {
        $value = $payload[$key] ?? null;

        if ((is_int($value) || (is_string($value) && ctype_digit($value))) && in_array((int) $value, $merged_ids, true)) {
            $payload[$key] = is_string($value) ? (string) (int) $keep_id : (int) $keep_id;
            $changed = true;
        }
    }

    if (is_array($payload['cells'] ?? null)) {
        $cells = pg_contact_wtable_cells_moved(array(), $payload['cells'], $merged_ids, $keep_id);

        if ($cells !== null) {
            $payload['cells'] = $cells;
            $changed = true;
        }
    }

    return $changed ? $payload : null;
}

/**
 * A flow run's context with the merged contacts pointed at the contact that
 * stays: the customer it was started for (customer) and what the event that
 * started it carried (event_payload), which a run started by another flow's
 * box holds without a subject. Pure.
 *
 * @param array $context
 * @param array $merged_ids  the contacts merged away
 * @param int   $keep_id     the contact that stays
 * @return array|null  the context, or null when nothing changed
 */
function pg_contact_flow_context_moved(array $context, array $merged_ids, $keep_id)
{
    $changed = false;

    foreach (array('customer' => '', 'event_payload' => (string) ($context['event'] ?? '')) as $part => $event) {
        $moved = is_array($context[$part] ?? null) ? pg_contact_flow_payload_moved($event, $context[$part], $merged_ids, $keep_id) : null;

        if ($moved !== null) {
            $context[$part] = $moved;
            $changed = true;
        }
    }

    return $changed ? $context : null;
}

/**
 * Re-points the contacts named inside the JSON a flow still goes on with,
 * so a run that waits finds the contact that stays. A run's context is read
 * while the run is open, or failed (its box may be tried again); a finished
 * run keeps what it was started with. The values of a box are read once it
 * is done, and a queued start or event until it is taken. Rows are narrowed
 * by the text JSON writes for an id, then decided in PHP.
 *
 * @param int[]  $merged_ids  the contacts merged away, none of them the one that stays
 * @param int    $keep_id     the contact that stays
 * @param string $table       ws_flow_runs | ws_flow_run_steps | ws_scheduled_queue | ws_events_in
 * @param string $column      its JSON column
 * @return void
 */
function pg_contact_holders_move_flow(array $merged_ids, $keep_id, $table, $column)
{
    $open = array(
        'ws_flow_runs'       => "status IN ('running', 'waiting', 'failed')",
        'ws_flow_run_steps'  => "status = 'done' AND run_id IN (SELECT id FROM ws_flow_runs WHERE status IN ('running', 'waiting', 'failed'))",
        'ws_scheduled_queue' => "status IN ('waiting', 'taken')",
        'ws_events_in'       => "taken_at = 0",
    );

    if (!isset($open[$table])) {
        return;
    }

    $where = array();
    $values = array();

    foreach ($merged_ids as $merged_id) {
        foreach (array('%:' . (int) $merged_id . ',%', '%:' . (int) $merged_id . '}%', '%:"' . (int) $merged_id . '"%') as $like) {
            $where[] = $column . " LIKE ?";
            $values[] = $like;
        }
    }

    $result = db_q("SELECT id, " . $column . " AS kept" . (($table === 'ws_events_in') ? ', event' : '') . "
        FROM " . $table . " WHERE " . $open[$table] . " AND (" . implode(' OR ', $where) . ")", $values) or output_error(lang('Query failed.'));
    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    foreach ($rows as $row) {
        $kept = json_decode((string) $row['kept'], true);

        if (!is_array($kept)) {
            continue;
        }

        if ($table === 'ws_flow_runs') {
            $kept = pg_contact_flow_context_moved($kept, $merged_ids, $keep_id);
        } elseif ($table === 'ws_events_in') {
            $kept = pg_contact_flow_payload_moved((string) $row['event'], $kept, $merged_ids, $keep_id);
        } else {
            $part = ($table === 'ws_flow_run_steps') ? 'data' : 'payload';
            $moved = is_array($kept[$part] ?? null) ? pg_contact_flow_payload_moved((string) ($kept['event'] ?? ''), $kept[$part], $merged_ids, $keep_id) : null;
            $kept = ($moved === null) ? null : array_merge($kept, array($part => $moved));
        }

        $json = ($kept === null) ? false : json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

        if ($json !== false) {
            db_q("UPDATE " . $table . " SET " . $column . " = ? WHERE id = ? AND " . $open[$table], array($json, (string) $row['id'])) or output_error(lang('Query failed.'));
        }
    }
}

/**
 * Re-points the contact links in workflow table cells. The rows are narrowed
 * by the text JSON writes for an id (after a colon, before a comma or the
 * closing brace), then decided in PHP; each row is written against the
 * revision it was read at and read again, up to three times, when it changed
 * meanwhile. The bumped revision tells an open screen to reload the row.
 * The rows in the tables' bins (ws_wtable_row_bin) are re-pointed the same
 * way, so a restored row links to the contact that stays.
 *
 * @param int[]  $merged_ids  the contacts merged away, none of them the one that stays
 * @param int    $keep_id     the contact that stays
 * @param string $table       ws_wtable_rows | ws_wtable_row_bin
 * @return void
 */
function pg_contact_holders_move_wtable_cells(array $merged_ids, $keep_id, $table = 'ws_wtable_rows')
{
    $table = ($table === 'ws_wtable_row_bin') ? 'ws_wtable_row_bin' : 'ws_wtable_rows';

    if (!pg_schema_has('ws_wtable_columns', 'type') || !pg_schema_has($table, 'cells')) {
        return;
    }

    $where = array();
    $values = array();

    foreach ($merged_ids as $merged_id) {
        $where[] = "cells LIKE ?";
        $where[] = "cells LIKE ?";
        $values[] = '%:' . (int) $merged_id . ',%';
        $values[] = '%:' . (int) $merged_id . '}%';
    }

    $condition = "(" . implode(" OR ", $where) . ")";
    $pending = null;
    $types = array();

    for ($attempt = 0; $attempt < 3; $attempt++) {
        if ($pending === array()) {
            break;
        }

        $sql = "SELECT id, table_id, revision, cells FROM " . $table . " WHERE " . $condition;
        $row_values = $values;

        if ($pending !== null) {
            $sql .= " AND id IN (" . implode(',', array_fill(0, count($pending), '?')) . ")";
            $row_values = array_merge($row_values, array_map('strval', $pending));
        }

        $result = db_q($sql, $row_values) or output_error(lang('Query failed.'));
        $rows = array();

        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }

        $pending = array();

        foreach ($rows as $row) {
            $table_id = (int) $row['table_id'];

            if (!isset($types[$table_id])) {
                $types[$table_id] = array();
                $columns = db_q("SELECT id, type FROM ws_wtable_columns WHERE table_id = ?", array((string) $table_id)) or output_error(lang('Query failed.'));

                while ($column = mysqli_fetch_assoc($columns)) {
                    $types[$table_id][(string) $column['id']] = (string) $column['type'];
                }
            }

            $cells = is_string($row['cells']) ? json_decode($row['cells'], true) : null;
            $cells = is_array($cells) ? pg_contact_wtable_cells_moved($types[$table_id], $cells, $merged_ids, $keep_id) : null;

            if ($cells === null) {
                continue;
            }

            $json = json_encode((object) $cells, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

            if ($json === false) {
                continue;
            }

            db_q(
                "UPDATE " . $table . " SET cells = ?, revision = revision + 1, updated_at = ? WHERE id = ? AND revision = ?",
                array($json, (string) time(), (string) $row['id'], (string) $row['revision'])
            ) or output_error(lang('Query failed.'));

            if ((int) mysqli_affected_rows(db::$con) !== 1) {
                $pending[] = (int) $row['id'];
            }
        }
    }
}

/**
 * The trail's rows before a merge: the contact that stays and the contacts
 * merged away, read before anything is written.
 *
 * @param int   $keep_id
 * @param array $merged_ids
 * @return array  keep => row, merged => id => row
 */
function pg_contact_merge_audit_before($keep_id, $merged_ids)
{
    return array(
        'keep'   => pg_audit_fetch('contacts', (int) $keep_id),
        'merged' => pg_audit_fetch_many('contacts', array_map('intval', (array) $merged_ids)),
    );
}

/**
 * The trail's lines of one merge: a delete line per contact merged away
 * (its row stays in the line's before side) and one merge line for the
 * contact that stays, its changes and the ids merged into it.
 *
 * @param int   $keep_id
 * @param array $before  pg_contact_merge_audit_before()
 * @return void
 */
function pg_contact_merge_audit($keep_id, array $before)
{
    pg_audit_record_many('delete', 'contacts', $before['merged']);

    $after = pg_audit_fetch('contacts', (int) $keep_id);

    if ($after) {
        $after['merged_ids'] = implode(',', array_keys($before['merged']));
        pg_audit('merge', 'contact', (int) $keep_id, $before['keep'], $after, pg_audit_label_of('contacts', $after));
    }
}

/**
 * What some contacts stop carrying: called by every write that deletes,
 * merges or changes a contact, once it is done. An address or a number
 * others still carry stays shared for the next personal data request
 * (pg_privacy_left_behind()). It never stops the caller.
 *
 * @param array $before   contact id => its row before the write, as
 *                        pg_audit_fetch_many() reads it
 * @param int   $kept_id  the contact they were merged into, 0 for none
 * @return void
 */
function pg_contact_left_behind(array $before, $kept_id = 0)
{
    pg_contact_left_behind_batch(null, $before, (int) $kept_id);
}

/**
 * Holds pg_contact_left_behind() while many contacts are written one by one,
 * so that it asks once for all of them. A run that ends half way asks as the
 * request ends.
 *
 * @param bool|null $on       true opens a batch, false closes it and asks;
 *                            null adds contacts, outside a batch asks at once
 * @param array     $before
 * @param int       $kept_id
 * @return void
 */
function pg_contact_left_behind_batch($on, array $before = array(), $kept_id = 0)
{
    static $open = 0;
    static $rows = array();
    static $kept = array();
    static $at_end = false;

    $columns = array('email_address' => 1, 'mobile_phone' => 1, 'home_phone' => 1, 'business_phone' => 1, 'home_country' => 1, 'business_country' => 1);

    foreach ($before as $id => $row) {
        // A second write in the batch leaves what the contact had at first.
        if (is_array($row) && $row) {
            $rows += array((int) $id => array_intersect_key($row, $columns));

            if (($kept_id > 0) && ((int) $id !== $kept_id)) {
                $kept[(int) $id] = $kept_id;
            }
        }
    }

    if ($on === true) {
        $open++;

        if (!$at_end) {
            $at_end = true;
            register_shutdown_function(function () use (&$open) {
                if ($open > 0) {
                    $open = 1;
                    pg_contact_left_behind_batch(false);
                }
            });
        }
    } elseif ($on === false) {
        $open = max(0, $open - 1);
    }

    if (($open > 0) || !$rows) {
        return;
    }

    list($asked, $into) = array($rows, $kept);
    $rows = array();
    $kept = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_left_behind.php');
    pg_privacy_left_behind($asked, $into);
}

/**
 * The contacts columns a merge reads, as one SELECT list for both merge
 * screens (Merge Contacts on view_contacts.php, Merge Selected on
 * edit_contacts.php): every data column of the contact, so a blank one on
 * the contact that stays is filled from the merged contact
 * (merge_contacts()). Each screen listed its own columns, and neither had
 * tax_number, tax_office, parasut_contact_id or the IYS statuses, so a merge
 * silently lost the merged contact's tax id and consent answers; Merge
 * Selected did not carry the picture either (#5325). erp_account_id is not
 * read: pg_contact_holders_move() sets it when the ERP account moves.
 * Pure.
 *
 * @param array $optional  the columns of the open version's migration steps
 *                         the schema already has (pg_contact_merge_optional_columns())
 * @return string  the SELECT list, ending with contacts.timestamp
 */
function pg_contact_merge_select(array $optional = array())
{
    $columns = array(
        'id', 'image', 'file_id',
        'salutation', 'first_name', 'last_name', 'suffix', 'nickname',
        'company', 'title', 'department', 'office_location',
        'business_address_1', 'business_address_2', 'business_city', 'business_state', 'business_country', 'business_zip_code', 'business_phone', 'business_fax',
        'home_address_1', 'home_address_2', 'home_city', 'home_state', 'home_country', 'home_zip_code', 'home_phone', 'home_fax',
        'mobile_phone', 'email_address', 'website', 'lead_source', 'opt_in', 'description',
        'tax_number', 'tax_office', 'parasut_contact_id',
        'member_id', 'expiration_date', 'warning_expiration_date',
        'affiliate_approved', 'affiliate_name', 'affiliate_code', 'affiliate_commission_rate',
        'user',
    );

    foreach ($optional as $column) {
        if (preg_match('/^[a-z_]+$/', (string) $column) && !in_array($column, $columns, true)) {
            $columns[] = (string) $column;
        }
    }

    $select = '';

    foreach ($columns as $column) {
        $select .= "contacts." . $column . ",\n            ";
    }

    return $select . "contact_user.user_id as user_id,\n            contacts.timestamp";
}

/**
 * The merge columns added by the open version's migration steps
 * (contacts.iys_email_status, 11.0.39; contacts.iys_sms_status, 11.0.136)
 * that the schema already has, from a column => present map. Pure.
 *
 * @param array $present  column => bool, pg_contact_merge_schema_columns()
 * @return array
 */
function pg_contact_merge_optional_columns(array $present)
{
    $columns = array();

    foreach (array('iys_email_status', 'iys_sms_status', 'opt_in_unasked') as $column) {
        if (!empty($present[$column])) {
            $columns[] = $column;
        }
    }

    return $columns;
}

/**
 * The source a merged contact's row of one group is written back with: a
 * hand, form or product row of any merged contact wins over a rule row, as
 * the recompute never removes it; only rule rows stay a rule row. A row read
 * before the upgrade, or of an unknown source, is hand. Pure.
 *
 * @param array $rows     the merged contacts' group rows (contact_group_id, source)
 * @param int   $group_id
 * @return string hand, form, product or rule
 */
function pg_contact_merge_group_source(array $rows, $group_id)
{
    $found = array();

    foreach ($rows as $row) {
        if ((string) $row['contact_group_id'] === (string) $group_id) {
            $source = isset($row['source']) ? (string) $row['source'] : 'hand';
            $found[in_array($source, array('hand', 'form', 'product', 'rule'), true) ? $source : 'hand'] = true;
        }
    }

    foreach (array('hand', 'form', 'product', 'rule') as $source) {
        if (isset($found[$source])) {
            return $source;
        }
    }

    return 'hand';
}

/**
 * Whether a merge value is a column's default: empty text, a zero number
 * (an integer column such as file_id, or a rate stored as "0.00") or an
 * empty date. Rows come through db_q(), so the numbers are strings. Pure.
 *
 * @param mixed $value
 * @return bool
 */
function pg_contact_merge_value_blank($value)
{
    if ($value === null) {
        return true;
    }

    $value = (string) $value;

    return ($value === '') || ($value === '0000-00-00') || (is_numeric($value) && ((float) $value == 0));
}

/**
 * The columns of the contact that stays which a merge fills from the merged
 * contacts: every column still at its default (pg_contact_merge_value_blank())
 * takes the first value that is not, in the order the merged contacts are
 * given (newest first). Both branches of merge_contacts() use it, so a
 * contact held by a user account keeps the merged contact's phone, tax id or
 * picture as a merge of two plain contacts does. Pure.
 *
 * @param array $keep    the row of the contact that stays (pg_contact_merge_select())
 * @param array $merged  the rows of the merged contacts, newest first
 * @param array $exclude columns never written by the fill
 * @return array column => value, only the columns that change
 */
function pg_contact_merge_filled_columns(array $keep, array $merged, array $exclude)
{
    $filled = array();

    foreach ($keep as $column => $value) {
        if (in_array($column, $exclude, true) || !pg_contact_merge_value_blank($value)) {
            continue;
        }

        foreach ($merged as $row) {
            if (array_key_exists($column, $row) && !pg_contact_merge_value_blank($row[$column])) {
                $filled[$column] = (string) $row[$column];
                break;
            }
        }
    }

    return $filled;
}

/**
 * How long a contact's membership runs, to compare two of them: 0 without a
 * member id, PHP_INT_MAX for a lifetime one, else its last day as a number
 * (Ymd). Pure.
 *
 * @param array $row member_id, expiration_date
 * @return int
 */
function pg_contact_merge_membership_reach(array $row)
{
    $member_id = $row['member_id'] ?? '';
    $end = $row['expiration_date'] ?? '';

    if (trim((string) $member_id) === '') {
        return 0;
    }

    return pg_order_membership_lifetime($member_id, $end) ? PHP_INT_MAX : (int) str_replace('-', '', (string) $end);
}

/**
 * An affiliate registration's standing, to compare two of them: 2 approved
 * with a code, 1 a code waiting for approval, 0 none. Pure.
 *
 * @param array $row affiliate_code, affiliate_approved
 * @return int
 */
function pg_contact_merge_affiliate_standing(array $row)
{
    if (trim((string) ($row['affiliate_code'] ?? '')) === '') {
        return 0;
    }

    return ((int) ($row['affiliate_approved'] ?? 0) === 1) ? 2 : 1;
}

/**
 * Columns a merge writes from the one contact that ranks highest, all of
 * them together: a membership's id with its own dates, an affiliate code
 * with its own approval and rate. The contact that stays keeps its own on a
 * tie. Pure.
 *
 * @param array    $keep
 * @param array    $merged  newest first
 * @param array    $columns
 * @param callable $rank    row => int
 * @return array column => value, only the columns that change
 */
function pg_contact_merge_ranked(array $keep, array $merged, array $columns, $rank)
{
    $best = $keep;

    foreach ($merged as $row) {
        if (call_user_func($rank, $row) > call_user_func($rank, $best)) {
            $best = $row;
        }
    }

    $changed = array();

    foreach ($columns as $column) {
        if (array_key_exists($column, $keep) && array_key_exists($column, $best) && ((string) $best[$column] !== (string) $keep[$column])) {
            $changed[$column] = (string) $best[$column];
        }
    }

    return $changed;
}

/**
 * Columns that describe one thing, such as an address: blanks are filled
 * only from a contact that says the same thing, that is, no column has a
 * value in both that differs. Filled one by one, a street of one address got
 * the flat, city or post code of another. $weak names the column that alone
 * says nothing (the country a form fills in by itself, a tax office without
 * a number): with nothing else there, the first contact that has more gives
 * the whole set. Pure.
 *
 * @param array  $keep
 * @param array  $merged  newest first
 * @param array  $columns
 * @param string $weak    one of $columns
 * @return array column => value, only the columns that change
 */
function pg_contact_merge_set(array $keep, array $merged, array $columns, $weak)
{
    $columns = array_values(array_intersect($columns, array_keys($keep)));
    $set = array();

    foreach ($columns as $column) {
        $set[$column] = (string) $keep[$column];
    }

    $says = function (array $row) use ($columns, $weak) {
        foreach ($columns as $column) {
            if (($column !== $weak) && !pg_contact_merge_value_blank($row[$column] ?? null)) {
                return true;
            }
        }

        return false;
    };

    foreach ($merged as $row) {
        $whole = !$says($set) && $says($row);

        foreach ($whole ? array() : $columns as $column) {
            $value = $row[$column] ?? null;

            if (!pg_contact_merge_value_blank($set[$column]) && !pg_contact_merge_value_blank($value)
                && (mb_strtolower(trim($set[$column])) !== mb_strtolower(trim((string) $value)))) {
                continue 2;
            }
        }

        foreach ($columns as $column) {
            if ($whole || pg_contact_merge_value_blank($set[$column])) {
                $set[$column] = (string) ($row[$column] ?? '');
            }
        }
    }

    $changed = array();

    foreach ($columns as $column) {
        if ($set[$column] !== (string) $keep[$column]) {
            $changed[$column] = $set[$column];
        }
    }

    return $changed;
}

/**
 * What IYS last said, for the contact that stays: a refusal of any of the
 * contacts wins over an approval. The e-mail answer is about the address,
 * which the contacts share; the SMS answer is about a mobile number, so only
 * the contacts with the number that stays are asked, each number read by its
 * contact's own country; a refusal also counts where the number can be the
 * same by another country's rule (pg_sms_number_near()). Pure.
 *
 * @param array  $keep
 * @param array  $merged newest first
 * @param string $mobile the mobile number the contact has after the merge
 * @param string|array $country the country it is then read by
 * @return array column => value, only the columns that change
 */
function pg_contact_merge_iys(array $keep, array $merged, $mobile, $country = '')
{
    $number = function ($value, $country) {
        $plain = pg_sms_number($value, $country);

        return ($plain !== '') ? $plain : trim((string) $value);
    };
    $stays = $number($mobile, $country);
    $changed = array();

    foreach (array('iys_email_status', 'iys_sms_status') as $column) {
        if (!array_key_exists($column, $keep)) {
            continue;
        }

        $answer = '';

        foreach (array_merge(array($keep), $merged) as $row) {
            $said = (string) ($row[$column] ?? '');

            if (($column === 'iys_sms_status') && ($number($row['mobile_phone'] ?? '', pg_sms_contact_countries($row)) !== $stays)
                && (($said !== 'refused') || !pg_sms_number_near($row['mobile_phone'] ?? '', $stays))) {
                continue;
            }

            if (($said === 'refused') || ($answer === '')) {
                $answer = $said;
            }
        }

        if ($answer !== (string) $keep[$column]) {
            $changed[$column] = $answer;
        }
    }

    return $changed;
}

/**
 * The columns a merge writes to the contact that stays: its blank columns
 * from the merged contacts (pg_contact_merge_filled_columns()), and the
 * columns that only mean something together, taken together: the membership
 * that runs longest (a merge never shortens what the person had, and an
 * empty date beside a member id is a membership without an end), the
 * affiliate registration with the best standing, the picture's address with
 * its file, each address, the tax number with its office, and the IYS
 * answers (pg_contact_merge_iys()). The note takes every other note under
 * its own (pg_contact_merge_note()). Pure.
 *
 * @param array $keep
 * @param array $merged  newest first
 * @param array $exclude columns never written
 * @return array column => value, only the columns that change
 */
function pg_contact_merge_columns(array $keep, array $merged, array $exclude)
{
    $membership = array('member_id', 'expiration_date', 'warning_expiration_date');
    $affiliate = array('affiliate_approved', 'affiliate_name', 'affiliate_code', 'affiliate_commission_rate');
    $picture = array('image', 'file_id');
    $sets = array('tax_office' => array('tax_number', 'tax_office'));

    foreach (array('business', 'home') as $kind) {
        $sets[$kind . '_country'] = array($kind . '_address_1', $kind . '_address_2', $kind . '_city', $kind . '_state', $kind . '_country', $kind . '_zip_code');
    }

    $changed = pg_contact_merge_ranked($keep, $merged, $membership, 'pg_contact_merge_membership_reach')
        + pg_contact_merge_ranked($keep, $merged, $affiliate, 'pg_contact_merge_affiliate_standing')
        + pg_contact_merge_ranked($keep, $merged, $picture, function (array $row) {
            return (pg_contact_merge_value_blank($row['image'] ?? null) && pg_contact_merge_value_blank($row['file_id'] ?? null)) ? 0 : 1;
        });
    $together = array_merge($membership, $affiliate, $picture);

    foreach ($sets as $weak => $columns) {
        $changed += pg_contact_merge_set($keep, $merged, $columns, $weak);
        $together = array_merge($together, $columns);
    }

    $changed += pg_contact_merge_filled_columns($keep, $merged, array_merge($exclude, $together, array('description', 'iys_email_status', 'iys_sms_status')));

    if (array_key_exists('description', $keep) && !in_array('description', $exclude, true)) {
        $note = pg_contact_merge_note(array_merge(array($keep), $merged));

        // Nothing but blanks on every side is no change.
        if (($note !== '') && ($note !== (string) $keep['description'])) {
            $changed['description'] = $note;
        }
    }

    return $changed + pg_contact_merge_iys($keep, $merged, $changed['mobile_phone'] ?? ($keep['mobile_phone'] ?? ''), pg_sms_contact_countries($changed + $keep));
}

/**
 * Whether a contact's opt_in value for a subscription group is an opt-out.
 * The group rows are read with LEFT JOIN opt_in, so a contact without a row
 * reads NULL, which means subscribed everywhere else (pg_fs_subscribed(),
 * the campaign recipients): only an explicit 0 is an opt-out. Pure.
 *
 * @param mixed $opt_in
 * @return bool
 */
function pg_contact_merge_group_opted_out($opt_in)
{
    return ($opt_in !== null) && ((string) $opt_in === '0');
}

/**
 * What the contact that stays needs in the contact groups after a merge.
 * Every group one of the contacts is in is joined, with the row's source
 * (pg_contact_merge_group_source()). An opt-out of any of them stays an
 * opt-out, a member or not: taking a contact out of a group leaves its
 * opt_in row, and the preferences page writes one for a list the person is
 * not in. Only the writes needed are named, so a contact's own rows are
 * never taken away first. Pure.
 *
 * @param int   $keep_id the contact that stays
 * @param array $members rows of all the contacts: contact_id, contact_group_id, source
 * @param array $opt_ins rows of all the contacts: contact_id, contact_group_id, opt_in
 * @return array join: group id => source, rows to add; source: group id =>
 *               source, rows to correct; opt_out: group id => whether the
 *               contact that stays has an opt_in row to turn to 0
 */
function pg_contact_merge_group_plan($keep_id, array $members, array $opt_ins)
{
    $plan = array('join' => array(), 'source' => array(), 'opt_out' => array());
    $kept = array();
    $group_ids = array();

    foreach ($members as $row) {
        $group_ids[(int) $row['contact_group_id']] = true;

        if ((int) $row['contact_id'] === (int) $keep_id) {
            $kept[(int) $row['contact_group_id']] = isset($row['source']) ? (string) $row['source'] : 'hand';
        }
    }

    foreach (array_keys($group_ids) as $group_id) {
        $source = pg_contact_merge_group_source($members, $group_id);

        if (!isset($kept[$group_id])) {
            $plan['join'][$group_id] = $source;
        } elseif ($kept[$group_id] !== $source) {
            $plan['source'][$group_id] = $source;
        }
    }

    $kept_rows = array();
    $out = array();

    foreach ($opt_ins as $row) {
        $group_id = (int) $row['contact_group_id'];

        if ((int) $row['contact_id'] === (int) $keep_id) {
            $kept_rows[$group_id] = true;
        }

        if (pg_contact_merge_group_opted_out($row['opt_in'])) {
            $out[$group_id] = true;
        }
    }

    foreach (array_keys($out) as $group_id) {
        $plan['opt_out'][$group_id] = isset($kept_rows[$group_id]);
    }

    return $plan;
}

/**
 * pg_contact_merge_group_plan() over the group and opt_in rows as they are
 * now. A row of a group that is gone is not read.
 *
 * @param int   $keep_id
 * @param array $merged_ids
 * @return array
 */
function pg_contact_merge_groups_read($keep_id, array $merged_ids)
{
    $in = implode(',', array_map('intval', array_merge(array($keep_id), $merged_ids)));

    $members = db_items(
        "SELECT contacts_contact_groups_xref.contact_id, contacts_contact_groups_xref.contact_group_id" . (pg_audience_ready() ? ', contacts_contact_groups_xref.source' : '') . "
        FROM contacts_contact_groups_xref
        INNER JOIN contact_groups ON contact_groups.id = contacts_contact_groups_xref.contact_group_id
        WHERE contacts_contact_groups_xref.contact_id IN (" . $in . ")");
    $opt_ins = db_items(
        "SELECT opt_in.contact_id, opt_in.contact_group_id, opt_in.opt_in
        FROM opt_in
        INNER JOIN contact_groups ON contact_groups.id = opt_in.contact_group_id
        WHERE opt_in.contact_id IN (" . $in . ")");

    return pg_contact_merge_group_plan($keep_id, (array) $members, (array) $opt_ins);
}

/**
 * Writes pg_contact_merge_group_plan() for the contact that stays.
 *
 * @param int   $keep_id
 * @param array $plan
 * @return void
 */
function pg_contact_merge_groups_write($keep_id, array $plan)
{
    $sourced = pg_audience_ready();

    foreach ($plan['opt_out'] as $group_id => $has_row) {
        $ids = array((string) $keep_id, (string) $group_id);

        if ($has_row) {
            db_q("UPDATE opt_in SET opt_in = 0 WHERE (contact_id = ?) AND (contact_group_id = ?)", $ids) or output_error(lang('Query failed.'));
        } else {
            db_q("INSERT INTO opt_in (contact_id, contact_group_id, opt_in) VALUES (?, ?, 0)", $ids) or output_error(lang('Query failed.'));
        }
    }

    foreach ($plan['join'] as $group_id => $source) {
        $values = array((string) $keep_id, (string) $group_id);

        if ($sourced) {
            $values[] = $source;
        }

        db_q("INSERT INTO contacts_contact_groups_xref (contact_id, contact_group_id" . ($sourced ? ', source' : '') . ") VALUES (?, ?" . ($sourced ? ', ?' : '') . ")", $values) or output_error(lang('Query failed.'));
    }

    foreach ($sourced ? $plan['source'] : array() as $group_id => $source) {
        db_q("UPDATE contacts_contact_groups_xref SET source = ? WHERE (contact_id = ?) AND (contact_group_id = ?)", array($source, (string) $keep_id, (string) $group_id)) or output_error(lang('Query failed.'));
    }
}

/**
 * Whether a merge writes an SMS marketing refusal for the contact that
 * stays: the last answer of one of the contacts is a no and its own is not.
 * The consent log's rows stay as they are, so a merged contact's no is read
 * for nobody once the contact is gone. Pure.
 *
 * @param int   $keep_id
 * @param array $answers contact id => latest status (pg_sms_marketing_answers())
 * @return bool
 */
function pg_contact_merge_sms_refused($keep_id, array $answers)
{
    return in_array('refused', $answers, true) && (($answers[(int) $keep_id] ?? '') !== 'refused');
}

/**
 * Records the SMS marketing refusal of a merged contact for the contact
 * that stays (pg_contact_merge_sms_refused()), so a stop word or an unticked
 * box holds after the merge as contacts.opt_in does. The staff member who
 * merges is the source; the first answer keeps its own row and proof.
 *
 * @param int   $keep_id
 * @param array $merged_ids
 * @return void
 */
function pg_contact_merge_keep_sms_refusal($keep_id, array $merged_ids)
{
    if (!pg_consent_log_ready()) {
        return;
    }

    $rows = db_items(
        "SELECT id, created_at, contact_id, channel, purpose, status
        FROM consent_log
        WHERE (channel = 'sms')
            AND (purpose = 'marketing')
            AND (contact_id IN (" . implode(',', array_map('intval', array_merge(array($keep_id), $merged_ids))) . "))");

    if (!pg_contact_merge_sms_refused($keep_id, pg_sms_marketing_answers((array) $rows))) {
        return;
    }

    pg_consent_log_record(array(
        'channel'    => 'sms',
        'purpose'    => 'marketing',
        'status'     => 'refused',
        'source'     => 'panel',
        'contact_id' => (int) $keep_id,
        'ip'         => '',
        'user_agent' => '',
    )) or output_error(lang('Query failed.'));
}

/**
 * The mailing lists an imported contact is opted out of: those it is
 * imported into that another contact with its address left (an opt_in row
 * of 0). The import makes a new contact without opt_in rows, which the
 * campaigns read as subscribed, so without these rows the address got a
 * list's mail again after leaving it. Pure.
 *
 * @param array $imported_group_ids the groups the row is imported into
 * @param array $left_group_ids     subscription groups the address left
 * @return int[]
 */
function pg_contact_import_list_opt_outs(array $imported_group_ids, array $left_group_ids)
{
    $left = array_map('intval', $left_group_ids);
    $out = array();

    foreach ($imported_group_ids as $group_id) {
        $group_id = (int) $group_id;

        if (($group_id > 0) && in_array($group_id, $left, true) && !in_array($group_id, $out, true)) {
            $out[] = $group_id;
        }
    }

    return $out;
}

/**
 * Writes an opt_in row of 0 for each group an imported contact was just
 * put into that another contact with its address left
 * (pg_contact_import_list_opt_outs()). Used by Import Users and by the Site
 * API's create without an opt_in, whose new contact has no opt_in rows.
 *
 * @param int    $contact_id    the new contact
 * @param string $email_address its address
 * @param array  $group_ids     the groups it was put into
 * @return void
 */
function pg_contact_import_keep_list_opt_outs($contact_id, $email_address, array $group_ids)
{
    $contact_id = (int) $contact_id;
    $email_address = trim((string) $email_address);

    if (($contact_id <= 0) || ($email_address === '') || !$group_ids) {
        return;
    }

    $left_group_ids = array_column((array) db_items(
        "SELECT DISTINCT opt_in.contact_group_id
        FROM opt_in
        INNER JOIN contacts ON contacts.id = opt_in.contact_id
        WHERE
            (" . pg_email_address_sql('contacts.email_address', $email_address) . ")
            AND (contacts.id != '" . $contact_id . "')
            AND (opt_in.opt_in = 0)"), 'contact_group_id');

    foreach (pg_contact_import_list_opt_outs($group_ids, $left_group_ids) as $left_group_id) {
        db_q("INSERT INTO opt_in (contact_id, contact_group_id, opt_in) VALUES (?, ?, '0')", array((string) $contact_id, (string) $left_group_id)) or output_error('Query failed.');
    }
}

/**
 * Adds an imported contact's written group rows to the joins the import
 * announces after the file: group id => contact ids, each contact once a
 * group, in file order. A group may be given as its id or as a row with
 * an id. Pure.
 *
 * @param array $joins      the joins so far
 * @param int   $contact_id the new contact
 * @param array $groups     the groups it was put into
 * @return array
 */
function pg_contact_import_joins_add(array $joins, $contact_id, array $groups)
{
    $contact_id = (int) $contact_id;

    if ($contact_id <= 0) {
        return $joins;
    }

    foreach ($groups as $group) {
        $group_id = (int) (is_array($group) ? ($group['id'] ?? 0) : $group);

        if ($group_id <= 0) {
            continue;
        }

        if (!isset($joins[$group_id])) {
            $joins[$group_id] = array();
        }

        if (!in_array($contact_id, $joins[$group_id], true)) {
            $joins[$group_id][] = $contact_id;
        }
    }

    return $joins;
}

/**
 * Announces an import's joins once per group, through the seam every door
 * uses (pg_announce_contact_group_members()): one members_changed webhook a
 * group, one contact_group.joined flow event a contact, and the "joined a
 * group" campaign profiles, which skip a contact opted out of the list
 * (the import's opt_in rows are written before this runs). Called after
 * the whole file, as the rule recompute announces a pass.
 *
 * @param array $joins group id => contact ids (pg_contact_import_joins_add())
 * @return void
 */
function pg_contact_import_announce_joins(array $joins)
{
    foreach ($joins as $group_id => $contact_ids) {
        pg_announce_contact_group_members((int) $group_id, $contact_ids);
    }
}

/**
 * Which of the merge's optional columns this site's contacts table has.
 *
 * @return array  column => bool
 */
function pg_contact_merge_schema_columns()
{
    return array(
        'iys_email_status' => pg_schema_has('contacts', 'iys_email_status'),
        'iys_sms_status'   => pg_schema_has('contacts', 'iys_sms_status'),
        'opt_in_unasked'   => pg_contact_unasked_ready(),
    );
}

/**
 * The contacts of $ids that may not be deleted, from the rows that hold
 * them: a contact a user account holds (user.user_contact) is the account's
 * own, and one an ERP account is linked to carries its ledger. Deleting
 * either would leave the holder pointing at nothing, so the panel and the
 * API refuse both; an account holder is named first.
 *
 * @param array $ids       contact ids
 * @param array $user_rows rows with contact_id and username
 * @param array $erp_rows  rows with contact_id and title
 * @return array contact id => array('reason' => 'account'|'erp', 'holder' => name)
 */
function pg_contact_delete_refusal_list(array $ids, array $user_rows, array $erp_rows)
{
    $wanted = array();

    foreach ($ids as $id) {
        $wanted[(int) $id] = true;
    }

    $refusals = array();

    foreach (array('account' => array($user_rows, 'username'), 'erp' => array($erp_rows, 'title')) as $reason => $source) {
        foreach ($source[0] as $row) {
            $id = (int) $row['contact_id'];

            if (isset($wanted[$id]) && !isset($refusals[$id])) {
                $refusals[$id] = array('reason' => $reason, 'holder' => (string) $row[$source[1]]);
            }
        }
    }

    ksort($refusals);

    return $refusals;
}

/**
 * pg_contact_delete_refusal_list() over the site's user and ERP accounts.
 *
 * @param array $ids contact ids
 * @return array contact id => array('reason', 'holder')
 */
function pg_contact_delete_refusals(array $ids)
{
    $list = array();

    foreach ($ids as $id) {
        if ((int) $id > 0) {
            $list[] = (int) $id;
        }
    }

    if (!$list) {
        return array();
    }

    $in = implode(',', array_unique($list));
    $users = db_items("SELECT user_contact AS contact_id, user_username AS username FROM user WHERE user_contact IN (" . $in . ")");
    $erp = pg_schema_has('erp_accounts')
        ? db_items("SELECT contact_id, title FROM erp_accounts WHERE contact_id IN (" . $in . ")")
        : array();

    return pg_contact_delete_refusal_list($list, is_array($users) ? $users : array(), is_array($erp) ? $erp : array());
}

/**
 * The notice of a bulk delete for the contacts it left: how many, and the
 * accounts that hold them (the first ten). '' when none was left.
 *
 * @param array $refusals contact id => entry of pg_contact_delete_refusals()
 * @return string plain text
 */
function pg_contact_delete_refused_notice(array $refusals)
{
    if (!$refusals) {
        return '';
    }

    $holders = array_slice(array_values(array_unique(array_column($refusals, 'holder'))), 0, 10);

    return lang(array('string' => '{var:1} contact(s) were not deleted because a user account or an ERP account holds them: {var:2}.', 'vars' => array(pg_format_number(count($refusals), 0), implode(', ', $holders))));
}

/**
 * The sentence that says why a contact is not deleted.
 *
 * @param array $refusal one entry of pg_contact_delete_refusals()
 * @return string plain text
 */
function pg_contact_delete_refusal_text(array $refusal)
{
    if ($refusal['reason'] === 'account') {
        return lang(array('string' => 'This contact is the user account "{var:1}"\'s own and is not deleted. Delete the account, or merge the contact into another one, first.', 'vars' => $refusal['holder']));
    }

    return lang(array('string' => 'This contact is linked to the ERP account "{var:1}" and is not deleted.', 'vars' => $refusal['holder']));
}

/**
 * The contacts with an e-mail address. Contacts without one are no copies of
 * each other by address.
 * Pure.
 *
 * @param array $contacts contact rows with email_address
 * @return array the rows with an address, re-indexed
 */
function pg_contact_merge_addressed(array $contacts)
{
    $kept = array();

    foreach ($contacts as $contact) {
        if (trim((string) ($contact['email_address'] ?? '')) !== '') {
            $kept[] = $contact;
        }
    }

    return $kept;
}

/**
 * One merge at a time on a site. A second one waits, since two that share a
 * contact would each move records to a contact the other is deleting.
 * GET_LOCK names belong to the whole database server, hence the database.
 * What the merged contacts stop carrying is asked once, as the lock goes.
 *
 * @return bool false when another merge is still running after the wait
 */
function pg_contact_merge_lock()
{
    if ((int) db_value("SELECT GET_LOCK(CONCAT('pg_contact_merge_', MD5(DATABASE())), 30)") !== 1) {
        return false;
    }

    pg_contact_left_behind_batch(true);

    return true;
}

/**
 * Lets the next merge run. A request that ends early lets go of the lock
 * with its database connection.
 *
 * @return void
 */
function pg_contact_merge_unlock()
{
    db_value("SELECT RELEASE_LOCK(CONCAT('pg_contact_merge_', MD5(DATABASE())))");
    pg_contact_left_behind_batch(false);
}

/**
 * The rows of a merge as they are now, in the order given: a contact an
 * earlier merge took away meanwhile is left out (the same merge sent twice),
 * and one it wrote is read with what it wrote.
 *
 * @param array $contacts rows with id
 * @return array rows of pg_contact_merge_select()
 */
function pg_contact_merge_reread(array $contacts)
{
    $select = pg_contact_merge_select(pg_contact_merge_optional_columns(pg_contact_merge_schema_columns()));
    $fresh = array();

    foreach (array_chunk(array_unique(array_map('intval', array_column($contacts, 'id'))), 500) as $ids) {
        $rows = db_items(
            "SELECT " . $select . "
            FROM contacts
            LEFT JOIN user AS contact_user ON contacts.id = contact_user.user_contact
            WHERE contacts.id IN (" . implode(',', $ids) . ")");

        if (!is_array($rows)) {
            output_error(lang('Query failed.'));
        }

        $by_id = array_column($rows, null, 'id');

        foreach ($ids as $id) {
            if (isset($by_id[$id])) {
                $fresh[] = $by_id[$id];
            }
        }
    }

    return $fresh;
}

/**
 * Writes one merge. Each step can be written again and the merged contacts
 * are deleted last, so a merge that stops half way leaves them in the list
 * of duplicates, and merging them again finishes it: what the person had,
 * the opt-outs first, is on the contact that stays before anything is
 * deleted (a site's tables may be MyISAM, without a transaction).
 *
 * @param int   $keep_id
 * @param array $merged_ids
 * @param array $changed    contacts column => value for the contact that stays
 * @return void
 */
function pg_contact_merge_write($keep_id, array $merged_ids, array $changed)
{
    $merged_ids = array_values(array_map('intval', $merged_ids));
    $in = implode(',', $merged_ids);
    $audit_before = pg_contact_merge_audit_before($keep_id, $merged_ids);

    pg_contact_merge_keep_sms_refusal($keep_id, $merged_ids);
    pg_contact_merge_groups_write($keep_id, pg_contact_merge_groups_read($keep_id, $merged_ids));

    $values = array_map('strval', array_values($changed));
    $values[] = (string) $keep_id;
    db_q("UPDATE contacts SET " . implode(' = ?, ', array_keys($changed)) . " = ? WHERE id = ?", $values) or output_error(lang('Query failed.'));

    pg_contact_holders_move($merged_ids, $keep_id);

    foreach (array('contacts_contact_groups_xref' => 'contact_id', 'opt_in' => 'contact_id', 'contacts' => 'id') as $table => $column) {
        db("DELETE FROM " . $table . " WHERE " . $column . " IN (" . $in . ")");
    }

    pg_contact_merge_audit($keep_id, $audit_before);
    pg_contact_left_behind($audit_before['merged'] + array((int) $keep_id => $audit_before['keep']), (int) $keep_id);
}

// This function merges duplicate contacts together and then forwards the user back to the all duplicate contacts view.
// Every record that names a merged contact is re-pointed to the contact that stays (pg_contact_holders()); a group
// of duplicates that cannot become one contact is left as it is and counted in $refused by its reason
// (pg_contact_merge_refused()). So is an address whose contacts have different first names, unless a person ticked
// the contacts one by one ($by_hand). Contacts are paired by their e-mail address; the ones a person ticked also by a
// phone number they share (pg_contact_merge_phone_groups()), which no other merge does.
function merge_contacts($contacts, &$refused = array(), $by_hand = false)
{
    $refused = array();

    if (!pg_contact_merge_lock()) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_duplicates.php');

    $contacts = pg_contact_merge_reread($contacts);
    $by_phone = $by_hand ? pg_contact_merge_phone_groups($contacts, pg_sms_site_country()) : array('pairs' => array(), 'left' => 0);
    $contacts = pg_contact_merge_keyed($contacts, $by_phone['pairs']);

    if ($by_phone['left'] > 0) {
        $refused['phone'] = $by_phone['left'];
    }

    $different_names = $by_hand ? array() : pg_contact_merge_different_names($contacts);
    $child_contacts = array();
    $organized_contacts = array();
    /*** Start contacts array organization: ***/
    /* Organize the contacts array so that a child always comes

    before it's orphans. This is needed so that we can merge in 

    alphabetical order and always deal with the child before it's orphans.*/
    // loop through the contacts to put children contacts in their own array
    foreach ($contacts as $key => $contact) {
        // if the contact has a user id then it is a child so add it to the child contacts array
        if ($contact['user_id'] != '') {
            $child_contacts[$key] = $contact;
        }
    }
    // loop through all contacts to organize them
    foreach ($contacts as $contact) {
        // loop through all child contacts to see if there are any children for this contact
        foreach ($child_contacts as $key => $child_contact) {
            // if the child is in the contact's group, then add it to the organized contacts array,
            // and remove it from the other arrays so that it isn't found again
            if ($child_contact['merge_key'] === $contact['merge_key']) {
                $organized_contacts[] = $child_contact;
                // remove contact from arrays
                unset($contacts[$key]);
                unset($child_contacts[$key]);
            }
        }
        // if this contact is not a child then add it to the organized contacts array
        if ($contact['user_id'] == '') {
            $organized_contacts[] = $contact;
        }
    }
    // if there are organized contacts, then unset the contacts array and set it to the organized contacts array
    if (count($organized_contacts) > 0) {
        unset($contacts);
        $contacts = $organized_contacts;
    }
    /*** End array organization ***/
    $processed_contact_ids = array();
    $merged_contacts_counter = 0;
    // loop through each contact and process a merge if able
    foreach ($contacts as $contact) {
        // if this contact is a child and if it has not already been processed, then process a merge for a child
        if (($contact['user_id'] != '') && (in_array($contact['id'], $processed_contact_ids) == false)) {
            // define the contact as a child so that it is easier to read comparisons later on
            $child = $contact;
            // add this child to the list of processed contacts so that it isn't processed again
            $processed_contact_ids[] = $child['id'];
            $orphans_to_merge = array();
            // get all the orphans of the child's group and put into an array
            foreach ($contacts as $orphan) {
                // if the orphan is in the current child's group, and if this orphan is not a child,
                // and if this orphan has not already been processed, then add it to add it to arrays to be processed
                if (($orphan['merge_key'] === $child['merge_key']) && ($orphan['user_id'] == '') && (in_array($orphan['id'], $processed_contact_ids) == false)) {
                    $orphans_to_merge[] = $orphan;
                    $processed_contact_ids[] = $orphan['id'];
                }
            }
            // a group that would lose an ERP account or an earning affiliate code is not merged
            $reasons = (count($orphans_to_merge) > 0) ? pg_contact_merge_refused(array_merge(array($child), $orphans_to_merge)) : array();
            if ((count($orphans_to_merge) > 0) && isset($different_names[mb_strtolower($contact['email_address'])])) {
                $reasons = array_merge($reasons, array('names'));
            }
            if ($reasons) {
                foreach ($reasons as $reason) {
                    $refused[$reason] = ($refused[$reason] ?? 0) + 1;
                }
                $orphans_to_merge = array();
            }
            // if there are orphans to merge, then run the logic to merge them
            if (count($orphans_to_merge) > 0) {
                $orphans_to_merge_sort_order = array();
                // loop through each orphan to merge to build a sorting order array
                foreach ($orphans_to_merge as $key => $orphan_to_merge) {
                    $orphans_to_merge_sort_order[$key] = $orphan_to_merge['timestamp'];
                }
                // sort the orphans to merge array by last modified
                array_multisort($orphans_to_merge_sort_order, SORT_DESC, $orphans_to_merge);
                // the child's new opt-in status, a refusal of any of them first
                $opt_in = pg_contact_merged_opt_in(array_merge(array($child), $orphans_to_merge));
                // the merged contacts counter is used when outputting a notice to the user
                $merged_contacts_counter += count($orphans_to_merge);
                // The child's blank columns take the merged contacts' values
                // (newest first), as in the branch without an account below:
                // the merged rows are deleted, so a phone, tax id or picture
                // only they held would be lost.
                $child_filled = pg_contact_merge_columns($child, $orphans_to_merge, array('id', 'user_id', 'merge_key', 'opt_in', 'opt_in_unasked', 'timestamp', 'user'));
                // if the newest orphan is newer than the child then update the timestamp and last modified user
                if ($orphans_to_merge[0]['timestamp'] > $child['timestamp']) {
                    $child['timestamp'] = $orphans_to_merge[0]['timestamp'];
                    $child['user'] = $orphans_to_merge[0]['user'];
                }
                pg_contact_merge_write($child['id'], array_column($orphans_to_merge, 'id'), $child_filled + $opt_in + array(
                    'timestamp' => $child['timestamp'],
                    'user'      => $child['user'],
                ));
            }
            // else if this is an orphan that hasn't been processed yet then process a merge for an orphan
        } elseif (in_array($contact['id'], $processed_contact_ids) == false) {
            // put contacts into current orphan to make it easier to read the conditions below
            $current_orphan = $contact;
            $orphans_to_merge = array();
            // get all the orphans of the current orphan's group and put them into the orphans to merge and processed contact ids arrays
            foreach ($contacts as $orphan) {
                // if the orphan is in the current orphan's group,
                // and if this orphan has not already been processed, then add it to the orphans to merge and processed contact ids array
                if (($orphan['merge_key'] === $current_orphan['merge_key']) && (in_array($orphan['id'], $processed_contact_ids) == false)) {
                    $orphans_to_merge[] = $orphan;
                    $processed_contact_ids[] = $orphan['id'];
                }
            }
            // a group that would lose an ERP account or an earning affiliate code is not merged
            $reasons = (count($orphans_to_merge) > 1) ? pg_contact_merge_refused($orphans_to_merge) : array();
            if ((count($orphans_to_merge) > 1) && isset($different_names[mb_strtolower($contact['email_address'])])) {
                $reasons = array_merge($reasons, array('names'));
            }
            if ($reasons) {
                foreach ($reasons as $reason) {
                    $refused[$reason] = ($refused[$reason] ?? 0) + 1;
                }
                $orphans_to_merge = array();
            }
            // if there are orphans to merge, then run the logic to merge them
            if (count($orphans_to_merge) > 1) {
                $orphans_to_merge_sort_order = array();
                // loop through each orphan to merge to build a sorting order array
                foreach ($orphans_to_merge as $key => $orphan_to_merge) {
                    $orphans_to_merge_sort_order[$key] = $orphan_to_merge['timestamp'];
                }
                // sort the orphans to merge array by last modified
                array_multisort($orphans_to_merge_sort_order, SORT_DESC, $orphans_to_merge);
                // set the newest orphan as the remaining orphan
                $remaining_orphan = $orphans_to_merge[0];
                // remove the remaining orphan from the orphans to merge array
                unset($orphans_to_merge[0]);
                // The remaining orphan's columns still at their default take
                // the first value of the other orphans (newest first). An
                // integer column at 0 counts as blank, so the picture's
                // file_id is carried as well.
                $remaining_orphans_fields_to_update = pg_contact_merge_columns($remaining_orphan, array_values($orphans_to_merge), array('id', 'user_id', 'merge_key', 'opt_in', 'opt_in_unasked', 'timestamp'));
                // the remaining orphan's new opt-in status, a refusal of any of them first
                $opt_in = pg_contact_merged_opt_in(array_merge(array($remaining_orphan), $orphans_to_merge));
                // the merged contacts counter is used when outputting a notice to the user
                $merged_contacts_counter += count($orphans_to_merge);
                pg_contact_merge_write($remaining_orphan['id'], array_column($orphans_to_merge, 'id'), $remaining_orphans_fields_to_update + $opt_in + array(
                    'timestamp' => $remaining_orphan['timestamp'],
                ));
            }
        }
    }
    pg_contact_merge_unlock();

    return $merged_contacts_counter;
}

// ── A face for a person without a picture ───────────────────────────────
//
// The letters of the name instead of the grey silhouette everybody used to
// share: the first letters of the contact's first and last name, drawn in a
// circle, or - for a login that has no contact yet - the first letters of
// the username in a grey rounded square, so a missing name shows at a
// glance. The picture is an SVG in a data: address, so every <img> that
// showed the silhouette takes it as it is, with its own size and shape.

/**
 * Letters upper-cased for the panel's language: in Turkish "i" is "İ" and
 * "ı" is "I".
 *
 * @param string $text
 * @return string
 */
function pg_initials_upper($text)
{
    $text = (string) $text;

    if (strtolower(substr((string) lang(array('info' => '')), 0, 2)) === 'tr') {
        $text = str_replace(array('i', 'ı'), array('İ', 'I'), $text);
    }

    return mb_strtoupper($text, 'UTF-8');
}

/**
 * Each word's first letter upper-cased for the panel's language, the rest
 * left as it is: a multibyte ucwords() that knows "i" is "İ" in Turkish.
 *
 * @param string $text
 * @return string
 */
function pg_upper_words($text)
{
    return (string) preg_replace_callback('/(^|[\s\-])(\pL)/u', function ($match) {
        return $match[1] . pg_initials_upper($match[2]);
    }, (string) $text);
}

/**
 * A name in Turkish title case whatever the panel's language ("AYŞE YILDIZ
 * IŞIK" is "Ayşe Yıldız Işık", "İLKER" is "İlker"), for files read by
 * Turkish-only services such as Paraşüt. mb_convert_case() lowers "I" to "i"
 * and "İ" to "i" plus a combining dot.
 *
 * @param string $text
 * @return string
 */
function pg_turkish_title_case($text)
{
    $text = mb_strtolower(str_replace(array('I', 'İ'), array('ı', 'i'), (string) $text), 'UTF-8');

    return (string) preg_replace_callback('/(^|[\s\-])(\pL)/u', function ($match) {
        return $match[1] . mb_strtoupper(str_replace(array('i', 'ı'), array('İ', 'I'), $match[2]), 'UTF-8');
    }, $text);
}

/**
 * The letters a person is shown by.
 *
 * @param string $first_name
 * @param string $last_name
 * @param string $username used when there is no name
 * @return string one or two letters, "?" when there is nothing
 */
function pg_initials($first_name, $last_name, $username = '')
{
    $first = trim((string) $first_name);
    $last = trim((string) $last_name);

    if (($first !== '') || ($last !== '')) {
        if ($last === '') {
            $words = preg_split('/\s+/u', $first, -1, PREG_SPLIT_NO_EMPTY);
            $letters = mb_substr($words[0], 0, 1) . ((count($words) > 1) ? mb_substr($words[count($words) - 1], 0, 1) : '');
        } elseif ($first === '') {
            $letters = mb_substr($last, 0, 1);
        } else {
            $letters = mb_substr($first, 0, 1) . mb_substr($last, 0, 1);
        }
    } else {
        $parts = preg_split('/[\s._@+-]+/u', trim((string) $username), -1, PREG_SPLIT_NO_EMPTY);
        $letters = (count($parts) > 1) ? mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1) : mb_substr((string) ($parts[0] ?? ''), 0, 2);
    }

    $letters = pg_initials_upper($letters);

    return ($letters !== '') ? $letters : '?';
}

/**
 * The picture of letters, as a data: address an <img> can show.
 *
 * @param string $initials
 * @param string $kind contact (a named person: a coloured circle) | user (a
 *                     login without a name: a grey rounded square)
 * @param string $seed what picks the colour, so a person keeps theirs
 * @return string
 */
function pg_initials_avatar_url($initials, $kind = 'contact', $seed = '')
{
    static $cache = array();

    $key = $kind . '|' . $initials . '|' . $seed;

    if (isset($cache[$key])) {
        return $cache[$key];
    }

    $tones = array('#4f6bed', '#0f8a7e', '#c2410c', '#7c3aed', '#be185d', '#0369a1', '#15803d', '#a16207');
    $letters = htmlspecialchars((string) $initials, ENT_QUOTES | ENT_XML1, 'UTF-8');
    $size = (mb_strlen((string) $initials) > 1) ? 25 : 30;

    if ($kind === 'user') {
        $shape = "<rect x='1' y='1' width='62' height='62' rx='16' fill='#e9ecef' stroke='#adb5bd' stroke-width='2'/>";
        $ink = '#495057';
    } else {
        $tone = $tones[pg_avatar_tone($initials, $seed)];
        $shape = "<circle cx='32' cy='32' r='32' fill='" . $tone . "'/>";
        $ink = '#ffffff';
    }

    // A size of its own, so an <img> no stylesheet sizes stays small.
    $svg = "<svg xmlns='http://www.w3.org/2000/svg' width='64' height='64' viewBox='0 0 64 64'>" . $shape
        . "<text x='32' y='32' dy='.35em' text-anchor='middle' font-family='system-ui,-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif' font-size='" . $size . "' font-weight='600' fill='" . $ink . "'>" . $letters . "</text></svg>";

    return $cache[$key] = 'data:image/svg+xml,' . rawurlencode($svg);
}

/**
 * The colour a person's letters are drawn in, as a place 0-7 in the list of
 * eight tones; the seed keeps a person's colour whatever their name becomes.
 * The picture of letters (pg_initials_avatar_url()) and the panel's Avatar
 * (pg_avatar_markup()) take the same place, so a person has one colour in
 * the panel, in an e-mail and on a print.
 *
 * @param string     $initials
 * @param string|int $seed
 * @return int 0-7
 */
function pg_avatar_tone($initials, $seed = '')
{
    $seed = (string) $seed;

    return abs(crc32(($seed !== '') ? $seed : (string) $initials)) % 8;
}

/**
 * A person's letters and tone, the two fields every person brief carries
 * beside its picture address, so the panel can draw them as an Avatar.
 *
 * @param string     $initials
 * @param string|int $seed
 * @return array initials, tone
 */
function pg_avatar_letters($initials, $seed = '')
{
    $initials = (string) $initials;

    return array('initials' => ($initials !== '') ? $initials : '?', 'tone' => pg_avatar_tone($initials, $seed));
}

/**
 * The Bootstrap 6 theme class of a tone place (pg_avatar_tone()).
 *
 * @param int $tone
 * @return string
 */
function pg_avatar_theme_class($tone)
{
    $themes = array('theme-primary', 'theme-info', 'theme-warning', 'theme-accent', 'theme-danger', 'theme-secondary', 'theme-success', 'theme-inverse');

    return $themes[((int) $tone % 8 + 8) % 8];
}

/**
 * A person in the panel as a Bootstrap 6 Avatar: their picture when there is
 * one, else their letters on their tone; a login without a name is a grey
 * rounded square, so the missing name shows. No <img> is printed without an
 * address. Panel markup only: sites, e-mails and prints keep the picture of
 * letters (pg_initials_avatar_url()).
 *
 * @param array $person initials, tone, avatar (a picture address), avatar_kind
 *                      (photo | contact | user), presence (online | away |
 *                      offline, empty for no dot), name (the label)
 * @param string $size  xs | sm | lg | xl, empty for the default 2.5rem
 * @param string $class more classes
 * @return string
 */
function pg_avatar_markup($person, $size = '', $class = '')
{
    $kind = (string) ($person['avatar_kind'] ?? '');
    $picture = (string) ($person['avatar'] ?? '');
    $initials = (string) ($person['initials'] ?? '');

    if ($initials === '') {
        $initials = '?';
    }

    // A picture of letters is drawn as letters; only a photo stays a picture.
    $photo = ($picture !== '') && (strncmp($picture, 'data:image/svg+xml', 18) !== 0) && ($kind !== 'contact') && ($kind !== 'user');

    $classes = array('avatar');

    if (in_array($size, array('xs', 'sm', 'lg', 'xl'), true)) {
        $classes[] = 'avatar-' . $size;
    }

    if ($photo) {
        $inner = '<img class="avatar-img" src="' . h($picture) . '" alt="" loading="lazy">';
    } elseif ($kind === 'user') {
        $classes[] = 'avatar-subtle';
        $classes[] = 'theme-secondary';
        $classes[] = 'pg-avatar-user';
        $inner = h($initials);
    } else {
        $classes[] = pg_avatar_theme_class(isset($person['tone']) ? (int) $person['tone'] : pg_avatar_tone($initials));
        $inner = h($initials);
    }

    if ($class !== '') {
        $classes[] = $class;
    }

    $presence = (string) ($person['presence'] ?? '');

    if (in_array($presence, array('online', 'away', 'offline'), true)) {
        $inner .= '<span class="avatar-status status-' . $presence . '"></span>';
    }

    $name = (string) ($person['name'] ?? '');

    return '<span class="' . h(implode(' ', $classes)) . '"' . (($name !== '') ? ' role="img" aria-label="' . h($name) . '"' : ' aria-hidden="true"') . '>' . $inner . '</span>';
}

/**
 * The picture of letters for a person, from their name: a coloured circle
 * when they have one, a grey square from the username when they do not.
 *
 * @param string     $first_name
 * @param string     $last_name
 * @param string     $username
 * @param string|int $seed what keeps a person's colour
 * @return string data: address
 */
function pg_avatar_for($first_name, $last_name, $username = '', $seed = '')
{
    $named = (trim((string) $first_name) !== '') || (trim((string) $last_name) !== '');

    return pg_initials_avatar_url(pg_initials($first_name, $last_name, $username), $named ? 'contact' : 'user', (string) $seed);
}

/**
 * pg_avatar_for() as the panel's Avatar: a person without a picture, drawn
 * from their name as their letters on their tone, a grey rounded square
 * from the username when they have no name.
 *
 * @param string     $first_name
 * @param string     $last_name
 * @param string     $username
 * @param string|int $seed what keeps a person's colour
 * @param string     $class more classes (a size of its own)
 * @return string
 */
function pg_avatar_markup_for($first_name, $last_name, $username = '', $seed = '', $class = '')
{
    $named = (trim((string) $first_name) !== '') || (trim((string) $last_name) !== '');

    return pg_avatar_markup(array('avatar_kind' => $named ? 'contact' : 'user') + pg_avatar_letters(pg_initials($first_name, $last_name, $username), (string) $seed), '', $class);
}

/**
 * The address a panel picture is drawn by when it is a file of Files: the
 * file's own address with its change time as ?v=. A save over the file (the
 * Design Canvas, File Manager's replace, rotate or optimize) keeps its name,
 * and get_file.php lets a browser keep a picture a week, so the bare address
 * showed the old pixels; the stamp changes with every save. A timestamp of 0
 * or less leaves the address bare. Pure.
 *
 * @param string     $base      the site's path (PATH) or another prefix
 * @param string     $name      the file's name
 * @param int|string $timestamp files.timestamp
 * @return string
 */
function pg_file_stamped_address($base, $name, $timestamp)
{
    $address = (string) $base . (string) $name;
    $timestamp = (int) $timestamp;

    return ($timestamp > 0) ? $address . '?v=' . $timestamp : $address;
}

/**
 * A contact's picture as pg_file_stamped_address() draws it (PATH, the
 * name, the change stamp), or '' when the contact has none or its files row
 * was deleted.
 *
 * @param int|string $file_id contacts.file_id
 * @return string
 */
function pg_contact_picture_address($file_id)
{
    $file_id = (int) $file_id;

    if ($file_id <= 0) {
        return '';
    }

    $result = db_q('SELECT name, timestamp FROM files WHERE id = ?', array($file_id));
    $row = $result ? mysqli_fetch_assoc($result) : null;

    return ($row && ((string) $row['name'] !== '')) ? pg_file_stamped_address(PATH, $row['name'], $row['timestamp']) : '';
}

/**
 * The address a contact's stored picture address (contacts.image) is drawn
 * from. The column holds the address of a picture with no files row (an
 * Unsplash pick, saved from the posted image_url) and, on older rows, a bare
 * file name. An absolute, scheme-relative or root-relative address is used
 * as it is; a bare name goes after $base. '' when there is none.
 *
 * @param string|null $image contacts.image
 * @param string|null $base  what a bare name goes after, PATH when null
 * @return string
 */
function pg_contact_image_address($image, $base = null)
{
    $image = (string) $image;

    if ($image === '') {
        return '';
    }

    if (preg_match('#^(https?:)?/#i', $image)) {
        return $image;
    }

    return (($base === null) ? PATH : (string) $base) . $image;
}

/**
 * The file name of a contact's picture (contacts.file_id), or '' when the
 * contact has none or its files row was deleted in the File Manager, which
 * leaves contacts.file_id in place. A screen draws its no-picture branch on
 * '', so no <img> points at PATH alone (the site's home page).
 *
 * @param int|string $file_id contacts.file_id
 * @param array|null $names   id => name already read (a list); null reads the files row
 * @return string
 */
function pg_contact_picture_name($file_id, $names = null)
{
    $file_id = (int) $file_id;

    if ($file_id <= 0) {
        return '';
    }

    if ($names === null) {
        $result = db_q('SELECT name FROM files WHERE id = ?', array($file_id));
        $row = $result ? mysqli_fetch_assoc($result) : null;
        $name = $row ? $row['name'] : '';
    } else {
        $name = isset($names[$file_id]) ? $names[$file_id] : '';
    }

    return (string) $name;
}

/**
 * The account menu's quick form: what is missing of the signed-in person's
 * address-book contact - their first and last name (and, if given, mobile
 * phone), their picture - written into it. The contact is made, and tied to
 * the login, when there is none yet, the way the My Account profile makes it.
 * A name already there is kept when the form does not send one.
 *
 * @param int    $user_id
 * @param string $first_name
 * @param string $last_name
 * @param string $mobile_phone empty leaves the one stored
 * @param string $photo        a picture as a data: address, empty for none
 * @return array ok, error
 */
function pg_contact_quick_save($user_id, $first_name, $last_name, $mobile_phone = '', $photo = '')
{
    $user_id = (int) $user_id;
    $first = trim(mb_substr(preg_replace('/\s+/u', ' ', (string) $first_name), 0, 50));
    $last = trim(mb_substr(preg_replace('/\s+/u', ' ', (string) $last_name), 0, 50));
    $phone = trim(mb_substr(preg_replace('/\s+/u', ' ', (string) $mobile_phone), 0, 50));
    $photo = (string) $photo;

    if ($user_id <= 0) {
        return array('ok' => false, 'error' => lang('Invalid request.'));
    }

    $user = db_item("SELECT user_id, user_username, user_email, user_contact FROM user WHERE user_id = '" . $user_id . "'");

    if (!is_array($user)) {
        return array('ok' => false, 'error' => lang('Invalid request.'));
    }

    $contact_id = (int) $user['user_contact'];
    $contact = ($contact_id > 0) ? db_item("SELECT id, first_name, last_name FROM contacts WHERE id = '" . $contact_id . "'") : null;

    if (!is_array($contact)) {
        $contact_id = 0;
    }

    $named = is_array($contact) && ((trim((string) $contact['first_name']) !== '') || (trim((string) $contact['last_name']) !== ''));
    $writes_name = ($first !== '') || ($last !== '');

    // A name is asked for until there is one; after that it is only written
    // when the form sends it.
    if ((!$named || $writes_name) && (($first === '') || ($last === ''))) {
        return array('ok' => false, 'error' => lang('Please enter your first and last name.'));
    }

    if (!$writes_name && ($photo === '') && ($phone === '')) {
        return array('ok' => false, 'error' => lang('Choose a picture first.'));
    }

    // The picture first: a file that is not a picture stops the save before
    // anything is written.
    $file_id = 0;

    if ($photo !== '') {
        $stored = pg_contact_photo_store($user_id, $photo);

        if (!$stored['ok']) {
            return array('ok' => false, 'error' => $stored['error']);
        }

        $file_id = (int) $stored['file_id'];
    }

    if ($contact_id > 0) {
        $left_before = ($phone !== '') ? pg_audit_fetch_many('contacts', array($contact_id)) : array();
        $set = array();

        if ($writes_name) {
            $set[] = "first_name = '" . e($first) . "'";
            $set[] = "last_name = '" . e($last) . "'";
        }

        if ($phone !== '') {
            $set[] = "mobile_phone = '" . e($phone) . "'";
        }

        if ($file_id > 0) {
            $set[] = "file_id = '" . $file_id . "'";
            $set[] = "image = ''";
        }

        db("UPDATE contacts SET " . implode(', ', $set) . ", timestamp = UNIX_TIMESTAMP() WHERE id = '" . $contact_id . "'");
        pg_contact_left_behind($left_before);
    } else {
        // The form asks for no opt-in, so the new contact starts opted out; the
        // other contacts of the address keep theirs.
        db("INSERT INTO contacts
            SET
                first_name = '" . e($first) . "',
                last_name = '" . e($last) . "',
                mobile_phone = '" . e($phone) . "',
                email_address = '" . e((string) $user['user_email']) . "',
                " . pg_contact_opt_in_sql(false, true, 0) . ",
                file_id = '" . $file_id . "',
                user = '" . $user_id . "',
                timestamp = UNIX_TIMESTAMP()");

        $contact_id = (int) mysqli_insert_id(db::$con);

        if ($contact_id <= 0) {
            return array('ok' => false, 'error' => lang('Your name could not be saved.'));
        }

        pg_audit_site_record('create', 'contacts', $contact_id);

        // The group new accounts are put in, as the profile screen does; a
        // group filled by rules (pg_audience_hand_sql()) is skipped.
        if (defined('REGISTRATION_CONTACT_GROUP_ID')) {
            pg_audience_door_join($contact_id, (int) REGISTRATION_CONTACT_GROUP_ID);
        }

        db("UPDATE user SET user_contact = '" . $contact_id . "' WHERE user_id = '" . $user_id . "'");
    }

    if (function_exists('log_activity')) {
        log_activity(pg_log_lang(array('string' => 'user ({var:1}) completed their address book details', 'vars' => (string) $user['user_username'])), (string) $user['user_username']);
    }

    return array('ok' => true, 'error' => '');
}

/**
 * The folder profile pictures from the account menu are kept in: "Profile
 * pictures" under the top folder of the file manager, made on the first one.
 * Public, as a face shown next to a name is; the file names cannot be
 * guessed.
 *
 * @param int $user_id who is making it, when it is made
 * @return int 0 when the file manager has no top folder
 */
function pg_profile_photo_folder_id($user_id)
{
    $top = function_exists('getPublicRootFolderId') ? (int) getPublicRootFolderId() : 0;

    if ($top <= 0) {
        $top = (int) db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");
    }

    if ($top <= 0) {
        return 0;
    }

    $names = array_unique(array(lang('Profile pictures'), 'Profile pictures'));
    $quoted = array();

    foreach ($names as $name) {
        $quoted[] = "'" . e($name) . "'";
    }

    $existing = (int) db_value("SELECT folder_id FROM folder WHERE folder_parent = '" . $top . "' AND folder_name IN (" . implode(', ', $quoted) . ") ORDER BY folder_id LIMIT 1");

    if ($existing > 0) {
        return $existing;
    }

    $level = (int) db_value("SELECT folder_level FROM folder WHERE folder_id = '" . $top . "'");

    db("INSERT INTO folder (folder_name, folder_parent, folder_level, folder_order, folder_access_control_type, folder_archived, folder_timestamp, folder_user)
        VALUES ('" . e(lang('Profile pictures')) . "', '" . $top . "', '" . ($level + 1) . "', '0', 'public', '0', UNIX_TIMESTAMP(), '" . (int) $user_id . "')");

    return (int) mysqli_insert_id(db::$con);
}

/**
 * A profile picture sent by the account menu, kept as a file: made square,
 * at most 256 pixels and saved again as JPEG where the server can draw
 * (which also drops what the camera wrote into it), otherwise kept as it
 * came if it is a JPEG, PNG or WebP picture of at most 2 MB.
 *
 * @param int    $user_id
 * @param string $data a data: address
 * @return array ok, error, file_id
 */
function pg_contact_photo_store($user_id, $data)
{
    $fail = function ($message) {
        return array('ok' => false, 'error' => $message, 'file_id' => 0);
    };

    if (!preg_match('#^data:image/(jpeg|png|webp);base64,#i', $data, $match)) {
        return $fail(lang('The picture has to be a JPEG, PNG or WebP image.'));
    }

    $binary = base64_decode(str_replace(' ', '+', substr($data, strpos($data, ',') + 1)), true);

    if (($binary === false) || ($binary === '') || (strlen($binary) > 2097152)) {
        return $fail(lang('The picture could not be read, or it is larger than 2 MB.'));
    }

    $info = @getimagesizefromstring($binary);

    if (!is_array($info) || !in_array((int) $info[2], array(IMAGETYPE_JPEG, IMAGETYPE_PNG, defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : -1), true)) {
        return $fail(lang('The picture has to be a JPEG, PNG or WebP image.'));
    }

    $extension = image_type_to_extension((int) $info[2], false);
    $extension = ($extension === 'jpeg') ? 'jpg' : $extension;

    // Drawn again where the server can: square, small, and nothing but the
    // pixels.
    if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
        // GD holds every pixel at four bytes: a small file declaring huge
        // dimensions would end the request with a fatal error when decoded.
        if (!pg_image_ensure_memory((int) $info[0], (int) $info[1])) {
            return $fail(lang('The picture is too large to process.'));
        }

        $source = pg_image_from_string($binary);

        if ($source !== false) {
            $width = imagesx($source);
            $height = imagesy($source);
            $side = min($width, $height);
            $size = min(256, $side);
            $canvas = imagecreatetruecolor($size, $size);
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefill($canvas, 0, 0, $white);
            imagecopyresampled($canvas, $source, 0, 0, (int) (($width - $side) / 2), (int) (($height - $side) / 2), $size, $size, $side, $side);

            ob_start();
            imagejpeg($canvas, null, 88);
            $redrawn = (string) ob_get_clean();

            pg_image_destroy($canvas);
            pg_image_destroy($source);

            if ($redrawn !== '') {
                $binary = $redrawn;
                $extension = 'jpg';
            }
        }
    }

    $folder_id = pg_profile_photo_folder_id($user_id);

    if ($folder_id <= 0) {
        return $fail(lang('The picture could not be saved.'));
    }

    $name = 'profile-' . (int) $user_id . '-' . bin2hex(random_bytes(6)) . '.' . $extension;

    if (function_exists('get_unique_name')) {
        $name = get_unique_name(array('name' => $name, 'type' => 'file'));
    }

    $path = FILE_DIRECTORY_PATH . '/' . $name;
    $binary = pg_photo_location_remove($binary)['bytes'];

    if (file_exists($path) || !pg_file_write_whole($path, $binary)) {
        return $fail(lang('The picture could not be saved.'));
    }

    $size = @getimagesize($path);

    db("INSERT INTO files (name, folder, type, size, user, description, design, optimized, image_width, image_height, timestamp)
        VALUES ('" . e($name) . "', '" . (int) $folder_id . "', '" . e($extension) . "', '" . (int) filesize($path) . "', '" . (int) $user_id . "', '',
            '0', '0', " . (is_array($size) ? (int) $size[0] : 'NULL') . ", " . (is_array($size) ? (int) $size[1] : 'NULL') . ", UNIX_TIMESTAMP())");

    $file_id = (int) mysqli_insert_id(db::$con);

    if ($file_id <= 0) {
        @unlink($path);

        return $fail(lang('The picture could not be saved.'));
    }

    return array('ok' => true, 'error' => '', 'file_id' => $file_id);
}

/**
 * A tax number typed at a checkout, as the contact card and the invoice carry
 * it. A Turkish one is its digits: the spaces, dots and dashes typed between
 * them go. Any other country's is kept as it was written, for its separators
 * are part of how it is read: 12.345.678/0001-95 without its dots and dash was
 * 12345678/000195 on the invoice. Searches and the ERP compare two numbers by
 * their letters and digits. Pure.
 *
 * @param string $number  Typed at checkout
 * @param string $country The billing country's two letters
 * @return string  At most 20 characters, the width of contacts.tax_number
 */
function pg_checkout_tax_number(string $number, string $country): string
{
    if (strtoupper(trim($country)) === 'TR') {
        $number = (string) preg_replace('/[\s.\-]+/u', '', $number);
    } else {
        $number = trim((string) preg_replace('/[\s\x{00A0}\p{Cf}]+/u', ' ', $number));
    }

    return mb_substr($number, 0, 20);
}

/**
 * The tax fields a checkout writes onto a contact card that is not updated
 * from the billing block: a signed-in customer who unticked "Update my
 * contact info with this billing info", or a checkout layout without that
 * box. Only a card with no tax number takes the one typed at checkout (and
 * the tax office typed beside it); a card that already names a number keeps
 * it. The order keeps no tax number of its own, so otherwise the number is
 * lost and the account its invoice goes to opens without one.
 *
 * The number is written as on the express order screen
 * (pg_checkout_tax_number()); both values are cut to their contacts columns.
 *
 * @param array  $card    The contact row (tax_number, tax_office)
 * @param string $number  Typed at checkout
 * @param string $office  Typed at checkout
 * @param string $country The billing country's two letters
 * @return array  Column => value to write; empty when nothing is written
 */
function pg_checkout_contact_tax_fill(array $card, string $number, string $office, string $country): array
{
    $number = pg_checkout_tax_number($number, $country);
    $office = mb_substr(trim($office), 0, 100);

    if (($number === '') || (trim((string) ($card['tax_number'] ?? '')) !== '')) {
        return array();
    }

    $fill = array('tax_number' => $number);

    if ($office !== '') {
        $fill['tax_office'] = $office;
    }

    return $fill;
}

/**
 * Writes what pg_checkout_contact_tax_fill() decides onto the checkout's
 * contact card.
 *
 * @param int    $contact_id
 * @param string $number   Typed at checkout
 * @param string $office   Typed at checkout
 * @param string $country  The billing country's two letters
 * @param int    $user_id  The signed-in customer, recorded as the card's last editor
 * @param bool   $audit    False for a contact this request made, whose create
 *                         line is written once it is filled in
 * @return bool  True when the card took the number
 */
function pg_checkout_fill_contact_tax(int $contact_id, string $number, string $office, string $country, int $user_id, bool $audit = true): bool
{
    if ($contact_id <= 0) {
        return false;
    }

    $card = db_item("SELECT tax_number, tax_office FROM contacts WHERE id = '" . $contact_id . "'");

    if (!is_array($card)) {
        return false;
    }

    $fill = pg_checkout_contact_tax_fill($card, $number, $office, $country);

    if ($fill === array()) {
        return false;
    }

    $set = array();

    foreach ($fill as $column => $value) {
        $set[] = $column . " = '" . e($value) . "'";
    }

    $audit_before = $audit ? pg_audit_fetch('contacts', $contact_id) : array();

    // The empty-number condition again: a card that took a number since it
    // was read keeps it.
    db("UPDATE contacts
        SET " . implode(', ', $set) . ", user = '" . $user_id . "', timestamp = UNIX_TIMESTAMP()
        WHERE id = '" . $contact_id . "' AND tax_number = ''");

    $filled = mysqli_affected_rows(db::$con) > 0;

    if ($filled && $audit) {
        pg_audit_site_record('update', 'contacts', $contact_id, $audit_before);
    }

    return $filled;
}

/**
 * The phone a checkout writes onto a contact card that is not updated from
 * the billing block, because the layout has no "Update my contact info" box.
 * Only a card without a phone takes the one typed at checkout, or the next
 * order asks for it again. Where the box was drawn and left unticked, it is
 * the buyer's answer and nothing is written; a form that does not say
 * whether it drew the box writes nothing either. Cut to the column. Pure.
 *
 * @param array  $card   The contact row (business_phone)
 * @param string $phone  Typed at checkout
 * @param mixed  $box    The posted update_contact_displayed: 'false' for a
 *                       form without the box
 * @return array  Column => value to write; empty when nothing is written
 */
function pg_checkout_contact_phone_fill(array $card, string $phone, $box): array
{
    $phone = mb_substr(trim($phone), 0, 50);

    if (($box !== 'false') || ($phone === '') || (trim((string) ($card['business_phone'] ?? '')) !== '')) {
        return array();
    }

    return array('business_phone' => $phone);
}

/**
 * Writes what pg_checkout_contact_phone_fill() decides onto the checkout's
 * contact card.
 *
 * @param int    $contact_id
 * @param string $phone    Typed at checkout
 * @param mixed  $box      The posted update_contact_displayed
 * @param int    $user_id  The signed-in customer, recorded as the card's last editor
 * @param bool   $audit    False for a contact this request made, whose create
 *                         line is written once it is filled in
 * @return bool  True when the card took the phone
 */
function pg_checkout_fill_contact_phone(int $contact_id, string $phone, $box, int $user_id, bool $audit = true): bool
{
    if ($contact_id <= 0) {
        return false;
    }

    $card = db_item("SELECT business_phone FROM contacts WHERE id = '" . $contact_id . "'");
    $fill = is_array($card) ? pg_checkout_contact_phone_fill($card, $phone, $box) : array();

    if ($fill === array()) {
        return false;
    }

    $audit_before = $audit ? pg_audit_fetch('contacts', $contact_id) : array();

    // The empty-phone condition again: a card that took a phone since it was
    // read keeps it.
    db("UPDATE contacts
        SET business_phone = '" . e($fill['business_phone']) . "', user = '" . $user_id . "', timestamp = UNIX_TIMESTAMP()
        WHERE id = '" . $contact_id . "' AND (business_phone IS NULL OR TRIM(business_phone) = '')");

    $filled = mysqli_affected_rows(db::$con) > 0;

    if ($filled && $audit) {
        pg_audit_site_record('update', 'contacts', $contact_id, $audit_before);
    }

    return $filled;
}

/**
 * The name a contact is shown under on public pages: the first and last
 * name, else the nickname, '' when the contact has neither. Pure; NULL (a
 * LEFT JOIN without a contact) and any value that is not a scalar read as ''.
 *
 * The login username is never used: it is half of a credential, and a
 * member's defaults to the local part of their e-mail address.
 *
 * The SQL twin is pg_sw_submitter_name_sql() (includes/fn/widgets.php).
 * Callers: pg_submitted_form_author_name() (the BlogPosting author) and the
 * name a member's comment gets, pg_comment_member_name()
 * (includes/fn/comments.php).
 *
 * @param mixed $first_name
 * @param mixed $last_name
 * @param mixed $nickname
 * @return string
 */
function pg_contact_display_name($first_name, $last_name, $nickname = '')
{
    $name = pg_person_name($first_name, $last_name);

    if ($name === '') {
        $name = is_scalar($nickname) ? trim((string) $nickname) : '';
    }

    return $name;
}

/**
 * The one name of a contact on the panel, in a heading, a list row, a search
 * result, a picker or a notice: the full name, else the company, else the
 * e-mail address ('' when it has none of them). A contact created from a user
 * account has only the e-mail address. Pure.
 *
 * A reader who may not be shown the address gets a row read without it: the
 * name then ends at the company. Public pages use pg_contact_display_name().
 *
 * @param array $contact first_name, last_name, company, email_address
 * @return string unescaped
 */
function pg_contact_heading_name($contact)
{
    $full = pg_person_name($contact['first_name'] ?? '', $contact['last_name'] ?? '', $contact['business_country'] ?? '');

    foreach (array($full, $contact['company'] ?? '', $contact['email_address'] ?? '') as $name) {
        $name = trim((string) $name);

        if ($name !== '') {
            return $name;
        }
    }

    return '';
}

/**
 * The contact an e-mail address belongs to. contacts.email_address is not
 * unique: when several contacts share the address the oldest one is taken,
 * the record the person's earlier orders, forms and mails hang on. Contacts
 * without an address are never the answer.
 *
 * @param string $address
 * @return int contact id, 0 for none
 */
function pg_contact_of_address($address)
{
    $address = trim((string) $address);

    if ($address === '') {
        return 0;
    }

    return (int) db_value("SELECT id FROM contacts WHERE " . pg_email_address_sql('email_address', $address) . " ORDER BY id LIMIT 1");
}

/**
 * The contact an e-mail to an address goes to: the one the sender knows, while
 * it has the address, else the contact of the address.
 *
 * @param string $address
 * @param int    $contact_id the contact the sender knows, 0 for none
 * @return int contact id, 0 for none
 */
function pg_contact_of_recipient($address, $contact_id = 0)
{
    $address = trim((string) $address);
    $contact_id = (int) $contact_id;

    if (($address !== '') && ($contact_id > 0)
        && ((int) db_value("SELECT id FROM contacts WHERE (id = '" . $contact_id . "') AND (" . pg_email_address_sql('email_address', $address) . ")") > 0)) {
        return $contact_id;
    }

    return pg_contact_of_address($address);
}

/**
 * The contacts a person with the user role (3) may open, as SQL: those filed
 * in a contact group given to them (users_contact_groups_xref), the rule of
 * validate_contact_access() written as one condition. A contact in no group,
 * or only in groups given to others, is outside. Shared by the external API
 * (api_customer_owner_filter()) and the Workspace's record changes
 * (ws_change_allowed(), ws_bulk_match()); from the manager role up every
 * contact is open and the callers add no condition.
 *
 * @param int    $user_id user.user_id of the person
 * @param string $column  the contact id column of the caller's query
 * @return string
 */
function pg_contact_owner_sql($user_id, $column)
{
    return $column . " IN (SELECT contacts_contact_groups_xref.contact_id FROM contacts_contact_groups_xref"
        . " INNER JOIN users_contact_groups_xref ON users_contact_groups_xref.contact_group_id = contacts_contact_groups_xref.contact_group_id"
        . " WHERE users_contact_groups_xref.user_id = '" . (int) $user_id . "')";
}

/**
 * The query counting the contacts a person may open: every contact from the
 * manager role up, only those of the contact groups given to them for the
 * user role (pg_contact_owner_sql()). Summaries that show a contact total use
 * it, so a group-limited person never learns the size of the contact base.
 *
 * @param array $user the signed-in user row (id, role)
 * @return string
 */
function pg_contact_count_sql($user)
{
    $sql = 'SELECT COUNT(*) FROM contacts';

    if ((int) ($user['role'] ?? 3) >= 3) {
        $sql .= ' WHERE ' . pg_contact_owner_sql((int) ($user['id'] ?? 0), 'contacts.id');
    }

    return $sql;
}

/**
 * The referral sources a contact's lead source is chosen from, in the order
 * the checkout and the forms show them: rows of name and code. The code is
 * what is stored, as the billing information already writes it into
 * contacts.lead_source.
 *
 * @return array
 */
function pg_referral_sources()
{
    $rows = db_items("SELECT name, code FROM referral_sources ORDER BY sort_order, name");

    return is_array($rows) ? $rows : array();
}

/**
 * The choices of a contact's lead source: an empty one, then each referral
 * source (value its code, label its name). A stored value that is no code of
 * the list (free text kept from before the list was used, or a source since
 * removed) is one more choice, kept as it is, so saving the contact does not
 * change it.
 *
 * @param array  $sources rows of name and code (pg_referral_sources())
 * @param mixed  $current the contact's stored lead_source, '' for a new one
 * @return array of array(value, label, kept)
 */
function pg_contact_lead_source_options(array $sources, $current)
{
    $current = is_scalar($current) ? (string) $current : '';
    $options = array(array('value' => '', 'label' => '', 'kept' => false));
    $listed = false;

    foreach ($sources as $source) {
        $code = (string) ($source['code'] ?? '');
        $options[] = array('value' => $code, 'label' => (string) ($source['name'] ?? ''), 'kept' => false);
        $listed = $listed || ($code === $current);
    }

    if (($current !== '') && !$listed) {
        $options[] = array('value' => $current, 'label' => $current, 'kept' => true);
    }

    return $options;
}

/**
 * Checks a new lead source for a contact: '' empties it, a referral source's
 * code or name (any case, trimmed) is stored as its code, and the contact's
 * current value is kept as it is even when it is no source. Anything else is
 * refused, with the value returned as sent.
 *
 * @param mixed  $value   the value sent
 * @param array  $sources rows of name and code (pg_referral_sources())
 * @param mixed  $current the contact's stored lead_source, '' for a new one
 * @return array array('value' => string, 'error' => string, '' when accepted)
 */
function pg_contact_lead_source_check($value, array $sources, $current)
{
    if (!is_scalar($value)) {
        return array('value' => '', 'error' => lang('The lead source has to be a text.'));
    }

    $value = (string) $value;
    $current = is_scalar($current) ? (string) $current : '';

    if (($value === $current) || (trim($value) === '')) {
        return array('value' => ($value === $current) ? $current : '', 'error' => '');
    }

    $wanted = mb_strtolower(trim($value), 'UTF-8');

    foreach ($sources as $source) {
        $code = (string) ($source['code'] ?? '');

        if (($wanted === mb_strtolower($code, 'UTF-8')) || ($wanted === mb_strtolower((string) ($source['name'] ?? ''), 'UTF-8'))) {
            return array('value' => $code, 'error' => '');
        }
    }

    return array(
        'value' => $value,
        'error' => lang(array('string' => 'The lead source "{var:1}" is not one of the referral sources.', 'vars' => array($value))),
    );
}

/**
 * The affiliate code an approval writes: the one the contact already has,
 * else a new one. Pure but for the generator it is given.
 *
 * @param mixed    $existing contacts.affiliate_code
 * @param callable $generate generate_affiliate_code()
 * @return string
 */
function pg_affiliate_approval_code($existing, $generate = 'generate_affiliate_code')
{
    $existing = trim((string) $existing);

    return ($existing !== '') ? $existing : (string) call_user_func($generate);
}

/**
 * An affiliate's link: the site's configured address with the code as the
 * ?a= parameter, as the My Account page shows it. Pure. A mail built from
 * the request's Host header would point wherever the sender's request said.
 *
 * @param string $scheme   URL_SCHEME
 * @param string $hostname HOSTNAME_SETTING
 * @param string $path     PATH
 * @param string $code     contacts.affiliate_code
 * @return string
 */
function pg_affiliate_link($scheme, $hostname, $path, $code)
{
    return (string) $scheme . (string) $hostname . (string) $path . '?a=' . urlencode((string) $code);
}

/**
 * What affiliate.approved carries: the contact and its code. Pure.
 *
 * @param int    $contact_id
 * @param string $affiliate_code
 * @param string $affiliate_name
 * @return array
 */
function pg_affiliate_approved_event($contact_id, $affiliate_code, $affiliate_name)
{
    return array(
        'id'             => (int) $contact_id,
        'affiliate_code' => (string) $affiliate_code,
        'affiliate_name' => ((string) $affiliate_name !== '') ? (string) $affiliate_name : null,
    );
}

/**
 * What affiliate.applied carries: the applicant's contact, the code and the
 * name applied with. Pure.
 *
 * @param int    $contact_id
 * @param string $affiliate_code
 * @param string $affiliate_name
 * @return array
 */
function pg_affiliate_applied_event($contact_id, $affiliate_code, $affiliate_name)
{
    return array(
        'id'             => (int) $contact_id,
        'affiliate_code' => (string) $affiliate_code,
        'affiliate_name' => ((string) $affiliate_name !== '') ? (string) $affiliate_name : null,
    );
}

/**
 * Which event a stored send of the affiliate sign-up form gives: one at
 * most. Pure.
 *
 * @param mixed $was_approved contacts.affiliate_approved before the send, null for a new contact
 * @param mixed $is_approved  the value stored
 * @param bool  $unchanged    a waiting application was sent again as it stands
 * @return string 'affiliate.approved' when the program approved by itself,
 *                'affiliate.applied' when the applicant is left waiting,
 *                '' for an affiliate already approved or an unchanged send
 */
function pg_affiliate_sign_up_event($was_approved, $is_approved, $unchanged)
{
    if (pg_affiliate_switch_moved($was_approved, $is_approved) === 'on') {
        return 'affiliate.approved';
    }

    return (((int) $is_approved === 1) || $unchanged) ? '' : 'affiliate.applied';
}

/**
 * Announces a stored send of the affiliate sign-up form. A failure on the
 * way, a failed query included, is logged and goes no further: the
 * application is stored, and the applicant's page must follow.
 *
 * @param string $event pg_affiliate_sign_up_event()
 * @param int    $contact_id
 * @param string $affiliate_code
 * @param string $affiliate_name
 */
function pg_announce_affiliate_sign_up($event, $contact_id, $affiliate_code, $affiliate_name)
{
    // A failed query would end the request on the error screen.
    $throws = pg_error_throws();
    pg_error_throws(true);

    try {
        if ($event === 'affiliate.approved') {
            pg_announce('affiliate.approved', pg_affiliate_approved_event($contact_id, $affiliate_code, $affiliate_name));
        } elseif ($event === 'affiliate.applied') {
            pg_announce('affiliate.applied', pg_affiliate_applied_event($contact_id, $affiliate_code, $affiliate_name));
        }
    } catch (\Throwable $exception) {
        log_activity(pg_log_lang(array(
            'string' => 'The affiliate application of contact {var:1} could not be announced: {var:2}',
            'vars'   => array((int) $contact_id, $exception->getMessage()),
        )), 'UNKNOWN');
    } finally {
        pg_error_throws($throws);
    }
}

/**
 * How a save moves an affiliate's Approved switch: 'on', 'off', or '' when
 * it stays where it was. Pure.
 *
 * @param mixed $was contacts.affiliate_approved before the save, null for a new contact
 * @param mixed $is  the value saved
 * @return string
 */
function pg_affiliate_switch_moved($was, $is)
{
    $was = ((int) $was === 1);
    $is = ((int) $is === 1);

    if ($was === $is) {
        return '';
    }

    return $is ? 'on' : 'off';
}

/**
 * Closes an affiliate's key codes with the Approved switch, or opens them:
 * every key code that is the affiliate's code, whichever offer it gives.
 * Called only when the switch moves, after the contact is written. A code an
 * approved contact holds is not closed: contacts of older imports can share
 * one, and an order through it still earns that affiliate a commission.
 *
 * @param string     $affiliate_code
 * @param bool       $on
 * @param int|string $user_id        who moved the switch
 * @return void
 */
function pg_affiliate_codes_switch($affiliate_code, $on, $user_id)
{
    $affiliate_code = trim((string) $affiliate_code);

    if ($affiliate_code === '') {
        return;
    }

    if (!$on) {
        $result = db_q("SELECT id FROM contacts WHERE affiliate_code = ? AND affiliate_approved = '1' LIMIT 1", array($affiliate_code)) or output_error('Query failed.');

        if (mysqli_num_rows($result) > 0) {
            return;
        }
    }

    $enabled = $on ? '1' : '0';

    db_q(
        "UPDATE key_codes
        SET enabled = ?, user = ?, timestamp = UNIX_TIMESTAMP()
        WHERE code = ? AND enabled <> ?",
        array($enabled, (string) (int) $user_id, $affiliate_code, $enabled)) or output_error('Query failed.');
}

/**
 * Opens the key codes of a contact an import has just written as an
 * approved affiliate; any other contact is left.
 *
 * @param int        $contact_id
 * @param int|string $user_id
 * @return void
 */
function pg_affiliate_codes_open_for($contact_id, $user_id)
{
    $result = db_q("SELECT affiliate_code FROM contacts WHERE id = ? AND affiliate_approved = '1'", array((string) (int) $contact_id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    if (is_array($row)) {
        pg_affiliate_codes_switch($row['affiliate_code'], true, $user_id);
    }
}

/**
 * Whether the commissions of a code are this contact's alone, asked for a
 * contact that is not approved: commissions name their affiliate by the code
 * only, so with a second contact holding it they may be the other's.
 *
 * @param int    $contact_id
 * @param string $affiliate_code
 * @return bool
 */
function pg_affiliate_commissions_are_own($contact_id, $affiliate_code)
{
    if (!pg_aff_code_earned($affiliate_code)) {
        return false;
    }

    $result = db_q("SELECT id FROM contacts WHERE affiliate_code = ? AND id <> ? LIMIT 1", array(trim((string) $affiliate_code), (string) (int) $contact_id)) or output_error('Query failed.');

    return mysqli_num_rows($result) === 0;
}

/**
 * Whether a code has a commission still to be paid: pending or payable.
 *
 * @param string $affiliate_code
 * @return bool
 */
function pg_affiliate_commission_owed($affiliate_code)
{
    $result = db_q("SELECT id FROM commissions WHERE affiliate_code = ? AND status IN ('pending', 'payable') LIMIT 1", array((string) $affiliate_code)) or output_error('Query failed.');

    return mysqli_num_rows($result) > 0;
}

/**
 * How many commissions name a code, whatever their status.
 *
 * @param mixed $affiliate_code contacts.affiliate_code
 * @return int
 */
function pg_affiliate_commission_count($affiliate_code)
{
    $affiliate_code = trim((string) $affiliate_code);

    if ($affiliate_code === '') {
        return 0;
    }

    $result = db_q("SELECT COUNT(*) AS number FROM commissions WHERE affiliate_code = ?", array($affiliate_code)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    return (int) ($row['number'] ?? 0);
}

/**
 * What the staff are told where they approve an affiliate whose code
 * commissions name already. Pure but for lang().
 *
 * @param int $count pg_affiliate_commission_count()
 * @return string plain text, '' without commissions
 */
function pg_affiliate_approval_commissions_note($count)
{
    if ((int) $count < 1) {
        return '';
    }

    return lang(array('string' => 'Commissions that already name this affiliate code: {var:1}. Approving gives them to this person.', 'vars' => array((string) (int) $count)));
}

/**
 * The affiliate's part of My Account: whole for an approved affiliate;
 * without the link, and saying so, for one who is switched off while a
 * commission is still to be paid; not shown otherwise. Pure but for lang().
 *
 * @param bool   $approved
 * @param bool   $owed     pg_affiliate_commission_owed()
 * @param string $url      the affiliate's link
 * @return array shown, url ('' without a link), note (plain text, '' without one)
 */
function pg_affiliate_account_part($approved, $owed, $url)
{
    if ($approved) {
        return array('shown' => true, 'url' => (string) $url, 'note' => '');
    }

    return array(
        'shown' => (bool) $owed,
        'url'   => '',
        'note'  => $owed ? lang('Your affiliate account is not active.') : '',
    );
}

/**
 * Approves a contact as an affiliate, as approve_affiliate.php (the link in
 * the sign-up e-mail) and the external API (POST /affiliates/{id}/approve)
 * do: the code is kept or made, the contact is marked approved, it gets a
 * key code for the affiliate group offer when there is one, the welcome
 * e-mail goes out and affiliate.approved is announced. An approved
 * affiliate is left as it is: the request e-mail can be opened twice, and a
 * second approval would send the welcome e-mail again.
 *
 * @param int $contact_id
 * @param int $user_id the person or the application's owner
 * @return array|string|null|false affiliate_code and email_address;
 *                          'already_approved' when the contact is an
 *                          approved affiliate already (nothing is written or
 *                          sent); null when there is no such contact, false
 *                          when a query failed
 */
function pg_affiliate_approve($contact_id, $user_id)
{
    $contact_id = (int) $contact_id;

    $contact = db_item("SELECT id, email_address, affiliate_code, affiliate_name, affiliate_approved FROM contacts WHERE id = '" . $contact_id . "'");

    if (!$contact) {
        return null;
    }

    if ((int) $contact['affiliate_approved'] === 1) {
        return 'already_approved';
    }

    $affiliate_code = pg_affiliate_approval_code($contact['affiliate_code']);

    $audit_before = pg_audit_fetch('contacts', $contact_id);

    $result = db_q(
        "UPDATE contacts
        SET
            affiliate_approved = '1',
            affiliate_code = ?,
            user = ?,
            timestamp = UNIX_TIMESTAMP()
        WHERE id = ? AND affiliate_approved != '1'",
        array($affiliate_code, (string) (int) $user_id, (string) $contact_id));

    if (!$result) {
        return false;
    }

    // Two approvals at once (two tabs, the link and the API): only the one
    // that wrote the mark goes on to the key code and the welcome e-mail.
    if (mysqli_affected_rows(db::$con) < 1) {
        return 'already_approved';
    }

    pg_audit_record('update', 'contacts', $contact_id, $audit_before);

    require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');

    pg_contact_form_affiliate_key_code($affiliate_code, $user_id);
    pg_affiliate_codes_switch($affiliate_code, true, $user_id);

    // The welcome page reads the code from the session, as the sign-up
    // form's own welcome does.
    $_SESSION['software']['affiliate_welcome']['affiliate_code'] = $affiliate_code;

    // The affiliate reads it, not whoever approves.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/outside_mail_language.php');
    pg_auto_campaign_renderer_language();

    list($subject, $body) = pg_outside_mail_lang(array('contact_id' => $contact_id, 'email' => $contact['email_address']), function () {
        return array(lang('Welcome to the Affiliate Program'), pg_tr_email(get_affiliate_welcome_screen()));
    });

    email(array(
        'to' => $contact['email_address'],
        'bcc' => AFFILIATE_EMAIL_ADDRESS,
        'from_name' => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject' => $subject,
        'format' => 'html',
        'body' => $body));

    pg_announce('affiliate.approved', pg_affiliate_approved_event($contact_id, $affiliate_code, (string) $contact['affiliate_name']));

    return array('affiliate_code' => $affiliate_code, 'email_address' => (string) $contact['email_address']);
}

/**
 * The columns outside a contact group's own rows that name it: the site
 * settings' registration, membership and affiliate group, a custom form's
 * group and its two alternative pages' group, a product's group. 0 means
 * none in each. tests/contact_group_form_test.php lays the list against
 * every *contact_group_id column of the install schema.
 *
 * @return array table => columns
 */
function pg_contact_group_reference_columns()
{
    return array(
        'config' => array('registration_contact_group_id', 'membership_contact_group_id', 'affiliate_contact_group_id'),
        'custom_form_pages' => array('contact_group_id', 'confirmation_alternative_page_contact_group_id', 'return_alternative_page_contact_group_id'),
        'products' => array('contact_group_id'),
    );
}

/**
 * The columns that name a contact group only in rows of one kind: a
 * "joined a contact group" campaign profile and an offer's "The customer is
 * in the contact group" condition. 0 there is no group: the profile hears
 * no join and the condition is never met. Pure.
 *
 * @return array[] table, column, kind_column, kind
 */
function pg_contact_group_kind_reference_rows()
{
    return array(
        array('table' => 'email_campaign_profiles', 'column' => 'action_item_id', 'kind_column' => 'action', 'kind' => 'contact_group_joined'),
        array('table' => 'offer_conditions', 'column' => 'int_value', 'kind_column' => 'type', 'kind' => 'contact group'),
    );
}

/**
 * Sets every reference to a deleted contact group back to none. Left in
 * place, sign-ups and purchases were linked to an id no group has, and a
 * server that hands the freed id to the next group (InnoDB before MySQL 8)
 * gave that new group the old group's sign-ups, buyers and settings.
 *
 * @param int $id  The deleted group
 * @return bool  false when a query failed
 */
function pg_contact_group_release_references($id)
{
    $id = (int) $id;

    if ($id < 1) {
        return true;
    }

    foreach (pg_contact_group_reference_columns() as $table => $columns) {
        foreach ($columns as $column) {
            if (db_q('UPDATE `' . $table . '` SET `' . $column . '` = 0 WHERE `' . $column . '` = ?', array($id)) === false) {
                return false;
            }
        }
    }

    // The campaign profiles and offer conditions that name it by their kind;
    // a table an older site has not created yet is skipped.
    foreach (pg_contact_group_kind_reference_rows() as $row) {
        if (!pg_schema_has($row['table'])) {
            continue;
        }

        if (db_q('UPDATE `' . $row['table'] . '` SET `' . $row['column'] . '` = 0 WHERE (`' . $row['column'] . '` = ?) AND (`' . $row['kind_column'] . '` = ?)', array($id, $row['kind'])) === false) {
            return false;
        }
    }

    return true;
}

/**
 * Deletes a contact group with what hangs on it, as the group's screen and
 * the Site API do it: its members' links, the accounts it was given to, the
 * members' choices kept for it, the campaigns' record of having gone to it
 * (e-mail and SMS), a half-done recompute's state, its minimum order value,
 * and the settings, forms and products that named it. Whether it may go
 * (no contact a hand put in) is the caller's check.
 *
 * @param int $id
 * @return bool false when a query failed
 */
function pg_contact_group_delete($id)
{
    $id = (int) $id;

    if ($id < 1) {
        return false;
    }

    $tables = array(
        'contact_groups'                      => 'id',
        'contacts_contact_groups_xref'        => 'contact_group_id',
        'users_contact_groups_xref'           => 'contact_group_id',
        'opt_in'                              => 'contact_group_id',
        'contact_groups_email_campaigns_xref' => 'contact_group_id',
    );

    // Its SMS campaign rows, once the upgrade has created the table.
    if (pg_schema_has('contact_groups_sms_campaigns_xref')) {
        $tables['contact_groups_sms_campaigns_xref'] = 'contact_group_id';
    }

    foreach ($tables as $table => $column) {
        if (db_q('DELETE FROM `' . $table . '` WHERE `' . $column . '` = ?', array($id)) === false) {
            return false;
        }
    }

    // A recompute left half way keeps its state in a file.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/audiences.php');

    if (pg_audience_ready()) {
        pg_audience_state_write($id, null);
    }

    // Its minimum order value goes with it: a group that is later given the
    // same id must not inherit it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/minimum_order.php');
    pg_minimum_order_save($id, 0);

    return pg_contact_group_release_references($id);
}

/**
 * What a members change of a contact group actually does: the contacts not
 * yet in the group are put in, the ones in it are taken out, and anything
 * else is already as asked. Pure.
 *
 * @param int[] $add
 * @param int[] $remove
 * @param int[] $members of the two lists, the ones in the group now
 * @return array add, remove
 */
function pg_contact_group_member_changes($add, $remove, $members)
{
    return array(
        'add'    => array_values(array_diff($add, $members)),
        'remove' => array_values(array_intersect($remove, $members)),
    );
}

/**
 * The opt_in value a members change writes (1 or 0), or null when it writes
 * none. The choice is the group's own e-mail, so a group without
 * subscription has none to record; and it is written only for the contacts
 * put in, so a change that only takes out ignores it. Pure.
 *
 * @param mixed $opt_in       the choice given, null for none
 * @param int   $subscription contact_groups.email_subscription
 * @param int[] $add
 * @return int|null
 */
function pg_contact_group_opt_in_choice($opt_in, $subscription, $add)
{
    if (($opt_in === null) || ((int) $subscription !== 1) || empty($add)) {
        return null;
    }

    return $opt_in ? 1 : 0;
}

/**
 * Whether contacts may be put into a group and taken out of it, for the Site
 * API (POST /contact-groups/{id}/members) and a change proposed in the
 * Workspace. Contacts to put in have to exist; below the manager role only a
 * contact the person already reaches through one of their groups counts as
 * existing, as on the contact screen, so none is pulled into reach this way.
 * Whether the person reaches the group, and that it is filled by hand, is
 * the caller's check.
 *
 * @param array $user   id, role
 * @param int   $id     the group
 * @param int[] $add    distinct contact ids
 * @param int[] $remove
 * @return array error ('' when they may), field, changes (pg_contact_group_member_changes())
 */
function pg_contact_group_members_check($user, $id, $add, $remove)
{
    $refuse = function ($error, $field = null) {
        return array('error' => $error, 'field' => $field, 'changes' => array('add' => array(), 'remove' => array()));
    };

    if (empty($add) && empty($remove)) {
        return $refuse(lang('Send the contact ids to add, to remove, or both.'));
    }

    if (array_intersect($add, $remove)) {
        return $refuse(lang('A contact cannot be added to and removed from a group in the same call.'), 'remove');
    }

    if (!empty($add)) {
        $reach = ((int) $user['role'] < 3) ? '' : ' AND ' . pg_contact_owner_sql((int) $user['id'], 'contacts.id');
        $missing = array_diff($add, array_map('intval', (array) db_values("SELECT id FROM contacts WHERE id IN (" . implode(',', array_map('intval', $add)) . ")" . $reach)));

        if (!empty($missing)) {
            return $refuse(lang(array('string' => 'There is no contact with the id {var:1}.', 'vars' => array(reset($missing)))), 'add');
        }
    }

    $members = array_map('intval', (array) db_values("SELECT DISTINCT contact_id FROM contacts_contact_groups_xref
        WHERE contact_group_id = '" . (int) $id . "' AND contact_id IN (" . implode(',', array_map('intval', array_merge($add, $remove))) . ")"));

    return array('error' => '', 'field' => null, 'changes' => pg_contact_group_member_changes($add, $remove, $members));
}

/**
 * Writes a members change, with the choice for the group's e-mail, and
 * announces who actually moved. Taking a contact out keeps its opt-in row,
 * as the contact screen does.
 *
 * @param array    $group   the contact_groups row: id, name
 * @param array    $changes add, remove (pg_contact_group_member_changes())
 * @param int[]    $add     the contacts the choice is written for
 * @param int|null $opt_in  pg_contact_group_opt_in_choice()
 * @return bool false when a query failed
 */
function pg_contact_group_members_write($group, $changes, $add, $opt_in)
{
    $id = (int) $group['id'];
    $rows = function ($ids, $more = '') use ($id) {
        return implode(', ', array_map(function ($contact_id) use ($id, $more) {
            return "('" . (int) $contact_id . "', '" . $id . "'" . $more . ")";
        }, $ids));
    };
    $list = function ($ids) {
        return implode(',', array_map('intval', $ids));
    };

    if (!empty($changes['add'])
        && (db_q("INSERT INTO contacts_contact_groups_xref (contact_id, contact_group_id) VALUES " . $rows($changes['add'])) === false)) {
        return false;
    }

    if (!empty($changes['remove'])
        && (db_q("DELETE FROM contacts_contact_groups_xref WHERE contact_group_id = ? AND contact_id IN (" . $list($changes['remove']) . ")", array($id)) === false)) {
        return false;
    }

    if (($opt_in !== null) && ((db_q("DELETE FROM opt_in WHERE contact_group_id = ? AND contact_id IN (" . $list($add) . ")", array($id)) === false)
        || (db_q("INSERT INTO opt_in (contact_id, contact_group_id, opt_in) VALUES " . $rows($add, ", '" . (int) $opt_in . "'")) === false))) {
        return false;
    }

    pg_announce_contact_group_members($id, $changes['add'], $changes['remove'], $group['name']);

    return true;
}
