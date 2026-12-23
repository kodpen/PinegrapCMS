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

// If the token does not exist in the session,
// or the passed token does not match the token from the session,
// then this might be a CSRF attack so output error.
// We don't log activity anymore for this because the log was getting filled up with these messages
// when we tried to log it in the past.  Innocent activities (e.g. session expired, web crawlers, spammers)
// and not CSRF attacks generate most of these errors, so it is not important to log them.
// We are not using the validate_token_field function here because it does not
// support returning an error like we need for this situation. CKEditor sends
// the token in the query string of its upload address, so the body has none.
if (!pg_editor_upload_token_ok($_SESSION['software']['token'] ?? '', $_POST, $_GET)) {
    editor_add_file_answer('', lang('Sorry, the file could not be uploaded, because it appears that your session expired. We recommend that you refresh the page and try again.'));
}

// If the user is not logged in, then log activity and output error.
if (USER_LOGGED_IN == false) {
    log_activity(lang('access denied to upload file in editor because user was not logged in'), $_SESSION['sessionusername'] ?? '');
    editor_add_file_answer('', lang('Sorry, the file could not be uploaded, because you are not logged in.'));
}

// If the user has a user role and they do not have edit access to any folders,
// then log activity and output error.
if ((USER_ROLE == 3) && (no_acl_check(USER_ID) == false)) {
    log_activity(lang('access denied to upload file in editor because user did not have edit access to any folders'), $_SESSION['sessionusername']);
    editor_add_file_answer('', lang('Sorry, the file could not be uploaded, because you do not have edit access to any folders.'));
}

// The rest needs the file. A body over post_max_size arrives empty, yet its
// token in the query string passes the check above; an oversize file arrives
// with an error code and no temporary file. Each is told in the dialog
// instead of being inserted as a picture that was never stored.
$upload_limits = pg_upload_limits();

if (pg_post_body_discarded()) {
    editor_add_file_refuse(pg_upload_body_discarded_message($upload_limits['post_max']));
}

if (
    !isset($_FILES['upload']['error'])
    || is_array($_FILES['upload']['error'])
    || ((int) $_FILES['upload']['error'] === UPLOAD_ERR_NO_FILE)
) {
    editor_add_file_refuse(lang('Please select a file.'));
}

$upload_refusal = pg_upload_file_refusal($_FILES['upload'], $upload_limits['file_max']);

if ($upload_refusal !== '') {
    editor_add_file_refuse($upload_refusal);
}

// The upload address names a folder only on a screen that has one (a page's
// regions); products, product groups, calendar events and the like leave it
// out (_pg_wysiwyg_file_properties()).
$folder_id = pg_editor_upload_folder_request($_GET);

// If a folder id was passed then that means that user is using editor
// on a page, so if user has edit access to that page's folder,
// then the file is uploaded into that folder.
// Otherwise a folder id was not passed or the user does not have edit access to the folder that was passed,
// so find the first folder in the folder tree that the user has edit access to.
// We will just use that folder as a default.  First we will look for a public folder,
// and if we can't find one, then we will look for the first folder of any access control.
if (($folder_id === 0) || (check_edit_access($folder_id) == false)) {
    // First look for the first public folder in the folder tree that the user has edit access to.
    $folder_id = get_first_folder_id(0, array(), array(), 'public');

    // If we could not find a public folder that the user has edit access to,
    // then try to find first folder of any access type.
    if (!$folder_id) {
        $folder_id = get_first_folder_id(0, array(), array(), '');

        // If for some reason we still could not find a folder
        // (should never happen because we checked that user at least had some edit access above),
        // then log activity and output error.
        if (!$folder_id) {
            log_activity(lang('access denied to upload file in editor because user did not have edit access to any folders'), $_SESSION['sessionusername']);
            editor_add_file_answer('', lang('Sorry, the file could not be uploaded, because you do not have edit access to any folders.'));
        }
    }
}

// A name the web server would run or read as its own settings is refused,
// and the editor is told why in the same way it is told about a folder it
// may not write to.
if (pg_upload_name_blocked($_FILES['upload']['name'])) {
    log_activity(lang(array('string' => 'upload of {var:1} was refused because files of that type are not allowed', 'vars' => $_FILES['upload']['name'])), $_SESSION['sessionusername']);
    editor_add_file_answer('', pg_upload_blocked_message($_FILES['upload']['name']));
}

// The Image dialog puts the file on the page as a picture; the Link dialog
// links to it, and there any file goes.
if (!empty($_GET['picture']) && pg_image_file_heic($_FILES['upload']['tmp_name'])) {
    editor_add_file_refuse(pg_image_heic_refusal($_FILES['upload']['name']));
}

$file_name = prepare_file_name($_FILES['upload']['name']);

$file_name = get_unique_name(array(
    'name' => $file_name,
    'type' => 'file'));

$file_type = $_FILES['upload']['type'];
$file_size = $_FILES['upload']['size'];
$file_temp_name = $_FILES['upload']['tmp_name'];

// get file extension
$array_file_extension = explode('.', $file_name);
$size_of_array = count($array_file_extension);
$file_extension = $array_file_extension[$size_of_array - 1];

// create file; nothing is recorded or inserted for a file that is not on the disk
if (!pg_file_copy_new($file_temp_name, FILE_DIRECTORY_PATH . '/' . $file_name)) {
    editor_add_file_refuse(lang(array(
        'string' => 'The server could not accept {var:1}. Please try again.',
        'vars'   => array(pg_basename((string) $_FILES['upload']['name'])))));
}

// A picture whose longest edge is above the site's upload cap is shrunk to
// it in its own format; the row records the size that is on the disk.
$cap_settings = pg_image_settings();
$cap_report = pg_image_upload_cap_apply(FILE_DIRECTORY_PATH . '/' . $file_name, $cap_settings['upload_max_dimension'], $cap_settings['resize_quality']);

if ($cap_report && ($cap_report['status'] === 'success') && $cap_report['resized']) {
    $file_size = filesize(FILE_DIRECTORY_PATH . '/' . $file_name);
}

// The database may have closed the connection while the picture was worked on;
// one that stays away is answered when the record is refused.
pg_db_guard_wait_back(20);

$file_id = pg_file_record_new(FILE_DIRECTORY_PATH . '/' . $file_name, $file_name, $file_extension, array(
    'folder' => (int) $folder_id,
    'size'   => (int) $file_size,
    'user'   => (int) USER_ID,
    'design' => '0'));

if (!$file_id) {
    editor_add_file_refuse(pg_file_not_recorded_message(pg_basename((string) $_FILES['upload']['name'])));
}

log_activity(lang(array('string' => 'file ({var:1}) was created', 'vars' => array($file_name))), $_SESSION['sessionusername']);

editor_add_file_answer(OUTPUT_PATH . encode_url_path($file_name), '');

// Logs a refused upload and gives the reason to the editor's dialog, which
// reads an empty URL with a message as a failure.
function editor_add_file_refuse($message)
{
    log_activity($message, $_SESSION['sessionusername'] ?? '');
    editor_add_file_answer('', $message);
}

// The answer CKEditor's hidden upload frame runs: the address of the stored
// file and no message on success, no address and the reason on a refusal.
// Ends the script.
function editor_add_file_answer($url, $message)
{
    $function_number = (isset($_GET['CKEditorFuncNum']) && is_scalar($_GET['CKEditorFuncNum'])) ? (string) $_GET['CKEditorFuncNum'] : '';

    echo '<script>window.parent.CKEDITOR.tools.callFunction("' . escape_javascript($function_number) . '", "' . escape_javascript($url) . '", "' . escape_javascript($message) . '")</script>';
    exit();
}

// Create a function that will go through the whole folder tree in correct order
// and find the first folder that the user has edit access to and that matches
// the access control type requirements.
function get_first_folder_id($parent_folder_id = 0, $folders = array(), $folders_that_user_has_access_to = array(), $access_control_type = '')
{
    // If this is the first time this function has run, then get all folders
    // and folders that user has has access to.
    if ($parent_folder_id == 0) {
        // Get all folders.
        $folders = db_items(
            "SELECT
                folder_id as id,
                folder_parent as parent_folder_id,
                folder_archived as archived
            FROM folder
            ORDER BY folder_level, folder_order, folder_name");
        
        // If user has a user role, then get folders that user has access to.
        if (USER_ROLE == 3) {
            $folders_that_user_has_access_to = get_folders_that_user_has_access_to(USER_ID);
        }
    }

    $child_folders = array();
    
    // Loop through folders array in order to get all folders that are in parent folder.
    foreach ($folders as $folder) {
        // If the parent folder id for this folder is equal to the parent folder id,
        // then this is a child folder, so add to array.
        if ($folder['parent_folder_id'] == $parent_folder_id) {
            $child_folders[] = $folder;
        }
    }

    // Loop through child folders.
    foreach ($child_folders as $folder) {
        // If this folder is not archived and user has edit access to folder,
        // and the access control type matches, then we have found what we want,
        // so return the folder id.
        if (
            ($folder['archived'] == 0)
            &&
            (
                (USER_ROLE < 3)
                || (in_array($folder['id'], $folders_that_user_has_access_to) == true)
            )
            &&
            (
                ($access_control_type == '')
                || ($access_control_type == get_access_control_type($folder['id']))
            )
        ) {
            return $folder['id'];

        // Otherwise the folder is archived, or the user does not have edit access to this folder,
        // or the access control type does not match what we are looking for,
        // so look at child folders of this child folder.
        } else {
            $first_folder_id = get_first_folder_id($folder['id'], $folders, $folders_that_user_has_access_to, $access_control_type);

            if ($first_folder_id != '') {
                return $first_folder_id;
            }
        }
    }
    
    // If we have gotten here then that means that we did not a folder
    // that we were looking for, so just empty string.
    return '';
}
?>