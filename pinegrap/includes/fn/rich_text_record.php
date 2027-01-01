<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which profile of pg_sanitize_rich_text() a submitted form's rich text is
 * printed through on the site: the staff's for a record the team wrote, the
 * visitor's for every other one.
 *
 * Loaded by the files that print a record, not with every request.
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
 * Whether a person manages the submitted forms of a custom form: a manager
 * and above, or a user with the forms right who may edit the folder that
 * decides about the form's page. Edit Submitted Form asks it of whoever is
 * signed in, the printed text of the one who sent a record and the one who
 * last wrote it.
 *
 * @param array $person      id, role, manage_forms
 * @param int   $page_id     the custom form page
 * @param int   $page_folder the folder the page sits in
 * @return bool
 */
function pg_submitted_forms_manager($person, $page_id, $page_folder)
{
    if ((int) $person['role'] < 3) {
        return true;
    }

    return !empty($person['manage_forms'])
        && pg_page_person_edit_access($page_id, $page_folder, (int) $person['id'], (int) $person['role']);
}

/**
 * The profile of one record: the staff's when the one who sent it and the
 * one who last wrote it are both of the team. Every path that makes a record
 * writes its sender as its last writer too, so a record without either is a
 * visitor's. One the Import screen made counts as sent by the team, who
 * chose the file and the form. Pure.
 *
 * @param int      $sender_id forms.user_id
 * @param int      $writer_id forms.last_modified_user_id, 0 for none
 * @param bool     $imported  the Import screen made this record
 * @param callable $is_team   function (int $user_id): bool
 * @return string 'staff' or 'visitor'
 */
function pg_record_rich_text_profile_of($sender_id, $writer_id, $imported, $is_team)
{
    $sent = $imported || (((int) $sender_id > 0) && call_user_func($is_team, (int) $sender_id));

    return ($sent && ((int) $writer_id > 0) && call_user_func($is_team, (int) $writer_id)) ? 'staff' : 'visitor';
}

/**
 * The profiles of several records, read with one query for the records and
 * one for the people not met before in this request. Whether a person is of
 * the team of a form is asked once; who sent and wrote a record is read
 * anew, because a request may save a record and then print it.
 *
 * @param int[] $form_ids forms.id
 * @return array forms.id => 'staff' or 'visitor'; a missing record is a visitor's
 */
function pg_record_rich_text_profiles($form_ids)
{
    static $people = array();
    static $team = array();

    $form_ids = array_values(array_unique(array_filter(array_map('intval', (array) $form_ids))));
    $profiles = array_fill_keys($form_ids, 'visitor');

    if (!$form_ids) {
        return $profiles;
    }

    // The import keeps a row for each record it made. A record sent after the
    // import ended is not one of them.
    $imported = pg_schema_has('import_items')
        ? "EXISTS (SELECT 1 FROM import_items
            INNER JOIN imports ON imports.id = import_items.import_id
            WHERE (import_items.kind = 'record') AND (import_items.item_id = forms.id)
                AND ((imports.finished_at = 0) OR (forms.submitted_timestamp <= imports.finished_at)))"
        : '0';

    $records = (array) db_items(
        "SELECT forms.id, forms.page_id, forms.user_id, forms.last_modified_user_id, page.page_folder, " . $imported . " AS imported
        FROM forms
        LEFT JOIN page ON page.page_id = forms.page_id
        WHERE forms.id IN (" . implode(',', $form_ids) . ")");

    $unknown = array();

    foreach ($records as $record) {
        foreach (array('user_id', 'last_modified_user_id') as $column) {
            $user_id = (int) $record[$column];

            if (($user_id > 0) && !array_key_exists($user_id, $people)) {
                $unknown[$user_id] = $user_id;
            }
        }
    }

    if ($unknown) {
        // An account that was deleted stays null: nobody of the team.
        $people += array_fill_keys($unknown, null);

        foreach ((array) db_items("SELECT user_id, user_role, user_manage_forms FROM user WHERE user_id IN (" . implode(',', $unknown) . ")") as $row) {
            $people[(int) $row['user_id']] = array(
                'id'           => (int) $row['user_id'],
                'role'         => (int) $row['user_role'],
                'manage_forms' => ((string) $row['user_manage_forms'] === 'yes'),
            );
        }
    }

    foreach ($records as $record) {
        $page_id = (int) $record['page_id'];
        $page_folder = (int) $record['page_folder'];

        $profiles[(int) $record['id']] = pg_record_rich_text_profile_of($record['user_id'], $record['last_modified_user_id'], !empty($record['imported']),
            function ($user_id) use (&$people, &$team, $page_id, $page_folder) {
                $key = $user_id . ' ' . $page_id;

                if (!isset($team[$key])) {
                    $team[$key] = ($people[$user_id] !== null) && pg_submitted_forms_manager($people[$user_id], $page_id, $page_folder);
                }

                return $team[$key];
            });
    }

    return $profiles;
}

/**
 * pg_record_rich_text_profiles() for one record.
 *
 * @param int $form_id forms.id
 * @return string 'staff' or 'visitor'
 */
function pg_record_rich_text_profile($form_id)
{
    $profiles = pg_record_rich_text_profiles(array($form_id));

    return $profiles[(int) $form_id] ?? 'visitor';
}

/**
 * The data rows of records (form_id, field_type, field_wysiwyg) with the
 * profile their rich text is printed through, rich_profile, for
 * pg_sw_index_form_data(). Nothing is read when no row holds rich text.
 *
 * @param array $data_rows
 * @return array
 */
function pg_record_rich_text_rows($data_rows)
{
    $rich = array();

    foreach ((array) $data_rows as $i => $row) {
        if (!empty($row['field_wysiwyg']) && ((string) $row['field_type'] === 'text area') && (trim((string) $row['data']) !== '')) {
            $rich[$i] = (int) $row['form_id'];
        }
    }

    if (!$rich) {
        return $data_rows;
    }

    $profiles = pg_record_rich_text_profiles($rich);

    foreach ($rich as $i => $form_id) {
        $data_rows[$i]['rich_profile'] = $profiles[$form_id] ?? 'visitor';
    }

    return $data_rows;
}

/**
 * A visitor's stored rich text as the visitor's filter leaves it, null when
 * it is that already. A text that holds only the mark an older filter put on
 * links inside the site is left: a signature may be bound to it. Pure.
 *
 * @param string $html
 * @return string|null
 */
function pg_rich_text_visitor_stored($html)
{
    $html = (string) $html;
    $mark = ' rel="nofollow ugc noopener"';
    $filtered = pg_sanitize_rich_text($html);

    if (($filtered === $html)
        || ((str_replace($mark, '', $filtered) === str_replace($mark, '', $html)) && (substr_count($html, $mark) >= substr_count($filtered, $mark)))) {
        return null;
    }

    return $filtered;
}

/**
 * Writes a record's rich text answers through the visitor's filter, for a
 * record that is being given to an account: its text was typed by whoever
 * sent it. Plain answers and the fields for office use stay as they are.
 *
 * @param int $form_id forms.id
 * @return bool false when an answer could not be read or written
 */
function pg_record_rich_text_given($form_id)
{
    $result = db_q(
        "SELECT form_data.id, form_data.data
        FROM form_data
        INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE (form_data.form_id = ?) AND (form_data.form_id != 0) AND (form_fields.office_use_only = 0)
            AND ((form_data.type = 'html') OR ((form_fields.type = 'text area') AND (form_fields.wysiwyg = 1)))",
        array((int) $form_id));

    if (!$result) {
        return false;
    }

    while ($row = mysqli_fetch_assoc($result)) {
        $filtered = pg_rich_text_visitor_stored($row['data']);

        if (($filtered !== null) && !db_q('UPDATE form_data SET data = ? WHERE id = ?', array($filtered, (int) $row['id']))) {
            return false;
        }
    }

    return true;
}

/**
 * Puts an account on a record that is there already, and filters its rich
 * text (pg_record_rich_text_given()) in the same transaction.
 *
 * @param int      $form_id forms.id
 * @param callable $claim   the UPDATE of forms.user_id: true when this request won it
 * @return bool whether the record has the account now
 */
function pg_record_give_claimed($form_id, $claim)
{
    if (db_q('START TRANSACTION') === false) {
        return false;
    }

    if (call_user_func($claim) && pg_record_rich_text_given($form_id) && (db_q('COMMIT') !== false)) {
        return true;
    }

    db_q('ROLLBACK');

    return false;
}
