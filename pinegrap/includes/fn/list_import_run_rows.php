<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What finishes the row an import of a list was cut off in
 * (list_import_run.php), for Import Contacts and Import Users: the contact
 * or account the row had already written is found again instead of written a
 * second time, one deleted meanwhile is not brought back, and what follows
 * it (groups, audit lines, announcements) is written once.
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
 * The newest records of the site as a run begins: what the run writes has a
 * higher number.
 *
 * @param string $kind one of pg_list_run_screens()
 * @return array
 */
function pg_list_run_marks($kind = 'contacts')
{
    if ($kind === 'key_codes') {
        return array('key_codes' => (int) db_value("SELECT MAX(id) FROM key_codes"));
    }

    // A submitted form is known by its reference code.
    if ($kind === 'submitted_forms') {
        return array();
    }

    // For the products on file before the import, which its own are not.
    if ($kind === 'products') {
        return array('products' => (int) db_value("SELECT MAX(id) FROM products"));
    }

    return array(
        'contacts' => (int) db_value("SELECT MAX(id) FROM contacts"),
        'users'    => (int) db_value("SELECT MAX(user_id) FROM user"),
    );
}

/**
 * The highest number a run is known to have written.
 *
 * @param array  $run
 * @param string $what contacts or users
 * @return int
 */
function pg_list_run_last(array $run, $what)
{
    return max((int) ($run['head']['marks'][$what] ?? 0), $run['totals'][$what] ? max(array_keys($run['totals'][$what])) : 0);
}

/**
 * Whether the contact or account that the row at hand wrote, or was about to
 * change, was deleted while the import stood still: the row is over then.
 *
 * @param array $run
 * @param int   $line
 * @return bool
 */
function pg_list_run_gone(array &$run, $line)
{
    $user = pg_list_run_was($run, array('=', 'users'));
    $made = pg_list_run_was($run, array('=', 'contacts'));
    $known = pg_list_run_was($run, array('=', 'doing'));

    if ($user && !db_value("SELECT user_id FROM user WHERE user_id = '" . (int) $user[2] . "'")) {
        return true;
    }

    if ($made && !db_value("SELECT id FROM contacts WHERE id = '" . (int) $made[2] . "'")) {
        return true;
    }

    if ($known && !db_value("SELECT id FROM contacts WHERE id = '" . (int) $known[2] . "'")) {
        pg_list_run_note($run, array('>', 'problems', array($line, lang('The contact of this row was deleted while the import stood still, so the row was not imported.'), true)));

        return true;
    }

    return false;
}

/**
 * The text values a row writes into its contact, by column, to know the
 * contact by. The affiliate code is not among them: the contact itself makes
 * it a taken one.
 *
 * @param array $row
 * @param array $column_names the column's place in the file => its name
 * @param array $columns      the headings
 * @param array $lengths      text columns of contacts => length
 * @return array
 */
function pg_list_run_contact_texts(array $row, array $column_names, array $columns, array $lengths)
{
    $texts = array();

    foreach ($column_names as $key => $column) {
        if (isset($lengths[$column]) && ($column !== 'affiliate_code')) {
            $texts[$column] = (string) pg_contact_import_value($column, $row[$key] ?? '', $lengths[$column], trim((string) $columns[$key]))['value'];
        }
    }

    return $texts;
}

/**
 * The contact an earlier try of the row at hand wrote: the one it noted, else
 * one newer than the run's last, of the same person and with the same
 * values, for a run cut off between the write and its note. A contact whose
 * audit line another request wrote is another import's or was made by hand. Asked by a run
 * that goes on until it writes a contact of its own; the rows before that one may be written
 * too when the server lost the end of the log.
 *
 * @param array $run
 * @param array $texts   pg_list_run_contact_texts()
 * @param int   $user_id who imports
 * @return int 0 for none: the row is to be written
 */
function pg_list_run_contact_made(array &$run, array $texts, $user_id)
{
    $made = pg_list_run_was($run, array('=', 'contacts'));

    if ($made) {
        return (int) $made[2];
    }

    if (!$texts) {
        return 0;
    }

    foreach (db_items(
        "SELECT id, " . implode(', ', array_keys($texts)) . "
        FROM contacts
        WHERE (id > '" . pg_list_run_last($run, 'contacts') . "') AND (user = '" . (int) $user_id . "')" . (pg_audit_ready() ? "
            AND (id NOT IN (
                SELECT entity_id FROM audit_log
                WHERE (entity_type = 'contact') AND (action = 'create') AND (entity_id > '" . pg_list_run_last($run, 'contacts') . "')
                    AND (request_id NOT IN ('" . implode("', '", array_map('escape', array_map('strval', array_keys($run['totals']['requests'])))) . "'))))" : '') . "
        ORDER BY id
        LIMIT 500") as $contact
    ) {
        if (array_map('strval', array_intersect_key($contact, $texts)) === $texts) {
            return (int) $contact['id'];
        }
    }

    return 0;
}

/**
 * The account an earlier try of the row at hand wrote: the one it noted, else
 * the newer one of the row's address that has no contact yet, for a run cut
 * off between the write and its note.
 *
 * @param array  $run
 * @param string $email_address
 * @param int    $user_id who imports
 * @return array|null user_id, user_username, user_contact
 */
function pg_list_run_user_made(array &$run, $email_address, $user_id)
{
    $made = pg_list_run_was($run, array('=', 'users'));
    $user = db_item(
        "SELECT user_id, user_username, user_contact
        FROM user
        WHERE " . ($made
            ? "user_id = '" . (int) $made[2] . "'"
            : "(user_id > '" . pg_list_run_last($run, 'users') . "') AND (user_user = '" . (int) $user_id . "') AND (COALESCE(user_contact, 0) = 0) AND (" . pg_email_address_sql('user_email', $email_address) . ")") . "
        ORDER BY user_id
        LIMIT 1");

    return $user ? $user : null;
}

/**
 * The rights an account was given before the import was cut off among them:
 * they are written again as a whole.
 *
 * @param int $user_id
 * @return void
 */
function pg_list_run_user_rights_undo($user_id)
{
    db("DELETE FROM aclfolder WHERE aclfolder_user = '" . (int) $user_id . "'");

    foreach (array('users_common_regions_xref', 'users_menus_xref', 'users_contact_groups_xref', 'users_calendars_xref', 'users_ad_regions_xref') as $table) {
        db("DELETE FROM " . $table . " WHERE user_id = '" . (int) $user_id . "'");
    }
}

/**
 * The ticked groups the row's contact is still to be put into.
 *
 * @param int   $contact_id
 * @param array $groups rows with an id
 * @param bool  $again  the contact is an earlier try's
 * @return array
 */
function pg_list_run_groups_left($contact_id, array $groups, $again)
{
    if (!$again) {
        return $groups;
    }

    $has = pg_list_run_groups($contact_id);

    return array_values(array_filter($groups, function ($group) use ($has) {
        return !in_array((int) $group['id'], $has, true);
    }));
}

/**
 * The groups of $group_ids whose list the row's contact has no answer for.
 *
 * @param int   $contact_id
 * @param array $group_ids
 * @param bool  $again the contact is an earlier try's
 * @return array
 */
function pg_list_run_lists_left($contact_id, array $group_ids, $again)
{
    return $again
        ? array_values(array_diff($group_ids, db_values("SELECT contact_group_id FROM opt_in WHERE contact_id = '" . (int) $contact_id . "'")))
        : $group_ids;
}

/**
 * Notes the contact on file that the row at hand is about to correct or to
 * put into groups, as it is now.
 *
 * @param array $run
 * @param int   $contact_id
 * @param bool  $corrects its values are written too
 * @return array|null what an earlier try of the row noted: 'contact' as the
 *                    audit trail reads it, 'groups' and 'audit', the trail's
 *                    last line then
 */
function pg_list_run_doing(array &$run, $contact_id, $corrects)
{
    $was = pg_list_run_was($run, array('=', 'doing', (int) $contact_id));

    if ($was) {
        return $was[3];
    }

    pg_list_run_note($run, array('=', 'doing', (int) $contact_id, array(
        'contact' => $corrects ? pg_audit_fetch('contacts', (int) $contact_id) : array(),
        'groups'  => pg_list_run_groups($contact_id),
        'audit'   => pg_list_run_audit_last(),
    )));

    return null;
}

/**
 * @param int $contact_id
 * @return array the ids of its groups
 */
function pg_list_run_groups($contact_id)
{
    return array_map('intval', db_values("SELECT contact_group_id FROM contacts_contact_groups_xref WHERE contact_id = '" . (int) $contact_id . "'"));
}

/**
 * @return int the last line of the audit trail
 */
function pg_list_run_audit_last()
{
    return pg_audit_ready() ? (int) db_value("SELECT MAX(id) FROM audit_log") : 0;
}

/**
 * Writes the audit lines of changed contacts that a try cut off after the
 * change did not come to.
 *
 * @param array $before contact id => its row before the change
 * @param int   $last   the trail's last line then
 * @return void
 */
function pg_list_run_audit_missing(array $before, $last)
{
    if (!$before || !pg_audit_ready()) {
        return;
    }

    $written = db_values(
        "SELECT entity_id FROM audit_log
        WHERE (id > '" . (int) $last . "') AND (entity_type = 'contact') AND (action = 'update') AND (entity_id IN (" . implode(',', array_map('intval', array_keys($before))) . "))");

    pg_audit_record_many('update', 'contacts', array_diff_key($before, array_flip($written)));
}

/**
 * Ends the update of a contact that an earlier try had begun: the contact
 * was compared with itself this time, so what depends on what it was before
 * is asked again from what that try noted.
 *
 * @param int        $contact_id
 * @param array      $written what pg_contact_import_update() answered
 * @param array      $begun   pg_list_run_doing()
 * @param bool       $refused the row says no to e-mail
 * @param int|string $user_id
 * @return array $written with what the contact was before the first try
 */
function pg_list_run_update_again($contact_id, array $written, array $begun, $refused, $user_id)
{
    $written['before'] = array_map('strval', array_intersect_key($begun['contact'], $written['before']));

    if (pg_email_given($written['before']['email_address'], $written['after']['email_address'])) {
        // As pg_contact_import_update() keeps it: an import is a bulk path,
        // which announces no answer.
        if (!$refused && pg_email_keep_opt_out($contact_id, $written['after']['email_address'], false, true, false)) {
            pg_consent_log_staff($contact_id, $written['after']['email_address'], false, array('source' => 'panel', 'announce' => false));
        }

        pg_email_move_waiting_mail($written['before']['email_address'], $written['after']['email_address']);
        $written['after'] = pg_contact_import_stored($contact_id);
    }

    pg_affiliate_codes_open_for($contact_id, $user_id);
    pg_list_run_audit_missing(array($contact_id => $begun['contact']), $begun['audit']);
    pg_contact_left_behind(array($contact_id => $begun['contact']));

    return $written;
}

/**
 * Opts out the other contacts of an address the row says no for
 * (pg_contact_import_refuse_address()), and counts them once when the row is
 * done over.
 *
 * @param array  $run
 * @param string $address
 * @param int    $contact_id the contact the row made, 0 for none
 * @return void
 */
function pg_list_run_refuse(array &$run, $address, $contact_id)
{
    if ((string) $address === '') {
        return;
    }

    $was = pg_list_run_was($run, array('=', 'refusing'));
    $unaudited = $run['totals']['audit'];

    if (!$was) {
        $on = array_map('intval', db_values("SELECT id FROM contacts WHERE (" . pg_email_address_sql('email_address', $address) . ") AND (id != '" . (int) $contact_id . "') AND (opt_in != 0)"));
        pg_list_run_note($run, array('=', 'refusing', $on, pg_list_run_audit_last()));
    }

    $refused = pg_contact_import_refuse_address($address, $contact_id, $unaudited);

    if ($was) {
        $before = array_diff_key(pg_audit_fetch_many('contacts', $was[2]), array_flip($unaudited));
        pg_list_run_audit_missing(array_map(function ($contact) {
            return array('opt_in' => '1') + $contact;
        }, $before), $was[3]);
        $refused = array_unique(array_merge($was[2], $refused));
    }

    foreach ($refused as $refused_id) {
        if (isset($run['totals']['contacts'][$refused_id])) {
            pg_list_run_note($run, array('-', 'opted_in', $refused_id));
        } else {
            pg_list_run_note($run, array('+', 'opted_out_on_file'));
        }
    }
}

/**
 * Writes the audit lines of the contacts created since the last time. A run
 * that goes on leaves out the ones that got theirs before it was cut off and
 * the ones deleted since.
 *
 * @param array $run
 * @return void
 */
function pg_list_run_audit(array &$run)
{
    $ids = $run['totals']['audit'];

    if (!$ids) {
        return;
    }

    if ($run['resumed'] && empty($run['audited']) && pg_audit_ready()) {
        $run['audited'] = true;
        $ids = db_values(
            "SELECT id FROM contacts
            WHERE (id IN (" . implode(',', array_map('intval', $ids)) . "))
                AND (id NOT IN (SELECT entity_id FROM audit_log WHERE (entity_type = 'contact') AND (action = 'create') AND (entity_id IN (" . implode(',', array_map('intval', $ids)) . "))))
            ORDER BY id");
    }

    pg_audit_record_many('create', 'contacts', pg_audit_created_rows($ids));
    pg_list_run_note($run, array('0', 'audit'));
}

/**
 * What a run owes the rows it has written, when it is given up or begun
 * again: their audit lines and the announcement of their joins.
 *
 * @param array $run its log open at the end, and 'totals'
 * @return void
 */
function pg_list_run_pay(array &$run)
{
    pg_list_run_audit($run);
    pg_list_run_announce($run);
}

/**
 * Announces the joins of the whole file, a group at a time
 * (pg_contact_import_announce_joins()). A group whose announcement was cut
 * off is not announced again, as its mails and flows would start twice.
 *
 * @param array $run
 * @return array the names of the groups that may not be announced whole
 */
function pg_list_run_announce(array &$run)
{
    $joins = array();
    $cut = array();

    foreach ($run['totals']['joins'] as $join) {
        foreach ($join[1] as $group_id) {
            $joins[(int) $group_id][(int) $join[0]] = (int) $join[0];
        }
    }

    foreach ($joins as $group_id => $contact_ids) {
        $state = $run['totals']['announced'][$group_id] ?? 0;

        if ($state === 0) {
            // Whoever left the group or the site while the import stood still
            // did not join it now.
            $contact_ids = $run['resumed']
                ? array_intersect($contact_ids, array_map('intval', db_values("SELECT contact_id FROM contacts_contact_groups_xref WHERE contact_group_id = '" . $group_id . "'")))
                : $contact_ids;

            pg_list_run_note($run, array('=', 'announced', $group_id, 1));
            pg_contact_import_announce_joins(array($group_id => array_values($contact_ids)));
            pg_list_run_note($run, array('=', 'announced', $group_id, 2));
        } elseif ($state === 1) {
            $cut[] = (string) db_value("SELECT name FROM contact_groups WHERE id = '" . $group_id . "'");
        }
    }

    return $cut;
}
