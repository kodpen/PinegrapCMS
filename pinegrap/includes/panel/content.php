<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel actions - pages, folders, forms, common regions, menus and uploads.
 *
 *   upload_file            uploads a file into a folder
 *   upload_files           stores the files of a multipart upload (the
 *                          product screens and the Pictures card)
 *   cloud_pick             the cloud picker of the File Manager's Upload
 *                          window: the picker's token, or a picked file
 *                          downloaded and stored
 *   get_common_regions     the common regions (LiveSite migration)
 *   get_folders            the folders (LiveSite migration)
 *   get_form               one custom form
 *   get_forms              the custom forms
 *   get_pages              the pages (LiveSite migration)
 *   test                   answers success; the LiveSite migration tests its
 *                          connection with it
 *   sort_menu_items        the order of a menu's items
 *
 * Called by pg_panel_dispatch() (includes/panel/actions.php); see that file
 * for the contract.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_PANEL_ACTIONS')) {
    exit;
}

function pg_panel_upload_file($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    validate_token();
    $user = validate_user();
    $data = $request['data'];
    $file_name = isset($request['name']) ? trim((string) $request['name']) : '';
    if (isset($request['folder'])) {
        $folder = $request['folder'];
    } else {
        $folder = ($_SESSION['software']['explorer']['folder']['folder_id'] ?? '');
    }

    // This door is open to every backend role, so it keeps the same three
    // rules as the upload screens: a folder the caller may write to, no
    // name the web server would run or read as its own settings, and the
    // same name preparation every other upload gets. Before this it wrote
    // whatever name it was handed, "shell.php" included, into any folder.
    if (($file_name == '') || ($data == '')) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    if (((int) $folder <= 0) || (check_edit_access((int) $folder) == false)) {
        log_activity(lang('access denied to upload file because user does not have access to folder'), $_SESSION['sessionusername']);
        respond(array('status' => 'error', 'message' => lang('You do not have access to upload files to this folder.')));
    }

    if (pg_upload_name_blocked($file_name)) {
        log_activity(lang(array('string' => 'upload of {var:1} was refused because files of that type are not allowed', 'vars' => $file_name)), $_SESSION['sessionusername']);
        respond(array('status' => 'error', 'message' => pg_upload_blocked_message($file_name)));
    }

    $file_name = prepare_file_name($file_name);

    // get file name with and without file extension
    $file_name_without_extension = mb_substr($file_name, 0, mb_strrpos($file_name, '.'));
    $file_extension = mb_substr($file_name, mb_strrpos($file_name, '.') + 1);

    // Text that is not base64 is refused before a name is taken, instead of
    // being written as a broken file.
    $image_data = pg_upload_base64_decode($data);

    if ($image_data === false) {
        respond(array('status' => 'error', 'message' => lang('The file could not be read.')));
    }

    // Check if file name is already in use and change it if necessary.
    $file_name = get_unique_name(array(
        'name' => $file_name,
        'type' => 'file'
    ));

    // Write the file as a whole; on a full disk or an unwritable folder
    // nothing is left behind and no row is inserted.
    if (!pg_photo_write_new(FILE_DIRECTORY_PATH . '/' . $file_name, $image_data)) {
        respond(array('status' => 'error', 'message' => lang(array('string' => '{var:1} could not be written to disk.', 'vars' => $file_name))));
    }

    $file_id = pg_file_record_new(FILE_DIRECTORY_PATH . '/' . $file_name, $file_name, $file_extension, array(
        'folder'    => (int) $folder,
        'size'      => (int) filesize(FILE_DIRECTORY_PATH . '/' . $file_name),
        'user'      => (int) $user['id'],
        'design'    => '0',
        'optimized' => '0'));

    if (!$file_id) {
        respond(array('status' => 'error', 'message' => pg_file_not_recorded_message($file_name)));
    }

    log_activity(lang(array('string' => 'The file, {var:1}, has been uploaded.', 'vars' => h($file_name))), $_SESSION['sessionusername']);

    //return success json output
    $response = array(
        'status' => 'success',
        'name' => $file_name,
        'filesize' => h(convert_bytes_to_string(filesize(FILE_DIRECTORY_PATH . '/' . $file_name))),
        'fileid' => $file_id,
        'message' => 'Upload Success'
    );
    echo encode_json($response);
    exit();
}

/**
 * The upload door of the screens that store files in the background and show
 * each one at once: the product and variant set screens and the Pictures
 * card (product_builder.js). A multipart POST of file[] with token, folder,
 * description, design and image_profile, sent to
 * api.php?action=upload_files so a body PHP discarded for being over
 * post_max_size still reaches this handler.
 *
 * Every file goes through pg_file_store_upload(), the library's upload
 * rules, and the answer is pg_file_upload_answer(): status, files,
 * failed, minimum_dimension. A request it cannot take is refused with a
 * status (413 body discarded, 400 no file, 403 folder), status 'error',
 * the sentence in message and again in error.
 */
function pg_panel_upload_files($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    $refuse = function ($status, $message) {
        http_response_code($status);
        respond(array(
            'status'  => 'error',
            'message' => $message,
            'error'   => $message));
    };

    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }

    $user = validate_user();

    // A basic user with no edit right anywhere may not upload, as on
    // the File Manager (validate_area_access()).
    if (((int) $user['role'] === 3) && (no_acl_check($user['id']) == false)) {
        log_activity(lang('access denied because user had no edit rights'), $_SESSION['sessionusername']);
        $refuse(403, lang('Access denied.'));
    }

    $upload_limits = pg_upload_limits();

    // The body is gone, the token with it: said before the token check, or
    // the answer would be an expired session instead of the size.
    if (pg_post_body_discarded()) {
        $message = lang(array(
            'string' => 'Nothing was uploaded. The request was {var:1} and this server accepts at most {var:2} in one upload. Send fewer files at a time, or raise post_max_size and upload_max_filesize on the server.',
            'vars'   => array(
                convert_bytes_to_string((int) ($_SERVER['CONTENT_LENGTH'] ?? 0), 1),
                convert_bytes_to_string($upload_limits['post_max'], 1))));

        log_activity($message);

        $refuse(413, $message);
    }

    validate_token();

    if (empty($_FILES['file']['name'][0])) {
        $refuse(400, lang('Please select a file.'));
    }

    $folder = isset($request['folder']) ? (string) $request['folder'] : '';

    // A folder that exists outside the Recycle Bin, then the right to it.
    if (!pg_upload_folder_open($folder) || (check_edit_access($folder) == false)) {
        log_activity(lang('access denied to upload file into folder'), $_SESSION['sessionusername']);
        $refuse(403, lang('Access denied.'));
    }

    // 'product' only when the caller asks and the shop's product pipeline
    // is on; otherwise the file is stored as sent.
    $image_settings = pg_image_settings();
    $image_profile = pg_upload_image_profile($request['image_profile'] ?? '', $image_settings);

    // Every file sent here becomes a product's picture, and a HEIC photo
    // would be a broken one on the shop.
    $sent = pg_image_heic_split($_FILES['file']);

    foreach ($sent['failed'] as $refused) {
        log_activity($refused['message']);
    }

    // So would one cut short on its way, or no picture at all.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures.php');
    $whole = pg_picture_broken_split($sent['files']);

    foreach ($whole['failed'] as $refused) {
        log_activity($refused['message']);
    }

    $stored = pg_file_store_upload_batch($whole['files'], array(
        'folder'         => $folder,
        'description'    => (string) ($request['description'] ?? ''),
        'design'         => ($user['role'] <= 1) ? (string) ($request['design'] ?? '') : null,
        'image_profile'  => $image_profile,
        'image_settings' => $image_settings,
        'file_max'       => $upload_limits['file_max']));

    return pg_file_upload_answer($stored['files'], array_merge($sent['failed'], $whole['failed'], $stored['failed']), $image_profile, $image_settings);
}

/**
 * The cloud picker of the File Manager's Upload window
 * (assets/js/cloud_file_picker.js). A multipart POST with token and either
 * cloud_action=token (the Google Picker's or the OneDrive picker's token,
 * pg_cloud_picker_token_answer()) or cloud_provider, cloud_choice, folder,
 * description and design: the server downloads the picked file and stores it
 * through pg_file_store_upload() (pg_cloud_picker_store()). Answered in JSON
 * with pg_file_upload_answer()'s fields.
 */
function pg_panel_cloud_pick($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }

    $user = validate_user();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cloud_file_picker.php');

    // A basic user with no edit right anywhere may not upload
    // (validate_area_access()), from the cloud or the computer.
    if (((int) $user['role'] === 3) && (no_acl_check($user['id']) == false)) {
        log_activity(lang('access denied because user had no edit rights'), $_SESSION['sessionusername']);
        pg_cloud_picker_json(403, array('status' => 'error', 'message' => lang('Access denied.')));
    }

    validate_token();

    if (pg_cloud_picker_field($request, 'cloud_action') === 'token') {
        pg_cloud_picker_token_answer($user);
    }

    pg_cloud_picker_json(200, pg_cloud_picker_store($user, $request));
}

function pg_panel_get_common_regions($request, $action)
{
    $common_regions = db_items(
        "SELECT
                cregion_id AS id,
                cregion_name AS name,
                cregion_content AS content
            FROM cregion
            WHERE cregion_designer_type = 'no'
            ORDER BY cregion_name ASC"
    );

    $response = array(
        'status' => 'success',
        'common_regions' => $common_regions
    );

    echo encode_json($response);
    exit();
}

// The Recycle Bin, the Drafts and the Workspace folders and what is in them
// are not sent (pg_migration_skipped_folder_ids()); every page carries
// visual_design, which tells a target carrying the designs to leave it out.
function pg_panel_get_folders($request, $action)
{
    $folders = db_items(
        "SELECT
                folder_id AS id,
                folder_name AS name,
                folder_parent AS parent_folder_id,
                folder_level AS level,
                folder_style AS style_id,
                mobile_style_id,
                folder_order AS sort_order,
                folder_access_control_type AS access_control_type,
                folder_archived AS archived
            FROM folder
            " . pg_migration_skipped_folders_sql('folder_id', 'WHERE') . "
            ORDER BY
                folder_level ASC,
                folder_order ASC,
                folder_name ASC"
    );

    $response = array(
        'status' => 'success',
        'folders' => $folders
    );

    echo encode_json($response);
    exit();
}

function pg_panel_get_form($request, $action)
{
    require_once(PG_FUNCTIONS_DIR . '/forms.php');

    $request['check_access'] = true;

    respond(get_form($request));
}

function pg_panel_get_forms($request, $action)
{
    require_once(PG_FUNCTIONS_DIR . '/forms.php');

    $request['check_access'] = true;

    respond(get_forms($request));
}

function pg_panel_get_pages($request, $action)
{
    $pages = db_items(
        "SELECT
                page_id AS id,
                page_name AS name,
                page_folder AS folder_id,
                page_style AS style_id,
                mobile_style_id,
                page_home AS home,
                page_title AS title,
                page_search AS search,
                page_search_keywords AS search_keywords,
                page_meta_description AS meta_description,
                page_meta_keywords AS meta_keywords,
                page_type AS type,
                layout_type,
                layout_modified,
                comments,
                comments_label,
                comments_message,
                comments_rating,
                comments_allow_new_comments,
                comments_disallow_new_comment_message,
                comments_automatic_publish,
                comments_allow_user_to_select_name,
                comments_require_login_to_comment,
                comments_allow_file_attachments,
                comments_show_submitted_date_and_time,
                comments_administrator_email_to_email_address,
                comments_administrator_email_subject,
                comments_administrator_email_conditional_administrators,
                comments_submitter_email_page_id,
                comments_submitter_email_subject,
                comments_watcher_email_page_id,
                comments_watcher_email_subject,
                comments_watchers_managed_by_submitter,
                seo_score,
                seo_analysis,
                seo_analysis_current,
                sitemap,
                " . (pg_page_noindex_ready() ? "noindex,
                nofollow," : "'0' AS noindex,
                '0' AS nofollow,") . "
                system_region_header,
                system_region_footer,
                (page_style IN (SELECT style_id FROM style WHERE style_layout = 'visual_designer')) AS visual_design
            FROM page
            " . pg_migration_skipped_folders_sql('page_folder', 'WHERE') . "
            ORDER BY page_name ASC"
    );

    // Loop through the pages in order to get page type properties and page regions.
    foreach ($pages as $key => $page) {
        // If this page's type has page type properties, then get them.
        if (check_for_page_type_properties($page['type']) == true) {
            $page_type_properties = get_page_type_properties($page['id'], $page['type']);

            // If properties were found, then add them.
            if (is_array($page_type_properties) == true) {
                $pages[$key]['page_type_properties'] = $page_type_properties;
            }
        }

        $page_regions = db_items(
            "SELECT
                    pregion_id AS id,
                    pregion_name AS name,
                    pregion_content AS content,
                    pregion_page AS page_id,
                    pregion_order AS sort_order,
                    collection
                FROM pregion
                WHERE pregion_page = '" . $page['id'] . "'"
        );

        $pages[$key]['page_regions'] = $page_regions;
    }

    $response = array(
        'status' => 'success',
        'pages' => $pages
    );

    echo encode_json($response);
    exit();
}

function pg_panel_test($request, $action)
{
    $response = array('status' => 'success');

    echo encode_json($response);
    exit();
}

function pg_panel_sort_menu_items($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    validate_token();

    $user = validate_user();

    $menu_id = (int) $request['menu_id'];
    $groups = isset($request['groups']) ? $request['groups'] : array();

    if (!$menu_id || !is_array($groups)) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    // The name is what the log lines show; the id means nothing there.
    $menu_name = db_value("SELECT name FROM menus WHERE id = '" . e($menu_id) . "'");

    if ($menu_name === null) {
        respond(array('status' => 'error', 'message' => lang('Access denied.')));
    }

    if (($user['role'] == 3) && (in_array($menu_id, get_items_user_can_edit('menus', $user['id'])) == false)) {
        log_activity(lang(array('string' => 'access denied because user does not have access to edit menu ({var:1})', 'vars' => $menu_name)), $_SESSION['sessionusername']);
        respond(array('status' => 'error', 'message' => lang('Access denied.')));
    }

    // The tree is checked against the menu as it is now: an item another
    // editor deleted meanwhile must not become a parent, which would hide
    // the items moved under it from the site and from this screen.
    require_once(PG_FUNCTIONS_DIR . '/includes/forms/menu_item_form.php');

    $parent_of = array();
    $rows = db_items("SELECT id, parent_id FROM menu_items WHERE menu_id = '$menu_id' ORDER BY sort_order, id");
    foreach ($rows as $row) {
        $parent_of[(int) $row['id']] = (int) $row['parent_id'];
    }

    // An order another editor saved meanwhile is not undone by the tree of a
    // screen drawn before it.
    $unchanged = pg_menu_item_sort_base_unchanged(isset($request['base']) ? $request['base'] : null, $rows);
    $plan = $unchanged ? pg_menu_item_sort_plan($groups, $parent_of) : null;

    if ($plan === null) {
        respond(array('status' => 'error', 'message' => lang('The menu has changed since this page was opened. Reload the page and try again.')));
    }

    $audit_before = pg_audit_menu_order($menu_id);

    foreach ($plan as $move) {
        list($item_id, $parent_id, $sort_order) = $move;
        db("UPDATE menu_items
                SET sort_order = '" . (int) $sort_order . "', parent_id = '" . (int) $parent_id . "'
                WHERE id = '" . (int) $item_id . "' AND menu_id = '$menu_id'");
    }

    db("UPDATE menus SET last_modified_user_id = '" . $user['id'] . "', last_modified_timestamp = UNIX_TIMESTAMP() WHERE id = '$menu_id'");
    pg_audit('update', 'menu', $menu_id, $audit_before, pg_audit_menu_order($menu_id), (string) $menu_name);

    log_activity(lang(array('string' => 'menu ({var:1}) items were reordered', 'vars' => $menu_name)), $_SESSION['sessionusername']);

    respond(array('status' => 'success'));
}
