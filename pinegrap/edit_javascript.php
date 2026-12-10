<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

// A body over post_max_size arrives empty: without this the editor was drawn
// again with the file as it was and the typed code was lost without a word.
pg_upload_refuse_discarded_body();

$user = validate_user();

// The way back is printed into the page and the redirects; sent as an array
// it ended in a fatal error, on Save after the file was already written.
pg_request_single_values(array('send_to'));

include_once('liveform.class.php');
$liveform = new liveform('edit_javascript');
validate_area_access($user, 'designer');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/design_file_form.php');

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile, an id sent as an array): a
// "not found" screen instead of PHP notices from the unchecked row below or
// an error page. The screen shows the file as text and Save writes over it,
// so the record must also be a design file stored under a plain .js name in
// the files folder: an image, a font or any other file is not found either,
// on opening and on saving alike. A file in the Recycle Bin is not found
// either, as on Edit Design File: Save wrote over the binned file and
// Duplicate put a copy into the bin with no restore record.
$id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
$file = ($id > 0) ? db_item("SELECT id, name, folder, description FROM files WHERE (id = '" . $id . "') AND (design = '1')" . pg_design_files_bin_where()) : null;
$file_name = is_array($file) ? (string) $file['name'] : '';
if (
    pg_design_file_name_unsafe($file_name)
    || ($file_name !== basename($file_name))
    || (mb_strtolower(pathinfo($file_name, PATHINFO_EXTENSION)) !== 'js')
) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// if there has not been a post then continue to output the page
if (!$_POST) {
    // A file recorded here but missing from the disk opens empty with a
    // note instead of a PHP warning; Save writes it again.
    $output_file_missing = '';
    $output_text_not_utf8 = '';

    // A save that could not be written comes back with the typed code, so
    // the editor shows it instead of the file as it still is on the disk.
    $kept_code = $liveform->get_field_value('code');

    // A file on the disk PHP may not read is no encoding fault: saying its
    // text is not UTF-8 sent the designer to convert a file that is fine.
    if (is_file(FILE_DIRECTORY_PATH . '/' . $file_name) && !is_string(@file_get_contents(FILE_DIRECTORY_PATH . '/' . $file_name))) {
        output_error(lang(array('string' => '{var:1} could not be read.', 'vars' => h($file_name))) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    if (is_string($kept_code)) {
        $code = $kept_code;
    } elseif (!pg_design_file_text_editable(FILE_DIRECTORY_PATH . '/' . $file_name)) {
        // Text that is not UTF-8 would print as an empty editor and Save
        // would empty the file: it is not shown, and saving is refused.
        $code = '';
        $output_text_not_utf8 = '<div class="alert theme-warning">' . lang('The text of this file is not saved as UTF-8, so it is not shown here and cannot be saved from this screen.') . '</div>';
    } elseif (is_file(FILE_DIRECTORY_PATH . '/' . $file_name)) {
        $code = file_get_contents(FILE_DIRECTORY_PATH . '/' . $file_name);
    } else {
        $code = '';
        $output_file_missing = '<div class="alert theme-warning">' . lang('The file is recorded here but is not on the disk.') . '</div>';
    }
    
    // Summary rows of the status column: what the file is and where it
    // sits; the size is the file on the disk, none when it is missing.
    $file_info = db_item(
        "SELECT folder.folder_name, files.timestamp, user.user_username
        FROM files
        LEFT JOIN folder ON files.folder = folder.folder_id
        LEFT JOIN user ON files.user = user.user_id
        WHERE files.id = '" . $id . "'");
    $summary_rows = array(
        lang('File Name') => h($file_name),
        lang('Folder') => h((string) ($file_info['folder_name'] ?? '')),
    );

    if ($output_file_missing === '') {
        $summary_rows[lang('File Size')] = h(convert_bytes_to_string((int) filesize(FILE_DIRECTORY_PATH . '/' . $file_name)));
    }

    $summary_rows[lang('Access')] = '<span class="' . h(get_access_control_type($file['folder'])) . '">' . h(get_access_control_type_name(get_access_control_type($file['folder']))) . '</span>';

    if ((int) ($file_info['timestamp'] ?? 0) > 0) {
        $summary_rows[lang('Last Modified')] = get_relative_time(array('timestamp' => (int) $file_info['timestamp'])) . ((string) ($file_info['user_username'] ?? '') !== '' ? ' ' . h($file_info['user_username']) : '');
    }

    // output the page
    print
    pg_page_shell( array(
        'title' => h($file_name) . ' | ' . lang('Edit JS'),
        'icon' => 'design',
        'heading' => lang('Edit JS'),
        'cancel'=>array('enable'=>'true','url'=>pg_safe_back_url(isset($_REQUEST['send_to']) ? $_REQUEST['send_to'] : '', 'view_design_files.php')),
        'breadcrumb' => array(
            array('label' => lang('All Design Files'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_design_files.php'),
            array('label' => lang('Edit Design File'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_design_file.php?id=' . h($_REQUEST['id'])),
            array('label' => lang('Edit JS')),
        ),
    ) ) . '
<main id="content" class="container-fluid">
    ' . pg_screen_toolbar(array('grow' => '<span class="fw-semibold text-break">' . h($file_name) . '</span>')) . '
                ' . $liveform->output_errors() . '
                ' . $liveform->output_notices() . $output_file_missing . $output_text_not_utf8 . '
                <form name="form" action="edit_javascript.php" method="post">
                    ' . get_token_field() . '
                    <input type="hidden" name="id" value="' . h($_REQUEST['id']) . '">
                    <input type="hidden" name="name" value="' . h($file_name) . '">
                    <input type="hidden" name="send_to" value="' . h($_REQUEST['send_to'] ?? '') . '">
                    <input type="hidden" name="opened_digest" value="' . h(pg_file_opened_digest(FILE_DIRECTORY_PATH . '/' . $file_name)) . '">
                    ' . pg_design_file_form_layout('
                        <div class="card my-7">
                            <h2 class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
                                ' . lang('Code') . '
                            </h2>
                            <div class="card-body pt-0">
                                <label class="form-label" for="code">' . lang('JS File') . '</label>
                                <div id="edit_custom">
                                    <textarea name="code" id="code" rows="25" cols="60" wrap="off">' . "\n" . h($code) . '</textarea>
                                    ' . pg_code_editor_attach(array('id' => 'code', 'code_type' => 'javascript')) . '
                                </div>
                            </div>
                        </div>', pg_design_file_form_summary_card('', $summary_rows), '
                                        ' . pg_save_bar_return_button() . '
                                        <button type="submit" id="submit_duplicate" name="submit_duplicate" value="Duplicate" class="btn my-1 btn-solid theme-secondary"><span class="material-icons me-3" aria-hidden="true">control_point_duplicate</span><span class="pg-btn-label">' . lang(array('string'=>'Duplicate') ) . '</span></button>
                                        <button type="submit" id="submit_save_and_return" name="submit_save_and_return" value="Save & Return" class="btn my-1 btn-solid theme-primary"><span class="material-icons me-3" aria-hidden="true">arrow_backsave</span><span class="pg-btn-label">' . lang(array('string'=>'Save & Return') ) . '</span></button>
                                        <button type="submit" id="submit_save" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><span class="material-icons me-3" aria-hidden="true">save</span><span class="pg-btn-label">' . lang(array('string'=>'Save') ) . '</span></button>') . '
                </form>
</main>' . output_footer();

    // Clears this screen's own form (edit_javascript): remove_form() takes no
    // argument and always acts on the form the object was made for.
    $liveform->remove_form();
    
// else process the file
} else {
    validate_token_field();

    // The code is the file's new content. Sent as an array or not at all it
    // counts as not given: nothing is written and the editor opens again
    // with the file as it is (an array emptied the file and ended in an
    // error page).
    pg_request_single_values(array('code'));

    if (!isset($_POST['code'])) {
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_javascript.php?id=' . $id);
        exit();
    }

    // A file that could not be written is not recorded and no success is
    // shown: the editor opens again with the error and the typed code.
    function edit_javascript_write_failed($liveform, $id, $file_name)
    {
        $liveform->assign_field_value('code', $_POST['code']);
        $liveform->add_error(lang(array('string' => '{var:1} could not be written to disk.', 'vars' => h($file_name))));
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_javascript.php?id=' . $id . '&send_to=' . urlencode($_POST['send_to'] ?? ''));
        exit();
    }
    
    // A stored file whose text is not UTF-8 was shown as an empty editor:
    // neither Save nor Duplicate writes what came back from it, and the
    // screen opens again with its note saying why.
    if (!pg_design_file_text_editable(FILE_DIRECTORY_PATH . '/' . $file_name)) {
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_javascript.php?id=' . $id . '&send_to=' . urlencode($_POST['send_to'] ?? ''));
        exit();
    }

    // if save new copy was selected, then save a new copy of the file
    if (($_POST['submit_duplicate'] ?? '') == 'Duplicate') {
        // The copy is named after the stored file, never the posted name,
        // so it is always a .js file.
        $new_file_name = prepare_file_name($file_name);

        $new_file_name = get_unique_name(array(
            'name' => $new_file_name,
            'type' => 'file'));

        // Get the position of the last period in order to get the extension.
        $position_of_last_period = mb_strrpos($new_file_name, '.');

        $file_extension = '';
        
        // If there is an extension then remember it.
        if ($position_of_last_period !== false) {
            $file_extension = mb_substr($new_file_name, $position_of_last_period + 1);
        }
        
        // save the file; a copy that could not be written gets no record
        if (!pg_file_write_whole(FILE_DIRECTORY_PATH . '/' . $new_file_name, $_POST['code'])) {
            edit_javascript_write_failed($liveform, $id, $new_file_name);
        }
        
        // data from the file we are duplicating
        $row = $file;
        
        // insert duplicated file's data into files table
        $query =
            "INSERT INTO files (
                name,
                folder,
                description,
                type,
                size,
                design,
                user,
                timestamp)
            VALUES (
                ?,
                ?,
                ?,
                ?,
                ?,
                '1',
                ?,
                UNIX_TIMESTAMP())";
        $result = db_q($query, array(
            (string) $new_file_name,
            (string) $row['folder'],
            (string) $row['description'],
            (string) $file_extension,
            (string) filesize(FILE_DIRECTORY_PATH . '/' . $new_file_name),
            (string) $user['id'],
        )) or output_error('Query failed.');
        $new_file_id = (int) mysqli_insert_id(db::$con);
        pg_audit_record('create', 'files', $new_file_id);

        log_activity(lang(array('string'=>'a new copy of the JS file ({var:1}) was created', 'vars'=>$file_name)), $_SESSION['sessionusername']);
        include_once('liveform.class.php');
        $liveform = new liveform('edit_design_file');
        $liveform->add_notice(lang('A new copy of the JS file has been created.'));
        
        // send user to edit the newly duplicated javascript file
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_design_file.php?id=' . $new_file_id);
    
    // else, save the file
    } else {
        include_once('liveform.class.php');

        // The path is the stored name the gate above checked, never the
        // posted name: a posted name is under the caller's control and could
        // point anywhere on the file system.

        // The file changed on the disk after this form was opened (another
        // tab, another designer): writing now would put the older copy over
        // the newer save. The editor opens again with the typed code and the
        // digest of the file as it now is, so a second Save writes over the
        // change knowingly.
        if (pg_file_changed_since_opened(FILE_DIRECTORY_PATH . '/' . $file_name, $_POST['opened_digest'] ?? '')) {
            $liveform->assign_field_value('code', $_POST['code']);
            $liveform->add_error(lang(array('string' => '{var:1} was changed after you opened it. Your text is kept here: save again to write it over that change.', 'vars' => h($file_name))));
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_javascript.php?id=' . $id . '&send_to=' . urlencode($_POST['send_to'] ?? ''));
            exit();
        }

        // The row and the content's digest before the file is written: a
        // change of the same size differs only in the digest.
        $audit_before = pg_audit_fetch_file((int) $id, FILE_DIRECTORY_PATH . '/' . $file_name);

        // update the content in the file; the stored file is replaced only
        // once the whole content is written
        if (!pg_file_write_whole(FILE_DIRECTORY_PATH . '/' . $file_name, $_POST['code'])) {
            edit_javascript_write_failed($liveform, $id, $file_name);
        }
        
        // update file in database
        $query =
            "UPDATE files 
            SET 
                size = ?,
                timestamp = UNIX_TIMESTAMP(), 
                user = ? 
            WHERE id = ?";
        $result = db_q($query, array(
            (string) filesize(FILE_DIRECTORY_PATH . '/' . $file_name),
            (string) $user['id'],
            (string) $id,
        )) or output_error('Query failed.');
        pg_audit_record_file((int) $id, $audit_before, FILE_DIRECTORY_PATH . '/' . $file_name);
        
        // log the change that the file was modified
        log_activity(lang(array('string'=>'the JavaScript for theme file ({var:1}) was modified','vars'=>$file_name)), $_SESSION['sessionusername']);

        if (($_POST['submit_save'] ?? '') == 'Save') {
            // send the user back to reload this screen again
            
            $liveform = new liveform('edit_javascript');
            $liveform->add_notice(lang('The JavaScript file was edited successfully.'));
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_javascript.php?id=' . $id . '&send_to=' . urlencode($_POST['send_to'] ?? ''));
            exit();
        } else {
            // send user back to edit design file screen
            $liveform = new liveform('edit_design_file');
            $liveform->add_notice(lang('The JavaScript file was edited successfully.'));
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_design_file.php?id=' . $id . '&send_to=' . urlencode($_POST['send_to'] ?? ''));
            exit();
        }
    }
}
?>
