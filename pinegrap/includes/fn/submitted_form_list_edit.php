<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The submitted forms list's quick edit (view_submitted_forms.php): the
 * values the submitted form screen (edit_submitted_form.php) changes for
 * the record itself, the status and the form editor, are fields, checked
 * and written as that screen does. The field values differ per custom form
 * and stay on the screen.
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

require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

/**
 * The quick edit fields: the status (the screen's Convert Complete and
 * Convert Incomplete buttons) and the form editor's username (empty for
 * none, at most 100 characters as on the screen). Pure but for lang().
 *
 * @return array field => definition
 */
function pg_submitted_form_quick_edit_columns()
{
    return array(
        'status' => array('type' => 'select', 'label' => lang('Status'), 'options' => array(
            '1' => lang('Complete'),
            '0' => lang('Incomplete'),
        )),
        'form_editor' => array('type' => 'text', 'label' => lang('Form Editor'), 'max' => 100),
    );
}

/**
 * The value a form's field opens with: the stored one. Pure.
 *
 * @param string $field a pg_submitted_form_quick_edit_columns() field
 * @param array  $record a record of the list's read
 * @return string
 */
function pg_submitted_form_quick_value($field, array $record)
{
    if ($field === 'status') {
        return !empty($record['complete']) ? '1' : '0';
    }

    if ($field === 'form_editor') {
        return (string) ($record['form_editor_username'] ?? '');
    }

    return '';
}

/**
 * Whether a value posted for a field differs from the stored one. A form
 * editor is a username, matched whatever its case (the screen's lookup
 * finds 'Ed' for 'ed'), so the same user typed in another case is no
 * change and writes no revision. Pure.
 *
 * @param string $field  a pg_submitted_form_quick_edit_columns() field
 * @param array  $record a record of the list's read
 * @param string $value  the posted value
 * @return bool
 */
function pg_submitted_form_quick_changed($field, array $record, $value)
{
    $stored = pg_submitted_form_quick_value($field, $record);

    if ($field === 'form_editor') {
        return mb_strtolower($stored, 'UTF-8') !== mb_strtolower((string) $value, 'UTF-8');
    }

    return $stored !== (string) $value;
}

/**
 * A list row with the quick edit attributes on its field cells. Pure.
 *
 * @param array $row        pg_submitted_form_list_row()
 * @param array $record     the record it was drawn from
 * @param array $quick_edit field => definition, empty for none
 * @return array the row
 */
function pg_submitted_form_quick_cells(array $row, array $record, array $quick_edit)
{
    foreach (array_keys($quick_edit) as $field) {
        if (isset($row['cells'][$field])) {
            $row['cells'][$field]['attributes'] = pg_list_edit_cell_attributes($quick_edit, $field, $row['id'], pg_submitted_form_quick_value($field, $record))
                + (array) ($row['cells'][$field]['attributes'] ?? array());
        }
    }

    return $row;
}

/**
 * Why a form cannot be completed: the first required field without a
 * stored value (a file for an upload field), as the screen's Complete
 * button checks; '' when every one is filled. Pure but for lang().
 *
 * @param array $fields form_fields rows (id, name, label, type, required)
 * @param array $stored form_field_id => stored value (file id for an upload)
 * @return string the message, '' when nothing is missing
 */
function pg_submitted_form_quick_missing(array $fields, array $stored)
{
    foreach ($fields as $field) {
        if (empty($field['required']) || (($field['type'] ?? '') === 'information')) {
            continue;
        }

        $value = $stored[(string) $field['id']] ?? '';

        if (trim((string) $value) !== '' && !((($field['type'] ?? '') === 'file upload') && ((int) $value <= 0))) {
            continue;
        }

        // Named as the screen names it: its label, else its field name.
        $caption = pg_submitted_form_field_caption($field);

        return ($caption !== '')
            ? lang(array('string' => '{var:1} is required.', 'vars' => $caption))
            : lang('A required field is empty.');
    }

    return '';
}

/**
 * The stored values of a form's fields, for pg_submitted_form_quick_missing():
 * the first value of a multi-value field, the file id for an upload whose
 * file is still in Files (the screen's Complete reads the file the same
 * way, so an upload whose file was deleted is missing).
 *
 * @param int $form_id
 * @param int $page_id the custom form
 * @return array array('fields' => form_fields rows, 'stored' => id => value)
 */
function pg_submitted_form_quick_stored_fields($form_id, $page_id)
{
    $fields = (array) db_items(
        "SELECT id, name, label, type, required
         FROM form_fields
         WHERE (page_id = '" . (int) $page_id . "') AND (type != 'information')
         ORDER BY sort_order");

    $stored = array();
    $result = db_q(
        "SELECT form_data.form_field_id, form_data.data, files.id AS file_id
         FROM form_data
         LEFT JOIN files ON form_data.file_id = files.id
         WHERE form_data.form_id = ?",
        array((string) (int) $form_id));

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $key = (string) $row['form_field_id'];
        $value = ((int) $row['file_id'] > 0) ? (string) (int) $row['file_id'] : trim((string) $row['data']);

        if (trim((string) ($stored[$key] ?? '')) === '') {
            $stored[$key] = $value;
        }
    }

    return array('fields' => $fields, 'stored' => $stored);
}

/**
 * What a record just completed sends, as the submitted form screen's
 * Complete button does: the custom form's e-mails and auto campaigns (for a
 * form with save for later) and its entry in the form's open application
 * programme.
 *
 * @param int $page_id    the custom form
 * @param int $form_id    forms.id
 * @param int $contact_id forms.contact_id
 */
function pg_submitted_form_completed_actions($page_id, $form_id, $contact_id)
{
    pg_send_custom_form_notifications($page_id, $form_id, $contact_id, true);
    pg_application_entry_record($page_id, $form_id);
}

/**
 * Marks a record that is not complete as complete, as the screen's Convert
 * Complete button and the list's Status do: every required field filled,
 * then the status, the modifier and time, the record's revision under
 * $source and what a completed record sends. Rights are the caller's.
 *
 * @param array  $form    forms row: id, page_id, contact_id, complete
 * @param int    $user_id
 * @param string $source  the revision's source (edit, designer)
 * @return string '' when completed (or complete already), else why not
 */
function pg_submitted_form_complete(array $form, $user_id, $source = 'edit')
{
    if (!empty($form['complete'])) {
        return '';
    }

    $id = (int) $form['id'];
    $data = pg_submitted_form_quick_stored_fields($id, $form['page_id']);
    $missing = pg_submitted_form_quick_missing($data['fields'], $data['stored']);

    if ($missing !== '') {
        return $missing;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

    $revision_before = pg_record_revision_before($id);

    // Completed by somebody else since $form was read: its e-mails are out.
    if (!pg_submitted_form_take_complete($id)) {
        return '';
    }

    $updated = db_q(
        "UPDATE forms
         SET complete = '1', last_modified_user_id = ?, last_modified_timestamp = UNIX_TIMESTAMP()
         WHERE id = ?",
        array((string) (int) $user_id, (string) $id));

    if ($updated === false) {
        return lang('The change could not be saved.');
    }

    pg_record_revision_after($id, $revision_before, (string) $source, (int) $user_id);
    pg_submitted_form_completed_actions((int) $form['page_id'], $id, (int) ($form['contact_id'] ?? 0));

    return '';
}

/**
 * Writes one value changed on the list as the submitted form screen does:
 * the user's rights on the form's folder (a manager or above, or a user who
 * manages forms with edit access), the required fields before a form is
 * completed, a known username for the form editor; then the change, the
 * modifier and time, the form's revision, the custom form's e-mails and
 * auto campaigns when it was just completed, and the log.
 *
 * @param array  $user  validate_user()
 * @param int    $id    forms.id
 * @param string $field a pg_submitted_form_quick_edit_columns() field
 * @param string $value pg_list_edit_request()'s value
 * @param mixed  $list_tab the key of the page's filters (includes/fn/list_tab.php)
 * @return array the answer for pg_list_edit_reply()
 */
function pg_submitted_form_quick_update(array $user, $id, $field, $value, $list_tab = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table_edit.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

    $refuse = function ($message, $code = 'invalid') {
        return array('ok' => false, 'code' => $code, 'message' => (string) $message);
    };

    $form = db_item(
        "SELECT
            forms.id,
            forms.page_id,
            forms.contact_id,
            forms.complete,
            forms.reference_code,
            forms.address_name,
            forms.form_editor_user_id,
            page.page_folder,
            custom_form_pages.form_name,
            form_editor_user.user_username AS form_editor_username,
            " . pg_form_answered_sql('forms') . " AS answered
        FROM forms
        LEFT JOIN page ON forms.page_id = page.page_id
        LEFT JOIN custom_form_pages ON forms.page_id = custom_form_pages.page_id
        LEFT JOIN user AS form_editor_user ON forms.form_editor_user_id = form_editor_user.user_id
        WHERE forms.id = '" . (int) $id . "'");

    if (!$form) {
        return $refuse(lang('Record not found.'), 'not_found');
    }

    if (((int) $user['role'] > 2) && ((($user['manage_forms'] ?? false) != true) || (check_edit_access($form['page_folder']) == false))) {
        return $refuse(lang('Access denied.'), 'denied');
    }

    $id = (int) $form['id'];
    $value = (string) $value;
    $changed = pg_submitted_form_quick_changed($field, $form, $value);

    if ($changed && ($field === 'status') && ($value === '1')) {
        $refusal = pg_submitted_form_complete($form, (int) $user['id']);

        if ($refusal !== '') {
            return $refuse($refusal);
        }

        log_activity(lang(array('string' => 'submitted form (form name: {var:1}, reference code: {var:2}) was modified', 'vars' => array($form['form_name'], $form['reference_code']))), $_SESSION['sessionusername'] ?? '');

        // Completed by someone who may edit the form's records: its texts go
        // to the languages that translate on save, as the screen's Complete
        // and the designer's Publish send them (includes/fn/translate.php).
        pg_tr_records_saved((int) $form['page_id'], (int) $user['id']);
    } else if ($changed) {
        if ($field === 'status') {
            $set = "complete = '0'";
        } else {
            $editor_id = 0;

            if ($value !== '') {
                $result = db_q("SELECT user_id, user_username FROM user WHERE user_username = ?", array($value));
                $editor = $result ? mysqli_fetch_assoc($result) : null;
                $editor_id = $editor ? (int) $editor['user_id'] : 0;

                if ($editor_id <= 0) {
                    return $refuse(lang('Please enter a valid username for the form editor.'));
                }

                // The username as stored, whatever case it was typed in.
                $value = (string) $editor['user_username'];
            }

            $set = "form_editor_user_id = '" . $editor_id . "'";
        }

        $revision_before = pg_record_revision_before($id);

        // $set is built above from the field's own column, never the request.
        $updated = db_q(
            "UPDATE forms
             SET " . $set . ", last_modified_user_id = ?, last_modified_timestamp = UNIX_TIMESTAMP()
             WHERE id = ?",
            array((string) (int) $user['id'], (string) $id));

        if ($updated === false) {
            return $refuse(lang('The change could not be saved.'), 'failed');
        }

        pg_record_revision_after($id, $revision_before, 'edit', (int) $user['id']);

        // A record of a form that is no collection has no revision, which
        // keeps the name of one taken off the site.
        if (($field === 'status') && ($revision_before === null)) {
            pg_record_old_address_taken_off($id, (int) $form['page_id'], (string) $form['address_name']);
        }

        log_activity(lang(array('string' => 'submitted form (form name: {var:1}, reference code: {var:2}) was modified', 'vars' => array($form['form_name'], $form['reference_code']))), $_SESSION['sessionusername'] ?? '');
    }

    // A form editor typed in another case keeps the stored spelling.
    if (!$changed && ($field === 'form_editor')) {
        $value = pg_submitted_form_quick_value($field, $form);
    }

    // The row as the list draws it, by the filters its page shows: the edited
    // cell and Last Modified.
    $source = pg_submitted_form_list_source($user, array('list_tab' => $list_tab));
    $row = $source ? pg_list_table_record_row($source, $id) : null;
    $now = ($field === 'status') ? (($value === '1') ? '1' : '0') : $value;
    $answer = array('ok' => true, 'value' => $now)
        + pg_list_table_edit_answer($row, $field, array('last_modified'));

    // Out of the list's filter now (the Incomplete view, say): the cell
    // still says what was stored.
    if (!isset($answer['html'])) {
        $answer['html'] = ($field === 'status')
            ? pg_submitted_form_list_status_html($now === '1', !empty($form['answered']))
            : h($now);
    }

    return $answer;
}
