<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Collection item revisions: one row in record_revisions (2026.11.0,
 * 11.0.123) for every save that changed an item of a collection form
 * (custom_form_pages.collection = 1). Records of other forms (enquiries,
 * applications, orders' product forms) get none.
 *
 * Like a page revision, a row records what was saved, never a draft, and a
 * restore is a new save with source 'restore'. A writer takes the item's
 * state before its save (pg_record_revision_before()) and hands it back
 * after (pg_record_revision_after()): a save that changed the field values
 * or the address name writes one row; one that only marked the item
 * complete or incomplete writes none. An item that has no row when its
 * first changing save comes (saved before the table arrived, or before its
 * form became a collection) is first recorded as it was stored, so the
 * state before the first change can still be brought back; there is no
 * migration backfill.
 *
 * A row keeps the values by field id as JSON (a file by its file_id only:
 * the file itself is never copied, so a restore whose file has gone since
 * brings no file back), the record's own columns as JSON, and the SHA-1 of
 * the values and the address name that tells two states apart.
 *
 * Retention is the page revisions' (pg_page_revisions_retention()): the
 * last `keep` revisions of an item are kept, and so is every revision
 * younger than `days` days. pg_record_revisions_trim() applies them after
 * each write; the general job (job.php) sweeps daily, removing the rows of
 * deleted items and forms as well: pg_submitted_form_delete() forgets its
 * record's rows, the other delete paths (a deleted form) leave them. Rows
 * go through pg_record_revisions_delete_where(), which takes the uploads
 * only they named (includes/fn/record_files.php).
 *
 * Recording never stops the save that caused it: the item is already
 * written when it runs, and a failed or oversized write is noted in the
 * error log.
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
 * The source labels a revision can carry: which path saved the item.
 *
 * edit: the panel's edit screen; restore: a revision loaded back and saved;
 * api: the external API; workspace: a change carried out in the Workspace;
 * designer: a field corrected in place in the Page Design Studio's Preview.
 */
define('PG_RECORD_REVISION_SOURCES', 'edit,restore,api,workspace,designer');

/**
 * The largest values_json (MEDIUMTEXT) and record_json (TEXT) in bytes.
 */
define('PG_RECORD_REVISION_VALUES_MAX', 16777215);
define('PG_RECORD_REVISION_RECORD_MAX', 65535);

/**
 * The daily sweep's state file (job.php).
 */
define('PG_RECORD_REVISIONS_SWEEP_STATE', 'record_revisions_sweep.json');

/**
 * True when the table is in the database (2026.11.0, 11.0.123) and
 * collections exist (11.0.43).
 *
 * @return bool
 */
function pg_record_revisions_ready()
{
    return pg_schema_has('record_revisions', 'source') && function_exists('pg_coll_ready') && pg_coll_ready();
}

/**
 * Drops the revisions held under the id of a record just created. The rows
 * of a deleted record stay until the daily sweep, and InnoDB on MySQL 5.7
 * sets AUTO_INCREMENT to MAX(id)+1 at server start: a new record could get
 * the id of the newest deleted one and show that record's History (Compare
 * and Load included), and the sweep would never see its rows as orphans.
 * Every INSERT into forms calls this right after reading the new id.
 *
 * @param int $form_id forms.id
 * @return int rows removed
 */
function pg_record_revisions_forget($form_id)
{
    $form_id = (int) $form_id;
    $removed = 0;

    // The uploads only these rows named go with them (record_files.php).
    if ($form_id > 0 && pg_schema_has('record_revisions', 'source')) {
        $removed = pg_record_revisions_delete_where("form_id = '" . $form_id . "'");
    }

    // Nor does a new record answer for a deleted one's old file names.
    pg_record_old_file_delete('form_id', $form_id);

    return $removed;
}

/**
 * The source labels, as a list.
 *
 * @return array<int,string>
 */
function pg_record_revision_sources()
{
    return explode(',', PG_RECORD_REVISION_SOURCES);
}

/**
 * A source label as the table takes it: a known label, 'edit' otherwise.
 *
 * @param string $source
 * @return string
 */
function pg_record_revision_source($source)
{
    $source = strtolower(trim((string) $source));

    return in_array($source, pg_record_revision_sources(), true) ? $source : 'edit';
}

/**
 * The values of an item by field id, from its form_data rows in id order: a
 * list per field, a file as array('file_id' => n). Empty values are left
 * out and a field left with none is dropped, so a save that writes a blank
 * row where there was no row (or the other way round) reads as unchanged.
 * Fields are sorted by id, so the same values always encode alike.
 *
 * @param array $rows form_data rows: form_field_id, data, file_id
 * @return array field id (string) => list
 */
function pg_record_revision_values($rows)
{
    $out = array();

    foreach ((array) $rows as $row) {
        $field_id = isset($row['form_field_id']) ? (int) $row['form_field_id'] : 0;

        if ($field_id <= 0) {
            continue;
        }

        $file_id = isset($row['file_id']) ? (int) $row['file_id'] : 0;
        $data    = isset($row['data']) ? (string) $row['data'] : '';

        if ($file_id > 0) {
            $value = array('file_id' => $file_id);
        } elseif ($data !== '') {
            $value = $data;
        } else {
            continue;
        }

        $out[(string) $field_id][] = $value;
    }

    ksort($out, SORT_NUMERIC);

    return $out;
}

/**
 * JSON as the table stores it.
 *
 * @param array $value
 * @return string
 */
function pg_record_revision_json($value)
{
    $json = json_encode($value ? $value : new stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    // A byte that is not UTF-8 (text stored before the database spoke
    // UTF-8) makes json_encode() fail for the whole array: the bad bytes
    // become '?' instead, so the item is never recorded as {}, which a
    // restore would empty every field from.
    if (!is_string($json) && $value) {
        $json = json_encode(pg_record_revision_utf8($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    return is_string($json) ? $json : '{}';
}

/**
 * Every string of a value made valid UTF-8, an invalid byte replaced.
 *
 * @param mixed $value
 * @return mixed
 */
function pg_record_revision_utf8($value)
{
    if (is_array($value)) {
        return array_map('pg_record_revision_utf8', $value);
    }

    return (is_string($value) && !mb_check_encoding($value, 'UTF-8')) ? mb_convert_encoding($value, 'UTF-8', 'UTF-8') : $value;
}

/**
 * The record's own columns a revision keeps: the address name (part of
 * what a restore brings back) and the complete flag (shown, not compared).
 *
 * @param array|null $row a forms row
 * @return array address_name, complete
 */
function pg_record_revision_record_fields($row)
{
    return array(
        'address_name' => is_array($row) && isset($row['address_name']) ? (string) $row['address_name'] : '',
        'complete'     => is_array($row) && !empty($row['complete']) ? 1 : 0,
    );
}

/**
 * LIKE patterns (before e()) that find a revision holding one of the values
 * as a whole value of a field, written as pg_record_revision_json() writes
 * it. The erasure uses them for an address an earlier revision held. Pure.
 *
 * @param array $values strings
 * @return array<int,string>
 */
function pg_record_revision_value_patterns(array $values)
{
    $out = array();

    foreach ($values as $value) {
        $value = (string) $value;
        $json  = ($value !== '') ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : false;

        if (is_string($json)) {
            $out[$value] = '%' . escape_like($json) . '%';
        }
    }

    return array_values($out);
}

/**
 * What tells two states of an item apart: the values and the address name.
 * The complete flag is left out, so a save that only marks the item
 * complete or incomplete writes no revision.
 *
 * @param string $values_json
 * @param string $address_name
 * @return string SHA-1
 */
function pg_record_revision_hash($values_json, $address_name)
{
    return sha1((string) $values_json . "\n" . (string) $address_name);
}

/**
 * Every string of a value with its line ends as LF. A browser sends a text
 * area with CR LF, a template, an import or the API writes LF: the same text.
 *
 * @param mixed $value
 * @return mixed
 */
function pg_record_revision_line_ends($value)
{
    if (is_array($value)) {
        return array_map('pg_record_revision_line_ends', $value);
    }

    return is_string($value) ? str_replace(array("\r\n", "\r"), "\n", $value) : $value;
}

/**
 * The hash a save is compared by: pg_record_revision_hash() with the line
 * ends alike, so a save that only turns LF into CR LF changes nothing.
 *
 * @param string $values_json
 * @param string $address_name
 * @return string SHA-1
 */
function pg_record_revision_state_hash($values_json, $address_name)
{
    return pg_record_revision_hash(
        pg_record_revision_json(pg_record_revision_line_ends(pg_record_revision_decode($values_json))),
        $address_name);
}

/**
 * What a save writes, from the hashes around it. An item that has rows
 * gets one when the new state differs from the newest row. One without
 * rows is first recorded as it was before the save (the seed), then the
 * new state, but only when the save changed it: an unchanged save of an
 * item without history writes nothing, and nor does one whose state before
 * is not known.
 *
 * @param string|null $latest_hash the newest row's hash, null when none
 * @param string|null $before_hash the state before the save, null when unknown
 * @param string      $after_hash  the state after the save
 * @return array seed, write (bool each)
 */
function pg_record_revision_plan($latest_hash, $before_hash, $after_hash)
{
    if ($latest_hash !== null) {
        return array('seed' => false, 'write' => ((string) $latest_hash !== (string) $after_hash));
    }

    $changed = ($before_hash !== null) && ((string) $before_hash !== (string) $after_hash);

    return array('seed' => $changed, 'write' => $changed);
}

/**
 * Whether a revision fits its columns: values_json in a MEDIUMTEXT,
 * record_json in a TEXT. A larger one is skipped and logged.
 *
 * @param string $values_json
 * @param string $record_json
 * @return bool
 */
function pg_record_revision_fits($values_json, $record_json)
{
    return strlen((string) $values_json) <= PG_RECORD_REVISION_VALUES_MAX
        && strlen((string) $record_json) <= PG_RECORD_REVISION_RECORD_MAX;
}

/**
 * An item as it is stored now, if it is an item of a collection: its form,
 * values, record columns, hash, and who saved it last and when. Null when
 * the table is not there, the record is gone or its form is no collection.
 *
 * @param int $form_id forms.id
 * @return array|null form_id, page_id, values_json, record_json, hash, user_id, created_at
 */
function pg_record_revision_snapshot($form_id)
{
    $form_id = (int) $form_id;

    if ($form_id <= 0 || !pg_record_revisions_ready()) {
        return null;
    }

    $row = db_item(
        "SELECT
            forms.page_id, forms.address_name, forms.complete, forms.user_id,
            forms.last_modified_user_id, forms.submitted_timestamp, forms.last_modified_timestamp,
            custom_form_pages.collection
         FROM forms
         LEFT JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id
         WHERE forms.id = '$form_id'
         LIMIT 1");

    if (!$row || (int) $row['collection'] !== 1) {
        return null;
    }

    $values = pg_record_revision_values(db_items(
        "SELECT form_field_id, data, file_id
         FROM form_data
         WHERE form_id = '$form_id'
         ORDER BY id ASC"));

    $record      = pg_record_revision_record_fields($row);
    $values_json = pg_record_revision_json($values);
    $user_id     = (int) $row['last_modified_user_id'] > 0 ? (int) $row['last_modified_user_id'] : (int) $row['user_id'];
    $created_at  = (int) $row['last_modified_timestamp'] > 0 ? (int) $row['last_modified_timestamp'] : (int) $row['submitted_timestamp'];

    return array(
        'form_id'     => $form_id,
        'page_id'     => (int) $row['page_id'],
        'values_json' => $values_json,
        'record_json' => pg_record_revision_json($record),
        'hash'        => pg_record_revision_hash($values_json, $record['address_name']),
        'user_id'     => $user_id,
        'created_at'  => ($created_at > 0) ? $created_at : time(),
    );
}

/**
 * The item's state before a save, for pg_record_revision_after(). Null for
 * a record that gets no revisions, which makes the after call a no-op.
 *
 * @param int $form_id forms.id
 * @return array|null
 */
function pg_record_revision_before($form_id)
{
    return pg_record_revision_snapshot($form_id);
}

/**
 * Records an item after a save: the seed first when it has no row and the
 * save changed it, then the new state when it differs from the newest row.
 * Returns the new revision number, or 0 when nothing was written.
 *
 * @param int        $form_id forms.id
 * @param array|null $before  pg_record_revision_before(), taken before the save
 * @param string     $source  pg_record_revision_sources()
 * @param int        $user_id who saved
 * @return int
 */
function pg_record_revision_after($form_id, $before, $source, $user_id)
{
    // Every save that changes a record's answers ends here, also for a form
    // that keeps no revisions: its application entry follows the answers.
    if (function_exists('pg_application_entry_recheck')) {
        pg_application_entry_recheck($form_id);
    }

    if (!is_array($before)) {
        return 0;
    }

    $after = pg_record_revision_snapshot($form_id);

    if ($after === null) {
        return 0;
    }

    $form_id = (int) $after['form_id'];

    // Taken off the site by this save: the name it was found under is kept
    // (includes/fn/record_old_address.php).
    $record_before = json_decode((string) $before['record_json'], true);
    $record_after  = json_decode((string) $after['record_json'], true);

    if (function_exists('pg_record_old_address_taken_off')
        && pg_record_old_address_leaves($record_before, $record_after)) {
        pg_record_old_address_taken_off($form_id, (int) $before['page_id'], (string) $record_before['address_name']);
    }

    $latest = db_item(
        "SELECT values_json, record_json
         FROM record_revisions
         WHERE form_id = '$form_id'
         ORDER BY revision_no DESC
         LIMIT 1");

    $latest_hash = null;

    if ($latest) {
        $record_latest = json_decode((string) $latest['record_json'], true);
        $latest_hash   = pg_record_revision_state_hash($latest['values_json'], $record_latest['address_name'] ?? '');
    }

    $plan = pg_record_revision_plan(
        $latest_hash,
        pg_record_revision_state_hash($before['values_json'], $record_before['address_name'] ?? ''),
        pg_record_revision_state_hash($after['values_json'], $record_after['address_name'] ?? ''));

    if ($plan['seed']) {
        pg_record_revision_insert($before, 'edit', (int) $before['user_id'], (int) $before['created_at'], true);
    }

    if (!$plan['write']) {
        return 0;
    }

    $revision_no = pg_record_revision_insert($after, pg_record_revision_source($source), (int) $user_id, time(), false);

    if ($revision_no > 0) {
        pg_record_revisions_trim($form_id);
    }

    return $revision_no;
}

/**
 * Writes one row. The number is taken in the INSERT itself, so two saves of
 * one item at the same moment cannot both read the same MAX(); the second
 * fails on the unique key or the first one's locks and is tried again by
 * the page revisions' rule (pg_page_revision_retry_delay()). For the seed
 * ($first) the number is 1 and a duplicate means another save wrote it.
 *
 * @param array  $state      pg_record_revision_snapshot()
 * @param string $source
 * @param int    $user_id
 * @param int    $created_at
 * @param bool   $first      true for the seed
 * @return int revision number, 0 when nothing was written
 */
function pg_record_revision_insert($state, $source, $user_id, $created_at, $first)
{
    $form_id = (int) $state['form_id'];

    if (!pg_record_revision_fits($state['values_json'], $state['record_json'])) {
        pg_record_revisions_log_failure('the revision of item ' . $form_id . ' is larger than its column; skipping it', false);

        return 0;
    }

    $number = $first ? "1" : "COALESCE(MAX(revision_no), 0) + 1";
    $from   = $first ? "" : " FROM record_revisions WHERE form_id = '$form_id'";
    $errno  = 0;

    for ($attempt = 1; ; $attempt++) {
        $ok = db_q(
            "INSERT INTO record_revisions
                (form_id, page_id, revision_no, values_json, record_json, values_hash, user_id, source, created_at)
             SELECT ?, ?, $number, ?, ?, ?, ?, ?, ?$from",
            array(
                (string) $form_id,
                (string) (int) $state['page_id'],
                (string) $state['values_json'],
                (string) $state['record_json'],
                (string) $state['hash'],
                (string) (int) $user_id,
                (string) $source,
                (string) (int) $created_at,
            ));

        if ($ok) {
            $revision_id = (int) mysqli_insert_id(db::$con);

            return $first ? 1 : (int) db_value("SELECT revision_no FROM record_revisions WHERE revision_id = '$revision_id' LIMIT 1");
        }

        $errno = mysqli_errno(db::$con);
        $delay = pg_page_revision_retry_delay($errno, $attempt, $first);

        if ($delay < 0) {
            break;
        }

        // A random share on top keeps two writers that collided from
        // meeting again on the next try.
        usleep($delay + mt_rand(0, $delay));
    }

    if (!($first && $errno === 1062)) {
        pg_record_revisions_log_failure('writing the revision of item ' . $form_id);
    }

    return 0;
}

/**
 * Put a failed or skipped write in the error log without ending the request.
 *
 * @param string $step
 * @param bool   $with_error true to add the database's last error
 * @return void
 */
function pg_record_revisions_log_failure($step, $with_error = true)
{
    if (!function_exists('pg_error_write') || !function_exists('pg_error_entry')) {
        return;
    }

    pg_error_write(pg_error_entry(
        'warning',
        'E_USER_WARNING',
        'Item revisions: ' . $step . ($with_error ? ' failed: ' . mysqli_error(db::$con) : ''),
        __FILE__,
        __LINE__,
        array()));
}

/**
 * Removes the expired revisions of one item, by the page revisions' rules
 * (pg_page_revisions_retention(), pg_page_revisions_expired()).
 *
 * @param int $form_id
 * @return int rows removed
 */
function pg_record_revisions_trim($form_id)
{
    $form_id = (int) $form_id;

    if ($form_id <= 0 || !pg_schema_has('record_revisions', 'source')) {
        return 0;
    }

    $retention = pg_page_revisions_retention();

    // Only the rows the count rule does not protect are read; what is left
    // is judged by age alone.
    $rows = db_items(
        "SELECT revision_id, created_at
         FROM record_revisions
         WHERE form_id = '$form_id'
         ORDER BY revision_no DESC
         LIMIT " . (int) $retention['keep'] . ", 1000");

    $expired = $rows ? pg_page_revisions_expired($rows, 0, $retention['days'], time()) : array();

    if (!$expired) {
        return 0;
    }

    // The uploads only the expired rows named go with them, else nobody
    // could reach them again (record_files.php).
    return pg_record_revisions_delete_where("revision_id IN (" . implode(',', array_map('intval', $expired)) . ")");
}

/**
 * Where the daily sweep keeps when it last finished.
 *
 * @return string
 */
function pg_record_revisions_sweep_file()
{
    return PG_FUNCTIONS_DIR . '/data/temp/' . PG_RECORD_REVISIONS_SWEEP_STATE;
}

/**
 * Whether the daily sweep is owed: it has not run in the last day.
 *
 * @return bool
 */
function pg_record_revisions_sweep_due()
{
    if (!pg_schema_has('record_revisions', 'source')) {
        return false;
    }

    $state = @json_decode((string) @file_get_contents(pg_record_revisions_sweep_file()), true);
    $done  = (is_array($state) && isset($state['done_at'])) ? (int) $state['done_at'] : 0;

    return $done < (time() - 86400);
}

/**
 * The items the daily sweep trims: more revisions than the count rule keeps
 * and one older than the age rule's cutoff. Revision numbers follow time,
 * so the oldest row is past the kept ones; an item whose rows past them are
 * all young has nothing to remove and is not picked, which would keep it
 * among the first 1,000 every day and leave the items after it untrimmed.
 *
 * @param int $keep   pg_page_revisions_retention()['keep']
 * @param int $cutoff rows created before this go
 * @return string SQL
 */
function pg_record_revisions_sweep_items_sql($keep, $cutoff)
{
    return "SELECT form_id
         FROM record_revisions
         GROUP BY form_id
         HAVING COUNT(*) > " . (int) $keep . " AND MIN(created_at) < " . (int) $cutoff . "
         LIMIT 1000";
}

/**
 * The daily pass (job.php): the rows of items and forms that no longer
 * exist go, then every item holding more revisions than the count rule
 * keeps is trimmed by the age rule. Writes the state file when through.
 *
 * @return array orphans, trimmed (rows removed), items (trimmed)
 */
function pg_record_revisions_sweep()
{
    $out = array('orphans' => 0, 'trimmed' => 0, 'items' => 0);

    if (!pg_schema_has('record_revisions', 'source')) {
        return $out;
    }

    // pg_submitted_form_delete() forgets its record's rows; an item's rows
    // outlive it on the other delete paths (a deleted form), and this is
    // where they go. The uploads only these rows named go with them
    // (record_files.php).
    $out['orphans'] += pg_record_revisions_delete_where(
        "NOT EXISTS (SELECT 1 FROM forms WHERE forms.id = record_revisions.form_id)", 5000);

    $out['orphans'] += pg_record_revisions_delete_where(
        "NOT EXISTS (SELECT 1 FROM custom_form_pages WHERE custom_form_pages.page_id = record_revisions.page_id)", 5000);

    $retention = pg_page_revisions_retention();

    $items = db_items(pg_record_revisions_sweep_items_sql($retention['keep'], time() - $retention['days'] * 86400));

    foreach ((array) $items as $row) {
        $removed = pg_record_revisions_trim((int) $row['form_id']);

        if ($removed > 0) {
            $out['trimmed'] += $removed;
            $out['items']++;
        }
    }

    @file_put_contents(pg_record_revisions_sweep_file(), json_encode(array('done_at' => time())), LOCK_EX);

    return $out;
}

/**
 * A stored values_json read back: field id (string) => list. Broken JSON,
 * a field id that is not a number and a lone value (not a list) are
 * handled, so a row written by hand cannot break the History section.
 *
 * @param string $values_json
 * @return array field id (string) => list
 */
function pg_record_revision_decode($values_json)
{
    $decoded = json_decode((string) $values_json, true);
    $out     = array();

    if (!is_array($decoded)) {
        return $out;
    }

    foreach ($decoded as $field_id => $list) {
        if (!ctype_digit((string) $field_id) || (int) $field_id <= 0) {
            continue;
        }

        $out[(string) (int) $field_id] = is_array($list) && !isset($list['file_id']) ? array_values($list) : array($list);
    }

    return $out;
}

/**
 * The field-by-field comparison of a revision with the current values, in
 * form order; information fields hold no value and are left out.
 *
 * @param array $fields   form_fields rows: id, label, type, wysiwyg
 * @param array $revision pg_record_revision_decode() of the revision
 * @param array $current  pg_record_revision_values() of the stored item
 * @return array list of field_id, label, type, revision, current, changed,
 *               rich (a rich-text area, whose values are HTML)
 */
function pg_record_revision_compare($fields, $revision, $current)
{
    $rows = array();

    foreach ((array) $fields as $field) {
        if ($field['type'] === 'information') {
            continue;
        }

        $id  = (string) (int) $field['id'];
        $old = isset($revision[$id]) ? $revision[$id] : array();
        $new = isset($current[$id]) ? $current[$id] : array();

        $rows[] = array(
            'field_id' => $id,
            'label'    => (string) $field['label'],
            'type'     => (string) $field['type'],
            'revision' => $old,
            'current'  => $new,
            'changed'  => (pg_record_revision_line_ends($old) !== pg_record_revision_line_ends($new)),
            'rich'     => ((string) $field['type'] === 'text area') && !empty($field['wysiwyg']),
        );
    }

    return $rows;
}

/**
 * The file id a field's value list holds, 0 when none.
 *
 * @param array $list
 * @return int
 */
function pg_record_revision_file_id($list)
{
    foreach ((array) $list as $value) {
        if (is_array($value) && !empty($value['file_id'])) {
            return (int) $value['file_id'];
        }
    }

    return 0;
}

/**
 * What restoring a revision does with each field: 'value' (the edit form is
 * filled with it), 'file' (the revision's file is pointed at again on save),
 * 'gone' (its file record has been deleted since: not restored), 'kept' (a
 * signature, never redrawn, or a revision without a file: the current one
 * stays), 'unchanged'.
 *
 * @param array $fields   form_fields rows: id, type
 * @param array $revision pg_record_revision_decode() of the revision
 * @param array $current  pg_record_revision_values() of the stored item
 * @param array $file_ids ids of the revision's files that still exist
 * @return array field id (string) => status
 */
function pg_record_revision_restore_plan($fields, $revision, $current, $file_ids)
{
    $existing = array_map('intval', (array) $file_ids);
    $plan     = array();

    foreach ((array) $fields as $field) {
        $id   = (string) (int) $field['id'];
        $type = (string) $field['type'];

        if ($type === 'information') {
            continue;
        }

        if ($type !== 'file upload' && $type !== 'signature') {
            $plan[$id] = 'value';
            continue;
        }

        $old = pg_record_revision_file_id(isset($revision[$id]) ? $revision[$id] : array());
        $new = pg_record_revision_file_id(isset($current[$id]) ? $current[$id] : array());

        if ($old === $new) {
            $plan[$id] = 'unchanged';
        } elseif ($type === 'signature' || $old === 0) {
            $plan[$id] = 'kept';
        } else {
            $plan[$id] = in_array($old, $existing, true) ? 'file' : 'gone';
        }
    }

    return $plan;
}

/**
 * A revision's value as the edit form takes it: one value as text, several
 * as a list (a check box or multiple pick list), none (or a file) as ''.
 *
 * @param array $list
 * @return string|array
 */
function pg_record_revision_form_value($list)
{
    $values = array();

    foreach ((array) $list as $value) {
        if (!is_array($value)) {
            $values[] = (string) $value;
        }
    }

    if (count($values) > 1) {
        return $values;
    }

    return $values ? $values[0] : '';
}

/**
 * The text the History section shows for a value: white space folded,
 * several values joined, a file by its name (by its id when its record is
 * gone), cut at 300 characters. A rich-text value is HTML: its tags are
 * dropped and its entities read. Any other value is text as typed, so
 * "Ali <ali@example.com>" keeps its address.
 *
 * @param array $list
 * @param array $file_names file id => name
 * @param bool  $rich       true for the values of a rich-text area
 * @return string plain text, to be escaped where printed
 */
function pg_record_revision_value_text($list, $file_names, $rich = false, $max = 300)
{
    $parts = array();

    foreach ((array) $list as $value) {
        if (is_array($value)) {
            $file_id = isset($value['file_id']) ? (int) $value['file_id'] : 0;
            $parts[] = isset($file_names[$file_id]) ? (string) $file_names[$file_id] : '#' . $file_id;
            continue;
        }

        $text = $rich ? html_entity_decode(strip_tags((string) $value), ENT_QUOTES, 'UTF-8') : (string) $value;
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($text !== '') {
            $parts[] = $text;
        }
    }

    $text = implode(', ', $parts);

    return (($max > 0) && (mb_strlen($text) > $max)) ? mb_substr($text, 0, $max) . '…' : $text;
}

/**
 * Two whole texts as Compare shows them side by side: a short one whole, of
 * long ones the part that differs with a little of what surrounds it. Cut at
 * their start, a line added at the end of an article read the same on both
 * sides. Pure.
 *
 * @param string $old
 * @param string $new
 * @return string[] the two excerpts
 */
function pg_record_revision_excerpts($old, $new)
{
    $texts = array((string) $old, (string) $new);

    if (((mb_strlen($texts[0]) <= 300) && (mb_strlen($texts[1]) <= 300)) || ($texts[0] === $texts[1])) {
        return array_map(function ($text) {
            return (mb_strlen($text) > 300) ? mb_substr($text, 0, 300) . '…' : $text;
        }, $texts);
    }

    // Whole characters both begin with, then both end with.
    $same = strspn($texts[0] ^ $texts[1], "\0");
    $head = mb_strlen(mb_strcut($texts[0], 0, $same, 'UTF-8'), 'UTF-8');
    $rest = array(mb_substr($texts[0], $head), mb_substr($texts[1], $head));
    $same = strspn(strrev($rest[0]) ^ strrev($rest[1]), "\0");

    // A tail that begins inside a character begins at the next one.
    while (($same > 0) && ((ord($rest[0][strlen($rest[0]) - $same]) & 0xC0) === 0x80)) {
        $same--;
    }

    $tail = ($same > 0) ? mb_strlen(substr($rest[0], -$same), 'UTF-8') : 0;
    $from = max(0, $head - 80);

    return array_map(function ($text) use ($from, $tail) {
        $end = min(mb_strlen($text), mb_strlen($text) - $tail + 80, $from + 1000);

        return (($from > 0) ? '…' : '') . mb_substr($text, $from, $end - $from) . (($end < mb_strlen($text)) ? '…' : '');
    }, $texts);
}

/**
 * The History section shows an item's revisions this many at a time, the
 * newest first.
 */
define('PG_RECORD_REVISION_HISTORY_ROWS', 50);

/**
 * Whether an item gets the History section: the table is there and the
 * item's form is a collection.
 *
 * @param int $page_id the item's form (forms.page_id)
 * @return bool
 */
function pg_record_revision_history_enabled($page_id)
{
    return pg_record_revisions_ready()
        && ((int) db_value("SELECT collection FROM custom_form_pages WHERE page_id = '" . (int) $page_id . "' LIMIT 1") === 1);
}

/**
 * One revision of an item, or null when the item has no such revision.
 *
 * @param int $form_id
 * @param int $revision_no
 * @return array|null revision_no, values_json, record_json, user_id, source, created_at
 */
function pg_record_revision_get($form_id, $revision_no)
{
    if ((int) $form_id <= 0 || (int) $revision_no <= 0 || !pg_schema_has('record_revisions', 'source')) {
        return null;
    }

    $row = db_item(
        "SELECT revision_no, values_json, record_json, user_id, source, created_at
         FROM record_revisions
         WHERE form_id = '" . (int) $form_id . "' AND revision_no = '" . (int) $revision_no . "'
         LIMIT 1");

    return $row ? $row : null;
}

/**
 * The fields a revision is compared and restored by, in form order.
 *
 * @param int $page_id
 * @return array form_fields rows: id, label, name, type, wysiwyg
 */
function pg_record_revision_form_fields($page_id)
{
    return (array) db_items(
        "SELECT id, label, name, type, wysiwyg
         FROM form_fields
         WHERE page_id = '" . (int) $page_id . "' AND type != 'information'
         ORDER BY sort_order");
}

/**
 * The item's values as they are stored now.
 *
 * @param int $form_id
 * @return array pg_record_revision_values()
 */
function pg_record_revision_current_values($form_id)
{
    return pg_record_revision_values(db_items(
        "SELECT form_field_id, data, file_id
         FROM form_data
         WHERE form_id = '" . (int) $form_id . "'
         ORDER BY id ASC"));
}

/**
 * The names of the files that still exist among some value lists.
 *
 * @param array $value_sets lists of pg_record_revision_values() arrays
 * @return array file id => name
 */
function pg_record_revision_file_names($value_sets)
{
    $ids = array();

    foreach ((array) $value_sets as $values) {
        foreach ((array) $values as $list) {
            $file_id = pg_record_revision_file_id($list);

            if ($file_id > 0) {
                $ids[$file_id] = $file_id;
            }
        }
    }

    $names = array();

    if ($ids) {
        foreach ((array) db_items("SELECT id, name FROM files WHERE id IN (" . implode(',', $ids) . ")") as $row) {
            $names[(int) $row['id']] = (string) $row['name'];
        }
    }

    return $names;
}

/**
 * How many fields a revision holds an answer for that the form no longer
 * has: nothing can show or restore those. Pure.
 *
 * @param array $fields form_fields rows: id
 * @param array $values pg_record_revision_decode() of the revision
 * @return int
 */
function pg_record_revision_removed_fields($fields, $values)
{
    $ids = array();

    foreach ((array) $fields as $field) {
        $ids[(string) (int) $field['id']] = true;
    }

    return count(array_filter(array_diff_key((array) $values, $ids)));
}

/**
 * The sentence for the answers of fields the form no longer has, '' for none.
 *
 * @param int $count pg_record_revision_removed_fields()
 * @return string
 */
function pg_record_revision_removed_fields_text($count)
{
    if ((int) $count < 1) {
        return '';
    }

    return lang(array('string' => 'This revision also holds answers to fields the form no longer has ({var:1}). They cannot be brought back.', 'vars' => array((int) $count)));
}

/**
 * Fills the edit form with a revision's values (fields the revision has no
 * value for are emptied; files and signatures are left to the save) and
 * returns what the screen says about the fields that are not filled.
 *
 * @param liveform $liveform
 * @param int      $form_id
 * @param int      $page_id
 * @param array    $revision pg_record_revision_get()
 * @param bool     $fill     false when the form already holds posted values
 * @return array list of notes (HTML, the labels escaped)
 */
function pg_record_revision_load($liveform, $form_id, $page_id, $revision, $fill)
{
    $fields   = pg_record_revision_form_fields($page_id);
    $values   = pg_record_revision_decode($revision['values_json']);
    $current  = pg_record_revision_current_values($form_id);
    $names    = pg_record_revision_file_names(array($values));
    $plan     = pg_record_revision_restore_plan($fields, $values, $current, array_keys($names));
    $notes    = array();

    foreach ($fields as $field) {
        $id     = (string) (int) $field['id'];
        $status = isset($plan[$id]) ? $plan[$id] : 'unchanged';
        $label  = ((string) $field['label'] !== '') ? (string) $field['label'] : (string) $field['name'];

        if ($status === 'value') {
            if (!$fill) {
                continue;
            }

            $value = pg_record_revision_form_value(isset($values[$id]) ? $values[$id] : array());

            if ($field['type'] === 'text area' && (int) $field['wysiwyg'] === 1 && is_string($value)) {
                $value = prepare_rich_text_editor_content_for_output(pg_sanitize_rich_text($value, 'editor'));
            }

            $liveform->assign_field_value($field['id'], prepare_form_data_for_output($value, $field['type'], false));
        } elseif ($status === 'file') {
            $notes[] = lang(array('string' => '{var:1}: the file of this revision comes back when you save.', 'vars' => array(h($label))));
        } elseif ($status === 'gone') {
            $notes[] = lang(array('string' => '{var:1}: not restored, the file of this revision has been deleted since.', 'vars' => array(h($label))));
        } elseif ($status === 'kept') {
            $notes[] = lang(array('string' => '{var:1}: not restored, the current value stays.', 'vars' => array(h($label))));
        }
    }

    $removed = pg_record_revision_removed_fields_text(pg_record_revision_removed_fields($fields, $values));

    if ($removed !== '') {
        $notes[] = $removed;
    }

    // A rows field's list goes to its rows editor, as far as its rows exist.
    $notes = array_merge($notes, pg_coll_rows_revision_load($liveform, $form_id, $page_id, $values, $fill));

    return $notes;
}

/**
 * On the save of a loaded revision: points the file fields back at the
 * revision's files that still exist, unless this save uploaded or removed
 * a file in that field itself. The current file is not deleted, since
 * newer revisions still refer to it.
 *
 * @param int   $form_id
 * @param int   $page_id
 * @param array $revision      pg_record_revision_get()
 * @param array $skip_field_ids fields whose file this save changed
 * @return void
 */
function pg_record_revision_restore_files($form_id, $page_id, $revision, $skip_field_ids)
{
    $form_id = (int) $form_id;
    $fields  = pg_record_revision_form_fields($page_id);
    $values  = pg_record_revision_decode($revision['values_json']);
    $names   = pg_record_revision_file_names(array($values));
    $current = pg_record_revision_current_values($form_id);
    $plan    = pg_record_revision_restore_plan($fields, $values, $current, array_keys($names));
    $skip    = array_map('strval', (array) $skip_field_ids);

    foreach ($fields as $field) {
        $id = (string) (int) $field['id'];

        if (!isset($plan[$id]) || $plan[$id] !== 'file' || in_array($id, $skip, true)) {
            continue;
        }

        $file_id = pg_record_revision_file_id($values[$id]);

        db("DELETE FROM form_data WHERE form_id = '$form_id' AND form_id != '0' AND form_field_id = '$id'");
        db_q(
            "INSERT INTO form_data (form_id, form_field_id, file_id, name) VALUES (?, ?, ?, ?)",
            array((string) $form_id, $id, (string) $file_id, (string) $field['name']));
        pg_record_old_file_replaced($form_id, $id, pg_record_revision_file_id($current[$id] ?? array()), $file_id);
    }
}

/**
 * The label of a revision's source: a noun, not the Edit and Restore button
 * labels, since it sits beside the Compare and Load buttons.
 *
 * @param string $source
 * @return string
 */
function pg_record_revision_source_label($source)
{
    switch (pg_record_revision_source($source)) {
        case 'restore':
            return lang('Restoration');
        case 'api':
            return lang('API');
        case 'workspace':
            return lang('Workspace');
        case 'designer':
            return lang('Page Design Studio');
        default:
            return lang('Edited');
    }
}

/**
 * One page of the History list. Pure.
 *
 * @param array $rows      revision rows, newest first, read with one over the page size
 * @param int   $before_no the number the page was asked below, 0 for the newest
 * @return array rows, older (the number the next page is below, 0 when there
 *               is none), newest (whether the list has newer rows to go back to)
 */
function pg_record_revision_history_page($rows, $before_no)
{
    list($shown, $more) = pg_page_revisions_page($rows, PG_RECORD_REVISION_HISTORY_ROWS);

    return array(
        'rows'   => $shown,
        'older'  => $more ? (int) $shown[count($shown) - 1]['revision_no'] : 0,
        'newest' => ((int) $before_no > 0),
    );
}

/**
 * The History section of an item's edit screen: its revisions (who, when,
 * source) with Compare and Load, and the comparison of one revision with
 * the current values when asked for. The address's history_before pages
 * back: only revisions below that number.
 *
 * @param int    $form_id
 * @param int    $page_id
 * @param int    $compare_no the revision to compare, 0 for none
 * @param string $send_to    the page the screen goes back to, '' for none
 * @return string HTML
 */
function pg_record_revision_history_markup($form_id, $page_id, $compare_no, $send_to)
{
    $form_id   = (int) $form_id;
    $before_no = is_scalar($_GET['history_before'] ?? null) ? max(0, (int) $_GET['history_before']) : 0;
    $rows    = db_items(
        "SELECT record_revisions.revision_no, record_revisions.source, record_revisions.created_at, record_revisions.user_id, user.user_username
         FROM record_revisions
         LEFT JOIN user ON user.user_id = record_revisions.user_id
         WHERE record_revisions.form_id = '$form_id'"
            . (($before_no > 0) ? " AND record_revisions.revision_no < '$before_no'" : '') . "
         ORDER BY record_revisions.revision_no DESC
         LIMIT " . (PG_RECORD_REVISION_HISTORY_ROWS + 1));
    $page    = pg_record_revision_history_page($rows, $before_no);
    $rows    = $page['rows'];

    $base = 'edit_submitted_form.php?id=' . $form_id . (($send_to !== '') ? '&send_to=' . urlencode($send_to) : '');
    $here = $base . (($before_no > 0) ? '&history_before=' . $before_no : '');
    $body = '';

    if (!$rows) {
        $body = '<p class="pg-text-2 mb-0">' . lang('No revisions yet. One is recorded with every save that changes this item.') . '</p>';
    } else {
        $list = '';
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

        foreach ($rows as $row) {
            $no   = (int) $row['revision_no'];
            $list .=
                '<tr' . (($no === (int) $compare_no) ? ' class="table-active"' : '') . '>
                    <td>' . $no . '</td>
                    <td>' . get_relative_time(array('timestamp' => (int) $row['created_at'])) . '</td>
                    <td>' . h(pg_submitted_form_person($row['user_id'], $row['user_username']) ?: '-') . '</td>
                    <td>' . h(pg_record_revision_source_label($row['source'])) . '</td>
                    <td class="text-end text-nowrap">
                        <a class="pg-button pg-button-ghost pg-button-sm" href="' . h($here . '&compare=' . $no) . '#history">' . lang('Compare') . '</a>
                        <a class="pg-button pg-button-quiet pg-button-sm" href="' . h($base . '&revision=' . $no) . '">' . lang('Load') . '</a>
                    </td>
                </tr>';
        }

        $body =
            '<div class="table-responsive">
                <table class="table pg-embedded-table fs-sm mb-0">
                    <thead><tr>
                        <th scope="col">' . lang('Revision') . '</th>
                        <th scope="col">' . lang('When') . '</th>
                        <th scope="col">' . lang('Who') . '</th>
                        <th scope="col">' . lang('Source') . '</th>
                        <th scope="col"><span class="visually-hidden">' . lang('Actions') . '</span></th>
                    </tr></thead>
                    <tbody>' . $list . '</tbody>
                </table>
            </div>';
    }

    $links = '';

    if ($page['newest']) {
        $links .= '<a class="pg-button pg-button-ghost pg-button-sm" href="' . h($base) . '#history">' . lang('Show the newest revisions') . '</a>';
    }

    if ($page['older'] > 0) {
        $links .= '<a class="pg-button pg-button-ghost pg-button-sm" href="' . h($base . '&history_before=' . $page['older']) . '#history">' . lang('Show older revisions') . '</a>';
    }

    if ($links !== '') {
        $body .= '<div class="d-flex flex-wrap gap-3 mt-5">' . $links . '</div>';
    }

    $revision = ((int) $compare_no > 0) ? pg_record_revision_get($form_id, $compare_no) : null;

    if ($revision) {
        $body .= pg_record_revision_compare_markup($form_id, $page_id, $revision, $base);
    }

    return
        '<div class="card pg-card my-7" id="history">
            <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('History') . '</h2>
            <div class="card-body">' . $body . '</div>
        </div>';
}

/**
 * The comparison of one revision with the current values, field by field,
 * changed fields marked.
 *
 * @param int    $form_id
 * @param int    $page_id
 * @param array  $revision pg_record_revision_get()
 * @param string $base     the screen's URL for this item
 * @return string HTML
 */
function pg_record_revision_compare_markup($form_id, $page_id, $revision, $base)
{
    $values  = pg_record_revision_decode($revision['values_json']);
    $current = pg_record_revision_current_values($form_id);
    $names   = pg_record_revision_file_names(array($values, $current));
    $record  = json_decode((string) $revision['record_json'], true);
    $now     = (string) db_value("SELECT address_name FROM forms WHERE id = '" . (int) $form_id . "' LIMIT 1");

    $fields  = pg_record_revision_form_fields($page_id);
    $removed = pg_record_revision_removed_fields_text(pg_record_revision_removed_fields($fields, $values));

    $rows = pg_record_revision_compare($fields, $values, $current);

    array_unshift($rows, array(
        'label'    => lang('Address Name'),
        'revision' => array((is_array($record) && isset($record['address_name'])) ? (string) $record['address_name'] : ''),
        'current'  => array($now),
        'changed'  => !(is_array($record) && isset($record['address_name']) && (string) $record['address_name'] === $now),
    ));

    $out = '';

    foreach ($rows as $row) {
        list($old, $new) = pg_record_revision_excerpts(
            pg_record_revision_value_text($row['revision'], $names, !empty($row['rich']), 0),
            pg_record_revision_value_text($row['current'], $names, !empty($row['rich']), 0));

        $out .=
            '<tr>
                <th scope="row" class="bg-transparent fw-medium align-middle">' . h($row['label']) . ($row['changed'] ? ' <span class="pg-pill pg-tone-amber">' . lang('Changed') . '</span>' : '') . '</th>
                <td' . ($row['changed'] ? ' class="fw-semibold"' : '') . '>' . (($old !== '') ? h($old) : '-') . '</td>
                <td>' . (($new !== '') ? h($new) : '-') . '</td>
            </tr>';
    }

    $no = (int) $revision['revision_no'];

    return
        '<h3 class="pg-title-status mt-7">' . lang(array('string' => 'Revision {var:1} compared with the current values', 'vars' => array($no))) . '</h3>
        <div class="table-responsive">
            <table class="table pg-embedded-table fs-sm mb-5">
                <thead><tr>
                    <th scope="col">' . lang('Field') . '</th>
                    <th scope="col">' . lang(array('string' => 'Revision {var:1}', 'vars' => array($no))) . '</th>
                    <th scope="col">' . lang('Current') . '</th>
                </tr></thead>
                <tbody>' . $out . '</tbody>
            </table>
        </div>
        ' . (($removed !== '') ? '<p class="pg-text-2">' . $removed . '</p>' : '') . '
        <a class="pg-button pg-button-quiet" href="' . h($base . '&revision=' . $no) . '">' . lang(array('string' => 'Load revision {var:1}', 'vars' => array($no))) . '</a>';
}

/**
 * The notice above a form filled with a revision: which one, that saving
 * restores it, and the fields it does not fill.
 *
 * @param array $revision pg_record_revision_get()
 * @param array $notes    pg_record_revision_load()
 * @return string HTML
 */
function pg_record_revision_loaded_notice($revision, $notes)
{
    $list = '';

    foreach ((array) $notes as $note) {
        $list .= '<li>' . $note . '</li>';
    }

    return
        '<div class="alert theme-primary" role="status">
            <p class="mb-0">' . lang(array('string' => 'Revision {var:1} is loaded into the form. Saving restores it; leaving without saving keeps the item as it is.', 'vars' => array((int) $revision['revision_no']))) . '</p>
            ' . (($list !== '') ? '<ul class="mb-0 mt-5">' . $list . '</ul>' : '') . '
        </div>';
}

/**
 * An item's revisions, newest first, for the external API's listing: who
 * saved each (their name when the account still exists), the source, the
 * record columns and the hash that tells it apart from the stored item.
 *
 * @param int $form_id
 * @param int $limit   rows to read
 * @param int $before  only revisions below this number, 0 for the newest
 * @return array rows: revision_no, record_json, values_hash, user_id, source, created_at, user_username
 */
function pg_record_revisions_list($form_id, $limit, $before)
{
    if ((int) $form_id <= 0 || !pg_schema_has('record_revisions', 'source')) {
        return array();
    }

    return (array) db_items(
        "SELECT record_revisions.revision_no, record_revisions.record_json, record_revisions.values_hash,
            record_revisions.user_id, record_revisions.source, record_revisions.created_at, user.user_username
         FROM record_revisions
         LEFT JOIN user ON user.user_id = record_revisions.user_id
         WHERE record_revisions.form_id = '" . (int) $form_id . "'"
            . (((int) $before > 0) ? " AND record_revisions.revision_no < '" . (int) $before . "'" : '') . "
         ORDER BY record_revisions.revision_no DESC
         LIMIT " . max(1, (int) $limit));
}

/**
 * The form_data rows a restore writes for the fields whose plan is 'value',
 * as the edit screen's save writes them (pg_submitted_form_save_value()):
 * one row per value, a date, date and time or time value keeping its type,
 * a rich-text area typed html; a field the revision holds no value for
 * gets one empty row, as an emptied field of the edit form does. Pure.
 *
 * @param array $fields   form_fields rows: id, name, type, wysiwyg
 * @param array $revision pg_record_revision_decode() of the revision
 * @param array $plan     pg_record_revision_restore_plan()
 * @return array field id (string) => list of data, type, name
 */
function pg_record_revision_restore_rows($fields, $revision, $plan)
{
    $out = array();

    foreach ((array) $fields as $field) {
        $id = (string) (int) $field['id'];

        if (!isset($plan[$id]) || $plan[$id] !== 'value') {
            continue;
        }

        $type = 'standard';

        if (in_array($field['type'], array('date', 'date and time', 'time'), true)) {
            $type = (string) $field['type'];
        } elseif ($field['type'] === 'text area' && (int) $field['wysiwyg'] === 1) {
            $type = 'html';
        }

        $values = array();

        foreach ((isset($revision[$id]) ? (array) $revision[$id] : array()) as $value) {
            if (!is_array($value)) {
                $values[] = (string) $value;
            }
        }

        if (!$values) {
            $values[] = '';
        }

        $out[$id] = array();

        foreach ($values as $value) {
            $out[$id][] = array('data' => $value, 'type' => $type, 'name' => (string) $field['name']);
        }
    }

    return $out;
}

/**
 * Writes a revision's values back into the item without the edit form: the
 * value fields as the revision holds them (a rich-text answer cleaned for
 * staff, as the screen's load does), then the files that still exist
 * (pg_record_revision_restore_files()). Signatures and files that are gone
 * stay as they are. The caller takes the state before and records the
 * revision after (source 'restore'), as the screen's save does.
 *
 * @param int   $form_id
 * @param int   $page_id
 * @param array $revision pg_record_revision_get()
 * @return array pg_record_revision_restore_plan(): field id => status
 */
function pg_record_revision_restore_values($form_id, $page_id, $revision)
{
    $form_id = (int) $form_id;
    $fields  = pg_record_revision_form_fields($page_id);
    $values  = pg_record_revision_decode($revision['values_json']);
    $names   = pg_record_revision_file_names(array($values));
    $plan    = pg_record_revision_restore_plan($fields, $values, pg_record_revision_current_values($form_id), array_keys($names));

    // A rows field is written by pg_coll_rows_revision_restore() below, from
    // the list stored now.
    $writes = pg_record_revision_restore_rows($fields, $values, $plan);

    foreach (pg_coll_rows_fields($page_id) as $rows_field_id => $rows_item) {
        if ($rows_item['spec']['ok']) {
            unset($writes[(string) (int) $rows_field_id]);
        }
    }

    foreach ($writes as $field_id => $rows) {
        db("DELETE FROM form_data WHERE form_id = '$form_id' AND form_id != '0' AND form_field_id = '" . (int) $field_id . "'");

        foreach ($rows as $row) {
            db_q(
                "INSERT INTO form_data (form_id, form_field_id, data, name, type) VALUES (?, ?, ?, ?, ?)",
                array(
                    (string) $form_id,
                    (string) (int) $field_id,
                    ($row['type'] === 'html') ? pg_sanitize_rich_text($row['data'], 'editor') : $row['data'],
                    $row['name'],
                    $row['type'],
                ));
        }
    }

    pg_record_revision_restore_files($form_id, $page_id, $revision, array());

    // A rows field keeps the revision's rows that still exist; the rows it
    // no longer lists are deleted, as the rows editor's save deletes them.
    pg_coll_rows_revision_restore($form_id, $page_id, $values);

    return $plan;
}
