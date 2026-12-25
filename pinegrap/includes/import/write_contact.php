<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The contact writer of the content import framework (includes/fn/
 * importers.php), used by the Shopify, Squarespace and Wix contacts files.
 *
 * - An address an existing contact holds is not written again: the item is
 *   skipped and named, the existing contact is left as it is but for a no
 *   to marketing e-mail in the row (pg_import_skipped_contact()).
 * - opt_in is what the export says the person accepted, and a consent log
 *   line (source "import") records it, granted or refused, as exported. Null
 *   where the export has no such column or it was left out: nobody was asked,
 *   so the contact starts not subscribed with the mark that says so
 *   (contact_unasked.php) and no line is written. An address that refused
 *   before (pg_marketing_refused_before()) comes in opted out, with no line
 *   either, and is counted for the report.
 * - sms_opt_in is the same answer for marketing SMS: true, false, or null for
 *   none. The consent log is its only record (channel "sms"), so it needs a
 *   mobile number; the answers without one are counted for the report.
 * - Each tag is a contact group, found by name or made; a group filled by
 *   rules is skipped. The rows written are held and announced once a group
 *   at the end of each slice of the import run (pg_import_run()), as the
 *   contact importers announce theirs after the file.
 * - An item carrying its row's cells (data.columns, Wix's contacts file,
 *   whose headings no page lists) is read with the pairs of the import's
 *   plan step (contact_<part> => col_<n>).
 * - Undo deletes the contact as the contact list does, unless a record points
 *   at it or another contact was merged into it since: then it stays and the
 *   report names it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketing_refusal.php');

/**
 * The contacts columns an item may fill.
 *
 * @return string[]
 */
function pg_import_contact_columns()
{
    return array(
        'first_name', 'last_name', 'email_address', 'company', 'business_address_1', 'business_address_2',
        'business_city', 'business_state', 'business_country', 'business_zip_code', 'business_phone',
        'mobile_phone', 'description',
    );
}

/**
 * The column values of an item: known columns only, each cut to its
 * character column's length (none for a text column), an address that is
 * not one dropped. Pure.
 *
 * @param array             $data
 * @param array<string,int> $lengths pg_import_column_lengths() of contacts
 * @return array<string,string>
 */
function pg_import_contact_values($data, $lengths)
{
    $values = array();

    foreach (pg_import_contact_columns() as $column) {
        $value = trim((string) ($data[$column] ?? ''));
        $value = ($column === 'email_address') ? pg_email_one_spelling($value) : $value;
        $values[$column] = isset($lengths[$column]) ? mb_substr($value, 0, $lengths[$column]) : $value;
    }

    if (($values['email_address'] !== '') && !filter_var($values['email_address'], FILTER_VALIDATE_EMAIL)) {
        $values['email_address'] = '';
    }

    return $values;
}

/**
 * The pairs of contact part => column the import's plan step chose, from
 * its contact_<part> rows; unknown parts are dropped. Pure.
 *
 * @param array $mapping
 * @return array<string,string>
 */
function pg_import_contact_pairs($mapping)
{
    $parts = array_merge(pg_import_contact_columns(), array('opt_in', 'sms_opt_in', 'tags'));
    $pairs = array();

    foreach ((array) $mapping as $name => $column) {
        $part = (strpos((string) $name, 'contact_') === 0) ? substr((string) $name, 8) : '';

        if (in_array($part, $parts, true) && ((string) $column !== '')) {
            $pairs[$part] = (string) $column;
        }
    }

    return $pairs;
}

/**
 * The data of a contact item read from its row's cells with the pairs: the
 * columns, the address in lower case, the subscription status as opt_in
 * and the labels as tags (split at semicolons, else commas). A part with no
 * pair is empty, opt_in and sms_opt_in null. Pure.
 *
 * @param array<string,string> $columns col_<n> => cell
 * @param array<string,string> $pairs   part => col_<n>
 * @return array
 */
function pg_import_contact_from_columns($columns, $pairs)
{
    $cell = function ($part) use ($columns, $pairs) {
        return isset($pairs[$part]) ? trim((string) ($columns[$pairs[$part]] ?? '')) : '';
    };
    $data = array();

    foreach (pg_import_contact_columns() as $column) {
        $data[$column] = $cell($column);
    }

    $data['email_address'] = mb_strtolower(pg_email_address_pasted($data['email_address']));
    $data['opt_in'] = isset($pairs['opt_in']) ? pg_import_contact_subscribed($cell('opt_in')) : null;
    $data['opt_out'] = pg_import_contact_unsubscribed($cell('opt_in'));
    $data['sms_opt_in'] = pg_opt_in_answer($cell('sms_opt_in'));
    $labels = $cell('tags');
    $data['tags'] = array_values(array_unique(array_filter(array_map('trim', explode((strpos($labels, ';') !== false) ? ';' : ',', $labels)), 'strlen')));

    return $data;
}

/**
 * Whether a subscription status cell says the person subscribed: only
 * "Subscribed" (or yes, true, 1); unsubscribed, never subscribed, not set
 * and pending are no consent. Pure.
 *
 * @param string $cell
 * @return bool
 */
function pg_import_contact_subscribed($cell)
{
    return in_array(mb_strtolower(trim((string) $cell)), array('subscribed', 'yes', 'true', '1'), true);
}

/**
 * Whether a subscription cell says no: "Unsubscribed", no, false or 0. An
 * empty cell, never subscribed, not set and pending are no answer. Pure.
 *
 * @param string $cell
 * @return bool
 */
function pg_import_contact_unsubscribed($cell)
{
    return in_array(mb_strtolower(trim((string) $cell)), array('unsubscribed', 'no', 'false', '0'), true);
}

/**
 * The character lengths of the contacts columns, read once per request.
 *
 * @return array<string,int>
 */
function pg_import_contact_lengths()
{
    static $lengths = null;

    if ($lengths === null) {
        $lengths = pg_import_column_lengths(db_items("SHOW COLUMNS FROM contacts"));
    }

    return $lengths;
}

/**
 * Why the writer skips a contact item, '' when it writes it: a row naming
 * nobody, or an address an existing contact holds. The dry run asks it too.
 *
 * @param array $item
 * @return string
 */
function pg_import_precheck_contact($item)
{
    $values = pg_import_contact_values((array) ($item['data'] ?? array()), pg_import_contact_lengths());

    if (($values['email_address'] === '') && ($values['first_name'] === '') && ($values['last_name'] === '') && ($values['mobile_phone'] === '')) {
        return lang('The row names nobody.');
    }

    if (pg_contact_of_address($values['email_address']) > 0) {
        return lang('A contact with this e-mail address exists already.');
    }

    return '';
}

/**
 * Records the row's answer to marketing SMS for the contact just written.
 *
 * A yes needs a number a message can go to, read as an SMS campaign reads it
 * (the contact's country, else the site's). A no is kept for any number
 * written, since a refusal is found by every form the number can have. A yes
 * does not lift a no given before (pg_marketing_refused_before()): the
 * campaign then finds no yes for the new contact.
 *
 * @param bool|null            $answer     the row's sms_opt_in
 * @param array<string,string> $values     pg_import_contact_values()
 * @param int                  $contact_id
 * @return string '' when recorded or not answered, else why it was not kept:
 *                'no_number' or 'refused'
 */
function pg_import_contact_sms_record($answer, $values, $contact_id)
{
    if ($answer === null) {
        return '';
    }

    $phone = $values['mobile_phone'];

    if (($phone === '') || ($answer && (pg_sms_number($phone, $values['business_country']) === ''))) {
        return 'no_number';
    }

    if ($answer && pg_marketing_refused_before($values['email_address'], 'sms', true, pg_sms_number($phone, $values['business_country']))) {
        return 'refused';
    }

    pg_consent_log_record(array(
        'channel'    => 'sms',
        'purpose'    => 'marketing',
        'status'     => $answer ? 'granted' : 'refused',
        'source'     => 'import',
        'email'      => $values['email_address'],
        'contact_id' => (int) $contact_id,
        'ip'         => '',
        'user_agent' => '',
    ));

    return '';
}

/**
 * The contact group of a tag, made when no group has that name.
 *
 * @param string $name
 * @param int    $user_id
 * @return int
 */
function pg_import_contact_group($name, $user_id)
{
    $name = mb_substr(trim((string) $name), 0, 100);
    $id = (int) db_value("SELECT id FROM contact_groups WHERE name = '" . e($name) . "' ORDER BY id LIMIT 1");

    if ($id > 0) {
        return $id;
    }

    db("INSERT INTO contact_groups (name, description, email_subscription, email_subscription_type,
            created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
        VALUES ('" . e($name) . "', '', '0', 'open',
            '" . (int) $user_id . "', UNIX_TIMESTAMP(), '" . (int) $user_id . "', UNIX_TIMESTAMP())");

    return (int) mysqli_insert_id(db::$con);
}

/**
 * @param array $item
 * @param array $import
 * @return array{result:string,id:int,reason:string,counted?:string}
 */
function pg_import_write_contact($item, $import)
{
    $data = (array) ($item['data'] ?? array());

    if (isset($data['columns']) && is_array($data['columns'])) {
        $data = pg_import_contact_from_columns($data['columns'], pg_import_contact_pairs((array) ($import['mapping'] ?? array())));
        $item['data'] = $data;
    }

    $values = pg_import_contact_values($data, pg_import_contact_lengths());
    $user_id = (int) ($import['user_id'] ?? 0);
    $refusal = pg_import_precheck_contact($item);

    if ($refusal !== '') {
        return array('result' => 'skipped', 'id' => 0, 'reason' => $refusal);
    }

    $asked = isset($data['opt_in']);
    $opt_in = (!empty($data['opt_in']) && ($values['email_address'] !== '')) ? 1 : 0;
    // Asked before the contact is written, so it is never opted in meanwhile.
    $held = ($opt_in === 1) && pg_marketing_refused_before($values['email_address'], 'email', true);
    $opt_in = $held ? 0 : $opt_in;
    $sets = array();

    foreach ($values as $column => $value) {
        $sets[] = $column . " = '" . e($value) . "'";
    }

    db("INSERT INTO contacts SET " . implode(', ', $sets) . ",
        " . pg_contact_opt_in_sql($asked, true, $opt_in) . ",
        user = '" . $user_id . "',
        timestamp = UNIX_TIMESTAMP()");

    $contact_id = (int) mysqli_insert_id(db::$con);

    if ($contact_id <= 0) {
        return array('result' => 'failed', 'id' => 0, 'reason' => lang('The contact could not be saved.'));
    }

    // The answer the shop had, granted or refused, with the import as where
    // it came from; no address of this request is recorded for it. A yes that
    // was not taken is no new answer.
    if ($asked && !$held && ($values['email_address'] !== '') && function_exists('pg_consent_log_record')) {
        pg_consent_log_record(array(
            'channel'    => 'email',
            'purpose'    => 'marketing',
            'status'     => $opt_in ? 'granted' : 'refused',
            'source'     => 'import',
            'email'      => $values['email_address'],
            'contact_id' => $contact_id,
            'ip'         => '',
            'user_agent' => '',
        ));
    }

    $sms_answer = $data['sms_opt_in'] ?? null;
    $sms_lost = pg_import_contact_sms_record($sms_answer, $values, $contact_id);
    $joined = array();

    foreach ((array) ($data['tags'] ?? array()) as $tag) {
        $group_id = pg_import_contact_group($tag, $user_id);

        // A tag named as a group filled by rules is skipped: its rules
        // decide who is in it, and a hand row would stay there for good.
        if (($group_id > 0) && !pg_audience_group_is_dynamic($group_id)) {
            db("INSERT IGNORE INTO contacts_contact_groups_xref (contact_id, contact_group_id)
                VALUES ('" . $contact_id . "', '" . $group_id . "')");
            $joined[] = $group_id;
        }
    }

    pg_import_contact_joins_hold($contact_id, $joined);

    pg_audit_record_many('create', 'contacts', pg_audit_created_rows(array($contact_id)));

    return array(
        'result'  => 'made',
        'id'      => $contact_id,
        'reason'  => '',
        'counted' => trim(($held ? 'email_held ' : '') . (($sms_lost === 'refused') ? 'sms_held' : (($sms_lost === 'no_number') ? ($sms_answer ? 'sms_yes_lost' : 'sms_no_lost') : ''))),
    );
}

/**
 * What a skipped row still says: its no to marketing e-mail and its no to
 * marketing SMS.
 *
 * @param array $item
 * @param array $import
 * @return string the sentences for the report, '' when nothing changed
 */
function pg_import_skipped_contact($item, $import)
{
    return trim(pg_import_skipped_contact_email($item, $import) . ' ' . pg_import_skipped_contact_sms($item, $import));
}

/**
 * A skipped row's no to marketing SMS, recorded for the contacts of its
 * address and for the one an earlier import made of the same row, which may
 * have no address, while it still has the row's number (a row known by its
 * line alone can be somebody else's). As for e-mail it counts once, and a row
 * without a number says nothing: shops write "no" there for whoever was never
 * asked.
 *
 * @param array $item
 * @param array $import
 * @return string the sentence for the report, '' when nobody had said yes
 */
function pg_import_skipped_contact_sms($item, $import)
{
    $data = (array) ($item['data'] ?? array());

    if (isset($data['columns']) && is_array($data['columns'])) {
        $data = pg_import_contact_from_columns($data['columns'], pg_import_contact_pairs((array) ($import['mapping'] ?? array())));
    }

    $values = pg_import_contact_values($data, pg_import_contact_lengths());

    if ((($data['sms_opt_in'] ?? null) !== false) || ($values['mobile_phone'] === '') || !pg_consent_log_ready()) {
        return '';
    }

    $address = $values['email_address'];
    $made = pg_import_item_id(pg_import_related_ids($import), 'contact', trim((string) ($item['source_key'] ?? '')));
    $contact_ids = ($address !== '') ? array_map('intval', (array) db_values("SELECT id FROM contacts WHERE " . pg_email_address_sql('email_address', $address) . " ORDER BY id")) : array();
    $number = pg_sms_number($values['mobile_phone'], $values['business_country']);

    if (($made > 0) && !in_array($made, $contact_ids, true) && ($number !== '') && (pg_sms_contact_number($made) === $number)) {
        $contact_ids[] = $made;
    }

    if (!$contact_ids) {
        return '';
    }

    $token = pg_privacy_person_token($address);
    $person = "contact_id IN (" . implode(', ', $contact_ids) . ")" . (($token !== '') ? " OR person_token = '" . e($token) . "'" : '');

    if ((int) db_value("SELECT COUNT(*) FROM consent_log
        WHERE (" . $person . ") AND channel = 'sms' AND purpose = 'marketing' AND status = 'refused' AND source = 'import'") > 0) {
        return '';
    }

    $stopped = false;

    foreach ($contact_ids as $contact_id) {
        $current = pg_consent_log_current(pg_consent_log_rows(array('contact_id' => $contact_id)));
        $stopped = $stopped || (($current['sms:marketing']['status'] ?? '') === 'granted');
        pg_import_contact_sms_record(false, $values, $contact_id);
    }

    return $stopped ? lang('The file says no to marketing SMS, so the contact gets no more of them.') : '';
}

/**
 * A skipped row's no to marketing e-mail opts out the contacts of the
 * address, as Import Contacts and Import Users do, since the site would go on
 * mailing somebody who refused. It counts once: a no an import has recorded
 * for the address already is not news, so the same file uploaded again takes
 * nobody off who has subscribed since.
 *
 * @param array $item
 * @param array $import
 * @return string the sentence for the report, '' when nobody was opted out
 */
function pg_import_skipped_contact_email($item, $import)
{
    $data = (array) ($item['data'] ?? array());

    if (isset($data['columns']) && is_array($data['columns'])) {
        $data = pg_import_contact_from_columns($data['columns'], pg_import_contact_pairs((array) ($import['mapping'] ?? array())));
    }

    $address = pg_import_contact_values($data, pg_import_contact_lengths())['email_address'];

    if (empty($data['opt_out']) || ($address === '')) {
        return '';
    }

    $token = pg_privacy_person_token($address);

    if (($token !== '') && pg_consent_log_ready() && ((int) db_value("SELECT COUNT(*) FROM consent_log
        WHERE person_token = '" . e($token) . "' AND channel = 'email' AND purpose = 'marketing' AND status = 'refused' AND source = 'import'") > 0)) {
        return '';
    }

    $contact_id = pg_contact_of_address($address);

    if ($contact_id <= 0) {
        return '';
    }

    if (!function_exists('pg_contact_import_refuse_address')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');
    }

    $changed = pg_contact_import_refuse_address($address, 0, array());

    pg_consent_log_record(array(
        'channel'    => 'email',
        'purpose'    => 'marketing',
        'status'     => 'refused',
        'source'     => 'import',
        'email'      => $address,
        'contact_id' => $contact_id,
        'ip'         => '',
        'user_agent' => '',
    ));

    return $changed ? lang('The file says no to marketing e-mail, so the contact was opted out.') : '';
}

/**
 * The joins the writer wrote and the run has not announced yet: group id =>
 * contact ids, kept for the request.
 *
 * @return array
 */
function &pg_import_contact_joins_store()
{
    static $joins = array();

    return $joins;
}

/**
 * Holds a written contact's group rows for the announce at the end of the
 * run's slice (pg_import_contact_joins_announce()).
 *
 * @param int   $contact_id
 * @param int[] $group_ids
 * @return void
 */
function pg_import_contact_joins_hold($contact_id, array $group_ids)
{
    $joins = &pg_import_contact_joins_store();
    $joins = pg_contact_import_joins_add($joins, $contact_id, $group_ids);
}

/**
 * The held joins, emptying the hold.
 *
 * @return array group id => contact ids
 */
function pg_import_contact_joins_take()
{
    $joins = &pg_import_contact_joins_store();
    $taken = $joins;
    $joins = array();

    return $taken;
}

/**
 * Announces the held joins once a group, as the contact importers do after
 * the file: the members_changed webhook, contact_group.joined a contact and
 * the "joined a group" campaign profiles, which skip a contact who did not
 * accept marketing (its opt_in was written with the row).
 *
 * @return void
 */
function pg_import_contact_joins_announce()
{
    pg_contact_import_announce_joins(pg_import_contact_joins_take());
}

/**
 * Whether a contact is somebody's by now: a record of what they did or of
 * what staff keeps on them points at it (pg_contact_holders()), or another
 * contact was merged into it and lives on in it alone. What the software
 * writes about any contact by itself (mailings, flow runs, visits, scores)
 * does not count, or a file mailed once could never be taken back.
 *
 * @param int $contact_id
 * @return bool
 */
function pg_import_contact_in_use($contact_id)
{
    $by_itself = array('email_recipients', 'ws_flow_runs', 'whatsapp_outbox', 'lead_browsers', 'lead_visits', 'contact_journey', 'customer_rhythm');

    foreach (pg_contact_holders() as $key => $holder) {
        $table = $holder['table'] ?? $key;

        if (in_array($table, $by_itself, true) || !in_array($holder['merge'], array('move', 'one', 'survivor'), true) || !pg_schema_has($table)) {
            continue;
        }

        $where = $holder['column'] . " = '" . (int) $contact_id . "'";

        foreach ((array) ($holder['type'] ?? array()) as $column => $value) {
            $where .= " AND " . $column . " = '" . e($value) . "'";
        }

        if ((int) db_value("SELECT COUNT(*) FROM " . $table . " WHERE " . $where) > 0) {
            return true;
        }
    }

    return pg_audit_ready() && ((int) db_value("SELECT COUNT(*) FROM audit_log
        WHERE entity_type = 'contact' AND entity_id = '" . (int) $contact_id . "' AND action = 'merge'") > 0);
}

/**
 * Deletes an imported contact as the contact list does, unless it is in use
 * (pg_import_contact_in_use()).
 *
 * @param int $contact_id
 * @return true|array{kept:string}
 */
function pg_import_unwrite_contact($contact_id)
{
    $contact_id = (int) $contact_id;
    $row = db_item("SELECT id, first_name, last_name, company, email_address FROM contacts WHERE id = '" . $contact_id . "'");

    if (!$row) {
        return true;
    }

    if (pg_import_contact_in_use($contact_id)) {
        return array('kept' => pg_contact_heading_name($row));
    }

    $before = pg_audit_fetch_many('contacts', array($contact_id));

    db("DELETE FROM contacts WHERE id = '" . $contact_id . "'");
    db("DELETE FROM contacts_contact_groups_xref WHERE contact_id = '" . $contact_id . "'");
    db("DELETE FROM opt_in WHERE contact_id = '" . $contact_id . "'");

    pg_audit_record_many('delete', 'contacts', $before);
    pg_contact_left_behind($before);

    return true;
}
