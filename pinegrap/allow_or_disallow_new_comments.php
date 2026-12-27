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
$user = validate_user();
validate_area_access($user, 'user');

validate_token_field();

include_once('liveform.class.php');

// The page id names the form's slot in the session, so it has to be one value:
// an array (page_id[]=) there is an illegal offset that stops the request.
pg_request_single_values(array('page_id'));

$liveform = new liveform('allow_or_disallow_new_comments', $_POST['page_id'] ?? 0);
$liveform->add_fields_to_session();

// Every field this handler reads holds one value; one posted as an array
// counts as not given.
pg_liveform_single_values($liveform, array('send_to', 'page_id', 'item_id', 'item_type', 'action'));

// get values from form
$send_to = $liveform->get_field_value('send_to');
$page_id = $liveform->get_field_value('page_id');
$item_id = $liveform->get_field_value('item_id');
$item_type = $liveform->get_field_value('item_type');
$action = $liveform->get_field_value('action');

// get page properties
$query =
    "SELECT
        page_name,
        page_folder as folder_id
    FROM page
    WHERE page_id = ?";
$result = db_q($query, array((string) $page_id)) or output_error('Query failed.');
$row = mysqli_fetch_assoc($result);

// A page that does not exist (any more) changes nothing.
if (!$row) {
    $liveform->remove_form();
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

$page_name = $row['page_name'];
$folder_id = $row['folder_id'];

// if user does not have access then output error
if (!pg_page_edit_access($page_id, $folder_id)) {
    $liveform->remove_form();
    log_activity(pg_log_lang(array('string' => 'access denied to allow or disallow new comments for an item for page ({var:1}) because user does not have access to modify folder that the page is in', 'vars' => $page_name)), $_SESSION['sessionusername']);
    output_error(lang('Access denied. <a href="javascript:history.go(-1)">Go back</a>.'), 403);
}

// The page's own switch or one item's: an empty id is the page, as the
// comment form reads it; an id or type no thread has changes nothing.
$thread = pg_comments_allow_switch_thread($item_type, $item_id);

if ($thread === null) {
    $liveform->remove_form();
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

$item_type = $thread['item_type'];
$item_id = $thread['item_id'];

// if action is allow, then prepare value for database
if ($action == 'allow') {
    $allow_new_comments = 1;
    
// else action is disallow, so prepare different value for database
} else {
    $allow_new_comments = 0;
}

// if this is just for a page, not an item, then just update the setting for the page
if ($item_id === 0) {
    $query = "UPDATE page SET comments_allow_new_comments = ? WHERE page_id = ?";
    $result = db_q($query, array((string) $allow_new_comments, (string) $page_id)) or output_error('Query failed.');
    
// else this is for an item, so add setting for item
} else {
    // delete any existing records in the database for this page and item
    $query = 
        "DELETE FROM allow_new_comments_for_items
        WHERE
            (page_id = ?)
            AND (item_id = ?)
            AND (item_type = ?)";
    $result = db_q($query, array((string) $page_id, (string) $item_id, (string) $item_type)) or output_error('Query failed.');

    // add record in database in order to store whether new comments are allowed or not for this item and page
    $query = 
        "INSERT INTO allow_new_comments_for_items (
            page_id,
            item_id,
            item_type,
            allow_new_comments)
         VALUES (
            ?,
            ?,
            ?,
            ?)";
    $result = db_q($query, array((string) $page_id, (string) $item_id, (string) $item_type, (string) $allow_new_comments)) or output_error('Query failed.');
}
    
// remove form so that we get fresh values when we take the visitor back to the previous page
$liveform->remove_form();

// send user back to previous page
header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to) . '#software_allow_or_disallow_new_comments');
?>