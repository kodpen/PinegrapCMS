<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Submitted form writes: one create and one delete path that the submitted
 * form screens (add_submitted_form.php, edit_submitted_form.php,
 * delete_submitted_forms.php, view_submitted_forms.php) and the external API
 * (/forms/{id}/submissions) share, so a record made or removed from either
 * place goes through the same checks and leaves the same rows behind.
 *
 * Nothing here checks who is asking: the screens gate on
 * validate_forms_access() and check_edit_access() of the form page's folder,
 * the API on forms:write and api_form_owner_filter().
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
 * The status a save of a record's form leaves it with: Save and Save for
 * Later keep the stored one, only Complete and Incomplete move it. The two
 * saves wrote the status the form was opened with, so a record somebody else
 * had taken back or completed meanwhile changed again under a save of its
 * fields, and completing it sent its e-mails a second time. A post that
 * names no button completes the record, as before. Pure.
 *
 * @param string $button  the pressed button's field name, '' for none
 * @param mixed  $stored  forms.complete now
 * @return int 1 complete, 0 incomplete
 */
function pg_submitted_form_edit_status($button, $stored)
{
    if (($button === 'save_button') || ($button === 'save_for_later_button')) {
        return empty($stored) ? 0 : 1;
    }

    return ($button === 'incomplete_button') ? 0 : 1;
}

/**
 * Turns an incomplete record complete and says whether this request did it.
 * What a completed record sends goes out only on true: two people completing
 * one record at the same moment both read it as incomplete.
 *
 * @param int $id forms.id
 * @return bool
 */
function pg_submitted_form_take_complete($id)
{
    db("UPDATE forms SET complete = '1' WHERE id = '" . (int) $id . "' AND complete = '0'");

    return mysqli_affected_rows(db::$con) > 0;
}

/**
 * The fields a new record of a custom form is written for, in form order.
 * Information fields hold no answer and are left out.
 *
 * @param int|string $page_id  The custom form's page
 * @return array
 */
function pg_submitted_form_fields($page_id)
{
    return db_items(
        "SELECT
            id,
            name,
            rss_field,
            label,
            type,
            wysiwyg,
            multiple,
            contact_field,
            required,
            office_use_only,
            upload_folder_id
         FROM form_fields
         WHERE
            (page_id = '" . escape($page_id) . "')
            AND (type != 'information')
         ORDER BY sort_order");
}

/**
 * Whether a field is one the record is written for: an office use only field
 * counts only for someone allowed to see it.
 *
 * @param array $field
 * @param bool  $office_use_only_access
 * @return bool
 */
function pg_submitted_form_field_writable($field, $office_use_only_access)
{
    return !(((int) $field['office_use_only'] === 1) && !$office_use_only_access);
}

/**
 * Checks the answers held in the live form before a new record is written,
 * marking each refusal on its field: required fields (only when the record
 * is completed, so a record saved for later may be partial), a signature that
 * is no PNG, uploads, dates, times, e-mail addresses, a Title whose address
 * name is taken and a collection field's number, image or reference.
 *
 * @param object $liveform
 * @param array  $fields   pg_submitted_form_fields()
 * @param int|string $page_id
 * @param bool   $complete
 * @param bool   $office_use_only_access
 * @param bool   $pretty_urls
 * @param array  $files    The uploads, keyed by field id ($_FILES on the screen)
 * @return void
 */
function pg_submitted_form_create_check($liveform, $fields, $page_id, $complete, $office_use_only_access, $pretty_urls, $files)
{
    // The questions the form's own rules hide for these answers.
    $hidden = array();

    if ($complete) {
        $given = array();

        foreach ($fields as $field) {
            $given[(string) $field['id']] = ($field['type'] == 'file upload')
                ? (string) ($files[$field['id']]['name'] ?? '')
                : $liveform->get_field_value($field['id']);
        }

        $hidden = pg_submitted_form_rule_hidden($page_id, 0, $given);
    }

    foreach ($fields as $field) {
        if (!pg_submitted_form_field_writable($field, $office_use_only_access)) {
            continue;
        }

        if ($field['required'] && $complete && !isset($hidden[(string) $field['id']])) {
            $error_message = '';

            if (pg_submitted_form_field_caption($field) !== '') {
                $error_message = lang(array('string'=>'{var:1} is required.','vars'=>h(pg_submitted_form_field_caption($field))));
            }

            if ($field['type'] == 'file upload') {
                if ((isset($files[$field['id']]) == false) || ($files[$field['id']]['name'] == '')) {
                    $liveform->mark_error($field['id'], $error_message);
                }
            } else {
                $liveform->validate_required_field($field['id'], $error_message);
            }
        }

        // A signature that arrived as anything other than a PNG data URL is
        // refused here, the same as on the visitor's form.
        if (
            ($field['type'] == 'signature')
            && function_exists('pg_signature_png_from_data_url')
            && ($liveform->check_field_error($field['id']) == false)
            && ($liveform->get_field_value($field['id']) != '')
            && (pg_signature_png_from_data_url($liveform->get_field_value($field['id'])) === false)
        ) {
            $liveform->mark_error($field['id'], pg_signature_refusal_message($liveform->get_field_value($field['id'])));
        }

        pg_submitted_form_check_field($liveform, $field, $page_id, $pretty_urls);
    }
}

/**
 * Writes a new record of a custom form from the answers held in the live
 * form, after pg_submitted_form_create_check() found nothing: the forms row
 * (the creating user as the submitter; no visitor columns), one form_data row
 * per field, the uploads, the signatures, the address name, and on request
 * the notification e-mails a visitor's submission would send. Announces
 * nothing: each caller does (pg_submitted_form_typed_announce()).
 *
 * @param object $liveform
 * @param array  $fields   pg_submitted_form_fields()
 * @param int|string $page_id
 * @param bool   $complete  false saves it for later
 * @param int    $user_id   The user creating it
 * @param bool   $office_use_only_access
 * @param bool   $pretty_urls
 * @param array  $files     The uploads, keyed by field id ($_FILES on the screen;
 *                          an entry with file_id names a file already stored,
 *                          pg_submitted_form_given_file_id())
 * @param bool   $send_notifications  Only for a completed record
 * @param array|null $customer  the confirmed customer the record is typed in
 *                          for (pg_submission_customer_check()), null for none
 * @param string $begun_code the reference code a caller has kept for this
 *                          record before: one that is there was cut off
 *                          while it was written, and is written to its end
 * @return array|false  id, reference_code and contact_id (0 for none), false when the record could not be written
 */
function pg_submitted_form_create($liveform, $fields, $page_id, $complete, $user_id, $office_use_only_access, $pretty_urls, $files, $send_notifications, $customer = null, $begun_code = '')
{
    $reference_code = ($begun_code !== '') ? $begun_code : generate_form_reference_code();
    $begun = ($begun_code !== '') ? db_item("SELECT id, contact_id, submitted_timestamp, last_modified_timestamp FROM forms WHERE reference_code = '" . e($begun_code) . "'") : null;

    // Somebody has saved it since: theirs stays.
    if ($begun && ((int) $begun['last_modified_timestamp'] !== (int) $begun['submitted_timestamp'])) {
        return array('id' => (int) $begun['id'], 'reference_code' => $reference_code, 'contact_id' => (int) $begun['contact_id']);
    }

    $result = $begun ? db_q("DELETE FROM form_data WHERE form_id = ?", array((string) $begun['id'])) : db_q(
        "INSERT INTO forms (
            page_id,
            complete,
            user_id,
            reference_code,
            submitted_timestamp,
            last_modified_user_id,
            last_modified_timestamp)
        VALUES (?, ?, ?, ?, UNIX_TIMESTAMP(), ?, UNIX_TIMESTAMP())",
        array((string) $page_id, $complete ? '1' : '0', (string) (int) $user_id, (string) $reference_code, (string) (int) $user_id));

    if (!$result) {
        return false;
    }

    $form_id = $begun ? (int) $begun['id'] : (int) mysqli_insert_id(db::$con);
    pg_record_revisions_forget($form_id);

    // The signatures drawn on the form, stored after the loop.
    $signature_pending = array();

    // The files stored here, filed by the chosen option after the loop.
    $stored_uploads = array();

    foreach ($fields as $field) {
        if (!pg_submitted_form_field_writable($field, $office_use_only_access)) {
            continue;
        }

        if ($field['type'] == 'file upload') {
            $file_id = 0;

            // A file the API filed for this field beforehand is named by its
            // id; a screen's upload is copied in from $_FILES.
            $given_id = pg_submitted_form_given_file_id($files, $field);

            if ($given_id > 0) {
                $file_id = $given_id;
            } else if ((isset($files[$field['id']]) == true) && ($files[$field['id']]['name'] != '')) {
                $file_id = (int) pg_submitted_form_store_upload($field, $user_id);
                $stored_uploads[] = $file_id;
            }

            // A field without a file still gets its row, as a visitor's
            // submission without one does.
            db_q(
                "INSERT INTO form_data (form_id, form_field_id, file_id, name) VALUES (?, ?, ?, ?)",
                array((string) $form_id, (string) $field['id'], (string) $file_id, (string) $field['name']));

        // A signature is written through its own path: the drawing becomes a
        // file, form_data points at it, and the record that gives it meaning
        // is written beside it. The row is written without a file here; the
        // record is written once every answer is stored
        // (pg_signature_store_pending()), because the document it is bound
        // to is the answers as stored.
        } else if (($field['type'] == 'signature') && function_exists('pg_signature_ready') && pg_signature_ready()) {
            $signature_png = pg_signature_png_from_data_url($liveform->get_field_value($field['id']));

            if ($signature_png !== false) {
                $signature_pending[] = array(
                    'field_id' => $field['id'],
                    'label' => $field['label'],
                    'png' => $signature_png,
                    'strokes' => pg_signature_clean_strokes(isset($_POST[$field['id'] . '_strokes']) ? $_POST[$field['id'] . '_strokes'] : ''),
                );
            }

            db_q(
                "INSERT INTO form_data (form_id, form_field_id, file_id, name) VALUES (?, ?, '0', ?)",
                array((string) $form_id, (string) $field['id'], (string) $field['name']));

        } else {
            pg_submitted_form_save_value($liveform, $form_id, $field);
        }
    }

    if ($stored_uploads) {
        pg_submitted_form_files_follow_option($form_id, $page_id, 0, $stored_uploads);
    }

    if ($signature_pending) {
        pg_signature_store_pending($form_id, $page_id, $signature_pending);
    }

    if ($pretty_urls == true) {
        update_submitted_form_address_name($form_id);
    }

    // Before anything is sent or entered, so that both know the customer.
    $contact_id = 0;

    if ($customer !== null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submission_customer.php');
        $contact_id = pg_submission_customer_tie($page_id, $form_id, $reference_code, $complete, $user_id, $customer);
    }

    // A completed record enters the form's open application programme
    // whoever made it, apart from the e-mails: the entry sends nothing, and
    // a second call for the same record changes nothing.
    if ($complete) {
        pg_application_entry_record($page_id, $form_id);

        // A quiz gets the score of its answers, as on the site.
        pg_cf_quiz_rescore($form_id);
    }

    // Off unless asked for: the record was made by a member of staff or an
    // integration, not by a visitor waiting for a confirmation.
    if ($complete && $send_notifications) {
        pg_send_custom_form_notifications($page_id, $form_id, $contact_id);
    }

    return array('id' => $form_id, 'reference_code' => (string) $reference_code, 'contact_id' => $contact_id);
}

/**
 * Announces form.submitted for a completed record staff typed in on Add
 * Submitted Form with "Send notification e-mails" on, the switch that starts
 * the form's "form submitted" campaign profiles; a record saved quietly is
 * announced to nobody. At once for a form with a fee too, as a form sent on
 * the site is. The API and the Workspace, which write through the same
 * pg_submitted_form_create(), announce by themselves.
 *
 * @param int    $page_id        the custom form
 * @param int    $form_id        forms.id
 * @param string $form_name
 * @param string $reference_code
 * @param bool   $complete       false: saved for later
 * @param bool   $notify         "Send notification e-mails" was on
 * @param int    $contact_id     the confirmed customer, 0 for none
 * @return bool whether it was announced
 */
function pg_submitted_form_typed_announce($page_id, $form_id, $form_name, $reference_code, $complete, $notify, $contact_id = 0)
{
    // A form switched off sends nothing and starts no profile
    // (pg_send_custom_form_notifications()).
    if (!$complete || !$notify || !db_value("SELECT enabled FROM custom_form_pages WHERE page_id = '" . (int) $page_id . "'")) {
        return false;
    }

    // Without the listeners: the record's user is the member of staff, who
    // would get the sender's satisfaction survey, and a customer who called
    // was not on the site.
    pg_announce('form.submitted', array(
        'id'             => (int) $form_id,
        'form_id'        => (int) $page_id,
        'form_name'      => (string) $form_name,
        'reference_code' => (string) $reference_code,
        'contact_id'     => ((int) $contact_id > 0) ? (int) $contact_id : null,
        'source'         => 'panel',
    ), array('listeners' => false));

    return true;
}

/**
 * The folder the answers of a submitted form file its uploads in: a choice
 * of a pick list or radio button may name one (custom_form.php), which then
 * stands before the upload fields' own. The last field with such a choice
 * wins, as on the first send.
 *
 * @param int $form_id
 * @param int $page_id  the custom form's page
 * @return int folder id, 0 when no answer names one
 */
function pg_submitted_form_option_folder($form_id, $page_id)
{
    $folder_id = (int) db_value(
        "SELECT folder.folder_id
        FROM form_data
        INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
        INNER JOIN form_field_options ON form_field_options.form_field_id = form_fields.id
        INNER JOIN folder ON folder.folder_id = form_field_options.upload_folder_id
        WHERE
            (form_data.form_id = '" . (int) $form_id . "')
            AND (form_fields.page_id = '" . (int) $page_id . "')
            AND ((form_fields.type = 'radio button') OR ((form_fields.type = 'pick list') AND (form_fields.multiple = 0)))
            AND " . pg_cf_option_answer_sql($page_id) . "
        ORDER BY form_fields.sort_order DESC, form_fields.id DESC
        LIMIT 1");

    return ($folder_id > 0) ? (int) pg_cf_upload_folder($folder_id) : 0;
}

/**
 * Which uploads of a record change folder when it is saved: the ones this
 * save stored, and, when the choice changed, the ones still where the
 * earlier choice filed them. A file somebody moved elsewhere stays. Pure.
 *
 * @param array $files   id, folder, home (its field's own upload folder)
 * @param array $new_ids files.id stored by this save
 * @param int   $before  pg_submitted_form_option_folder() before the save
 * @param int   $after   the same after it
 * @return array files.id => folder id
 */
function pg_submitted_form_files_to_move(array $files, array $new_ids, $before, $after)
{
    $moves = array();

    foreach ($files as $file) {
        $id = (int) $file['id'];
        $folder = (int) $file['folder'];
        $from = ((int) $before > 0) ? (int) $before : (int) $file['home'];
        $to = ((int) $after > 0) ? (int) $after : (int) $file['home'];

        if (($folder !== $to) && (in_array($id, $new_ids, true) || ($folder === $from))) {
            $moves[$id] = $to;
        }
    }

    return $moves;
}

/**
 * Files the uploads of a submitted form where its answers, just written, say.
 *
 * @param int   $form_id
 * @param int   $page_id  the custom form's page
 * @param int   $before   pg_submitted_form_option_folder() before the answers were written
 * @param array $new_ids  files.id stored by this save
 */
function pg_submitted_form_files_follow_option($form_id, $page_id, $before, array $new_ids)
{
    $after = pg_submitted_form_option_folder($form_id, $page_id);

    if ((int) $before === $after && ($after === 0 || !$new_ids)) {
        return;
    }

    $files = (array) db_items(
        "SELECT files.id, files.folder, form_fields.upload_folder_id AS home
        FROM form_data
        INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
        INNER JOIN files ON files.id = form_data.file_id
        WHERE
            (form_data.form_id = '" . (int) $form_id . "')
            AND (form_fields.type = 'file upload')
            AND (files.attachment = '1')");

    foreach ($files as $key => $file) {
        $files[$key]['home'] = pg_cf_upload_folder($file['home']);
    }

    foreach (pg_submitted_form_files_to_move($files, array_map('intval', $new_ids), $before, $after) as $file_id => $folder_id) {
        db("UPDATE files SET folder = '" . (int) $folder_id . "' WHERE id = '" . (int) $file_id . "'");
    }
}

/**
 * The id of a file already stored for an upload field that the uploads hand
 * over in place of a screen's upload (the API files it first with POST
 * /files and names it by id), 0 when the entry is a screen's upload or there
 * is none. Pure.
 *
 * @param array $files  The uploads, keyed by field id
 * @param array $field  form_fields row: id
 * @return int
 */
function pg_submitted_form_given_file_id($files, $field)
{
    $entry = $files[$field['id']] ?? null;

    if (!is_array($entry) || !isset($entry['file_id'])) {
        return 0;
    }

    return max(0, (int) $entry['file_id']);
}

/**
 * Removes the file a record names for an upload field, as the Edit Submitted
 * Form screen does when a file is replaced or removed: the field's form_data
 * rows, and the files row and the file on the disk when the record owns the
 * file (pg_record_files_owned()). A library picture chosen in the Preview,
 * or an upload something else names, stays.
 *
 * @param int|string $form_id
 * @param int|string $field_id
 * @param int        $kept_row the form_data row that stays, the one just
 *                             written for the new file
 * @return string  The name of the file deleted, '' when none was
 */
function pg_submitted_form_remove_upload($form_id, $field_id, $kept_row = 0)
{
    $form_id = (int) $form_id;
    $field_id = (int) $field_id;
    $others = ($kept_row > 0) ? " AND (id != '" . (int) $kept_row . "')" : '';

    $file_ids = db_values(
        "SELECT file_id FROM form_data
        WHERE
            (form_id = '" . $form_id . "')
            AND (form_field_id = '" . $field_id . "')" . $others . "
            AND (file_id > 0)");

    $owned = ($form_id > 0) ? pg_record_files_owned($file_ids, "(form_id = '" . $form_id . "') AND (form_field_id = '" . $field_id . "')" . $others) : array();

    db(
        "DELETE FROM form_data
        WHERE
            (form_id = '" . $form_id . "')
            AND (form_id != '0')
            AND (form_field_id = '" . $field_id . "')" . $others);

    $removed = pg_record_files_delete($owned);

    return $removed ? $removed[0] : '';
}

/**
 * Makes a record's upload field name a stored file, or none (0): the file it
 * named before goes as the screen lets it go (pg_submitted_form_remove_upload())
 * unless it is the same file, and the field keeps one form_data row.
 *
 * @param int|string $form_id
 * @param array $field  form_fields row: id, name
 * @param int $file_id  0 empties the field
 * @return string  The name of the file deleted, '' when none was
 */
function pg_submitted_form_set_upload($form_id, $field, $file_id)
{
    $current = (int) db_value(
        "SELECT file_id FROM form_data
        WHERE (form_id = '" . (int) $form_id . "') AND (form_field_id = '" . (int) $field['id'] . "')
        ORDER BY id ASC LIMIT 1");

    if (($file_id > 0) && ($current === (int) $file_id)) {
        return '';
    }

    // The new row first: refused, the field keeps the file it has.
    db_q(
        "INSERT INTO form_data (form_id, form_field_id, file_id, name) VALUES (?, ?, ?, ?)",
        array((string) (int) $form_id, (string) (int) $field['id'], (string) (int) $file_id, (string) $field['name'])) or output_error('Query failed.');

    $removed = pg_submitted_form_remove_upload($form_id, $field['id'], (int) mysqli_insert_id(db::$con));

    // The address of the replaced file leads to the new one.
    if ($file_id > 0) {
        pg_record_old_file_keep($form_id, $field['id'], $removed);
    }

    return $removed;
}

/**
 * The files the submission's answers to these fields name.
 *
 * @param int|string $form_id
 * @param array      $field_ids
 * @return array form_fields.id => files.id
 */
function pg_submitted_form_upload_ids($form_id, array $field_ids)
{
    $field_ids = array_filter(array_map('intval', $field_ids));

    if (!$field_ids) {
        return array();
    }

    return array_map('intval', array_column(db_items("SELECT form_field_id, file_id FROM form_data WHERE (form_id = '" . (int) $form_id . "') AND (file_id > 0) AND (form_field_id IN (" . implode(',', $field_ids) . "))"), 'file_id', 'form_field_id'));
}

/**
 * Deletes, of the files a submission named before a save, the uploads that
 * nothing names after it: no answer, no other place and no revision. The
 * address of each leads to the file its field has now.
 *
 * @param array $file_ids pg_submitted_form_upload_ids(), read before the save
 * @param int   $form_id  the submission
 * @return array names of the files deleted
 */
function pg_submitted_form_forget_replaced(array $file_ids, $form_id = 0)
{
    $files = $file_ids ? pg_record_revision_files_unnamed($file_ids) : array();
    $deleted = $files ? pg_record_files_delete($files) : array();

    foreach ($files as $file) {
        pg_record_old_file_keep($form_id, array_search((int) $file['id'], $file_ids, true), $file['name']);
    }

    return $deleted;
}

/**
 * Deletes a submitted form with everything that names it: the uploaded
 * files it owns (pg_record_files_owned()), the forms and form_data rows,
 * its texts in the translation store that nothing else uses,
 * its revisions with the uploads only they named, its signatures, its view rows, its
 * comment thread (data/submitted-form-delete-thread.md), its messages still
 * waiting to be sent (pg_submitted_form_mails_drop()) and its SEO audit
 * rows (pg_seo_record_delete()), then announces
 * form.submission.deleted. The rows its Record rows fields list go with it,
 * each deleted the same way once the record is gone
 * (pg_coll_rows_delete_rows()). Its unpaid fee order is cancelled with it
 * (pg_form_fee_delete_apply()); what became of it is read with
 * pg_form_fee_delete_results().
 *
 * @param int|string $form_id
 * @param array      $fee_ask what the door says of the fee order
 *                            (pg_form_fee_delete_apply()); left out: nobody
 *                            is e-mailed and no payment service is asked, as
 *                            for the rows deleted with a record
 * @return array|false  The names of the files deleted with it and its rows,
 *                      false when the record could not be deleted
 */
function pg_submitted_form_delete($form_id, array $fee_ask = array())
{
    $form_id = (int) $form_id;

    if ($form_id <= 0) {
        return false;
    }

    // What the announcement names, read while the row is there.
    $record = db_item("SELECT page_id, reference_code FROM forms WHERE id = '" . $form_id . "'");

    // The rows its Record rows fields list, read while their codes are there;
    // one another record still lists stays.
    $row_ids = pg_coll_rows_held_ids(array($form_id), true);

    if ($row_ids === false) {
        return false;
    }

    // Its fee order, read while the record names it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_fee_delete.php');
    $fees = pg_form_fee_delete_read(array($form_id));

    // Only the files the record owns go: an upload nothing else names. A
    // library picture chosen in the Preview stays (record_files.php).
    $result = db_q("SELECT file_id FROM form_data WHERE (form_id = ?) AND (file_id > 0)", array((string) $form_id));

    if (!$result) {
        return false;
    }

    $file_ids = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $file_ids[] = (int) $row['file_id'];
    }

    // The record's own signature rows go too, so they do not keep the drawing.
    $owned = pg_record_files_owned($file_ids, "form_id = '" . $form_id . "'", array('form_signatures' => "form_id = '" . $form_id . "'"));

    // Its texts in the translation store, read while its answers are there.
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/record_texts.php');
    $texts = pg_tr_records_texts(array($form_id));

    if (!db_q("DELETE FROM forms WHERE id = ?", array((string) $form_id))) {
        return false;
    }

    db_q("DELETE FROM form_data WHERE (form_id = ?) AND (form_id != '0')", array((string) $form_id));
    pg_tr_texts_drop($texts);

    // A record that lists it as one of its rows still has its text in the
    // site search.
    if ($record) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search_rows.php');
        pg_search_rows_deleted($record['page_id'], $record['reference_code']);
    }

    // Its e-mails and WhatsApp message that have not left yet.
    pg_submitted_form_mails_drop(array($form_id));

    // Its "A custom form was submitted" bell rows and their read marks; the
    // main menu's Forms count, which may have held it, is read afresh.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
    pg_notification_delete_for_record('form_id', $form_id);

    $deleted_files = pg_record_files_delete($owned);

    // Its History, with the uploads only the History named (a restore and
    // the Preview's picture change keep the file they replace).
    pg_record_revisions_forget($form_id);

    pg_signature_delete($form_id);

    // Its application programme entry and the reviews given on it.
    if (function_exists('pg_application_entry_delete_for_form')) {
        pg_application_entry_delete_for_form($form_id);
    }

    // Its earlier address names (form_old_address).
    pg_record_old_address_delete($form_id);
    pg_record_old_file_delete('form_id', $form_id);

    // The view rows the form view directory feature counts.
    pg_sfv_delete_views('submitted_form_id', $form_id);

    // The record's comments, their attachments, watchers and counters.
    pg_comment_delete_record_thread($form_id);

    // Its SEO scores, findings and links (includes/fn/seo_record.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');
    pg_seo_record_delete(array($form_id));

    // Its answers to "Was this helpful?" (includes/fn/kb_votes.php).
    pg_kb_vote_delete_records(array($form_id));

    // The likes members gave it (includes/fn/record_likes.php).
    pg_record_likes_forget_records(array($form_id));

    // Identifiers only, as form.submitted: the answers are gone, and they
    // were never posted to a receiver.
    if ($record) {
        pg_announce('form.submission.deleted', array(
            'id'             => $form_id,
            'form_id'        => (int) $record['page_id'],
            'reference_code' => (string) $record['reference_code'],
        ));
    }

    // Each row is a record of its own; a row that lists rows of its own
    // takes them with it, and a list that comes back to a deleted record
    // finds nothing left to delete.
    if ($row_ids) {
        $deleted_files = array_merge($deleted_files, pg_coll_rows_delete_rows($row_ids, 'pg_submitted_form_delete'));
    }

    // Last, once everything of the record is gone: the order is read again,
    // and one paid meanwhile stays.
    pg_form_fee_delete_apply($fees, $fee_ask);

    return $deleted_files;
}
