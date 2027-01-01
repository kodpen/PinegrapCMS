<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The file manager: folders, pages and files on one full-width screen, the
// way a desktop file manager would show them — breadcrumb navigation, grid
// and list views, a lazy folder tree with its own context menu, drag & drop
// moving, copy & paste, inline renaming, folder access control and settings,
// inline previews, a recycle bin and a guarded recursive folder delete. All
// data comes from the "file_explorer" JSON sub-actions in api.php
// (view_folder_and_files_f.php), and deletes go through them too: to the
// recycle bin, or its hard delete. Folders have no screen of their own.
//
// It grew up at view_folder_and_files.php and then took over this address
// from the classic folder tree screen; the old address now redirects here.

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');
include_once('liveform.class.php');

pg_picture_load();

$user = validate_user();

// This screen serves two areas out of one shell.  view_product_groups.php sets
// $explorer_area before including this file, which boots the same toolbar,
// tree, grid, preview and context menu into the store instead of the folder
// tree.  Splitting them into two copies of four thousand lines was the other
// option; every fix would then have had to be made twice.
$explorer_area = ((isset($explorer_area)) && ($explorer_area == 'catalog')) ? 'catalog' : 'files';

// Each area is gated on the rights that area is about.  The file manager asks
// for folder edit rights the way it always has.  The store is not part of the
// folder tree, so asking for folder rights there would shut out exactly the
// person "manage all commerce" was granted to.  Every other commerce screen --
// products, orders, duplicates -- gates on commerce rights alone; this one now
// does too.
if ($explorer_area == 'catalog') {
    validate_ecommerce_access($user);
} else {
    validate_area_access($user, 'user');
}

// The ERP module's documents, for the people the module lets in: the rule of
// validate_erp_access() without its error page. Without the right the section
// is simply not drawn, and the listing refuses the request on its own as well.
$explorer_erp = ($explorer_area != 'catalog') && defined('ERP_ENABLED') && ERP_ENABLED && (($user['role'] < 3) || !empty($user['manage_erp']));

// Whether the question before a file's rename offers to keep the old address:
// a short link, which is a manager area (pg_explorer_file_redirect_asked()).
$explorer_file_redirect = ($user['role'] < 3) && pg_short_link_redirects_ready();

// "Send to a channel" on a file, for the people of the Workspace: a copy of
// the file posted as a message (includes/workspace/library.php). The
// Workspace's own folder is the one place it is not offered: its files
// already belong to a conversation.
$explorer_ws_send = false;
$explorer_ws_folder_id = 0;

if (($explorer_area != 'catalog') && defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/parts.php');
    ws_part('library');

    if (ws_enabled() && ws_rights($user)['member']) {
        $explorer_ws_send = true;
        $explorer_ws_folder_id = ws_library_workspace_folder();
    }
}

// The Backups browser (data/backups), for the roles the backup rule lets in
// (pg_backup_role_allowed()). Without it the Backups rows are not drawn, and
// every backup handler and the download below refuse the request as well.
$explorer_backups = pg_backup_role_allowed($user['role']);

// The files made in the Artifact Canvas, while the mark can be read.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/explorer_artifacts.php');
$explorer_artifacts = ($explorer_area != 'catalog') && pg_artifacts_ready();

// This screen no longer links across to the other area at all -- neither from
// the sidebar nor from the menu at the top right -- so it no longer has to
// work out who may go there.  The left menu carries both entries and already
// draws each of them for the people who may open it.

// Backup download. data/backups sits outside the web root on purpose, so a
// backup can only leave through a screen that checks who is asking: a role
// that sees backups (pg_backup_validate_access()), a valid token, and a path
// that resolves inside the backup directory.
if (isset($_GET['backup_download'])) {

    pg_backup_validate_access($user);

    validate_token_field();

    require_once(dirname(__FILE__) . '/view_folder_and_files_f.php');

    $backup_path = pg_explorer_backup_path($_GET['backup_download']);

    if (($backup_path == '') || (is_file($backup_path) == false) || (is_readable($backup_path) == false)) {
        output_error(lang('Sorry, the backup folder could not be found.'));
    }

    log_activity(lang(array('string' => '{var:1} was downloaded', 'vars' => basename($backup_path))), $_SESSION['sessionusername']);

    header('Content-Description: File Transfer');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($backup_path) . '"');
    header('Content-Length: ' . filesize($backup_path));
    header('Pragma: no-cache');
    header('Expires: 0');

    $handle = fopen($backup_path, 'rb');

    if ($handle) {
        while (!feof($handle)) {
            echo fread($handle, 8192);
        }

        fclose($handle);
    }

    exit();
}

// Notices land in different session forms depending on which legacy handler
// processed the action, so this screen renders all three: its own (posts that
// pass from=view_folder_and_files), page deletes (view_pages) and folder
// deletes (view_folders).
$liveform = new liveform('view_folder_and_files');
$liveform_pages = new liveform('view_pages');
$liveform_folders = new liveform('view_folders');

// The product group screens (create, edit, delete) leave their notice for
// the address they return to, view_product_groups.php.
$liveform_groups = ($explorer_area == 'catalog') ? new liveform('view_product_groups') : null;

// The explorer is a full-height application screen: an alert box above it
// pushed the whole explorer down and its status bar off the window. The
// pending messages are handed to the script and shown as its own toasts
// (SERVER_MESSAGES), errors first, then warnings, then notices.
$explorer_messages = array();

foreach (array_filter(array($liveform, $liveform_pages, $liveform_folders, $liveform_groups)) as $explorer_liveform) {
    $explorer_messages = array_merge($explorer_messages, pg_designer_screen_messages(
        $explorer_liveform->get_errors(),
        $explorer_liveform->get_warning_messages(),
        $explorer_liveform->get_notices()
    ));
}

$explorer_order = array('error' => 0, 'warning' => 1, 'success' => 2);
usort($explorer_messages, function ($a, $b) use ($explorer_order) {
    return $explorer_order[$a['type']] - $explorer_order[$b['type']];
});

// Two forms can carry the same sentence (a handler that wrote to both).
$explorer_messages = array_values(array_intersect_key($explorer_messages, array_unique(array_map('serialize', $explorer_messages))));

// Deep link support: view_folders.php?folder=123 opens that folder;
// ?view=files opens the flat all-files view.
$initial_folder_id = isset($_GET['folder']) ? (int) $_GET['folder'] : 0;
// ?file=N chooses that file once its folder is listed (Show in File
// Manager on a product's picture).
$initial_file_id = isset($_GET['file']) ? (int) $_GET['file'] : 0;

// A file named without a folder or a view (?file=N&window=1, the links to a
// file's window): the listing opens on the folder the file is in, when the
// person may edit there. Otherwise it opens where it would anyway, and the
// window's own refusal says why the file does not open.
if (($explorer_area != 'catalog') && ($initial_file_id > 0) && ($initial_folder_id == 0) && !isset($_GET['view'])) {
    $initial_file_folder = (int) db_value("SELECT folder FROM files WHERE id = '" . e($initial_file_id) . "'");

    if (($initial_file_folder > 0) && check_edit_access($initial_file_folder)) {
        $initial_folder_id = $initial_file_folder;
    }
}

$initial_group_id = isset($_GET['group']) ? (int) $_GET['group'] : 0;
$initial_mode = 'browse';

if ($explorer_area == 'catalog') {

    // ?view=products is the store's flat list, the same idea as the Files and
    // Pictures views: every product, whichever group it sits in. ?view=bin is
    // the recycle bin, which the screen already writes into the address bar --
    // without reading it back, refreshing while standing in the bin dropped the
    // operator out to the top group.
    $initial_mode = 'catalog';
    $initial_filter = '';

    if (isset($_GET['view'])) {

        if ($_GET['view'] == 'products') {
            $initial_filter = 'products';
        } elseif ($_GET['view'] == 'variants') {
            $initial_filter = 'variants';
        } elseif ($_GET['view'] == 'bin') {
            $initial_filter = 'recycled';
        }
    }

} else {

    if (isset($_GET['view']) && in_array($_GET['view'], array('files', 'images', 'pages', 'artifacts'), true)) {
        $initial_mode = 'all';
    } elseif (isset($_GET['view']) && ($_GET['view'] == 'shared') && ($user['role'] <= 2)) {
        $initial_mode = 'shared';
    } elseif (isset($_GET['view']) && ($_GET['view'] == 'backups') && $explorer_backups) {
        $initial_mode = 'backups';
    } elseif (isset($_GET['view']) && ($_GET['view'] == 'short_links') && ($user['role'] <= 2)) {
        $initial_mode = 'short_links';
    } elseif (isset($_GET['view']) && ($_GET['view'] == 'erp') && $explorer_erp) {
        $initial_mode = 'erp';
    }

    $initial_filter = (isset($_GET['view']) && in_array($_GET['view'], $explorer_artifacts ? array('images', 'pages', 'artifacts') : array('images', 'pages'), true)) ? $_GET['view'] : '';
}

// ?view=artifacts&kind=video opens the Artifacts view on one kind.
$initial_kind = (($initial_filter == 'artifacts') && isset($_GET['kind']) && in_array($_GET['kind'], pg_artifact_kinds(), true)) ? $_GET['kind'] : '';

// ?view=erp&erp=sales_invoices opens one of the ERP folders. Only the shape of
// the key is checked here; the listing falls back to the top for a key it does
// not know.
$initial_erp_folder = (($initial_mode == 'erp') && isset($_GET['erp'])) ? preg_replace('/[^a-z_]/', '', (string) $_GET['erp']) : '';

// ?view=files&scope=documents narrows the Files view by type (documents,
// media, attachments, archived) or by the folder's access. Only the Files
// view takes one.
$file_scopes = array('documents', 'media', 'attachments', 'archived', 'public', 'guest', 'registration', 'membership', 'private');
$initial_scope = (($initial_mode == 'all') && ($initial_filter == '') && isset($_GET['scope']) && in_array($_GET['scope'], $file_scopes, true)) ? $_GET['scope'] : '';

// ?upload=1 and ?create=file: arrive with the upload window open, or with a
// new file already made and waiting for its name.
$initial_action = '';

if ($explorer_area != 'catalog') {
    if (isset($_GET['upload']) && ($_GET['upload'] == '1')) {
        $initial_action = 'upload';
    } elseif (isset($_GET['create']) && ($_GET['create'] == 'file')) {
        $initial_action = 'create_file';
    } elseif (($initial_file_id > 0) && isset($_GET['window']) && ($_GET['window'] == '1')) {
        // ?file=N&window=1: arrive with the file's window open.
        $initial_action = 'file_window';
    } elseif (($initial_file_id > 0) && isset($_GET['canvas']) && ($_GET['canvas'] == '1')) {
        // ?file=N&canvas=1: the picture opened in the Artifact Canvas, as
        // "Edit in Artifact Canvas" under an assistant's picture asks.
        $initial_action = 'canvas';
    } elseif (($initial_file_id > 0) && isset($_GET['send']) && ($_GET['send'] == '1')) {
        // ?file=N&send=1: the Workspace's send with the file chosen;
        // nothing is posted until Send is pressed there.
        $initial_action = 'ws_send';
    }
}

// The Upload window's cloud buttons (includes/fn/cloud_file_picker.php):
// a file picked in the person's Google Drive, OneDrive or Dropbox, and
// Connect for each that can be connected. Nothing set up, nothing drawn.
$explorer_cloud = array('buttons' => '', 'status' => '', 'after' => '');

if ($explorer_area != 'catalog') {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cloud_file_picker.php');
    $explorer_cloud = pg_cloud_picker_upload_parts((int) $user['id']);
}

// What the Upload window says of a feature easy to miss
// (includes/fn/easy_to_miss.php); the catalog's pictures are not the library's.
$explorer_easy_to_miss = '';

if ($explorer_area != 'catalog') {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/easy_to_miss.php');
    $explorer_easy_to_miss = pg_easy_to_miss_line_html('upload_window', $user);
}

// A page's own panel, on the front end, sends the operator here to give that
// page a short address or to change the one it has: the window opens with the
// destination already chosen, or on the link itself.
$initial_short_link = 0;

if ($initial_mode == 'short_links') {

    if (isset($_GET['create']) && ($_GET['create'] == 'short_link')) {
        $initial_action = 'create_short_link';
        $initial_short_link = isset($_GET['page_id']) ? (int) $_GET['page_id'] : 0;

    } elseif (isset($_GET['edit'])) {
        $initial_action = 'edit_short_link';
        $initial_short_link = (int) $_GET['edit'];
    }
}

// The short link window's destination types, by the type the opened link has
// ('' for a new link): with the shop switched off a type that leads into it
// is offered only to a link that already has it.
require_once(PG_FUNCTIONS_DIR . '/includes/forms/short_link_form.php');

$explorer_short_link_types = array();

foreach (array_merge(array(''), pg_short_link_form_shop_types()) as $explorer_stored_type) {
    $explorer_type_options = pg_shop_choices(
        array(
            lang('Page') => 'page',
            lang('Product Group') => 'product_group',
            lang('Product') => 'product',
            lang('File') => 'file',
            lang('URL') => 'url'),
        pg_short_link_form_shop_types(),
        $explorer_stored_type);

    foreach ($explorer_type_options as $explorer_type_label => $explorer_type) {
        $explorer_short_link_types[$explorer_stored_type][] = array('v' => $explorer_type, 't' => (string) $explorer_type_label);
    }
}

// Strings the client-side renderer needs. Keys stay English (tr.json rule).
$explorer_lang = array(
    'loading' => lang('Loading'),
    'more' => lang('More'),
    'request_failed' => lang('The request failed. Please try again.'),
    'server_busy' => lang('The site is busy right now. Look whether this was carried out, then try again in a few seconds.'),
    'session_expired' => lang('Your session has expired. Please sign in again.'),
    // Shown in the content area when a folder listing cannot be fetched --
    // a gateway or server timeout during a long bulk operation answers with
    // an HTML error page instead of JSON, so the grid says so and offers a
    // retry rather than silently keeping the folder that was already open.
    'load_failed' => lang('This folder could not be loaded. The connection or the server may have timed out during a long operation.'),
    'load_retry' => lang('Try again'),
    'empty_folder' => lang('This folder is a bit quiet.'),
    'name' => lang('Name'),
    'type' => lang('Type'),
    'size' => lang('Size'),
    'access_control' => lang('Access Control'),
    'last_modified' => lang('Last Modified'),
    'folder' => lang('Folder'),
    'file_content' => lang('File Content'),
    'tab_hint' => lang('Tab indents. {var} makes Tab move to the next field.'),
    'folders' => lang('Folders'),
    'pictures' => lang('Pictures'),
    'all_files' => lang('All files'),
    'by_type' => lang('By type'),
    'by_access' => lang('By access'),
    'scope_documents' => lang('Documents'),
    'scope_media' => lang('Media'),
    'scope_attachments' => lang('Attachments'),
    'scope_archived' => lang('Archived files'),
    'page' => lang('Page'),
    'pages' => lang('Pages'),
    'file' => lang('File'),
    'files' => lang('Files'),
    'items' => lang('item(s)'),
    'selected' => lang('selected'),
    'open_folder' => lang('Open folder'),
    'open_in_new_tab' => lang('Open in new tab'),
    'unsaved_changes' => lang('You have unsaved changes.'),
    'close_without_saving' => lang('Close without saving'),
    // The close question's line, naming the file (file_close_modal).
    'changes_not_saved' => lang('Your changes to {var:1} are not saved.'),
    'edit' => lang('Edit'),
    'download' => lang('Download'),
    'cut' => lang('Cut'),
    'copy' => lang('Copy'),
    'paste' => lang('Paste'),
    'rename' => lang('Rename'),
    'duplicate' => lang('Duplicate'),
    'duplicate_find_replace' => lang('Duplicate with Find & Replace'),
    'delete' => lang('Delete'),
    'new_folder' => lang('New Folder'),
    'expand' => lang('Expand'),
    'collapse' => lang('Collapse'),
    'upload_file' => lang('Upload Files or Folders'),
    'create_file' => lang('New File'),
    'new_page' => lang('New Page'),
    // A designer gets two: the visual page, added to a design, and the
    // classic page screen.
    'new_visual_page' => lang('New Page'),
    'new_page_legacy' => lang('New Page (Legacy)'),
    'refresh' => lang('Refresh'),
    'select_all' => lang('Select All'),
    'deselect_all' => lang('Deselect All'),
    'access_permissions' => lang('Access Permissions'),
    'optimize_image' => lang('Optimize this image'),
    'image_editor' => lang('Edit in Artifact Canvas'),
    // The Artifact Canvas's icon (SVG) before its name in the menu and the tools.
    'image_editor_icon' => pg_design_canvas_icon_one_colour(),
    'artifacts' => lang('Artifacts'),
    'artifact_made' => lang('Made in the Artifact Canvas'),
    'artifact_versions' => lang('{var:1} version(s)'),
    'artifacts_empty' => lang('Nothing made in the Artifact Canvas yet.'),
    // One of a kind, as a file's badge and details say it, and the chips'.
    'artifact_kinds' => array('picture' => lang('Picture'), 'animation' => lang('Animation'), 'video' => lang('Video'), 'presentation' => lang('Presentation')),
    'artifact_chips' => array('' => lang('All'), 'picture' => lang('Pictures'), 'animation' => lang('Animations'), 'video' => lang('Videos'), 'presentation' => lang('Presentations')),
    'image_export' => lang('Export settings…'),
    'new_image' => lang('New Image'),
    // The New menu's name window (askNewFileName()): its title per kind
    // and the line naming the folder the file is made in.
    'new_name_titles' => array('txt' => lang('New File'), 'docx' => lang('New Document'), 'xlsx' => lang('New Spreadsheet'), 'png' => lang('New Image'), 'presentation' => lang('New Presentation')),
    // The field names the file, or a presentation's title (the file name
    // is derived from it when it is saved).
    'new_name_labels' => array('file' => lang('File name'), 'presentation' => lang('Presentation name')),
    'new_name_folder' => lang('It is made in the {var:1} folder.'),
    'new_image_saved' => lang('{var:1} was created.'),
    // Said when the name a new file is stored under is not the one typed.
    'created_as' => lang('Created as {var:1}.'),
    'new_presentation' => lang('New Presentation'),
    'rotate_right' => lang('Rotate Right'),
    'image_editor_missing' => lang('The Artifact Canvas is not loaded on this screen.'),
    'saved_named' => lang('The {var:1} has been saved.'),
    'file_not_on_disk' => lang('The file is recorded here but is not on the disk.'),
    'file_too_large_to_edit' => lang('This file is larger than {var:1}, so its text is not shown here.'),
    'file_not_utf8' => lang('The text of this file is not saved as UTF-8, so it is not shown here and saving leaves it as it is. Its name, folder and description can still be changed.'),
    'file_read_only' => lang('Shown for reference only. This file cannot be edited here.'),
    'syntax_error' => lang('Syntax error'),
    'save_copy_as' => lang('Save a copy as {var:1}'),
    'svg_convert_failed' => lang('SVG could not be rendered for conversion. Make sure the SVG file is valid.'),
    'design_editor_save_first' => lang('Save or undo your changes before opening the editor.'),
    'home_page' => lang('Homepage'),
    'draft' => lang('Draft'),
    'draft_hint' => lang('Draft: not on the site. Visitors cannot open it.'),
    'draft_status' => lang('Draft - not on the site'),
    'live_on_site' => lang('Live on the site'),
    'archived' => lang('Archived'),
    'design_file' => lang('Design File'),
    'live_theme' => lang('Live theme of the site'),
    'all_themes' => lang('All Themes'),
    'design_on' => lang('Mark as Design File'),
    'design_off' => lang('Remove Design File mark'),
    'new_file' => lang('New file'),
    'style' => lang('Style'),
    'public' => lang('Public'),
    'guest' => lang('Guest'),
    'registration' => lang('Registration'),
    'membership' => lang('Membership'),
    'private' => lang('Private'),
    'inherit' => lang('inherit'),
    'default_from_parent' => lang('Default (from the parent folder)'),
    'space_key' => lang('Space'),
    'default' => lang('Default'),
    'confirm_delete_files' => lang('WARNING: Selected {var:1} will be permanently deleted.'),
    'files_word' => lang('files'),
    'pages_word' => lang('pages'),
    'mixed_delete' => lang('Please delete pages, files and folders separately.'),
    'delete_one_folder' => lang('Please delete folders one at a time.'),
    'clipboard_empty' => lang('The clipboard is empty.'),
    'clipboard_cut' => lang('{var:1} item(s) are ready to be moved.'),
    'clipboard_copy' => lang('{var:1} item(s) are ready to be copied.'),
    'bin_restore_first' => lang('Restore items from the Recycle Bin before you copy, cut or rename them.'),
    'cannot_paste_here' => lang('You do not have access to modify this folder.'),
    'uploading' => lang('Uploading'),
    'clear' => lang('Clear'),
    'drop_files_or_folders_here' => lang('Drag files or folders here'),
    'drop_files_here' => lang('Drag files here'),
    'drop_pictures_here' => lang('Drag pictures here'),
    'upload_picked_count' => lang('{var:1} file(s) selected, {var:2}'),
    'upload_over_limit' => lang('{var:1} of them are over the limit and will not be sent'),
    'upload_limit_note' => lang('Up to {var:1} per file, and no limit on how many files.'),
    'upload_folder_note' => lang('A dropped folder is made inside this one, with what was in it.'),
    'backup_upload_note' => lang('Archives and ordinary files only. Anything a web server would run or read as settings is refused, except .htaccess.'),
    'upload_not_allowed_here' => lang('not allowed here'),
    'upload_refused_count' => lang('{var:1} of them cannot go in a backup folder and will not be sent'),
    'upload_blocked_count' => lang('{var:1} of them are of a type that cannot be uploaded and will not be sent'),
    'upload_blocked_named' => lang('Not uploaded, files of that type are not allowed: {var:1}'),
    'leave_during_job' => lang('A job is still running on this screen. If you leave now it stops where it is.'),
    'upload_too_large' => lang('The file is too large. The maximum allowed size is {var:1}.'),
    'upload_too_large_server' => lang('The upload is larger than this server accepts in one request.'),
    'upload_read_failed' => lang('The browser could not read the file, so it was not sent.'),
    'upload_unanswered' => lang('No answer came back for {var:1}. It may have arrived all the same: look in the folder before you send it again.'),
    'upload_done' => lang('{var:1} file(s) were uploaded.'),
    'uploaded_shrunk' => lang('{var:1} picture(s) were made smaller, to {var:2} px on the longest edge. The limit is in Site Settings › Features › Images.'),
    'extracted_renamed' => lang('Extracted under a new name: {var:1}. A file name is its address, so a taken name gets a number and letters an address cannot carry are replaced.'),
    'uploaded_renamed' => lang('Uploaded under a new name: {var:1}. A file name is its address, so a taken name gets a number and letters an address cannot carry are replaced.'),
    'renamed_as' => lang('Saved as {var:1}: a file name is its address, so letters an address cannot carry are replaced and a taken name gets a number.'),
    'drop_to_upload' => lang('Drop files here to upload them into this folder'),
    'drop_to_pick_folder' => lang('Drop files here to upload them. You will choose the folder next.'),
    'no_preview' => lang('No preview is available for this item.'),
    'file_closed' => lang('You may not open this file.'),
    'preview' => lang('Preview'),
    'details' => lang('Details'),
    'description' => lang('Description'),
    'dimensions' => lang('Dimensions'),
    'video_length' => lang('Duration'),
    'video_pixels' => lang('Size in pixels'),
    'modified_by' => lang('by {var:1}'),
    'view_access' => lang('View'),
    'edit_access' => lang('Edit'),
    'no_access' => lang('None'),
    'inherited_from_parent' => lang('Inherited from parent folder'),
    'inherited_from' => lang('Inherited from {var:1}'),
    'expiration_date' => lang('Access ends on'),
    'access_end_hint' => lang('Leave empty for access with no end date.'),
    'access_until' => lang('Access until {var:1}'),
    'access_expired_on' => lang('Ended on {var:1}'),
    'access_user_rights' => lang('User rights'),
    'folder_total' => lang('In total, inside'),
    'rights_users_count' => lang('{var:1} user(s) with a right on this folder'),
    'access_no_users_yet' => lang('No user holds a right here yet. Find one below to add.'),
    'access_add_user' => lang('Add a user'),
    'access_add_user_placeholder' => lang('Name, username or e-mail address'),
    'access_no_user_found' => lang('No user found.'),
    'save' => lang('Save'),
    'user_column' => lang('User'),
    'rights_column' => lang('Rights'),
    'rights_for_user' => lang('Rights for {var:1}'),
    'no_basic_users' => lang('There are no users with a basic user role.'),
    'access_note' => lang('Access control for all pages and files in this folder'),
    'rights_note' => lang('Edit rights also apply to all folders within this folder.'),
    'disk_usage' => lang('Disk Usage'),
    'up' => lang('Up'),
    'root' => lang('My Folders'),
    'moved' => lang('{var:1} item(s) were moved.'),
    'pasted' => lang('{var:1} item(s) were pasted.'),
    'renamed' => lang('The item was renamed successfully.'),
    'optimized' => lang('Optimized'),
    'counts_label' => lang('{var:1} folder(s), {var:2} page(s), {var:3} file(s)'),
    'counts_styles' => lang('{var:1} page style(s)'),
    'counts_short_links' => lang('{var:1} short link(s)'),
    'delete_folder_title' => lang('Delete Folder and Contents'),
    'delete_folder_summary' => lang('The folder {var:1} and everything inside it will be permanently deleted:'),
    'delete_folder_empty' => lang('The folder is empty.'),
    'delete_folder_upload_fields' => lang('{var:1} form field(s) save their uploads in this folder or a folder inside it. Until the field is given another folder, its later uploads go into another folder or show in no list of the File Manager.'),
    'type_name_to_confirm' => lang('Type the folder name to confirm.'),
    'name_does_not_match' => lang('The name does not match.'),
    'deleting' => lang('Deleting'),
    'moving_to_bin' => lang('Moving to the Recycle Bin'),
    'count_folders' => lang('{var:1} folder(s)'),
    'count_pages' => lang('{var:1} page(s)'),
    'count_files' => lang('{var:1} file(s)'),
    'count_product_groups' => lang('{var:1} product group(s)'),
    'count_products' => lang('{var:1} product(s)'),
    'count_short_links' => lang('{var:1} short link(s)'),
    'delete_folder_done' => lang('The folder and its contents were deleted.'),
    'delete_folder_partial' => lang('Some items could not be deleted.'),
    'cancel' => lang('Cancel'),
    'classic_views' => lang('Classic views'),
    'recycle_bin' => lang('Recycle Bin'),
    'empty_bin' => lang('Empty Recycle Bin'),
    'restore' => lang('Restore'),
    'bin_deleted' => lang('Deleted on'),
    'backup_kind' => lang('Backup type'),
    'location' => lang('Location'),
    'bin_deleted_by' => lang('by {var:1}'),
    'bin_restores_to' => lang('Restores to'),
    'bin_purged_in' => lang('Deleted for good in'),
    'archived_status' => lang('Archived: closed to visitors (410)'),
    'archived_no_effect' => lang('No effect while the folder is archived.'),
    'delete_permanently' => lang('Delete Permanently'),
    'page_style' => lang('Page Style'),
    'bin_banner' => lang('Items here are deleted permanently after {var:1} days.'),
    'bin_confirm_empty' => lang('WARNING: {var:1} item(s) in the Recycle Bin will be permanently deleted.'),
    'open_forms' => lang('Open Forms'),
    'make_home_again' => lang('Make it the home page again'),
    'open_name_holder' => lang('Open the folder holding the name'),
    'days_left' => lang('{var:1} day(s) left'),
    'sort_by' => lang('Sort by'),
    'view_label' => lang('View'),
    'grid_view' => lang('Grid view'),
    'list_view' => lang('List view'),
    'ascending' => lang('Ascending'),
    'descending' => lang('Descending'),
    'open_containing_folder' => lang('Open containing folder'),
    'bin_folder_confirm' => lang('The folder {var:1} and everything inside it will be moved to the Recycle Bin.'),
    'bin_folders_confirm' => lang('{var:1} folder(s) and their contents will be moved to the Recycle Bin.'),
    // The bulk confirmation. Several items cannot be confirmed by typing a
    // name, so the operator types one agreed word instead.
    'delete_many_title' => lang('Delete Selected Items'),
    'delete_many_bin' => lang('The selected items will be moved to the Recycle Bin:'),
    'delete_many_hard' => lang('The selected items will be permanently deleted:'),
    'delete_many_folder_note' => lang('Everything inside the selected folders goes with them.'),
    'type_word_to_confirm' => lang('Type {var:1} to confirm.'),
    'confirm_word' => lang('CONFIRM'),
    'word_does_not_match' => lang('The word does not match.'),
    'folders_word' => lang('Folders'),
    'product_groups_word' => lang('Product Groups'),
    'products_word' => lang('Products'),
    'publish_item' => lang('Publish'),
    'unpublish_item' => lang('Unpublish'),
    'undo' => lang('Undo'),
    'redo' => lang('Redo'),
    'undone' => lang('The last action was undone.'),
    'undone_part' => lang('The last action was undone only in part.'),
    'redone' => lang('The action was redone.'),
    'redone_part' => lang('The action was redone only in part.'),
    'nothing_to_undo' => lang('Nothing to undo.'),
    'nothing_to_redo' => lang('Nothing to redo.'),
    'optimize_all' => lang('Optimize all ({var:1})'),
    'optimizing' => lang('Optimizing images'),
    'optimized_done' => lang('{var:1} images were optimized'),
    'converted_done' => lang('WebP copies were prepared for {var:1} images'),
    'move_to_bin' => lang('Move to Recycle Bin'),
    'convert_webp' => lang('Prepare WebP'),
    'convert_webp_all' => lang('Prepare WebP for all ({var:1})'),
    'converting' => lang('Preparing WebP'),
    'webp_copy_fact' => lang('WebP copy {var:1} ({var:2}% lighter)'),
    'folder_settings' => lang('Folder Settings'),
    'sorting' => lang('Sorting'),
    'sorting_whole_number' => lang('Sorting is a whole number from -9999 to 9999.'),
    'sorting_note' => lang('The order of this folder among the folders beside it'),
    'archive' => lang('Archive'),
    'archive_note' => lang('For pages and files no longer in use. While on, the pages directly in this folder answer visitors with 410 (gone), and its pages and files leave the Pages, Files and Pictures views, the site search and the editor pickers. Its files stay reachable at their address.'),
    'desktop_style' => lang('Desktop Page Style'),
    'mobile_style' => lang('Mobile Page Style'),
    'styles_note' => lang('Default page styles for the pages in this folder'),
    'resize_optimize' => lang('Resize to {var:1} pixels and optimize'),
    'resize_optimize_all' => lang('Resize all to {var:1} pixels and optimize ({var:2})'),
    'desktop_style_short' => lang('Desktop Style'),
    'mobile_style_short' => lang('Mobile Style'),
    'impact' => lang('Impact'),
    'impact_hint' => lang('How much fixing this page would gain: (100 − SEO score) × log10(1 + views). The higher, the sooner.'),
    'views_in_window' => lang('{var:1} views in the last {var:2} days'),
    'impact_window_days' => (string) (function_exists('pg_seo_impact_window_days') ? pg_seo_impact_window_days() : 30),
    'form_attachment' => lang('Form attachment'),
    'form_attachment_hint' => lang('Sent with a submitted form: visitors cannot open it, even in a public folder, unless a view shows its record.'),
    'inherited_style' => lang('Inherited from parent folder'),
    'views_label' => lang('{var:1} views'),
    'features' => lang('Features'),
    'sitemap_label' => lang('Site Map'),
    'searchable_label' => lang('Searchable'),
    'comments_label' => lang('Comments'),
    'backups' => lang('Backups'),
    'backups_note' => lang('Website backups on the server. They are stored outside the web site, so they can only be downloaded from here.'),
    'backups_empty' => lang('There are no backups yet.'),
    'backups_rowless' => lang('Visit, view and request records are not backed up'),
    'backups_rowless_note' => lang('Database backups leave out the rows of visit records, page view counts, form item view counts, the firewall, performance and API request logs and the Search Console figures: those tables are backed up empty. The daily visitor summary and the hourly visitor chart are backed up in full; the Search Console figures of the last 90 days are downloaded again after a restore.'),
    // Short links: a name at the root of the site that stands for something
    // else. They sit under Pages because a page is what most of them point at.
    'short_links' => lang('Short Links'),
    'short_link' => lang('Short Link'),
    'short_links_empty' => lang('There are no short links yet.'),
    'short_links_count' => lang('{var:1} short link(s)'),
    'short_links_note' => lang('Names at the root of the site that stand for a page, a product, a file or an address somewhere else.'),
    'destination' => lang('Destination'),
    'flags' => lang('Marks'),
    'product_group_word' => lang('Product Group'),
    'destination_type' => lang('Destination Type'),
    'visit' => lang('Visit'),
    'create' => lang('Create'),
    'url_word' => lang('URL'),
    'catalog_page' => lang('Catalog Page'),
    'catalog_detail_page' => lang('Catalog Detail Page'),
    'tracking_code' => lang('Tracking Code'),
    'tracking_code_note' => lang('Added to the address as ?t= so this link can be told apart in the reports.'),
    'short_link_url_note' => lang('Enter URL that visitor should be redirected to'),
    'short_link_named' => lang('The short link has been created. Now give it the name people will type.'),
    'short_link_name_note' => lang('What people type after the address of the site. Renaming it changes the link; the old one stops working.'),
    'short_link_delete_confirm' => lang('{var:1} short link(s) will be deleted for good. Short links have no Recycle Bin.'),
    'link_mode' => lang('How it opens'),
    'link_mode_permanent' => lang('Permanent: an address you name, for good'),
    'link_mode_once' => lang('One-time: a generated address, for the first visit only'),
    'link_mode_timed' => lang('Timed: an address you name, until a time you choose'),
    'link_duration' => lang('Valid for'),
    'link_renew' => lang('New validity'),
    'link_renew_keep' => lang('Leave as it is'),
    'link_state' => lang('Status'),
    'link_uses' => lang('Times opened'),
    'link_once_title' => lang('One-time link'),
    'link_once_note' => lang('This address is shown only now. Copy it and send it; the first visit spends it.'),
    'link_copy' => lang('Copy'),
    'link_copied' => lang('Copied'),
    'link_done' => lang('Close'),
    'link_no_rename' => lang('A link with a generated address has no name to change.'),
    'link_no_visit' => lang('The address of a one-time link is shown only when it is made.'),
    // How it answers and the name and address rules, in the words of the
    // classic add and edit screens.
    'link_answer' => lang('How it answers'),
    'link_answer_note' => lang('A redirect sends visitors to the destination\'s own address and keeps their query string: 301 for the old address of a page that moved, 302 for a while.'),
    'short_link_name_rule' => pg_short_link_name_rule_text(),
    'short_link_name_paste' => lang('An old address can be pasted as it is: only its path is kept. A name with a * is tried only where no page answers, and it always redirects.'),
    'short_link_url_stars' => lang('With a * in the name, $1 to $9 put here what each * matched, after the host name.'),
    'select_one' => lang('Select'),
    'create_backup' => lang('Create Backup'),
    'backing_up' => lang('Backing up'),
    'backup_created' => lang('The backup is ready. Give it a name that says why it was taken.'),
    'backups_counts' => lang('{var:1} item(s)'),
    'compress_and_download' => lang('Compress and download'),
    'compressing' => lang('Compressing'),
    'extracting' => lang('Extracting'),
    'compress_zip' => lang('Compress into a zip ({var:1})'),
    'extract_here' => lang('Extract here'),
    'extract_confirm' => lang('{var:1} will be extracted into a new folder. File types that can run on a web site (php, htaccess, web.config and similar) are not extracted.'),
    'archive_name' => lang('archive'),
    'backup_delete_confirm' => lang('{var:1} item(s) will be deleted from the server for good. There is no Recycle Bin for backups. Continue?'),
    'permissions' => lang('Permissions'),
    'current_permissions' => lang('Current permissions'),
    'apply_to_contents' => lang('Apply to everything inside as well'),
    'permissions_note' => lang('755 for folders and 644 for files is the usual choice. Some servers do not allow this to be changed from a web page.'),
    'zip_unavailable' => lang('This server cannot create zip archives (the zip extension is missing).'),
    'actions' => lang('Action'),
    'shared_folders' => lang('Shared Folders'),
    'shared_note' => lang('Membership and private folders that were opened to specific users.'),
    'shared_empty' => lang('No folder has been opened to a specific user yet.'),
    'shared_counts' => lang('{var:1} shared folder(s), {var:2} person(s)'),
    'contact_column' => lang('Contact Person'),
    'no_contact' => lang('No contact record'),
    'people_count' => lang('{var:1} person(s)'),
    'noindex_label' => lang('Close to Search Engines (noindex)'),
    'nofollow_label' => lang('Do Not Follow Links on This Page (nofollow)'),
    'bulk_edit_pages' => lang('Bulk Edit Pages'),
    'bulk_edit_pages_menu' => lang('Bulk edit pages ({var:1})'),
    'bulk_edit_pages_count' => lang('{var:1} pages will be updated. Fields left on "Do not change" are not touched.'),
    'do_not_change' => lang('Do not change'),
    'bulk_sitemap_note' => lang('Include these pages in sitemap.xml so search engines can find them.'),
    'bulk_search_note' => lang('Allow these pages to appear in site search results.'),
    'bulk_comments_note' => lang('Allow visitors to comment on these pages.'),
    'bulk_noindex_note' => lang('Ask search engines not to index these pages.'),
    'bulk_nofollow_note' => lang('Ask search engines not to follow the links on these pages.'),
    'bulk_style_note' => lang('Only classic pages are restyled. A page the Page Design Studio opens keeps its own style, because it carries its own layout.'),
    'bulk_edit_files' => lang('Bulk Edit Files'),
    'bulk_edit_files_menu' => lang('Bulk edit files ({var:1})'),
    'bulk_edit_files_count' => lang('{var:1} files will be updated. Fields left on "Do not change" are not touched.'),
    'bulk_move_to_folder' => lang('Move to folder'),
    'bulk_design_note' => lang('Design files are the theme\'s own assets: everyone sees them, only designers may change them.'),
    'bulk_description_mode' => lang('Description'),
    'bulk_description_set' => lang('Replace with the text below'),
    'bulk_description_clear' => lang('Clear'),
    'bulk_description_text' => lang('New description'),
    'bulk_optimize_label' => lang('Optimize images'),
    'bulk_optimize_none' => lang('Do not optimize'),
    'bulk_optimize_only' => lang('Compress only, keep the original size'),
    'bulk_optimize_files' => lang('{var:1} of the selected files are images that can be optimized.'),
    'bulk_edit_products' => lang('Bulk Edit Products'),
    'bulk_edit_products_menu' => lang('Bulk edit products ({var:1})'),
    'bulk_edit_products_count' => lang('{var:1} products will be updated. Fields left on "Do not change" are not touched.'),
    'bulk_status_label' => lang('Status'),
    'bulk_publish' => lang('Publish'),
    'bulk_unpublish' => lang('Unpublish'),
    'bulk_price_label' => lang('Price'),
    'bulk_price_increase' => lang('Increase by an amount'),
    'bulk_price_decrease' => lang('Decrease by an amount'),
    'bulk_price_increase_percent' => lang('Increase by a percentage'),
    'bulk_price_decrease_percent' => lang('Decrease by a percentage'),
    'bulk_price_note' => lang('A product whose price the change would take to zero or below is left alone.'),
    // Markup, put on the page as it is.
    'bulk_price_hint_html' => pg_bulk_price_change_hint_html(),
    'bulk_inventory_label' => lang('Track inventory'),
    'bulk_quantity_label' => lang('Inventory quantity'),
    'bulk_quantity_value' => lang('Set to this quantity'),
    'bulk_quantity_increase' => lang('Increase by'),
    'bulk_quantity_decrease' => lang('Decrease by'),
    'stock_location' => lang('Location'),
    'bulk_tax_label' => lang('Tax rate'),
    'bulk_tax_set' => lang('Set the tax rate to the value below'),
    'bulk_tax_zone' => lang('Follow the tax zone (clear the product rate)'),
    'bulk_zones_allow' => lang('Allow these shipping zones'),
    'bulk_zones_disallow' => lang('Remove these shipping zones'),
    'bulk_group_add' => lang('Add to product group'),
    'bulk_group_remove' => lang('Remove from product group'),
    'bulk_group_note' => lang('A product can be in several groups; removing it from one leaves the others alone.'),
    'bulk_barcodes' => lang('Assign a barcode to products that do not have one'),
    'amount' => lang('Amount'),
    'percentage' => lang('Percentage'),
    'seo_score_label' => lang('SEO Score'),
    'seo_not_ready' => lang('SEO score has not been calculated yet.'),
    'seo_detail' => lang('SEO Detail'),
    'yes' => lang('Yes'),
    'no' => lang('No'),
    'new_label' => lang('New'),

    // Catalog
    'store' => lang('Store'),
    'product_groups' => lang('Product Groups'),
    'all_products' => lang('All Products'),
    'all_variant_sets' => lang('All Variant Sets'),
    'variant_sets_count' => lang('{var:1} variant set(s)'),
    'short_description' => lang('Short Description'),
    'product_name' => lang('Product Name'),
    'commerce_access' => lang('Commerce Management Rights'),
    'commerce_manage' => lang('Allow User to manage all commerce (i.e. products, shipping, tax, and orders)'),
    'commerce_reports' => lang('Allow User to manage all commerce reports (i.e. order reports & shipping report)'),
    'commerce_offline_payment' => lang('Allow User to set offline payment option for orders'),
    'commerce_access_note' => lang('These rights cover the whole store, not one product group. They are the same switches the user screen carries.'),
    'out_of_stock_in_group' => lang('{var:1} product(s) are out of stock'),
    'backorder_label' => lang('Backorder'),
    'product' => lang('Product'),
    'products' => lang('Products'),
    'category' => lang('Category'),
    'variant_set' => lang('Variant Set'),
    'catalog_root' => lang('Product Groups'),
    'catalog_counts' => lang('{var:1} group(s), {var:2} product(s)'),
    'catalog_totals' => lang('Catalog: {var:1} product(s) in {var:2} group(s)'),
    'catalog_empty' => lang('This group has nothing in it yet.'),
    'group_disabled' => lang('Not published'),
    // Not the shared 'Published' key: that one reads as the thing that was
    // published, and this cell is saying where the row is right now.
    'group_published' => lang('Live on the site'),
    'featured' => lang('Featured'),
    'display_type' => lang('Display Type'),
    'direct_products' => lang('Products in this group'),
    'deep_products' => lang('Including subgroups'),
    'price_range' => lang('Price range'),
    'in_stock' => lang('In stock'),
    'out_of_stock' => lang('Out of stock'),
    'not_tracked' => lang('Stock not tracked'),
    'member_of' => lang('In these groups'),
    'appears_on' => lang('Appears on these pages'),
    'appears_nowhere' => lang('No page shows this yet.'),
    'appears_loading' => lang('Looking for the pages…'),
    'open_in_catalog' => lang('Open in the catalog'),
    'file_manager' => lang('File Manager'),
    'folders_files' => lang('Folders and Files'),
    'classic_group_tree' => lang('Classic product group tree'),
    'price' => lang('Price'),
    'status' => lang('Status'),
    'quantity' => lang('Quantity'),
    'address' => lang('Address'),
    'new_product_group' => lang('New Product Group'),
    'new_product' => lang('New Product'),
    'catalog_bin' => lang('Recycle Bin'),
    'restore_item' => lang('Restore'),
    'remove_from_group' => lang('Remove from this group'),
    // Taking the catalog out as a file. The submenu names the two files
    // rather than saying "format", because that is what an operator is
    // choosing between: a spreadsheet or a plain list.
    'export_products' => lang('Export Products'),
    'export_selected' => lang('Export selected'),
    'export_csv' => lang('CSV file'),
    'export_excel' => lang('Excel file'),
    'remove_from_group_confirm' => lang('{var:1} will be taken out of this group. The product itself is not deleted and stays in its other groups.'),
    'bin_empty_note' => lang('Nothing here. Deleted groups and products wait here before they are removed for good.'),
    'bin_files_empty_note' => lang('Nothing here. Deleted folders, pages and files wait here before they are removed for good.'),
    // The two values of product_groups.display_type, named the way the edit
    // screen names them. The raw enum was reaching the panel before this.
    'display_browse' => lang('Browse'),
    'display_select' => lang('Select'),
    // The column that holds a file's size holds a group's contents in the
    // store, where nothing has a size at all, so it is named for what is in it.
    'contents' => lang('Content'),
    // Said before a bulk delete, the way the folder screen says how many
    // folders are about to move. What a group takes with it is the part an
    // operator cannot see from the grid, so the sentence says it out loud.
    'catalog_bin_groups' => lang('{var:1} product group(s) and everything under them will be moved to the Recycle Bin. The products in them are not deleted and stay in their other groups.'),
    'catalog_bin_products' => lang('{var:1} product(s) will be moved to the Recycle Bin.'),
    'catalog_bin_mixed' => lang('{var:1} product group(s) with everything under them, and {var:2} product(s), will be moved to the Recycle Bin. The products in the groups are not deleted and stay in their other groups.'),
    'catalog_purge_offers' => lang('Offers that need a new product after this delete: {var:1}.'),
    'catalog_purge_offers_more' => lang('Offers that need a new product after this delete: {var:1} and {var:2} more.'),
    'catalog_purge_confirm' => lang('{var:1} item(s) will be permanently deleted. This cannot be undone.'),
    // The selection strip along the bottom: what is picked, and what can be
    // done with it.
    'items_selected' => lang('{var:1} item(s) selected'),
    'clear_selection' => lang('Clear selection'),
    'more_actions' => lang('More actions'),
    // Picking a destination from a list rather than dragging onto it.
    'move_to' => lang('Move to...'),
    'copy_to' => lang('Copy to...'),
    'move_here' => lang('Move here'),
    'copy_here' => lang('Copy here'),
    'choose_folder' => lang('Choose a folder'),
    'choose_group' => lang('Choose a product group'),
    'you_are_here' => lang('You are here'),
    'filter_targets' => lang('Filter'),
    'no_target_match' => lang('Nothing matches what you typed.'),
    // In the store the two are different operations rather than two words for
    // one: moving takes the product out of the group it is in, adding leaves
    // it there as well.
    'move_into_group' => lang('Move into group'),
    'add_to_group' => lang('Add to group'),
    'add_to_group_note' => lang('The product stays in the groups it is already in.'),
    'move_into_group_note' => lang('The product is taken out of the group it is shown in.'),
    // Taking the address of something, in the three shapes it is asked for.
    'copy_address' => lang('Copy address'),
    'copy_full_url' => lang('Full address'),
    'copy_site_path' => lang('Site path'),
    'copy_as_html' => lang('As HTML'),
    // A product's name is its code, and a code is copied far more often than
    // it is read out: into a marketplace listing, an invoice, a supplier mail.
    'copy_name' => lang('Copy name'),
    'copied' => lang('Copied'),
    'copy_failed' => lang('The address could not be copied.'),
    'address_refused' => lang('A file ending in {var:1} cannot be opened or downloaded at its own address. To share it, upload it as .zip or .txt.'),
    'moved_to_bin_count' => lang('{var:1} item(s) moved to the Recycle Bin'),
    // The fallback when an endpoint answers without a sentence of its own.
    'updated' => lang('Updated'),
    // How large the tiles are drawn.
    // Finding out what would break before something is deleted.
    // Which columns the list draws.
    'columns' => lang('Columns'),
    'columns_reset' => lang('Show every column'),
    'columns_widths_reset' => lang('Reset column widths'),
    'column_resize' => lang('Resize column {var:1}'),
    // The two short lists above the tree.
    'pinned' => lang('Pinned'),
    'recent' => lang('Recent'),
    'pin_here' => lang('Pin to the sidebar'),
    'unpin_here' => lang('Remove from the sidebar'),
    'where_used' => lang('Where is it used?'),
    'ask_assistant' => lang('Ask the assistant'),
    'where_used_looking' => lang('Looking through the site...'),
    'where_used_none' => lang('Nothing on the site refers to this file.'),
    'where_used_none_page' => lang('Nothing on the site refers to this page.'),
    'where_used_count' => lang('Referred to in {var:1} place(s)'),
    'where_used_more' => lang('Only the first of them are listed.'),
    // The question before a file that is named somewhere gets a new name.
    'rename_file_title' => lang('Rename {var:1}?'),
    'rename_file_to' => lang('New name: {var:1}'),
    // A copy of a file posted into a Workspace channel.
    'ws_send' => lang('Send to a channel'),
    'ws_send_none' => lang('There is no channel you can write in.'),
    'ws_sent' => lang('Sent to {var:1}.'),
    'ws_open_channel' => lang('Open the channel'),
    // Renaming a whole selection by a rule rather than one at a time.
    'bulk_rename' => lang('Bulk Rename'),
    'bulk_rename_menu' => lang('Rename {var:1} item(s)...'),
    'rename_mode' => lang('What to change'),
    'rename_mode_replace' => lang('Find and replace'),
    'rename_mode_affix' => lang('Add a prefix or a suffix'),
    'rename_mode_number' => lang('Number them in order'),
    'rename_find' => lang('Find'),
    'rename_replace' => lang('Replace with'),
    'rename_prefix' => lang('Text at the start'),
    'rename_suffix' => lang('Text at the end'),
    'rename_pattern' => lang('Pattern'),
    'rename_pattern_note' => lang('# is where the number goes: urun-### gives urun-001. {name} is the name it has now.'),
    'rename_pattern_default' => lang('photo-###'),
    'rename_start' => lang('Start at'),
    'rename_case' => lang('Match upper and lower case'),
    'rename_keep_extension' => lang('Keep the file extension'),
    'rename_preview' => lang('Preview'),
    'rename_unchanged' => lang('unchanged'),
    'rename_clash' => lang('the same name twice'),
    'rename_held' => lang('another selected item has this name'),
    'rename_nothing' => lang('Nothing would change.'),
    'rename_apply' => lang('Rename {var:1} item(s)'),
    'rename_server_note' => lang('File names are shown as they will be saved: accented letters become plain letters, spaces and signs become underscores.'),
    'renaming' => lang('Renaming'),
    'rename_done' => lang('{var:1} item(s) renamed'),
    // Editing a figure in the list rather than opening the product.
    'edit_here' => lang('Edit here'),
    'edit_here_hint' => lang('Double-click to change it here'),
    'tile_size' => lang('Size'),
    'tile_small' => lang('Small'),
    'tile_medium' => lang('Medium'),
    'tile_large' => lang('Large'),
    'tile_xlarge' => lang('Extra large'),
    // Narrowing the listing by what things are rather than by their name.
    'filters' => lang('Filters'),
    'clear_filters' => lang('Clear filters'),
    'remove_filter' => lang('Remove filter: {var:1}'),
    'filters_on' => lang('{var:1} filter(s) on'),
    'filters_showing' => lang('{var:1} of {var:2} shown'),
    'filter_images' => lang('Pictures'),
    'filter_unoptimized' => lang('Not optimised'),
    'filter_large_files' => lang('Larger than 1 MB'),
    'filter_no_description' => lang('No description'),
    'filter_design' => lang('Design files'),
    'filter_archived' => lang('Archived items'),
    'filter_not_in_sitemap' => lang('Not in the sitemap'),
    'filter_low_seo' => lang('SEO score under 50'),
    'filter_out_of_stock' => lang('Out of stock'),
    'filter_unpublished' => lang('Not published'),
    'filter_no_image' => lang('No picture'),
    'filter_no_price' => lang('No price'),
    'filter_variant_sets' => lang('Variant sets'),
    'filter_nothing_matches' => lang('Nothing here matches the filters.'),
    'search_nothing_matches' => lang('Nothing here matches the search.'),
    // The full-screen look at one item, and the way out of it.
    'quick_look' => lang('Quick look'),
    'quick_look_hint' => lang('Space closes, the arrow keys walk the folder'),
    'previous_item' => lang('Previous'),
    'next_item' => lang('Next'),
    'close' => lang('Close'),
    // The ERP documents: read-only folders of the accounting module.
    'erp_files' => lang('ERP Files'),
    'erp_docs_count' => lang('{var:1} document(s)'),
    'erp_folders_count' => lang('{var:1} folder(s)'),
    'erp_showing' => lang('Showing {var:1} of {var:2} documents'),
    'erp_load_more' => lang('Show more ({var:1} of {var:2})'),
    'erp_read_only' => lang('Read-only'),
    'erp_read_only_note' => lang('ERP documents are read-only here. They are changed, cancelled or returned on their own screens.'),
    'erp_folder_empty' => lang('There are no documents in this folder yet.'),
    'erp_search_placeholder' => lang('Number, GİB number, ETTN, account, tax number or order'),
    'erp_sales_invoice' => lang('Sales invoice'),
    'erp_return_invoice' => lang('Return invoice'),
    'erp_purchase_invoice' => lang('Purchase invoice'),
    'erp_draft_invoice' => lang('Draft invoice'),
    'erp_edoc' => lang('e-Document'),
    'erp_einvoice' => lang('e-Invoice'),
    'erp_earchive' => lang('e-Archive'),
    'erp_waybill' => lang('Delivery Note'),
    'erp_ewaybill' => lang('e-Delivery Note'),
    'erp_letter' => lang('Reconciliation Letter'),
    'erp_expense' => lang('Expense receipt'),
    'erp_goto_expense' => lang('Go to the expense'),
    'erp_supplier' => lang('Supplier'),
    'erp_category' => lang('Category'),
    'erp_cancelled' => lang('Cancelled'),
    'erp_sent' => lang('Sent'),
    'erp_goto_invoice' => lang('Go to the invoice'),
    'erp_goto_waybill' => lang('Go to the delivery note'),
    'erp_goto_draft' => lang('Open the draft'),
    'erp_goto_reconciliation' => lang('Go to the reconciliation'),
    'erp_goto_account' => lang('Go to the account'),
    'erp_goto_order' => lang('Go to the order'),
    'erp_copy_number' => lang('Copy document number'),
    'erp_number' => lang('Document Number'),
    'erp_gib_number' => lang('GİB Number'),
    'erp_ettn' => lang('ETTN'),
    'erp_date' => lang('Date'),
    'erp_ship_date' => lang('Ship date'),
    'erp_account' => lang('Ledger account'),
    'erp_recipient' => lang('Recipient'),
    'erp_tax_number' => function_exists('erp_tax_id_label') ? erp_tax_id_label() : ((pg_erp_store_country() === 'TR') ? lang('VKN / TCKN') : lang('Tax number')),
    'erp_balance' => lang('Balance'),
    'erp_order' => lang('Order'),
    'erp_invoice' => lang('Invoice'),
    'erp_carrier' => lang('Carrier'),
    'erp_plate' => (lang(array('string' => 'Plate (of a vehicle)', 'if_known' => true)) ?? lang('Plate')),
    'erp_sent_to' => lang('Sent to'),
    'erp_source' => lang('Source'),
    'erp_source_kept' => lang('Kept copy'),
    'erp_source_generated' => lang('Created when opened, then kept'),
    'erp_source_provider' => lang('Fetched from the provider when opened'),
    'erp_source_draft' => lang('A draft has no document yet'),
    'erp_source_record' => lang('A purchase invoice has no document of the store\'s own; the supplier\'s document is the invoice.'),
    'erp_source_missing' => lang('The copy that was sent is not on the disk'),
    'erp_show_preview' => lang('Show preview'),
    'erp_preview_generated' => lang('This document has no kept copy yet. Showing it creates the PDF and keeps it.'),
    'erp_preview_provider' => lang('Showing it asks the e-document provider for the official copy.'),
    'watch_the_tour' => lang('Watch the tour'));

// ── The guided tour ─────────────────────────────────────────────────────
//
// The tour says once, on the first visit, what is not plain from the screen
// itself: that clicking in the tree opens a folder, that half of what someone
// wants is behind the right mouse button, and that a delete waits in the
// Recycle Bin.  It then stays out of the way behind the menu.  It describes
// this screen only, never an earlier one: whoever reads it may never have seen
// that.
//
// The steps are here rather than in the engine because they need this screen's
// words and, for the one that points at the right-click menu, this screen's
// own functions.  The 'at' of each step is what the script matches on to find
// the control it belongs to.
//
// The two areas walk the same controls, but those controls do different things
// in each, so each area gets its own sentences instead of one set hedged to
// cover both.  Raise the number after the dot in the key when a tour gains or
// loses a step, and everyone watches it once more; rewording a step keeps the
// key.  A step names the control it points at by the label the screen prints
// (Filters, Grid view, More actions), never by its place or shape alone: the
// bubble is read aloud, and "the sliders beside it" names nothing to look for.
$explorer_tour_key = ($explorer_area == 'catalog') ? 'explorer_catalog.4' : 'explorer_files.5';

// The site's own days, as the bin's cleanup applies them (30 when unset).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention_overview.php');
$explorer_bin_days = pg_recycle_days_applied(pg_schema_has('config', 'recycle_retention_days') ? db_value("SELECT recycle_retention_days FROM config") : 0);

$explorer_tour = ($explorer_area == 'catalog')
    ? array(
        array(
            'at' => 'tree',
            'title' => lang('The product group tree'),
            'text' => lang('Every product group in the store is here, in the Catalog Manager panel of the main menu (on the left). Clicking one opens it, and its arrow shows or hides the groups inside it. Right-click a group to publish or unpublish it, edit it, rename it or send it to the Recycle Bin, and drag one onto another to move it.')),
        array(
            'at' => 'tree_menu',
            'title' => lang('The product group menu'),
            'text' => lang('Right-clicking a product group in the tree opens this: open it, edit it, a new product group inside it, paste, rename, duplicate, publish or unpublish it, and delete -- which sends the group and everything under it to the Recycle Bin. The store root itself cannot be renamed or deleted, so those entries are switched off on it.')),
        array(
            'at' => 'new',
            'title' => lang('The New button'),
            'text' => lang('This adds a product group, or a product, inside the group you are standing in. In All Products and All Variant Sets it offers a product on its own, because there is no one group to add it to.')),
        array(
            'at' => 'search',
            'title' => lang('Search and view'),
            'text' => lang('Search, this box, narrows what is on screen as you type, over the name and the short description both. The Filters button narrows by what things are instead: out of stock, not published, no picture, no price. Grid view and List view switch between the grid and the list, and the grid draws its tiles in four sizes (right-click, View, or hold Ctrl and turn the wheel).')),
        array(
            'at' => 'all_row',
            'title' => lang('The whole store at once'),
            'text' => lang('All Products lists every product in the store wherever it sits, and All Variant Sets does the same for variant sets. This is the quickest way to find something when you cannot remember which group it is in.')),
        array(
            'at' => 'menu',
            'title' => lang('Right-click an item'),
            'text' => lang('Right-click a group or product in the listing, or press the Menu key or Shift+F10 on it (a long press on a touch screen), and this menu opens -- shown here on the group beside it. Publish and unpublish, edit, rename, cut, copy, paste and duplicate all live in it. A product also has Remove from this group, which takes it out of the group you are looking at without deleting it. Select several items first and the menu acts on all of them.')),
        array(
            'at' => 'selection',
            'title' => lang('What you have picked'),
            'text' => lang('Pick something and the status bar under the listing says how many items are selected and becomes what can be done with them: edit, publish or unpublish, move into another group, delete, and the rest under More actions (the three dots). Move to... opens the group list with a search box, and asks the two things separately -- moving a product takes it out of the group you are looking at, adding leaves it there as well. Picking works from the keyboard too: the arrow keys walk the listing, Shift takes everything in between, and typing the first letters of a name jumps to it.')),
        array(
            'at' => 'bin',
            'title' => lang('The Recycle Bin'),
            'text' => lang(array('string' => 'A deleted group or product is switched off and waits here instead of disappearing, and a group brings everything under it along. Restoring puts it back the way it was. Anything still here after {var:1} day{suffix:1} is removed for good.', 'vars' => $explorer_bin_days, 'suffix' => ($explorer_bin_days === 1) ? '' : 's'))),
        array(
            'at' => 'more',
            'title' => lang('Everything else'),
            'text' => lang('More, the three dots at the end of the toolbar, is where the preview panel is switched on and off, and Commerce Management Rights lives there too. So does Watch the tour, if you would like to see this again.')))
    : array(
        array(
            'at' => 'tree',
            'title' => lang('The folder tree'),
            'text' => lang('Every folder on the site is here, in the File Manager panel of the main menu (on the left). Clicking one opens it, and its arrow shows or hides the folders inside it. Right-click a folder for its own menu: a new folder, rename, access rules, settings and delete. Dragging one onto another moves it.')),
        array(
            'at' => 'artifacts',
            'title' => lang('Artifacts'),
            'text' => lang('Artifacts lists everything made in the Artifact Canvas, whatever folder it is in: pictures, animations, videos and presentations. Double-click one, or press Enter on it, and it opens in the canvas with its layers. A small badge marks the same files in every other view.')),
        array(
            'at' => 'tree_menu',
            'title' => lang('The folder menu'),
            'text' => lang('Right-clicking a folder in the tree opens this: open it, a new folder inside it, upload a file into it, paste, rename, folder settings, access rules, duplicate and delete. The site root itself cannot be moved, duplicated or deleted, so those entries are switched off on it; its folder settings hold the site\'s default page styles.')),
        array(
            'at' => 'new',
            'title' => lang('The New button'),
            'text' => lang('This adds things where you are standing. Inside a folder it offers New Folder, New File, New Spreadsheet, New Document, New Image, New Presentation and New Page; each new file asks its name first. In a view across everything it offers only what belongs there. You can also drop files, and whole folders, straight onto the screen.')),
        array(
            'at' => 'search',
            'title' => lang('Search and view'),
            'text' => lang('Search, this box, narrows what is on screen as you type. The Filters button narrows by what things are instead -- pictures nobody has optimised, files with no description, pages missing from the sitemap -- and while one is on, a line above the listing says how many are on and what is shown, with Clear filters to bring everything back. Grid view and List view switch between the grid and the list; the list sorts by name, size and date when you click a column heading, and the grid draws its tiles in four sizes (right-click, View, or hold Ctrl and turn the wheel).')),
        array(
            'at' => 'menu',
            'title' => lang('Right-click an item'),
            'text' => lang('Right-click a folder, page or file in the listing, or press the Menu key or Shift+F10 on it (a long press on a touch screen), and this menu opens -- shown here on the folder beside it. Cut, copy, paste, duplicate, rename and delete all live in it, along with Copy address and the things that only fit one kind of item, such as optimising a picture or extracting an archive. Select several items first and the menu acts on all of them.')),
        array(
            'at' => 'selection',
            'title' => lang('What you have picked'),
            'text' => lang('Pick something and the status bar under the listing says how many items are selected and becomes what can be done with them: open, move, download, delete, and the rest under More actions (the three dots). Move to... opens a list of every folder with a search box, so a folder four levels down needs no dragging at all. Picking works from the keyboard too: the arrow keys walk the listing, Shift takes everything in between, and typing the first letters of a name jumps to it.')),
        array(
            'at' => 'bin',
            'title' => lang('The Recycle Bin'),
            'text' => lang(array('string' => 'Deleted folders, pages and files wait here instead of disappearing, and restoring one puts it back where it came from. Anything still here after {var:1} day{suffix:1} is removed for good.', 'vars' => $explorer_bin_days, 'suffix' => ($explorer_bin_days === 1) ? '' : 's'))),
        array(
            'at' => 'more',
            'title' => lang('Everything else'),
            'text' => lang('More, the three dots at the end of the toolbar, is where the preview panel is switched on and off, and the views across everything are there too. So is Watch the tour, if you would like to see this again.')));

echo
    pg_page_shell(
        ($explorer_area == 'catalog')
            ? array(
                'title' => lang('Catalog Manager'),
                'extra classes' => 'products file-manager',
                'icon' => 'store',
                'heading' => lang('Catalog Manager'),
                'heading_description' => lang('Browse and edit product groups, variant sets and products'),
                'tour' => $explorer_tour_key,
            )
            : array(
                'title' => lang('File Manager'),
                'extra classes' => 'folders files file-manager',
                'icon' => 'folder',
                'heading' => lang('File Manager'),
                'heading_description' => lang('Browse folders, files and access rules'),
                'tour' => $explorer_tour_key,
            )
    );

// The file window's Office preview (its scripts and words, further down).
pg_office_load();
?>
<main id="content" class="container-fluid p-0">
<style>@layer custom {
/* App-shell styles for the combined explorer. Everything derives from
   Bootstrap theme variables so light and dark software themes both work;
   the access control colors come from backend.src.css. */
/* One pane serves both areas; each hides the rows that are not its own. The
   pane says its area too: where its row is drawn it is moved into the main
   menu's panel at every width (the drawer on a phone), outside #explorer_app. */
:is(#explorer_app, #explorer_tree_pane)[data-area="catalog"] .area-files { display: none !important; }
:is(#explorer_app, #explorer_tree_pane)[data-area="files"] .area-catalog { display: none !important; }

/* The tree in the File Manager's or Catalog Manager's menu panel: the menu
   gives it its width and scrolls it. */
#menu #explorer_tree_pane { width: auto; min-width: 0; border-right: 0; overflow: visible; padding: 0 0 .5rem; -webkit-user-select: none; user-select: none; }

/* A group or product that is not published reads as present but switched off,
   the same way an archived folder does. */
/* Unpublished, in the store. Half opacity alone reads as "loading" or
   "disabled control" rather than "not on the site", so the name and the icon
   say it in the colour the rest of the screen already uses for that state --
   the status column and the tile's own flag are the same red. */
.explorer-item.catalog-off .item-name,
.explorer-item.catalog-off .list-name,
.explorer-item.catalog-off .item-icon,
.explorer-item.catalog-off .list-icon { color: var(--pg-danger-fg-emphasis) !important; }
.explorer-item.catalog-off .item-thumb { outline: 2px solid var(--pg-danger); outline-offset: -2px; }
#explorer_tree_pane .tree-row.catalog-off .tree-label,
#explorer_tree_pane .tree-row.catalog-off > .bi { color: var(--pg-danger-fg-emphasis) !important; }

.tree-count { margin-left: auto; font-size: .72rem; color: var(--pg-fg-2); padding-left: .4rem; }

.catalog-chip { display: inline-block; border: 1px solid var(--pg-border-color); border-radius: 2rem;
  padding: 0 .45rem; font-size: .68rem; line-height: 1.5; opacity: .85; }

.prev-title { font-weight: 600; margin: .5rem 0 .1rem; }
.prev-kv { display: flex; justify-content: space-between; gap: .6rem; font-size: .8rem;
  padding: .2rem 0; border-bottom: 1px solid var(--pg-border-color-translucent); }
.prev-kv span:first-child { color: var(--pg-fg-2); }
.prev-kv span:last-child { text-align: right; }
.prev-group { margin-top: .9rem; }
.prev-group-title { color: var(--pg-fg-2); font-size: .68rem; letter-spacing: .05em;
  text-transform: uppercase; font-weight: 600; margin-bottom: .3rem; }
.prev-row { font-size: .8rem; padding: .12rem 0; }
.prev-row a { text-decoration: none; display: block; }

/* Edge to edge: the shell already frames the page, a second frame around
   the app just wastes pixels. */
#content { padding: 0 !important; }
#explorer_app { display: flex; flex-direction: column; height: calc(100vh - 166px); min-height: 480px; border: unset; border-radius: 0; background: var(--pg-bg-body); overflow: hidden; user-select: none; -webkit-user-select: none; }
/* The bar itself, the element that takes the slack and the search box all wear
   the house classes now (.pg-toolbar / .pg-toolbar-grow / .pg-toolbar-search in
   backend.src.css) -- this screen is where that pattern was first built, and it
   was the last one still carrying its own copy of it. */
#file_scope_menu .menu-item [data-role="check"] { opacity: 0; }
#file_scope_menu .menu-item.active [data-role="check"] { opacity: 1; }
#file_scope_menu .menu-item.active { background: var(--pg-bg-2); color: var(--pg-fg-body); }
#explorer_breadcrumb { position: relative; }
#explorer_breadcrumb.is-scrolled::before { content: ""; position: absolute; inset: 0 auto 0 0; width: 1.25rem; background: linear-gradient(to right, var(--pg-bg-body), transparent); pointer-events: none; z-index: 1; }
#explorer_breadcrumb .breadcrumb { margin: 0; flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; }
#explorer_breadcrumb .breadcrumb::-webkit-scrollbar { display: none; }
#explorer_breadcrumb .breadcrumb-item { white-space: nowrap; }
/* The open folder's name gives way last, cut at its end. Scrolled to the end
   instead, a phone's bar showed it cut at its start ("m Sayfalar ve
   Dosyalar") with the "..." menu out of sight. fitBreadcrumb() folds the
   crumbs with crumb-measure on, while the name keeps its full width. */
#explorer_breadcrumb .breadcrumb:not(.crumb-measure) > .breadcrumb-item.active:last-child { display: block; min-width: 0; overflow: hidden; text-overflow: ellipsis; }
#explorer_breadcrumb .breadcrumb-item > a { cursor: pointer; text-decoration: none; padding: .15rem .45rem; border-radius: .5rem; }
#explorer_breadcrumb .breadcrumb-item > a:hover { background: var(--pg-bg-2); }
#explorer_breadcrumb .breadcrumb-item > a.drop-target { outline: 2px dashed var(--pg-primary); outline-offset: -2px; }
/* Below 768 px the toolbar is the shared two rows (.pg-toolbar-rows): New, the search
   box and the more menu, then the tools on one line that scrolls sideways.
   The location is that line's one flexible part: it takes the room the tools
   leave, never under 8rem (the line scrolls past that), and fitBreadcrumb()
   folds its leading crumbs under "..." to fit. It is no containing block
   there, so the "..." menu hangs off the bar instead of being cut off by the
   scrolling line; the fade of a long last crumb is a mask for the same
   reason. */
@media (max-width: 767.98px) {

    #explorer_breadcrumb { display: block; flex: 1 1 auto; min-width: 8rem; position: static; }
    #explorer_breadcrumb.is-scrolled::before { display: none; }
    #explorer_breadcrumb.is-scrolled .breadcrumb { mask-image: linear-gradient(to right, transparent, #000 1.25rem); }
    /* The tools row scrolls sideways and so clips what sticks out of it: the
       Filters and Recycle Bin counts, hung half above their buttons, lost
       their top (the bin's its right side too, and the row scrolled by it).
       Here they sit in their button's corner; the utilities they carry
       are unlayered, so only !important moves them from this layer. */
    #explorer_filter_count, #recycle_bin_count { inset: -.2rem -.2rem auto auto !important; transform: none !important; }
}
#explorer_main { display: flex; flex: 1 1 auto; min-height: 0; min-width: 0; max-width: 100%; overflow: hidden; }
#explorer_tree_pane { width: 250px; min-width: 250px; overflow: auto; border-right: 1px solid var(--pg-border-color-translucent); padding: .55rem .45rem; font-size: .8rem; }
#explorer_tree_pane.pane-hidden, #explorer_preview_pane.pane-hidden { display: none !important; }
#explorer_tree_pane ul { list-style: none; margin: 0 0 0 .62rem; padding-left: .55rem; border-left: 1px solid var(--pg-border-color-translucent); }
#explorer_tree_pane > ul { margin-left: 0; padding-left: 0; border-left: 0; }
#explorer_tree_pane .tree-row { display: flex; align-items: center; gap: .32rem; padding: .17rem .4rem; border-radius: .45rem; cursor: pointer; white-space: nowrap; line-height: 1.35; color: var(--pg-fg-body); }
#explorer_tree_pane .tree-row:hover { background: var(--pg-bg-2); }
#explorer_tree_pane .tree-row.active { background: var(--pg-primary-bg-subtle); font-weight: 600; }
#explorer_tree_pane .tree-row.drop-target { outline: 2px dashed var(--pg-primary); outline-offset: -2px; }
#explorer_tree_pane .tree-toggle { width: .95rem; height: .95rem; display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto; color: var(--pg-fg-2); font-size: .58rem; border-radius: .3rem; transition: transform .12s ease; }
#explorer_tree_pane .tree-toggle.bi-chevron-right:hover { background: var(--pg-bg-1); }
#explorer_tree_pane .tree-toggle.open { transform: rotate(90deg); }
#explorer_tree_pane .tree-row:focus-visible, #explorer_tree_pane .tree-toggle:focus-visible { outline: 2px solid var(--pg-primary-ink); outline-offset: -2px; }
#explorer_tree_pane .tree-row > .bi-folder-fill, #explorer_tree_pane .tree-row > .bi-file-earmark-image { font-size: .92rem; line-height: 1; }
#explorer_tree_pane .tree-label { overflow: hidden; text-overflow: ellipsis; }
#explorer_tree_pane .tree-section-label { font-size: .62rem; letter-spacing: .08em; text-transform: uppercase; color: var(--pg-fg-3); padding: .55rem .45rem .2rem; user-select: none; }
#explorer_tree_pane > .tree-row { margin-bottom: .06rem; }
/* Rows added above the ones drawn move the scroll themselves (drawMore()). */
#explorer_content { flex: 1 1 auto; min-width: 0; overflow: auto; overflow-anchor: none; position: relative; padding: .75rem; }
#explorer_preview_pane { width: 330px; min-width: 330px; overflow: auto; border-left: 1px solid var(--pg-border-color-translucent); padding: 1rem; }
#explorer_preview_pane iframe { width: 100%; height: 280px; border: 1px solid var(--pg-border-color-translucent); border-radius: .6rem; background: #fff; }
#explorer_preview_pane img.preview-media { max-width: 100%; max-height: 280px; border-radius: .6rem; }
/* The global .table top margin would part the Details heading from its rows. */
#explorer_preview_pane h6 + .table { margin-top: 0; }
#explorer_preview_pane .preview-office { width: 100%; height: 280px; border: 1px solid var(--pg-border-color-translucent); border-radius: .6rem; }
#explorer_content::-webkit-scrollbar, #explorer_tree_pane::-webkit-scrollbar, #explorer_preview_pane::-webkit-scrollbar { width: 10px; height: 10px; }
#explorer_content::-webkit-scrollbar-thumb, #explorer_tree_pane::-webkit-scrollbar-thumb, #explorer_preview_pane::-webkit-scrollbar-thumb { background: var(--pg-bg-2); border-radius: 10px; border: 2px solid var(--pg-bg-body); }
#explorer_content::-webkit-scrollbar-thumb:hover, #explorer_tree_pane::-webkit-scrollbar-thumb:hover, #explorer_preview_pane::-webkit-scrollbar-thumb:hover { background: var(--pg-fg-3); }
/* Tile size is a setting rather than a constant: a folder of three hundred
   pictures wants them big enough to tell apart, and a folder of stylesheets
   wants as many names on screen as will fit. The three numbers move together
   -- column, picture box and glyph -- so a tile stays in proportion at every
   step instead of growing a large frame around a small icon. */
#explorer_app { --pg-tile: 136px; --pg-tile-thumb: 84px; --pg-tile-icon: 3rem; }
#explorer_grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(var(--pg-tile), 1fr)); gap: .45rem; }
.explorer-item { cursor: default; }
#explorer_grid .item-card { position: relative; border-radius: .8rem; padding: .55rem .4rem .5rem; text-align: center; --pg-lift-shadow: 0 4px 14px color-mix(in srgb, #000 8%, transparent); --pg-lift-duration: .12s; --pg-lift-also: background .12s ease; }
#explorer_grid .item-card:hover { background: var(--pg-bg-2); }
.explorer-item.selected .item-card { background: var(--pg-primary-bg-subtle) !important; box-shadow: inset 0 0 0 2px color-mix(in srgb, var(--pg-primary) 55%, transparent); }
tr.explorer-item.selected > td { background: var(--pg-primary-bg-subtle) !important; }
.explorer-item.cut-ghost { opacity: .45; }
/* Sold out, in the corner the tile leaves free. It stays above the selection
   circle rather than under it: the circle appears on hover and while selected,
   and a warning that disappears exactly when the operator reaches for the row
   is worse than one that overlaps it. */
.stock-dot { position: absolute; top: .28rem; left: .28rem; width: .55rem; height: .55rem; border-radius: 50%;
  background: var(--pg-danger); box-shadow: 0 0 0 2px var(--pg-bg-body); z-index: 3; pointer-events: none; }
#explorer_list_table .stock-dot { position: static; display: inline-block; box-shadow: none; margin-right: .3rem; vertical-align: middle; }
.sel-dot { position: absolute; top: .4rem; left: .4rem; width: 1.15rem; height: 1.15rem; border-radius: 50%; border: 2px solid var(--pg-fg-3); background: var(--pg-bg-body); display: none; align-items: center; justify-content: center; font-size: .65rem; color: transparent; cursor: pointer; z-index: 2; }
#explorer_grid .item-card:hover .sel-dot, .explorer-item.selected .sel-dot { display: flex; }
/* The check shows only on a selected tile: a hover bubble that drew it looked
   selected, as on the tile that moves under the pointer after a delete. */
.explorer-item.selected .sel-dot { background: var(--pg-primary); border-color: var(--pg-primary); color: var(--pg-on-accent); }
/* A finger has neither hover nor Ctrl, so the circle is its only way to pick a
   second item: it is always drawn there, and answers on 44 px. On a tile that
   place reaches out over the gap between tiles, away from the picture; in a
   list row it ends before the name. The insets count from inside the border. */
@media (hover: none) {
    .explorer-item .sel-dot { display: flex; }
    .explorer-item .sel-dot::before { content: ''; position: absolute; inset: -1rem -.85rem -.85rem -1rem; }
    #explorer_list_table .sel-dot::before { inset: -.925rem; }
    /* Beside the circle, which never goes away here and would lie under it. */
    #explorer_grid .stock-dot { top: .7rem; left: 1.85rem; }
}
#explorer_list_table .sel-dot { position: relative; top: auto; left: auto; display: inline-flex; margin-right: .5rem; vertical-align: middle; }
.item-thumb-area { height: var(--pg-tile-thumb); display: flex; align-items: center; justify-content: center; margin-bottom: .3rem; }
.explorer-item .item-icon { font-size: var(--pg-tile-icon); line-height: 1; position: relative; display: inline-block; }

/* A short link is drawn as what it is: a link, an arrow, and the thing it
   lands on. A link straight to an address off the site has nothing to point
   at, so it keeps the link glyph alone. */
.short-link-icon { display: inline-flex; align-items: center; justify-content: center; gap: .02em; line-height: 1; color: var(--pg-primary-fg-emphasis); }
.short-link-icon .sl-arrow { font-size: .68em; opacity: .55; margin: 0 -.08em; }
.short-link-icon .sl-target { color: var(--pg-fg-body); opacity: .85; }
.explorer-item .item-icon.short-link-icon { font-size: calc(var(--pg-tile-icon) * .67); height: var(--pg-tile-icon); }
#explorer_list_table .list-icon.short-link-icon { font-size: 1.05rem; }
.explorer-item .item-thumb { width: 100%; max-width: calc(var(--pg-tile) - 20px); height: var(--pg-tile-thumb); object-fit: cover; border-radius: .55rem; border: 1px solid var(--pg-border-color-translucent); }
.explorer-item .thumb-wrap { position: relative; display: inline-block; max-width: 100%; }
/* Thumbnail loading state. A tile carries its address in data-src and gets a
   src only when its turn comes (see the thumbnail loader), so until then it is
   a real element with no source -- which shows nothing, not the browser's
   broken-image icon. A shimmer fills that box so a folder mid-load reads as
   loading rather than broken; it stops the moment the picture is in. */
.item-thumb.pg-lazy {
  background: linear-gradient(100deg, var(--pg-bg-2) 25%, var(--pg-bg-1) 50%, var(--pg-bg-2) 75%);
  background-size: 200% 100%;
  animation: pgThumbShimmer 1.15s ease-in-out infinite;
}
/* An <img> with no source yet has no intrinsic width, and width:100% then
   resolves against a wrapper that has collapsed to it -- so the placeholder
   needs its own box while it waits. It reverts to the fluid rule above the
   moment the picture loads and pg-lazy comes off. */
.explorer-item .item-thumb.pg-lazy { width: 116px; height: 84px; }
#explorer_list_table .item-thumb.pg-lazy { width: 36px; height: 36px; }
.item-thumb.is-loaded { animation: none; }
.item-thumb.thumb-appear { animation: pgThumbAppear .24s ease-out; }
@keyframes pgThumbShimmer { 0% { background-position: 180% 0; } 100% { background-position: -180% 0; } }
@keyframes pgThumbAppear { from { opacity: .25; } to { opacity: 1; } }
/* The light drawing (pg-light-draw on <html>, backend.src.css): a folder's
   worth of moving gradients is drawn by the processor every frame, so the
   placeholders stand still. */
html.pg-light-draw .item-thumb.pg-lazy { animation: none; }
@media (prefers-reduced-motion: reduce) {
  .item-thumb.pg-lazy { animation: none; }
  .item-thumb.thumb-appear { animation: none; }
}
/* A picture that will not load becomes the file glyph on a plate, so a screen
   of missing files is never a screen of broken-image icons. The plate takes
   the width of a folder or group glyph from the tile scale: a percentage width
   resolved against the shrink-to-fit .thumb-wrap, which collapsed to the glyph
   once the picture was gone and drew a narrow, tall pill. */
.explorer-item .item-thumb-fallback {
  width: calc(var(--pg-tile-icon) * 4 / 3); height: calc(var(--pg-tile-icon) * 4 / 3);
  border-radius: .55rem;
  border: 1px solid var(--pg-border-color-translucent);
  display: inline-flex; align-items: center; justify-content: center;
  font-size: calc(var(--pg-tile-icon) * .56); color: var(--pg-fg-2); background: var(--pg-bg-2);
}
#explorer_list_table .item-thumb-fallback { width: 36px; max-width: 36px; height: 36px; border-radius: .4rem; font-size: 1rem; }
/* The corner glyph says what a tile is. Over a photo a bare glyph is a smudge
   -- a text-shadow was not enough on a busy picture -- so it sits on a small
   round plate in the page colour, the way a shortcut arrow does. The plate is
   painted from the same variable Bootstrap's bg-body uses, in one rule, so
   every kind of tile gets it without four render paths repeating a class. */
.explorer-item .access-badge {
  position: absolute; right: -5px; bottom: 1px;
  display: inline-flex; align-items: center; justify-content: center;
  width: 1.5em; height: 1.5em; font-size: .85rem; line-height: 1;
  background: var(--pg-bg-body);
  border: 1px solid var(--pg-border-color-translucent);
  border-radius: 50%;
  box-shadow: 0 1px 3px rgba(0, 0, 0, .22);
}
.explorer-item .thumb-wrap .access-badge { right: 2px; bottom: 2px; }
/* Made in the Artifact Canvas: the kind on the same plate, in the corner
   above the access badge. */
.explorer-item .artifact-badge {
  position: absolute; right: -5px; top: 1px;
  display: inline-flex; align-items: center; justify-content: center;
  width: 1.5em; height: 1.5em; font-size: .85rem; line-height: 1;
  color: var(--pg-primary-fg-emphasis);
  background: var(--pg-bg-body);
  border: 1px solid var(--pg-border-color-translucent);
  border-radius: 50%;
  box-shadow: 0 1px 3px rgba(0, 0, 0, .22);
}
.explorer-item .thumb-wrap .artifact-badge { right: 2px; top: 2px; }
/* The kinds over the Artifacts view: one row, which scrolls sideways inside
   itself where it is wider than the screen. */
#explorer_artifact_kinds { flex: 0 0 auto; padding: .4rem .9rem; border-bottom: 1px solid var(--pg-border-color-translucent); overflow-x: auto; scrollbar-width: none; }
#explorer_artifact_kinds::-webkit-scrollbar { display: none; }
#explorer_artifact_kinds .pg-seg-item { flex: 0 0 auto; }
/* A video's frame: a play mark in a round dark scrim in the middle and the
   length as a small dark pill in the lower right corner, left of the access
   badge. Both wait for the frame, so a video without one shows neither. */
/* The frame spans the tile and is cut to it: a portrait one at its own width
   was narrower than the pill and the badge beside it. */
.explorer-item .video-thumb .item-thumb { width: calc(var(--pg-tile) - 20px); }
.video-thumb .video-play, .video-thumb .video-length { display: none; position: absolute; z-index: 1; pointer-events: none; color: #fff; background: rgba(0, 0, 0, .55); }
/* The wrap carries the access class, whose colour reaches every child. */
.video-thumb .video-play *, .video-thumb .video-length * { color: #fff; }
.video-thumb .item-thumb.is-loaded ~ .video-play { display: inline-flex; }
.video-thumb .item-thumb.is-loaded ~ .video-length { display: inline-block; }
.video-thumb .video-play { top: 50%; left: 50%; width: 2.25rem; height: 2.25rem; margin: -1.125rem 0 0 -1.125rem; border-radius: 50%; align-items: center; justify-content: center; font-size: 1.25rem; }
.video-thumb .video-length { right: 1.85rem; bottom: 5px; padding: .05rem .4rem; border-radius: 50rem; font-size: .7rem; line-height: 1.4; font-variant-numeric: tabular-nums; }
[dir="rtl"] .video-thumb .video-length { right: auto; left: 5px; }
.explorer-item .item-name { font-size: .82rem; line-height: 1.25; overflow-wrap: anywhere; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
/* The line the site actually prints, under the row's own name.
   A product group's name is the operator's handle for it and a product's name
   is its ID / SKU; neither reaches a visitor. The short description does, so it
   is shown as well -- and on a product it takes the reading weight, with the
   SKU kept above it as the small identifier it is. */
.explorer-item .item-subname { font-size: .72rem; line-height: 1.2; color: var(--pg-fg-2); overflow-wrap: anywhere; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; margin-top: .08rem; }
.explorer-item.has-subname[data-kind="product"] .item-name { font-size: .7rem; color: var(--pg-fg-2); -webkit-line-clamp: 1; }
.explorer-item.has-subname[data-kind="product"] .item-subname { font-size: .82rem; color: var(--pg-fg-body); }
#explorer_list_table .list-subname { display: block; font-size: .72rem; color: var(--pg-fg-2); max-width: 100%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
#explorer_list_table tr[data-kind="product"] .list-name { font-size: .78rem; color: var(--pg-fg-2); }
/* A notice with a button and a long answer (a restore's notes): the button
   goes under the text, so the text keeps the notice's width instead of a
   column a few words wide beside the button. The close stays on the first
   line; 42px is the icon tile and its gap. */
#explorer_toasts .toast.pg-toast.explorer-toast-stacked.show { flex-wrap: wrap; }
#explorer_toasts .explorer-toast-stacked .pg-toast-text { flex-basis: calc(100% - 84px); }
#explorer_toasts .explorer-toast-stacked .pg-toast-action { order: 3; margin-inline-start: 42px; }
.explorer-item .item-flags { font-size: .72rem; opacity: .8; min-height: 1em; margin-top: .15rem; }
.explorer-item.drop-target .item-card, tr.explorer-item.drop-target > td { outline: 2px dashed var(--pg-primary); outline-offset: -2px; }
#explorer_drag_badge { position: fixed; top: -300px; left: -300px; z-index: 10000; padding: .3rem .7rem; background: var(--pg-primary); color: #fff; font-size: .85rem; border-radius: .5rem; max-width: 240px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; pointer-events: none; }
/* SEO score ring (toolbar drawing): the top right corner of a page, group
   or product tile, inline in list rows and in the preview header. A tile is
   a glyph or picture over its name, and the glyph leaves that corner free
   (the selection circle takes the top left one). At the lower left the ring
   sat on the name: a name that filled the tile or wrapped to a second line
   lost its first letters under it. */
.seo-ring { display: inline-flex; line-height: 0; vertical-align: middle; }
.seo-ring .seo-ring-track { stroke: var(--pg-border-color-translucent); }
#explorer_grid .item-card .seo-ring { position: absolute; right: .3rem; top: .3rem; z-index: 2; }
#preview_seo_detail .border-light { border-color: var(--pg-border-color-translucent) !important; }
/* Shared folders report: one card per folder, people listed inside it. */
#shared_list .shared-group { border: 1px solid var(--pg-border-color-translucent); border-radius: .7rem; padding: .6rem .8rem; margin-bottom: .7rem; background: var(--pg-bg-body); }
#shared_list .shared-group-head { display: flex; align-items: center; flex-wrap: wrap; gap: .15rem .1rem; }
#shared_list .shared-group-path { font-size: .74rem; margin-bottom: .4rem; }
#shared_list table { font-size: .82rem; }
#shared_list th { font-weight: 600; color: var(--pg-fg-2); border-bottom: 1px solid var(--pg-border-color-translucent); }
#shared_list td { border-bottom: 1px solid var(--pg-border-color-translucent); }
/* Laid out fixed, from a <colgroup>. That is what makes a dragged edge mean
   something and what stops eleven columns from squeezing a name down to one
   letter per line: every column has a width, and below their sum the pane
   scrolls sideways rather than crushing anything. */
#explorer_list_table { width: 100%; table-layout: fixed; }

/* A column marked pg-at-<bp> wants at least that breakpoint. It is dropped
   only in the band between the first breakpoint and its own: under 768px the
   table keeps everything and the pane scrolls sideways instead, which is the
   only way the detail reaches a phone at all -- see listBreakpointMet(), which
   decides the <colgroup> by the same rule and must stay in step with this. */
@media (min-width: 768px) and (max-width: 1023.98px) {
    #explorer_list_table .pg-at-lg,
    #explorer_list_table .pg-at-xl,
    #explorer_list_table .pg-at-xxl { display: none; }
}
@media (min-width: 1024px) and (max-width: 1279.98px) {
    #explorer_list_table .pg-at-xl,
    #explorer_list_table .pg-at-xxl { display: none; }
}
@media (min-width: 1280px) and (max-width: 1535.98px) {
    #explorer_list_table .pg-at-xxl { display: none; }
}

/* Everything in a cell stays on its line and ends in an ellipsis. The few
   places that need a second line -- the name, with a short description under
   it -- say so for themselves. */
#explorer_list_table td > .cell-clip,
#explorer_list_table td { overflow: hidden; text-overflow: ellipsis; }

#explorer_list_table td .cell-clip { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

/* Headings: a label that clips, a caret when the list is ordered by it, and a
   grip on the edge. */
#explorer_list_table th { position: relative; user-select: none; }
#explorer_list_table th .th-label { display: inline-block; max-width: calc(100% - 1.4rem); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: bottom; }
#explorer_list_table th .th-caret { margin-left: .25rem; font-size: .7em; color: var(--pg-primary-fg-emphasis); }
#explorer_list_table th.th-sortable { cursor: pointer; }
#explorer_list_table th.th-sortable:hover { color: var(--pg-fg-body); }

/* The label and caret of a sortable heading sit in a button, so the heading
   takes the focus and sorts on Enter or Space; it looks like plain heading
   text. */
#explorer_list_table th .th-sort {
    display: block;
    width: 100%;
    padding: 0;
    border: 0;
    background: none;
    color: inherit;
    font: inherit;
    text-transform: inherit;
    letter-spacing: inherit;
    text-align: inherit;
    white-space: nowrap;
    cursor: pointer;
}

#explorer_list_table th .th-sort:focus-visible,
#explorer_list_table th .col-grip:focus-visible {
    outline: 2px solid var(--pg-primary-ink);
    outline-offset: -2px;
    border-radius: 2px;
}

#explorer_list_table th .col-grip {
    position: absolute;
    top: 0;
    right: -3px;
    width: 7px;
    height: 100%;
    cursor: col-resize;
    z-index: 2;
    touch-action: none;
}

/* A finger needs more than seven pixels to land on an edge. */
@media (pointer: coarse) {
    #explorer_list_table th .col-grip { right: -8px; width: 16px; }
}

#explorer_list_table th .col-grip:hover::after,
#explorer_list_table th .col-grip:focus-visible::after,
body.col-resizing #explorer_list_table th .col-grip::after {
    content: '';
    position: absolute;
    top: 15%;
    left: 3px;
    width: 2px;
    height: 70%;
    background: var(--pg-primary);
    border-radius: 2px;
}

body.col-resizing { cursor: col-resize; user-select: none; }

/* The small type words -- what kind of thing this is, whether it is published,
   who may see it. A badge reads at a glance and stops a long word from setting
   the width of its column. */
.list-badge {
    display: inline-block;
    max-width: 100%;
    padding: .1rem .45rem;
    border-radius: .35rem;
    font-size: .72rem;
    line-height: 1.5;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    vertical-align: bottom;
    background: var(--pg-bg-2);
    color: var(--pg-fg-2);
}

.list-badge.badge-on { background: var(--pg-success-bg-subtle); color: var(--pg-success-fg-emphasis); }
.list-badge.badge-off { background: var(--pg-warning-bg-subtle); color: var(--pg-warning-fg-emphasis); }
#explorer_list_table th { white-space: nowrap; position: sticky; top: -0.8rem; background: var(--pg-bg-body); z-index: 1; font-size: .78rem; text-transform: uppercase; letter-spacing: .03em; color: var(--pg-fg-2); border-bottom: 1px solid var(--pg-border-color-translucent); }
#explorer_list_table td { vertical-align: middle; border-bottom: 1px solid var(--pg-border-color-translucent); }
#explorer_list_table tbody tr:hover > td { background: var(--pg-bg-2); }
#explorer_list_table .item-thumb { width: 36px; height: 36px; object-fit: cover; border-radius: .4rem; }
#explorer_list_table .list-icon { font-size: 1.45rem; position: relative; display: inline-block; }
#explorer_list_table .list-icon .access-badge { right: -6px; bottom: -3px; font-size: .62rem; }
#explorer_list_table .thumb-wrap { position: relative; display: inline-block; }
#explorer_list_table .thumb-wrap .access-badge { right: -4px; bottom: -3px; font-size: .62rem; }
#explorer_list_table .artifact-badge, #explorer_list_table .thumb-wrap .artifact-badge { right: -5px; top: -4px; font-size: .62rem; }
/* One line, cut with an ellipsis. The cell already carries the whole name in
   its title attribute, so nothing is lost by not printing all of it. */
#explorer_list_table .list-name {
    display: block;
    max-width: 100%;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Renaming happens inside that same span, and a clipped box would clip the
   input with it. */
#explorer_list_table .list-name.is-renaming {
    display: block;
    max-width: none;
    overflow: visible;
    white-space: normal;
}


.rename-input { font-size: .82rem; }
/* Below 16 px an iPhone zooms the screen into the field and stays there. */
@media (pointer: coarse) { .rename-input { font-size: var(--pg-text-field-touch, 16px); } }

/* A cell that can be changed in place. It stays text -- these figures are read
   far more often than they are written -- and says what it can do only when the
   pointer is on it, so a list of prices does not read as a list of form
   fields. */
#explorer_list_table .cell-editable { cursor: text; border-bottom: 1px dashed transparent; }
#explorer_list_table tr:hover .cell-editable { border-bottom-color: var(--pg-border-color); }
#explorer_list_table tr:hover .cell-editable::after { content: "\F4CB"; font-family: bootstrap-icons; font-size: .7em;
  margin-left: .35em; opacity: .5; vertical-align: middle; }
#explorer_list_table .cell-editable.is-editing { border-bottom-color: transparent; display: block; }
#explorer_list_table .cell-editable.is-editing::after { content: none; }
/* The second line truncates, and while it holds an input it must not. */
#explorer_list_table .list-subname.is-editing { white-space: normal; overflow: visible; max-width: none; }
/* A product with no storefront name: the dash is the gap, said quietly. */
#explorer_list_table .subname-empty { opacity: .45; }
#explorer_menu { position: fixed; z-index: 1080; display: none; min-width: 230px; border-radius: .75rem; box-shadow: 0 10px 30px rgba(0,0,0,.25); user-select: none; -webkit-user-select: none; -webkit-touch-callout: none; }
/* The script shows the menu and its flyouts by their display, never with
   .show; Bootstrap 6 draws a .menu without .show at opacity 0, scaled down,
   so a right click opened an invisible menu. */
#explorer_menu, #explorer_menu .pg-submenu { opacity: 1; transform: none; }
/* A right click focuses the list itself only so the arrows work; the entry
   they reach shows the focus, the list draws no ring. */
#explorer_menu:focus { outline: none; }
#explorer_menu .menu-item { cursor: pointer; border-radius: .45rem; padding: .32rem .7rem; }
#explorer_menu .menu-item .bi, #explorer_menu .menu-item .pg-dc-mono { width: 1.35rem; display: inline-block; }
/* The toolbar's New menu lists the same entries: the same icon box, so the
   canvas icon (wider than a glyph) does not push New image's label out. */
#new_menu_wrap .menu-item .bi, #new_menu_wrap .menu-item .pg-dc-mono { width: 1.35rem; display: inline-block; }
#explorer_menu { padding: .35rem; }
/* The upload window's drop area. Dashed rather than solid so it reads as a
   place to put something rather than a box that already holds something. */
#upload_dropzone {
    border: 2px dashed var(--pg-border-color);
    border-radius: .8rem;
    padding: 1.4rem 1rem;
    text-align: center;
    color: var(--pg-fg-2);
    transition: border-color .15s ease, background-color .15s ease;
}

#upload_dropzone .pg-easy-to-miss {
    margin: .5rem 0 0;
}
#upload_dropzone.is-over {
    border-color: var(--pg-primary);
    background: color-mix(in srgb, var(--pg-primary) 8%, transparent);
    color: var(--pg-primary);
}

#upload_picked {
    max-height: 190px;
    overflow-y: auto;
    border: 1px solid var(--pg-border-color-translucent);
    border-radius: .6rem;
    padding: .5rem .7rem;
    font-size: .84rem;
}

#upload_picked .upload-row { display: flex; gap: .5rem; align-items: center; }

/* A fixed square whichever it is, so the names below each other line up. */
#upload_picked .upload-thumb,
#upload_picked .upload-mark {
    flex: 0 0 auto;
    width: 28px;
    height: 28px;
    border-radius: .25rem;
}

#upload_picked .upload-thumb { object-fit: cover; background: var(--pg-bg-2); }

#upload_picked .upload-mark {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.05rem;
    color: var(--pg-fg-2);
}
#upload_picked .upload-row + .upload-row { margin-top: .2rem; }
#upload_picked .upload-path { flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
#upload_picked .upload-size { flex: 0 0 auto; color: var(--pg-fg-2); font-variant-numeric: tabular-nums; }
#upload_picked .upload-row.is-too-big .upload-size { color: var(--pg-danger-fg-emphasis); }
#upload_picked .upload-row.is-blocked .upload-size { color: var(--pg-danger-fg-emphasis); }
#upload_picked .upload-row.is-blocked .upload-path { text-decoration: line-through; opacity: .7; }

/* The file window. The preview is a stage the media sits on rather than a box
   it fills: a tall picture and a wide one both keep their shape, and a
   transparent one shows its transparency against the checks. */
#file_edit_preview { display: flex; align-items: center; justify-content: center; min-height: 140px; max-height: 46vh; border-radius: .75rem; background: var(--pg-bg-1); overflow: hidden; }
#file_edit_preview:empty { display: none; }
#file_edit_preview img { max-width: 100%; max-height: 46vh; object-fit: contain; background-color: #fff; background-image: linear-gradient(45deg, #e6e6e6 25%, transparent 25%), linear-gradient(-45deg, #e6e6e6 25%, transparent 25%), linear-gradient(45deg, transparent 75%, #e6e6e6 75%), linear-gradient(-45deg, transparent 75%, #e6e6e6 75%); background-size: 16px 16px; background-position: 0 0, 0 8px, 8px -8px, -8px 0; }
#file_edit_preview video { max-width: 100%; max-height: 46vh; }
#file_edit_preview audio { width: 100%; max-width: 560px; margin: 2rem 1rem; }
#file_edit_preview iframe { width: 100%; height: 46vh; border: 0; background: #fff; }
#file_edit_preview .file-edit-glyph { font-size: 4rem; line-height: 1; color: var(--pg-fg-2); padding: 1.5rem 0; }
#file_edit_preview .office-view { width: 100%; height: 46vh; align-self: stretch; }
/* A workbook's or a document's bars take about 15rem on a phone: the window,
   full screen there, gives the editor most of its height so the grid or the
   page keeps room under them. */
#file_edit_preview:has(> .office-view) { max-height: none; }
/* On a wide screen the editor takes the window's height but for its head,
   the folded file details and the edges, never less than before. */
@media (min-width: 576px) { #file_edit_preview .office-view { height: max(46vh, calc(100dvh - 15rem)); } }
#file_edit_details { margin-top: 1rem; }
@media (max-width: 575.98px) { #file_edit_preview .office-view { height: 72vh; } }
#file_edit_office:focus { outline: 0; }
#explorer_quicklook .ql-stage .office-view { width: 100%; height: 100%; border-radius: .5rem; }
#file_edit_editor_wrap .pg-code-editor { height: 52vh; border: 1px solid var(--pg-border-color-translucent); border-radius: .5rem; overflow: hidden; }
#file_edit_editor_wrap .cm-editor { font-size: .85rem; }
#file_edit_facts span + span::before { content: '·'; margin: 0 .45rem; opacity: .6; }

#explorer_upload_overlay { position: absolute; inset: 0; z-index: 20; display: none; align-items: center; justify-content: center; background: color-mix(in srgb, var(--pg-primary) 10%, var(--pg-wash-base, transparent)); backdrop-filter: blur(2px); border: 2px dashed var(--pg-primary); border-radius: .8rem; pointer-events: none; }

/* Rubber-band selection. The band is a child of the scrolling content, so it
   lives in the same coordinate space as the items and scrolls with them
   instead of having to be repositioned on every scroll event. */
#explorer_marquee { position: absolute; z-index: 15; pointer-events: none; border: 1px solid color-mix(in srgb, var(--pg-primary) 85%, transparent); background: color-mix(in srgb, var(--pg-primary) 14%, transparent); border-radius: .15rem; }

#explorer_statusbar { display: flex; flex-wrap: wrap; gap: 1rem; align-items: center; padding: .4rem .9rem; border-top: 1px solid var(--pg-border-color-translucent); font-size: .78rem; color: var(--pg-fg-2); }

/* Quick look: one item, as large as the screen will draw it.
   Above the chat bubble (1080) on purpose -- while this is open it is the only
   thing on screen, and a launcher floating over a photograph is a launcher in
   the way. */
#explorer_quicklook { position: fixed; inset: 0; z-index: 1090; display: flex; flex-direction: column;
  background: color-mix(in srgb, var(--pg-bg-body) 92%, #000); }
#explorer_quicklook.d-none { display: none !important; }
/* The bar holds the document head (pgDocHead), which draws its own line. */
#explorer_quicklook .ql-bar { position: relative; z-index: 3; background: var(--pg-bg-body); }
#explorer_quicklook .ql-stage { flex: 1; min-height: 0; display: flex; align-items: center; justify-content: center;
  padding: 1rem; position: relative; overflow: hidden; }
/* The media box takes the whole stage. Sized by its content it left a page or
   PDF frame at the iframe default (300 x 150) and gave a large picture no
   height to be fitted into, so it spilled over the bar and its buttons. */
#quicklook_media { width: 100%; height: 100%; min-width: 0; min-height: 0; overflow: hidden; }
#explorer_quicklook .ql-stage img { max-width: 100%; max-height: 100%; object-fit: contain; border-radius: .5rem; }
#explorer_quicklook .ql-stage iframe { width: 100%; height: 100%; border: 0; border-radius: .5rem; background: #fff; }
#explorer_quicklook .ql-stage video { max-width: 100%; max-height: 100%; border-radius: .5rem; }
#explorer_quicklook .ql-nav { position: absolute; top: 50%; transform: translateY(-50%); z-index: 2;
  width: 2.6rem; height: 2.6rem; border-radius: 50%; border: 0; display: flex; align-items: center; justify-content: center;
  background: var(--pg-bg-2); color: var(--pg-fg-body); opacity: .75; font-size: 1.3rem; }
#explorer_quicklook .ql-nav:hover { opacity: 1; }
#explorer_quicklook .ql-nav[disabled] { opacity: .25; }
/* The Slides view's thumbnails start at the stage's left edge: from 576 px
   the stage keeps them clear of the arrows, so a press on a thumbnail never
   goes to another file. */
@media (min-width: 576px) { #explorer_quicklook .ql-stage:has(.office-slides-view) { padding-inline: 4rem; } }
/* On a phone the strip lies under the slide, across the stage's middle:
   the arrows go to its foot instead, clear of the thumbnails. */
@media (max-width: 575.98px) { #explorer_quicklook .ql-stage:has(.office-slides-view) .ql-nav { top: auto; bottom: .75rem; transform: none; } }
#explorer_quicklook .ql-prev { left: .75rem; }
#explorer_quicklook .ql-next { right: .75rem; }
#explorer_quicklook .ql-hint { text-align: center; color: var(--pg-fg-2); font-size: .75rem; padding: 0 0 .6rem; }

/* The chat bubble is fixed to the bottom right corner and floats above
   everything (z-index 1080). The status bar's right-hand end runs underneath
   it: losing the last characters of a disk figure was untidy, but a button
   that cannot be pressed is a broken screen, so the bar keeps its distance
   wherever the launcher is drawn. 24px inset + 58px bubble, plus a gap. */
#explorer_app.has-chat-launcher #explorer_statusbar { padding-right: 5.75rem; }

/* The strip a selection turns the status bar into. The gap is its own because
   the bar's 1rem is for separate readings and these are one control group. */
#explorer_statusbar .selection-actions { display: flex; align-items: center; gap: .1rem; flex-wrap: wrap; }
#explorer_statusbar .selection-actions .menu { z-index: 1075; }

/* Below the tablet width the labels come off and the icons carry the meaning
   the title attribute already spells out -- four labelled buttons and a count
   do not fit on a phone, and wrapping them pushes the grid up. */
@media (max-width: 767.98px) {
    #explorer_statusbar { gap: .5rem; }
    #explorer_statusbar .selection-action-label { display: none; }
}
#explorer_content .empty-note { opacity: .7; }
#explorer_menu li.has-submenu { position: relative; }
#explorer_menu .pg-submenu { display: none; position: absolute; top: -0.35rem; left: 100%; min-width: 200px; border-radius: .75rem; box-shadow: 0 10px 30px rgba(0,0,0,.25); padding: .35rem; margin: 0; }
#explorer_menu li.has-submenu.open > .pg-submenu { display: block; }
#explorer_menu li.has-submenu.submenu-left > .pg-submenu { left: auto; right: 100%; }
#explorer_menu .menu-item .menu-check { width: 1.1rem; display: inline-block; }
#explorer_menu .menu-item .submenu-arrow { margin-inline-start: auto; opacity: .6; }
.bin-badge { font-size: .66rem; }
/* ERP documents. A folder with nothing in it stays in the branch, quieter,
   so the set of folders does not change shape as documents are issued. A
   cancelled document stays listed -- it keeps its number -- and reads as
   struck through. */
#explorer_tree_pane .erp-tree-row.is-empty .tree-label,
#explorer_tree_pane .erp-tree-row.is-empty > .bi { color: var(--pg-fg-2) !important; }
.explorer-item.erp-cancelled .item-name,
#explorer_list_table tr.erp-cancelled .list-name { text-decoration: line-through; opacity: .75; }
.explorer-item .erp-amount { font-variant-numeric: tabular-nums; }
#explorer_list_table .erp-amount { display: none; }
.list-badge.badge-danger { background: var(--pg-danger-bg-subtle); color: var(--pg-danger-fg-emphasis); }
#explorer_preview_pane .erp-preview-wait { border: 1px dashed var(--pg-border-color); border-radius: .6rem; padding: 1.1rem .9rem; }
#explorer_preview_pane .erp-goto .btn { min-width: 0; }
#explorer_preview_pane .erp-goto-detail { max-width: 55%; opacity: .7; }
#explorer_preview_pane .erp-ettn { font-size: .72rem; word-break: break-all; }
.explorer-item, .tree-row { -webkit-touch-callout: none; }
@media (max-width: 1023.98px) {
    #explorer_main > #explorer_tree_pane, #explorer_preview_pane { display: none !important; }
    #explorer_app { height: calc(100vh - 120px); }

    /* Below the width that has room for the preview panel, "Details" (item
       menu, Quick look) opens the same panel as a sheet over the right-hand
       side, so size, access, folder, SEO and "Where is it used?" can be read
       on a tablet or phone too. */
    #explorer_app.details-sheet-open #explorer_preview_pane { display: block !important; position: fixed; top: 0; right: 0; bottom: 0; width: min(100%, 420px); min-width: 0; z-index: 1085; padding-top: 3.25rem; background: var(--pg-bg-body); box-shadow: 0 0 2rem color-mix(in srgb, var(--pg-fg-body) 25%, transparent); }
    #explorer_app.details-sheet-open #explorer_details_backdrop { display: block; position: fixed; inset: 0; z-index: 1084; background: color-mix(in srgb, var(--pg-fg-body) 30%, transparent); }
    #explorer_app.details-sheet-open #explorer_details_close { display: inline-flex; position: fixed; top: .6rem; right: .6rem; z-index: 1086; }
}
#explorer_details_close, #explorer_details_backdrop { display: none; }

/* A touch screen has no Space bar or arrow keys to be told about. */
@media (hover: none) and (pointer: coarse) {
    #explorer_quicklook .ql-hint { display: none; }
}

/* The Files view adds the scope menu to the bar; from 768 px up the search
   box and the breadcrumb give up the room for it instead of pushing the view
   switches, the bin and the more menu onto a second row. A phone has the
   search in a row of its own and the scope menu in the scrolling tools. */
@media (min-width: 768px) {
    #explorer_toolbar:has(#file_scope_wrap:not(.d-none)) #explorer_search_wrap { width: auto; flex: 0 1 200px; min-width: 7rem; }
    #explorer_toolbar:has(#file_scope_wrap:not(.d-none)) #explorer_breadcrumb { min-width: 7rem; }
}
#file_scope_label { display: inline-block; max-width: 9rem; overflow: hidden; text-overflow: ellipsis; vertical-align: bottom; }
}</style>

<div id="explorer_app" class="my-3" data-area="<?php echo $explorer_area; ?>"<?php echo ($explorer_area == 'catalog') ? ' data-pg-records="product_group product"' : ''; ?>>
    <!-- Drawn in the order of a phone's two rows: New, the search box and
         the more menu, then the tools on one line that scrolls sideways.
         From 768 px up each part takes its old place in the one bar by
         its pg-toolbar-at-N class. -->
    <div id="explorer_toolbar" class="pg-toolbar pg-toolbar-rows">
        <div class="pg-toolbar-head">
            <div class="pg-toolbar-part pg-toolbar-at-1">
                <div class="pg-menu-wrap" id="new_menu_wrap">
                    <button type="button" id="new_menu_button" class="pg-button pg-button-fill no-popover" data-bs-toggle="menu" data-bs-display="static" aria-expanded="false"><span class="bi bi-plus-lg"></span><?php echo lang('New'); ?></button>
                    <ul class="menu shadow" style="border-radius:.75rem;">
                        <!-- Only ever shown in the backup folder, where nothing else
                             under New applies: the menu used to open there with four
                             greyed out lines and no way to take a backup at all, while
                             the only place to ask for one was the right-click menu. -->
                        <li id="create_backup_item" class="d-none"><button type="button" class="menu-item" id="create_backup_button"><span class="bi bi-database-add me-3"></span><?php echo lang('Create Backup'); ?></button></li>
                        <li id="new_folder_item"><button type="button" class="menu-item" id="new_folder_button"><span class="bi bi-folder-plus me-3"></span><?php echo lang('New Folder'); ?></button></li>
                        <li id="upload_file_item"><button type="button" class="menu-item" id="upload_file_button"><span class="bi bi-upload me-3"></span><?php echo lang('Upload Files or Folders'); ?></button></li>
                        <li id="create_file_item"><button type="button" class="menu-item" id="create_file_button"><span class="bi bi-file-earmark-plus me-3"></span><?php echo lang('New File'); ?></button></li>
                        <li id="new_spreadsheet_item"><button type="button" class="menu-item" id="new_spreadsheet_button" data-office-new="xlsx"><span class="bi bi-file-earmark-excel me-3"></span><?php echo lang('New Spreadsheet'); ?></button></li>
                        <li id="new_document_item"><button type="button" class="menu-item" id="new_document_button" data-office-new="docx"><span class="bi bi-file-earmark-word me-3"></span><?php echo lang('New Document'); ?></button></li>
                        <li id="new_image_item"><button type="button" class="menu-item" id="new_image_button"><?php echo pg_design_canvas_icon_one_colour('me-3') . lang('New Image'); ?></button></li>
                        <li id="new_presentation_item"><button type="button" class="menu-item" id="new_presentation_button"><span class="bi bi-file-earmark-slides me-3"></span><?php echo lang('New Presentation'); ?></button></li>
                        <li id="new_visual_page_item" class="d-none"><button type="button" class="menu-item" id="new_visual_page_button"><span class="bi bi-magic me-3"></span><?php echo lang('New Page'); ?></button></li>
                        <li id="new_page_item" class="d-none"><a class="menu-item" id="new_page_button" href="add_page.php"><span class="bi bi-window-plus me-3"></span><?php echo lang('New Page'); ?></a></li>
                        <li id="new_short_link_item" class="d-none"><button type="button" class="menu-item" id="new_short_link_button"><span class="bi bi-link-45deg me-3"></span><?php echo lang('Short Link'); ?></button></li>
                    </ul>
                </div>
            </div>
            <div class="pg-toolbar-part pg-toolbar-at-4">
                <label class="form-control form-control-sm form-adorn rounded-pill pg-toolbar-search" id="explorer_search_wrap">
                    <span class="form-adorn-text" aria-hidden="true"><i class="bi bi-search"></i></span>
                    <input type="search" id="filter_input" class="form-ghost" placeholder="<?php echo lang('Search'); ?>" aria-label="<?php echo lang('Search'); ?>" />
                </label>
            </div>
            <div class="pg-toolbar-part pg-toolbar-at-7">
                <div class="pg-menu-wrap" id="explorer_more_wrap">
                    <button type="button" id="explorer_more_button" class="pg-icon-button no-popover" data-bs-toggle="menu" data-bs-placement="bottom-end" data-bs-display="static" aria-expanded="false" title="<?php echo h(lang('More')); ?>" aria-label="<?php echo h(lang('More')); ?>"><span class="bi bi-three-dots-vertical" aria-hidden="true"></span></button>
                    <ul class="menu pg-menu-end shadow" style="border-radius:.75rem;">
                        <li class="d-none lg:d-block"><button type="button" class="menu-item" id="preview_toggle_button" aria-pressed="false"><span class="bi bi-check2 me-3 opacity-0" data-role="check" aria-hidden="true"></span><?php echo lang('Preview panel'); ?></button></li>
                        <li class="d-none lg:d-block"><hr class="menu-divider" /></li>
                        <!-- The same shortcuts the tree carries. The tree is the main
                             menu's panel (the drawer on a phone); this menu repeats the
                             views across everything for a screen that has no such panel
                             (a menu the screen hides). It has to belong to the area it is
                             opened in. Offering Files inside the store switched the grid
                             to files while the sidebar, the tree and the address bar all
                             stayed in the store -- a half-changed screen. Crossing to the
                             other area is a link, the way the sidebar's bridge row is. -->
                        <!-- The way back. Without the tree at hand (the drawer shut on a
                             phone, a screen without the panel) this menu is the whole of
                             the navigation, so the views across
                             everything cannot be the only things in it: an operator who
                             reached Pages from here looks for Folders here too, and the
                             root link in the breadcrumb is not where they were told to
                             look. Same for the store, where All Products has to lead
                             back to the groups. -->
                        <li class="area-files"><button type="button" class="menu-item" id="folders_root_menu_item"><span class="bi bi-hdd me-3"></span><?php echo lang('My Folders'); ?></button></li>
                        <li class="area-catalog"><button type="button" class="menu-item" id="catalog_root_menu_item"><span class="bi bi-boxes me-3"></span><?php echo lang('Product Groups'); ?></button></li>
                        <li><hr class="menu-divider" /></li>
                        <li class="area-files"><button type="button" class="menu-item" id="all_files_menu_item"><span class="bi bi-file-earmark-image me-3"></span><?php echo lang('Files'); ?></button></li>
                        <li class="area-files"><button type="button" class="menu-item" id="all_images_menu_item"><span class="bi bi-images me-3"></span><?php echo lang('Pictures'); ?></button></li>
                        <?php if ($explorer_artifacts) { ?>
                        <li class="area-files"><button type="button" class="menu-item" id="all_artifacts_menu_item"><?php echo pg_design_canvas_icon_one_colour('me-3') . lang('Artifacts'); ?></button></li>
                        <?php } ?>
                        <li class="area-files"><button type="button" class="menu-item" id="all_pages_menu_item"><span class="bi bi-window-stack me-3"></span><?php echo lang('Pages'); ?></button></li>
                        <?php if ($user['role'] <= 2) { ?>
                        <li class="area-files"><button type="button" class="menu-item" id="short_links_menu_item"><span class="bi bi-link-45deg me-3"></span><?php echo lang('Short Links'); ?></button></li>
                        <li class="area-files"><button type="button" class="menu-item" id="shared_menu_item"><span class="bi bi-shield-lock me-3"></span><?php echo lang('Shared Folders'); ?></button></li>
                        <?php } ?>
                        <?php if ($explorer_backups) { ?>
                        <li class="area-files"><button type="button" class="menu-item" id="backups_menu_item"><span class="bi bi-database me-3"></span><?php echo lang('Backups'); ?></button></li>
                        <?php } ?>
                        <?php if ($explorer_erp) { ?>
                        <li class="area-files"><button type="button" class="menu-item" id="erp_menu_item"><i class="bi bi-safe2 me-3" aria-hidden="true"></i><?php echo lang('ERP Files'); ?></button></li>
                        <?php } ?>
                        <li class="area-catalog"><button type="button" class="menu-item" id="all_products_menu_item"><span class="bi bi-box2-heart me-3"></span><?php echo lang('All Products'); ?></button></li>
                        <li class="area-catalog"><button type="button" class="menu-item" id="all_variant_sets_menu_item"><span class="bi bi-collection-fill me-3"></span><?php echo lang('All Variant Sets'); ?></button></li>
                        <?php if ($user['role'] <= 2) { ?>
                        <li class="area-catalog"><button type="button" class="menu-item" id="commerce_access_menu_item"><span class="bi bi-shield-lock me-3"></span><?php echo lang('Commerce Management Rights'); ?></button></li>
                        <?php } ?>
                        <li><button type="button" class="menu-item" id="refresh_button"><span class="bi bi-arrow-clockwise me-3"></span><?php echo lang('Refresh'); ?></button></li>
                        <li><button type="button" class="menu-item" id="tour_menu_item"><span class="bi bi-signpost-split me-3"></span><?php echo lang('Watch the tour'); ?></button></li>
                        <li><hr class="menu-divider" /></li>
                        <!-- No crossing to the other area from here either.  The
                             sidebar lost its bridge rows for reading as branches of
                             the tree they sat under; these read as one more view of
                             the screen you are already on, and are not.  The left menu
                             is where the software is navigated, and it lists both. -->
                        <li><h6 class="menu-header"><?php echo lang('Classic views'); ?></h6></li>
                        <!-- The classic files screen is gone: everything it did is on
                             this screen, the Files view and its scope menu. -->
                        <li class="area-files"><a class="menu-item" href="view_pages.php"><span class="bi bi-window-stack me-3"></span><?php echo lang('Pages'); ?></a></li>
                        <li class="area-catalog"><a class="menu-item" href="view_products.php"><span class="bi bi-box2-heart me-3"></span><?php echo lang('Products'); ?></a></li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="pg-toolbar-tools">
            <div class="pg-toolbar-part pg-toolbar-at-2">
                <!-- Bringing things in and taking them out. One button rather than
                     several, because what it offers depends on where you are standing
                     and a toolbar with four transfer buttons on it would be mostly
                     greyed out wherever you stood. -->
                <div class="pg-menu-wrap" id="explorer_transfer_wrap">
                    <button type="button" id="transfer_menu_button" class="pg-icon-button no-popover" data-bs-toggle="menu" data-bs-display="static" aria-expanded="false" title="<?php echo h(lang('Import / Export')); ?>" aria-label="<?php echo h(lang('Import / Export')); ?>"><span class="bi bi-arrow-down-up" aria-hidden="true"></span></button>
                    <ul class="menu shadow" style="border-radius:.75rem;">
                        <li id="import_zip_item"><button type="button" class="menu-item" id="import_zip_button"><span class="bi bi-file-earmark-zip me-3"></span><?php echo lang('Import ZIP File'); ?></button></li>
                        <li id="import_design_zip_item"><button type="button" class="menu-item" id="import_design_zip_button"><span class="bi bi-magic me-3"></span><?php echo lang('Import ZIP for the Page Design Studio'); ?></button></li>
                        <li id="import_products_item"><a class="menu-item" id="import_products_button" href="import_products.php"><span class="bi bi-box-arrow-in-down me-3"></span><?php echo lang('Import Products'); ?></a></li>
                        <li id="export_products_divider"><hr class="menu-divider" /></li>
                        <li id="export_products_csv_item"><button type="button" class="menu-item" data-export-scope="all" data-export-format="csv"><span class="bi bi-filetype-csv me-3"></span><?php echo lang('Export Products'); ?> (CSV)</button></li>
                        <li id="export_products_xlsx_item"><button type="button" class="menu-item" data-export-scope="all" data-export-format="xlsx"><span class="bi bi-file-earmark-excel me-3"></span><?php echo lang('Export Products'); ?> (Excel)</button></li>
                    </ul>
                </div>
                <button type="button" id="up_button" class="pg-icon-button no-popover" title="<?php echo h(lang('Up')); ?>" aria-label="<?php echo h(lang('Up')); ?>"><span class="bi bi-arrow-90deg-up" aria-hidden="true"></span></button>
            </div>
            <div id="explorer_breadcrumb" class="pg-toolbar-grow"></div>
            <div class="pg-toolbar-part pg-toolbar-at-5">
                <!-- Narrowing by what things are, rather than by what they are called.
                     The search box answers "where is the file I can name"; this answers
                     "which of these still needs work" -- the pictures nobody optimised,
                     the products with no photograph, the pages missing from the
                     sitemap. Every test runs on the listing that is already on screen,
                     so it costs a redraw and no request. -->
                <div class="pg-menu-wrap" id="explorer_filter_wrap">
                    <button type="button" id="explorer_filter_button" class="pg-icon-button no-popover position-relative" data-bs-toggle="menu" data-bs-display="static" aria-expanded="false" title="<?php echo h(lang('Filters')); ?>" aria-label="<?php echo h(lang('Filters')); ?>"><span class="bi bi-sliders" aria-hidden="true"></span><span id="explorer_filter_count" class="position-absolute top-0 start-100 translate-middle badge rounded-pill theme-primary d-none" style="font-size:.6rem;"></span></button>
                    <!-- Aligned to the button's left edge rather than its right:
                         the button sits near the left of the bar's tools, where
                         a right-aligned menu hangs off the side of the screen
                         with half its entries unreadable. -->
                    <ul class="menu shadow" id="explorer_filter_menu" style="border-radius:.75rem;"></ul>
                </div>
                <!-- The Files view, narrowed by type or by access. Only on that
                     view: Pictures is a view of its own, and a folder is not
                     something to narrow by type. -->
                <div class="pg-menu-wrap d-none" id="file_scope_wrap">
                    <button type="button" id="file_scope_button" class="btn btn-sm btn-text theme-secondary no-popover pg-menu-caret text-nowrap" data-bs-toggle="menu" data-bs-display="static" aria-expanded="false"><span class="bi bi-funnel me-1"></span><span id="file_scope_label"></span></button>
                    <ul class="menu shadow" id="file_scope_menu" style="border-radius:.75rem;">
                        <li><button type="button" class="menu-item" data-scope=""><span class="bi bi-check2 me-3" data-role="check" aria-hidden="true"></span><?php echo lang('All files'); ?></button></li>
                        <li><h6 class="menu-header"><?php echo lang('By type'); ?></h6></li>
                        <li><button type="button" class="menu-item" data-scope="documents"><span class="bi bi-check2 me-3" data-role="check" aria-hidden="true"></span><?php echo lang('Documents'); ?></button></li>
                        <li><button type="button" class="menu-item" data-scope="media"><span class="bi bi-check2 me-3" data-role="check" aria-hidden="true"></span><?php echo lang('Media'); ?></button></li>
                        <li><button type="button" class="menu-item" data-scope="attachments"><span class="bi bi-check2 me-3" data-role="check" aria-hidden="true"></span><?php echo lang('Attachments'); ?></button></li>
                        <li><button type="button" class="menu-item" data-scope="archived"><span class="bi bi-check2 me-3" data-role="check" aria-hidden="true"></span><?php echo lang('Archived files'); ?></button></li>
                        <li><h6 class="menu-header"><?php echo lang('By access'); ?></h6></li>
                        <li><button type="button" class="menu-item" data-scope="public"><span class="bi bi-check2 me-3" data-role="check" aria-hidden="true"></span><?php echo lang('Public'); ?></button></li>
                        <li><button type="button" class="menu-item" data-scope="guest"><span class="bi bi-check2 me-3" data-role="check" aria-hidden="true"></span><?php echo lang('Guest'); ?></button></li>
                        <li><button type="button" class="menu-item" data-scope="registration"><span class="bi bi-check2 me-3" data-role="check" aria-hidden="true"></span><?php echo lang('Registration'); ?></button></li>
                        <li><button type="button" class="menu-item" data-scope="membership"><span class="bi bi-check2 me-3" data-role="check" aria-hidden="true"></span><?php echo lang('Membership'); ?></button></li>
                        <li><button type="button" class="menu-item" data-scope="private"><span class="bi bi-check2 me-3" data-role="check" aria-hidden="true"></span><?php echo lang('Private'); ?></button></li>
                    </ul>
                </div>
            </div>
            <div class="pg-toolbar-part pg-toolbar-at-6">
                <div class="d-inline-flex gap-1" id="explorer_view_group" role="group" aria-label="<?php echo lang('View'); ?>">
                    <button type="button" id="view_grid_button" class="pg-icon-button no-popover" aria-pressed="false" title="<?php echo h(lang('Grid view')); ?>" aria-label="<?php echo h(lang('Grid view')); ?>"><span class="bi bi-grid-3x3-gap" aria-hidden="true"></span></button>
                    <button type="button" id="view_list_button" class="pg-icon-button no-popover" aria-pressed="false" title="<?php echo h(lang('List view')); ?>" aria-label="<?php echo h(lang('List view')); ?>"><span class="bi bi-list-ul" aria-hidden="true"></span></button>
                </div>
                <button type="button" id="recycle_bin_button" class="pg-icon-button no-popover position-relative d-none" title="<?php echo h(lang('Recycle Bin')); ?>" aria-label="<?php echo h(lang('Recycle Bin')); ?>"><span class="bi bi-trash3" aria-hidden="true"></span><span id="recycle_bin_count" class="position-absolute top-0 start-100 translate-middle badge rounded-pill theme-danger d-none" style="font-size:.6rem;"></span></button>
            </div>
        </div>
    </div>
    <!-- What the listing is narrowed to, said out loud. A filter that is on and
         not visible is a folder that looks half empty for no reason anybody can
         see, so this strip is drawn only when there is something to say and is
         the first thing under the toolbar when there is. -->
    <div id="explorer_artifact_kinds" class="d-none"></div>
    <div id="explorer_filters_bar" class="d-none align-items-center flex-wrap gap-3" style="padding:.4rem .9rem;border-bottom:1px solid var(--pg-border-color-translucent);font-size:.78rem;"></div>
    <div id="recycle_banner" class="d-none align-items-center flex-wrap gap-3" style="padding:.45rem .9rem;border-bottom:1px solid var(--pg-border-color-translucent);background:var(--pg-warning-bg-subtle);font-size:.82rem;">
        <span class="bi bi-trash3 fg-emphasis-warning"></span>
        <span id="recycle_banner_text" class="fg-emphasis-warning"></span>
        <button type="button" id="empty_bin_button" class="btn btn-sm btn-outline theme-danger ms-auto rounded-pill"><span class="bi bi-x-octagon me-1"></span><?php echo lang('Empty Recycle Bin'); ?></button>
    </div>
    <div id="explorer_main">
        <div id="explorer_tree_pane" class="d-none lg:d-block" data-area="<?php echo $explorer_area; ?>">
            <!-- Both areas draw the same pane and hide what does not belong to
                 them, rather than each rendering its own: highlightTree() reaches
                 for these rows by id on every load, and a missing one would be a
                 null. The store rows lead to the other screen; the operator stays
                 in the same interface either way. -->
            <div class="tree-row area-files" id="all_files_quick" role="link" tabindex="0"><span class="tree-toggle"></span><span class="bi bi-file-earmark-image fg-primary"></span><span class="tree-label"><?php echo lang('Files'); ?></span></div>
            <div class="tree-row area-files" id="all_images_quick" role="link" tabindex="0"><span class="tree-toggle"></span><span class="bi bi-images fg-primary"></span><span class="tree-label"><?php echo lang('Pictures'); ?></span></div>
            <?php if ($explorer_artifacts) { ?>
            <div class="tree-row area-files" id="all_artifacts_quick" role="link" tabindex="0"><span class="tree-toggle"></span><span class="d-inline-flex fg-primary"><?php echo pg_design_canvas_icon_one_colour(''); ?></span><span class="tree-label"><?php echo lang('Artifacts'); ?></span></div>
            <?php } ?>
            <div class="tree-row area-files" id="all_pages_quick" role="link" tabindex="0"><span class="tree-toggle"></span><span class="bi bi-window-stack fg-primary"></span><span class="tree-label"><?php echo lang('Pages'); ?></span></div>
            <?php if ($user['role'] <= 2) { ?>
            <div class="tree-row area-files" id="short_links_quick" role="link" tabindex="0"><span class="tree-toggle"></span><span class="bi bi-link-45deg fg-primary"></span><span class="tree-label"><?php echo lang('Short Links'); ?></span></div>
            <?php } ?>
            <div class="tree-row area-catalog" id="all_products_quick" role="link" tabindex="0"><span class="tree-toggle"></span><span class="bi bi-box2-heart fg-primary"></span><span class="tree-label"><?php echo lang('All Products'); ?></span><span class="tree-count" id="all_products_count"></span></div>
            <!-- A variant set is a group whose display type is 'select': one
                 product in several forms rather than a category. view_products.php
                 lists them on their own screen, so the store does too. -->
            <div class="tree-row area-catalog" id="all_variant_sets_quick" role="link" tabindex="0"><span class="tree-toggle"></span><span class="bi bi-collection-fill fg-primary"></span><span class="tree-label"><?php echo lang('All Variant Sets'); ?></span><span class="tree-count" id="all_variant_sets_count"></span></div>

            <!-- Two short lists above the tree: the ones marked to keep, and
                 the ones just visited. Both are drawn only when they hold
                 something, so an operator who uses neither sees the sidebar
                 exactly as it was. -->
            <div id="explorer_pinned_wrap" class="d-none">
                <div class="tree-section-label"><?php echo lang('Pinned'); ?></div>
                <div id="explorer_pinned"></div>
            </div>
            <div id="explorer_recent_wrap" class="d-none">
                <div class="tree-section-label"><?php echo lang('Recent'); ?></div>
                <div id="explorer_recent"></div>
            </div>

            <div class="tree-section-label area-files"><?php echo lang('Folders'); ?></div>
            <div class="tree-section-label area-catalog"><?php echo lang('Product Groups'); ?></div>
            <ul id="explorer_tree_root"></ul>

            <?php if ($user['role'] <= 2) { ?>
            <div class="tree-section-label area-files" id="shared_section_label"><?php echo lang('Shared Items'); ?></div>
            <div class="tree-row area-files" id="shared_quick" role="link" tabindex="0"><span class="tree-toggle"></span><span class="bi bi-shield-lock fg-primary"></span><span class="tree-label"><?php echo lang('Shared Folders'); ?></span></div>
            <?php } ?>
            <?php if ($explorer_backups) { ?>
            <div class="tree-row area-files" id="backups_quick" role="link" tabindex="0"><span class="tree-toggle"></span><span class="bi bi-database fg-primary"></span><span class="tree-label"><?php echo lang('Backups'); ?></span></div>
            <?php } ?>

            <?php if ($explorer_erp) { ?>
            <!-- The ERP module's documents, in folders that exist only here.
                 The branch is wrapped so its list is indented like the
                 folder tree's own; its rows carry data-erp-folder, not
                 data-folder-id, so none of the tree's folder handlers, its
                 menu or its drop targets take them for folders. -->
            <div class="tree-section-label area-files" id="erp_section_label"><?php echo lang('ERP'); ?></div>
            <div class="area-files" id="erp_tree_wrap">
                <div class="tree-row" id="erp_quick" role="link" tabindex="0" aria-label="<?php echo lang('ERP Files'); ?>"><span class="tree-toggle bi bi-chevron-right" data-role="erp-toggle" role="button" tabindex="0" aria-expanded="false" aria-label="<?php echo lang('Expand'); ?>"></span><i class="bi bi-safe2 fg-primary" aria-hidden="true"></i><span class="tree-label"><?php echo lang('ERP Files'); ?></span></div>
                <ul id="erp_tree" style="display:none"></ul>
            </div>
            <?php } ?>

            <!-- The sidebar carries one tree and stops there. It used to end
                 with a row leading to the other area, and that row read as one
                 more branch of the tree it was sitting under: clicking it left
                 the screen entirely. Crossing between the file manager and the
                 store is a deliberate move and it lives in the menu at the top
                 right, where the other ways off this screen already are. -->
        </div>
        <script>
            // The tree is the main menu's File Manager or Catalog Manager panel
            // on this screen (pg_menu_explorer_side(), includes/fn/output.php):
            // moved there whole before the screen's script runs, so every id
            // it reaches for is where it looks. Without the panel (the menu
            // hidden by the screen) it stays here.
            (function () {
                var pane = document.getElementById('explorer_tree_pane');
                var box = document.getElementById('explorer-side-<?php echo $explorer_area; ?>');

                if (pane && box && box.hasAttribute('data-explorer-side-inplace')) {
                    pane.classList.remove('d-none', 'lg:d-block');
                    box.appendChild(pane);
                }
            })();
        </script>
        <div id="explorer_content">
            <div class="text-center my-12 empty-note"><span class="spinner-border spinner-border-sm me-3"></span><?php echo lang('Loading'); ?>...</div>
            <div id="explorer_upload_overlay"><div class="text-center fw-bold fg-primary"><span class="bi bi-cloud-arrow-up fs-4xl d-block"></span><?php echo lang('Drop files here to upload them into this folder'); ?></div></div>
        </div>
        <div id="explorer_preview_pane" class="d-none lg:d-block"></div>
        <div id="explorer_details_backdrop" aria-hidden="true"></div>
        <button type="button" class="btn btn-sm btn-solid theme-secondary rounded-pill no-popover" id="explorer_details_close" aria-label="<?php echo h(lang('Close')); ?>" title="<?php echo h(lang('Close')); ?>"><i class="bi bi-x-lg"></i></button>
    </div>
    <div id="explorer_statusbar"></div>
</div>

<!-- Right-click menu. Rebuilt for each target; positioned fixed. -->
<!-- data-pg-menu-hold: a right click on the tree in a widened menu rail
     leaves the rail open while this menu is in use (backend.src.js). -->
<ul id="explorer_menu" class="menu" tabindex="-1" data-pg-menu-hold></ul>

<!-- Asking for a product file.
     A form rather than a link: a selection of several thousand products does
     not fit in a query string, and a download still ought to carry a token. -->
<form id="export_products_form" action="export_products.php" method="post" target="_blank" class="d-none">
    <?php echo get_token_field(); ?>
    <input type="hidden" name="format" value="csv" />
    <input type="hidden" name="scope" value="all" />
    <input type="hidden" name="ids" value="" />
    <input type="hidden" name="group_ids" value="" />
</form>

<!-- Import ZIP.
     The form posts straight to import_zip.php, which is where the whole of
     that import lives: the folder it makes, the way it pulls a page out of an
     HTML file, the backup-and-inherit rule for a file whose name is already
     taken, and the pass that rewrites every reference between the imported
     items afterwards. None of that is repeated here. A file upload is a real
     form post in any case, so posting to it is also the plain way to do this.
     send_to brings the operator back to this screen when it is finished. -->
<dialog class="dialog pg-dialog-centered" id="import_zip_modal" aria-labelledby="import_zip_modal_label">
        <form id="import_zip_form" class="d-contents" style="border-radius:.9rem;" action="import_zip.php" method="post" enctype="multipart/form-data">
            <div class="dialog-header">
                <h5 class="dialog-title" id="import_zip_modal_label"><span class="bi bi-file-earmark-zip me-3"></span><?php echo lang('Import ZIP File'); ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="<?php echo lang('Close'); ?>"></button>
            </div>
            <div class="dialog-body">
                <?php echo get_token_field(); ?>
                <input type="hidden" name="send_to" id="import_zip_send_to" value="" />
                <p class="form-text mt-0"><?php echo lang('Import web pages and files from a ZIP file.'); ?></p>
                <div class="mb-5">
                    <label class="form-label" for="import_zip_file"><?php echo lang('Select .zip to Upload'); ?></label>
                    <input type="file" class="form-control" id="import_zip_file" name="file" accept=".zip,application/zip" required />
                </div>
                <div class="mb-1">
                    <label class="form-label" for="import_zip_name"><?php echo lang('Tag'); ?></label>
                    <input type="text" class="form-control" id="import_zip_name" name="import_name" maxlength="100" />
                    <div class="form-text"><?php echo lang('appended to imported items and filenames for easy reference, recommended, e.g. \'mysite\''); ?></div>
                </div>
                <p class="small fg-secondary mt-3 mb-0" id="import_zip_status" role="status" aria-live="polite"></p>
            </div>
            <div class="dialog-footer">
                <button type="button" class="btn btn-solid theme-secondary" data-bs-dismiss="dialog"><?php echo lang('Cancel'); ?></button>
                <button type="submit" name="submit_import" value="Import" class="btn btn-solid theme-primary"><span class="bi bi-upload me-1"></span><?php echo lang('Import'); ?></button>
            </div>
        </form>
</dialog>

<!-- Import ZIP for the Visual Page Editor.
     Posts to import_design_zip.php: the archive becomes a saved design (a
     style row plus one page per HTML file, all in Import/<project>/) and
     the browser lands in the editor on it. The plain Import ZIP above makes
     ordinary pages and files; this one makes a design. -->
<dialog class="dialog pg-dialog-centered" id="import_design_zip_modal" aria-labelledby="import_design_zip_modal_label">
        <form id="import_design_zip_form" class="d-contents" style="border-radius:.9rem;" action="import_design_zip.php" method="post" enctype="multipart/form-data">
            <div class="dialog-header">
                <h5 class="dialog-title" id="import_design_zip_modal_label"><span class="bi bi-magic me-3"></span><?php echo lang('Import ZIP for the Page Design Studio'); ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="<?php echo lang('Close'); ?>"></button>
            </div>
            <div class="dialog-body">
                <?php echo get_token_field(); ?>
                <input type="hidden" name="send_to" id="import_design_zip_send_to" value="" />
                <p class="form-text mt-0"><?php echo lang('An HTML project (pages plus their CSS, JavaScript, images and fonts) becomes a design: every HTML file a page, the files under Import / project name. The editor opens on it when the import is done.'); ?></p>
                <div class="mb-5">
                    <label class="form-label" for="import_design_zip_file"><?php echo lang('Select .zip to Upload'); ?></label>
                    <input type="file" class="form-control" id="import_design_zip_file" name="file" accept=".zip,application/zip" required />
                </div>
                <div class="mb-1">
                    <label class="form-label" for="import_design_zip_project"><?php echo lang('Project name'); ?></label>
                    <input type="text" class="form-control" id="import_design_zip_project" name="project_name" maxlength="60" />
                    <div class="form-text"><?php echo lang('Defaults to the file name'); ?></div>
                </div>
                <p class="small fg-secondary mt-3 mb-0" id="import_design_zip_status" role="status" aria-live="polite"></p>
            </div>
            <div class="dialog-footer">
                <button type="button" class="btn btn-solid theme-secondary" data-bs-dismiss="dialog"><?php echo lang('Cancel'); ?></button>
                <button type="submit" name="submit_import" value="Import" class="btn btn-solid theme-primary"><span class="bi bi-upload me-1"></span><?php echo lang('Import'); ?></button>
            </div>
        </form>
</dialog>
<script>
    // Both ZIP imports upload, unzip and write rows before they answer,
    // often longer than the window guard's 3 seconds, and every run makes a
    // new folder, design or file rows under unique names. Each form is sent
    // once: the first submit goes, any later one is cancelled until a page
    // restored from the cache resets it. The button is never disabled, so
    // its value travels.
    (function () {
        ['import_zip', 'import_design_zip'].forEach(function (id) {
            var form = document.getElementById(id + '_form');
            var status = document.getElementById(id + '_status');
            var sent = false;

            if (!form) { return; }

            window.addEventListener('submit', function (event) {
                if (event.target !== form) { return; }
                if (sent) { event.preventDefault(); return; }
                if (event.defaultPrevented) { return; }
                sent = true;
                form.setAttribute('aria-busy', 'true');
                if (status) { status.textContent = <?php echo encode_json(lang('Importing…')); ?>; }
            });

            window.addEventListener('pageshow', function (event) {
                if (!event.persisted) { return; }
                sent = false;
                form.removeAttribute('aria-busy');
                if (status) { status.textContent = ''; }
            });
        });
    })();
</script>

<!-- Upload.
     This window is the file manager's own, because the manager already
     has an uploader: it walks a dropped folder, makes the folders as it goes
     and sends one file per request. What it did not have was anywhere to say
     which folder, what the description is, or what to do to a picture on the
     way in -- so it sent the operator to a different screen to say them, and
     that screen has its own uploader with its own failure modes. -->
<!-- The file window: what the old Edit File screen was, on this screen.
     A picture, a video, a sound or a PDF is shown; a text format is opened in
     the code editor; everything else gets its glyph. Under that, the four
     things every file has -- folder, description, and for a designer the
     design flag. The document head on top (drawFileEditHead()) holds the
     name, renamed in place, the save state, Save and the actions the file's
     kind allows; there is no foot. -->
<dialog class="dialog pg-dialog-centered dialog-xl" id="file_edit_modal" aria-labelledby="file_edit_modal_label" style="border-radius:.9rem;">
            <h2 class="visually-hidden" id="file_edit_modal_label"><?php echo lang('Edit File'); ?></h2>
            <div id="file_edit_head"></div>
            <div class="dialog-body">

                <div id="file_edit_preview"></div>

                <div id="file_edit_editor_wrap" class="d-none">
                    <textarea id="file_edit_code" class="d-none"></textarea>
                    <div class="form-text" id="file_edit_editor_note"></div>
                </div>

                <!-- The name the head shows and renames; sent with Save. -->
                <input type="hidden" id="file_edit_name" />

                <!-- The file's own fields, folded under "File details" while the
                     window holds a workbook or a document so its grid or
                     page takes the room (showFileEditor() opens the fold for
                     every other kind). -->
                <?php
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');
                ob_start();
                ?>
                <div class="row g-5 mt-0">
                    <div class="col-12">
                        <label class="form-label" for="file_edit_folder"><?php echo lang('Folder'); ?></label>
                        <select class="form-control" id="file_edit_folder"></select>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="file_edit_description"><?php echo lang('File Description / Photo Gallery Caption'); ?></label>
                        <textarea class="form-control" id="file_edit_description" rows="2"></textarea>
                    </div>
                    <div class="col-12<?php echo (($user['role'] <= 1) ? '' : ' d-none'); ?>" id="file_edit_design_wrap">
                        <div class="form-field">
                            <div class="switch"><input class="" type="checkbox" id="file_edit_design" /></div>
                            <label class="" for="file_edit_design"><?php echo lang('Design File'); ?></label>
                            <div class="form-text"><?php echo lang('Mark it as a design file managed by site designers'); ?></div>
                        </div>
                    </div>
                    <!-- A design CSS file, for Designer and up: the Theme
                         switch Edit Design File had, on and disabled for a
                         system theme (design_tools from explorer_file_get). -->
                    <div class="col-12 d-none" id="file_edit_theme_wrap">
                        <div class="form-field">
                            <div class="switch"><input class="" type="checkbox" id="file_edit_theme" aria-describedby="file_edit_theme_hint" /></div>
                            <label class="" for="file_edit_theme"><?php echo lang('Theme'); ?></label>
                            <div class="form-text" id="file_edit_theme_hint"><?php echo lang('Check if Design File should be included on All Themes screen and in Theme preview'); ?></div>
                        </div>
                    </div>
                    <!-- An SVG on the disk only: Save draws it onto a canvas
                         and sends the picture (saveFileEditor()); the switch
                         opens the format and the copy switch. -->
                    <div class="col-12 d-none" id="file_edit_svg_convert_wrap">
                        <div class="form-field">
                            <div class="switch"><input class="" type="checkbox" id="file_edit_svg_convert" aria-controls="file_edit_svg_convert_options" /></div>
                            <label class="" for="file_edit_svg_convert"><?php echo lang('Convert this SVG to PNG, JPEG or WebP'); ?></label>
                        </div>
                        <div class="row g-3 mt-0 d-none" id="file_edit_svg_convert_options">
                            <div class="col-auto">
                                <label class="form-label" for="file_edit_svg_convert_format"><?php echo lang('Format'); ?></label>
                                <select class="form-control" id="file_edit_svg_convert_format">
                                    <option value="png">PNG</option>
                                    <option value="jpeg">JPEG</option>
                                    <option value="webp">WebP</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <div class="form-field">
                                    <div class="switch"><input class="" type="checkbox" id="file_edit_svg_convert_copy" checked /></div>
                                    <label class="" for="file_edit_svg_convert_copy"><?php echo lang('Create a copy instead of replacing the original'); ?></label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="small fg-secondary mt-5" id="file_edit_facts"></div>
                <?php echo pg_sub_fold(lang('File details'), '', ob_get_clean(), 'file_edit_details', true); ?>

                <div class="alert theme-danger mt-5 mb-0 d-none" id="file_edit_error"></div>
            </div>
</dialog>

<dialog class="dialog pg-dialog-centered dialog-lg" id="upload_modal" aria-labelledby="upload_modal_label" style="border-radius:.9rem;">
            <div class="dialog-header">
                <h5 class="dialog-title" id="upload_modal_label"><span class="bi bi-cloud-arrow-up me-3"></span><?php echo lang('Upload Files or Folders'); ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="<?php echo lang('Close'); ?>"></button>
            </div>
            <div class="dialog-body">

                <!-- Two pickers behind one area. A drop takes whatever is
                     dropped; the links exist because a folder cannot be
                     reached from the ordinary file dialog, and a file cannot
                     be reached from the directory one. -->
                <div id="upload_dropzone">
                    <span class="bi bi-cloud-arrow-up d-block" style="font-size:2rem;"></span>
                    <div class="fw-semibold mt-1" id="upload_dropzone_title"><?php echo lang('Drag files or folders here'); ?></div>
                    <div class="mt-3 d-flex flex-wrap justify-content-center gap-1">
                        <button type="button" class="pg-button pg-button-sm" id="upload_pick_files"><span class="bi bi-file-earmark" aria-hidden="true"></span><?php echo lang('Choose files'); ?></button>
                        <button type="button" class="pg-button pg-button-sm" id="upload_pick_images"><span class="bi bi-images" aria-hidden="true"></span><?php echo lang('Choose pictures'); ?></button>
                        <button type="button" class="pg-button pg-button-sm d-none" id="upload_pick_zip"><span class="bi bi-file-earmark-zip" aria-hidden="true"></span><?php echo lang('Choose zip'); ?></button>
                        <button type="button" class="pg-button pg-button-sm" id="upload_pick_folder"><span class="bi bi-folder" aria-hidden="true"></span><?php echo lang('Choose folder'); ?></button>
                        <?php echo $explorer_cloud['buttons']; ?>
                    </div>
                    <?php echo $explorer_cloud['status']; ?>
                    <?php echo $explorer_easy_to_miss; ?>
                    <div class="form-text mt-3" id="upload_limit_note"></div>
                </div>

                <input type="file" id="upload_input_files" class="d-none" multiple />
                <!-- accept narrows the dialog to pictures, which on a phone is
                     what opens the photo library rather than the file browser. -->
                <input type="file" id="upload_input_images" class="d-none" accept="image/*" multiple />
                <input type="file" id="upload_input_folder" class="d-none" webkitdirectory directory multiple />
                <!-- The backup folder's own picker: what is brought back to it
                     is an archive, and a picture never is. -->
                <input type="file" id="upload_input_zip" class="d-none" accept=".zip,application/zip,application/x-zip-compressed" multiple />

                <div id="upload_picked" class="d-none mt-5"></div>

                <div class="row g-5 mt-0">
                    <div class="col-12 md:col-6">
                        <label class="form-label" for="upload_folder" id="upload_folder_label"><?php echo lang('Folder'); ?></label>
                        <select class="form-control" id="upload_folder"></select>
                        <!-- In the backup folder there is nothing to choose:
                             the upload lands where you are standing, and it is
                             shown rather than picked. -->
                        <input type="text" class="form-control d-none" id="upload_backup_path" readonly />
                        <div class="form-text" id="upload_folder_note"><?php echo lang('A dropped folder is made inside this one, with what was in it.'); ?></div>
                    </div>
                    <div class="col-12 md:col-6" id="upload_description_col">
                        <label class="form-label" for="upload_description"><?php echo lang('File Description / Photo Gallery Caption'); ?></label>
                        <textarea class="form-control" id="upload_description" rows="2"></textarea>
                        <div class="form-text"><?php echo lang('Given to every file in this upload.'); ?></div>
                    </div>
                </div>

                <div class="mt-5" id="upload_switches">
                    <div class="form-field<?php echo (($user['role'] <= 1) ? '' : ' d-none'); ?>">
                        <div class="switch"><input class="" type="checkbox" id="upload_design" /></div>
                        <label class="" for="upload_design"><?php echo lang('Design File'); ?></label>
                        <div class="form-text"><?php echo lang('Mark it as a design file managed by site designers'); ?></div>
                    </div>
                    <div class="form-field mt-3">
                        <div class="switch"><input class="" type="checkbox" id="upload_webp" /></div>
                        <label class="" for="upload_webp"><?php echo lang('Convert images to WebP'); ?></label>
                        <div class="form-text"><?php echo lang('The picture is re-encoded and the file takes the .webp name. Only pictures are touched.'); ?></div>
                    </div>
                    <div class="form-field mt-3">
                        <div class="switch"><input class="" type="checkbox" id="upload_optimize" /></div>
                        <label class="" for="upload_optimize"><?php echo lang('Optimize images'); ?></label>
                        <div class="form-text"><?php echo lang('The same size ceiling and quality the picture settings apply everywhere else.'); ?></div>
                    </div>
                </div>

                <div class="alert theme-danger mt-5 mb-0 d-none" id="upload_error"></div>
            </div>
            <div class="dialog-footer">
                <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog"><?php echo lang('Cancel'); ?></button>
                <button type="button" class="pg-button pg-button-fill" id="upload_start_button" disabled><span class="bi bi-cloud-arrow-up" aria-hidden="true"></span><?php echo lang('Upload'); ?></button>
            </div>
</dialog>
<?php echo $explorer_cloud['after']; ?>

<!-- The short link wizard, which also changes an existing link. Nothing is
     written until Create or Save is pressed, so closing this at any point
     leaves no half-made link behind. -->
<dialog class="dialog pg-dialog-centered" id="short_link_modal" aria-labelledby="short_link_modal_label" style="border-radius:.9rem;">
            <div class="dialog-header">
                <h5 class="dialog-title" id="short_link_modal_label"><span class="bi bi-link-45deg me-3"></span><?php echo lang('Short Link'); ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="<?php echo lang('Close'); ?>"></button>
            </div>
            <div class="dialog-body" id="short_link_modal_body"></div>
            <div class="dialog-footer">
                <button type="button" class="btn btn-solid theme-secondary" data-bs-dismiss="dialog"><?php echo lang('Cancel'); ?></button>
                <button type="button" class="btn btn-solid theme-primary" id="short_link_create_button"><span class="bi bi-plus-lg me-1"></span><?php echo lang('Create'); ?></button>
            </div>
</dialog>

<!-- Access permissions panel for one folder. -->
<dialog class="drawer drawer-end" id="access_offcanvas" aria-labelledby="access_offcanvas_label">
    <div class="drawer-header">
        <h5 class="drawer-title" id="access_offcanvas_label"><span class="bi bi-shield-lock me-3"></span><?php echo lang('Access Permissions'); ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="drawer" aria-label="<?php echo lang('Close'); ?>"></button>
    </div>
    <div class="drawer-body" id="access_offcanvas_body"></div>
</dialog>

<!-- Folder settings: order, archive and page styles; for the root folder the
     styles alone, which are the site's default page styles. A folder has no
     edit screen of its own: it is renamed in place, and its access rules
     have their own drawer. -->
<dialog class="drawer drawer-end" id="settings_offcanvas" aria-labelledby="settings_offcanvas_label">
    <div class="drawer-header">
        <h5 class="drawer-title" id="settings_offcanvas_label"><span class="bi bi-sliders me-3"></span><?php echo lang('Folder Settings'); ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="drawer" aria-label="<?php echo lang('Close'); ?>"></button>
    </div>
    <div class="drawer-body" id="settings_offcanvas_body"></div>
</dialog>

<!-- Backup permissions: the one filesystem knob an operator actually needs
     out here, because a backup nobody can read or replace is not a backup. -->
<dialog class="drawer drawer-end" id="perm_offcanvas" aria-labelledby="perm_offcanvas_label">
    <div class="drawer-header">
        <h5 class="drawer-title" id="perm_offcanvas_label"><span class="bi bi-key me-3"></span><?php echo lang('Permissions'); ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="drawer" aria-label="<?php echo lang('Close'); ?>"></button>
    </div>
    <div class="drawer-body" id="perm_offcanvas_body"></div>
</dialog>

<!-- Bulk page edit: the shared page switches (sitemap, search, comments,
     robots) and page styles applied to a whole selection at once. Every
     field defaults to "do not change". -->
<dialog class="drawer drawer-end" id="bulk_pages_offcanvas" aria-labelledby="bulk_pages_offcanvas_label">
    <div class="drawer-header">
        <h5 class="drawer-title" id="bulk_pages_offcanvas_label"><span class="bi bi-ui-checks me-3"></span><?php echo lang('Bulk Edit Pages'); ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="drawer" aria-label="<?php echo lang('Close'); ?>"></button>
    </div>
    <div class="drawer-body" id="bulk_pages_offcanvas_body"></div>
</dialog>

<!-- Bulk file edit: what edit_files.php did to a checked list -- move to a
     folder, the design flag, a description -- applied to the selection, plus
     the optimize run this screen already has. Every field defaults to
     "do not change". -->
<!-- Bulk rename.
     Renaming forty photographs one at a time is the job this screen kept
     sending people back to the keyboard for. Three rules cover nearly all of
     it -- find and replace, a prefix or suffix, and numbering -- and every one
     of them is shown against the real names before anything is written, because
     a rename is the one bulk operation whose mistake is invisible afterwards:
     the files are all still there, just called the wrong thing. -->
<dialog class="drawer drawer-end" id="bulk_rename_offcanvas" aria-labelledby="bulk_rename_offcanvas_label">
    <div class="drawer-header">
        <h5 class="drawer-title" id="bulk_rename_offcanvas_label"><span class="bi bi-input-cursor-text me-3"></span><?php echo lang('Bulk Rename'); ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="drawer" aria-label="<?php echo lang('Close'); ?>"></button>
    </div>
    <div class="drawer-body" id="bulk_rename_offcanvas_body"></div>
</dialog>

<dialog class="drawer drawer-end" id="bulk_files_offcanvas" aria-labelledby="bulk_files_offcanvas_label">
    <div class="drawer-header">
        <h5 class="drawer-title" id="bulk_files_offcanvas_label"><span class="bi bi-ui-checks me-3"></span><?php echo lang('Bulk Edit Files'); ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="drawer" aria-label="<?php echo lang('Close'); ?>"></button>
    </div>
    <div class="drawer-body" id="bulk_files_offcanvas_body"></div>
</dialog>

<!-- Bulk product edit: what edit_products.php did to a checked list --
     status, price, stock, tax, shipping zones, barcodes -- applied to the
     selection, plus group membership, which is this screen's own idea of what
     a product belongs to. Every field defaults to "do not change". -->
<dialog class="drawer drawer-end" id="bulk_products_offcanvas" aria-labelledby="bulk_products_offcanvas_label">
    <div class="drawer-header">
        <h5 class="drawer-title" id="bulk_products_offcanvas_label"><span class="bi bi-ui-checks me-3"></span><?php echo lang('Bulk Edit Products'); ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="drawer" aria-label="<?php echo lang('Close'); ?>"></button>
    </div>
    <div class="drawer-body" id="bulk_products_offcanvas_body"></div>
</dialog>

<!-- Recursive folder delete: pre-flight summary + type-the-name confirmation,
     then the explorer API: the folder and everything in it to the recycle
     bin, or the hard delete where the bin is off. -->
<dialog class="dialog" id="folder_delete_modal" aria-labelledby="folder_delete_title" data-pg-question style="border-radius: 1rem;">
            <div class="dialog-header border-0">
                <h5 class="dialog-title fg-danger" id="folder_delete_title"><span class="bi bi-trash me-3"></span><span id="folder_delete_title_text"><?php echo lang('Delete Folder and Contents'); ?></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="<?php echo lang('Close'); ?>"></button>
            </div>
            <div class="dialog-body" id="folder_delete_body"></div>
            <div class="dialog-footer border-0">
                <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog"><?php echo lang('Cancel'); ?></button>
                <button type="button" class="pg-button pg-button-danger" id="folder_delete_confirm_button" disabled><span class="bi bi-trash me-3"></span><span id="folder_delete_button_text"><?php echo lang('Delete'); ?></span></button>
            </div>
</dialog>

<!-- Picking a destination from a list.
     Dragging is the quick way when both ends are on screen, and it is the only
     way there was: reaching a collapsed folder four levels down meant cutting,
     walking there and pasting. This window lists every folder the operator may
     write into, with a filter box, and hands the choice to the same code the
     drop handler runs. In the store it lists product groups and offers the two
     operations separately, because there they mean different things. -->
<dialog class="dialog pg-dialog-centered" id="transfer_modal" aria-labelledby="transfer_modal_label" style="border-radius: 1rem;">
            <div class="dialog-header border-0">
                <h5 class="dialog-title" id="transfer_modal_label"><span class="bi bi-folder-symlink me-3"></span><span id="transfer_modal_title"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="<?php echo lang('Close'); ?>"></button>
            </div>
            <div class="dialog-body pt-0">
                <div id="transfer_summary" class="form-text mt-0 mb-3"></div>
                <label class="form-control form-control-sm form-adorn rounded-pill mb-3">
                    <span class="form-adorn-text" aria-hidden="true"><i class="bi bi-search"></i></span>
                    <input type="search" id="transfer_filter" class="form-ghost" placeholder="<?php echo lang('Filter'); ?>" aria-label="<?php echo lang('Filter'); ?>" autocomplete="off" />
                </label>
                <div id="transfer_targets" class="list-group list-group-flush" style="max-height: 46vh; overflow-y: auto;"></div>
                <div id="transfer_note" class="form-text"></div>
            </div>
            <div class="dialog-footer border-0">
                <button type="button" class="btn btn-solid theme-secondary" data-bs-dismiss="dialog"><?php echo lang('Cancel'); ?></button>
                <button type="button" class="btn btn-outline theme-primary d-none" id="transfer_secondary_button" disabled></button>
                <button type="button" class="btn btn-solid theme-primary" id="transfer_confirm_button" disabled></button>
            </div>
</dialog>

<!-- The New menu's name window: "New Document", "New Spreadsheet", "New
     Image" and "New Presentation" ask the name before anything is made
     (askNewFileName()). The
     extension is shown beside the field, not typed; a refusal (a taken
     name) is said under it; Cancel makes nothing. -->
<dialog class="dialog pg-dialog-centered" id="new_file_modal" aria-labelledby="new_file_title" aria-describedby="new_file_folder">
    <form id="new_file_form" novalidate>
        <div class="dialog-header align-items-start gap-3">
            <span class="pg-icon-tile pg-icon-tile-lg pg-tone-content" aria-hidden="true"><span class="bi bi-file-earmark-plus" id="new_file_icon"></span></span>
            <div class="min-w-0">
                <h5 class="dialog-title" id="new_file_title"></h5>
                <p class="pg-card-sub text-break mb-0" id="new_file_folder"></p>
            </div>
        </div>
        <div class="dialog-body">
            <label class="pg-field-label" for="new_file_name" id="new_file_label"><?php echo lang('File name'); ?></label>
            <span class="pg-input"><input type="text" id="new_file_name" autocomplete="off" spellcheck="false" maxlength="95" aria-describedby="new_file_error" autofocus><span id="new_file_ext" class="pg-input-end"></span></span>
            <div id="new_file_error" class="pg-field-help pg-field-error" aria-live="polite" hidden></div>
        </div>
        <div class="dialog-footer">
            <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog"><?php echo lang('Cancel'); ?></button>
            <button type="submit" class="pg-button pg-button-fill" id="new_file_create"><?php echo lang('Create'); ?></button>
        </div>
    </form>
</dialog>

<!-- The file window's close question, while a text file, a document or a
     workbook has unsaved changes (requestCloseFileEditor()): Save and close
     (the one filled button) saves as Save does and closes once the save
     answered; Close without saving throws the changes away; Cancel, Escape
     and the close button go back to the file. -->
<dialog class="dialog pg-dialog-centered" id="file_close_modal" aria-labelledby="file_close_title" data-pg-question>
    <div class="dialog-header align-items-start gap-3">
        <span class="pg-icon-tile pg-icon-tile-lg pg-tone-warning" aria-hidden="true"><span class="bi bi-exclamation-triangle"></span></span>
        <h5 class="dialog-title min-w-0 flex-grow-1 text-break" id="file_close_title"></h5>
        <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="<?php echo lang('Close'); ?>"></button>
    </div>
    <div class="dialog-body">
        <p class="pg-card-sub mb-0"><?php echo lang('Close without saving throws the changes away.'); ?></p>
    </div>
    <div class="dialog-footer flex-wrap">
        <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog"><?php echo lang('Cancel'); ?></button>
        <button type="button" class="pg-button" id="file_close_discard"><?php echo lang('Close without saving'); ?></button>
        <button type="button" class="pg-button pg-button-fill" id="file_close_save"><?php echo lang('Save and close'); ?></button>
    </div>
</dialog>

<!-- Before a file that is named somewhere gets a new name (askFileRename()):
     where it is named, and whether its old address goes on leading to it,
     as Edit Page offers for a page. Short links are a manager area, so a
     basic user is told whom to ask instead. Cancel, Escape and the close
     button leave the name as it was. -->
<dialog class="dialog pg-dialog-centered" id="file_rename_modal" aria-labelledby="file_rename_title" data-pg-question aria-describedby="file_rename_to">
    <div class="dialog-header align-items-start gap-3">
        <span class="pg-icon-tile pg-icon-tile-lg pg-tone-warning" aria-hidden="true"><span class="bi bi-link-45deg"></span></span>
        <div class="min-w-0 flex-grow-1">
            <h5 class="dialog-title text-break" id="file_rename_title"></h5>
            <p class="pg-card-sub text-break mb-0" id="file_rename_to"></p>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="<?php echo lang('Close'); ?>"></button>
    </div>
    <div class="dialog-body">
        <p class="pg-card-sub"><?php echo lang('A file\'s name is its address. After the rename, links that name the old address no longer open the file, here and on other sites.'); ?></p>
        <div class="my-5" id="file_rename_usage"></div>
        <?php if ($explorer_file_redirect) { ?>
        <div class="form-field">
            <div class="switch"><input type="checkbox" role="switch" id="file_rename_redirect" checked /></div>
            <label for="file_rename_redirect" class="text-break min-w-0"><?php echo lang('Send visitors of the old address here (301 redirect)'); ?> <span class="d-block fg-secondary" id="file_rename_old"></span></label>
        </div>
        <?php } elseif ($user['role'] >= 3) { ?>
        <p class="pg-card-sub mb-0"><?php echo lang('A manager can keep the old address working with a short link.'); ?></p>
        <?php } ?>
    </div>
    <div class="dialog-footer">
        <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog"><?php echo lang('Cancel'); ?></button>
        <button type="button" class="pg-button pg-button-fill" id="file_rename_confirm"><?php echo lang('Rename'); ?></button>
    </div>
</dialog>

<?php if ($explorer_ws_send) { ?>
<!-- Sending a file to a Workspace channel: the channels the operator may
     write in, with a filter box, and the words to go beside the file. The
     channel gets a copy (includes/workspace/library.php). -->
<dialog class="dialog pg-dialog-centered" id="ws_send_modal" aria-labelledby="ws_send_modal_label" style="border-radius: 1rem;">
            <div class="dialog-header border-0">
                <h5 class="dialog-title text-truncate" id="ws_send_modal_label"><span class="bi bi-send me-3"></span><span id="ws_send_title"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="<?php echo lang('Close'); ?>"></button>
            </div>
            <div class="dialog-body pt-0">
                <div class="form-text mt-0 mb-3"><?php echo lang('The channel gets a copy of this file; the original stays where it is.'); ?></div>
                <label class="form-control form-control-sm form-adorn rounded-pill mb-3">
                    <span class="form-adorn-text" aria-hidden="true"><i class="bi bi-search"></i></span>
                    <input type="search" id="ws_send_filter" class="form-ghost" placeholder="<?php echo lang('Filter'); ?>" aria-label="<?php echo lang('Filter'); ?>" autocomplete="off" />
                </label>
                <div id="ws_send_channels" class="list-group list-group-flush mb-5" style="max-height: 36vh; overflow-y: auto;"></div>
                <label for="ws_send_body" class="form-label small"><?php echo lang('Add a message (optional)'); ?></label>
                <textarea id="ws_send_body" class="form-control" rows="2" maxlength="4000"></textarea>
            </div>
            <div class="dialog-footer border-0">
                <button type="button" class="btn btn-solid theme-secondary" data-bs-dismiss="dialog"><?php echo lang('Cancel'); ?></button>
                <button type="button" class="btn btn-solid theme-primary" id="ws_send_confirm_button" disabled><span class="bi bi-send me-1"></span><?php echo lang('Send'); ?></button>
            </div>
</dialog>
<?php } ?>

<!-- Quick look.
     The preview panel answers "what is this" beside the grid; this answers
     "let me actually look at it" without leaving the folder, and the arrow
     keys walk the listing under it -- which is how a folder of photographs is
     gone through. Not a Bootstrap modal: it takes the whole screen, carries
     its own keys, and must sit above the chat launcher. -->
<div id="explorer_quicklook" class="d-none" role="dialog" aria-modal="true" aria-labelledby="quicklook_name">
    <div class="ql-bar" id="quicklook_head">
        <span class="visually-hidden" id="quicklook_name"></span>
    </div>
    <div class="ql-stage" id="quicklook_stage">
        <button type="button" class="ql-nav ql-prev" id="quicklook_prev" aria-label="<?php echo h(lang('Previous')); ?>" title="<?php echo lang('Previous'); ?>"><i class="bi bi-chevron-left"></i></button>
        <div id="quicklook_media" class="d-flex align-items-center justify-content-center"></div>
        <button type="button" class="ql-nav ql-next" id="quicklook_next" aria-label="<?php echo h(lang('Next')); ?>" title="<?php echo lang('Next'); ?>"><i class="bi bi-chevron-right"></i></button>
    </div>
    <div class="ql-hint"><?php echo lang('Space closes, the arrow keys walk the folder'); ?></div>
</div>

<div class="toast-container position-fixed bottom-0 end-0 p-5" id="explorer_toasts" aria-live="polite"></div>
<div class="visually-hidden" id="explorer_search_status" role="status" aria-live="polite"></div>

<?php echo pg_code_editor_includes() . pg_doc_head_includes(); ?>
<?php echo get_date_picker_format() . pg_fields_script() . pg_picker_script(); ?>
<script type="text/javascript" src="<?php echo OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY; ?>/assets/js/workspace_send_key.js?v=<?php echo (int) @filemtime(PG_FUNCTIONS_DIR . '/assets/js/workspace_send_key.js'); ?>"></script>
<script type="text/javascript">
(function () {
    'use strict';

    var L = <?php echo encode_json($explorer_lang); ?>;

    // The short link window's destination types by the type the link has
    // ('' for a new link).
    var shortLinkTypes = <?php echo encode_json($explorer_short_link_types); ?>;

    // What another screen left for this one (a file saved, a folder
    // duplicated, an upload's warnings), shown as toasts once the script runs.
    var SERVER_MESSAGES = <?php echo encode_json($explorer_messages); ?>;

    // The panel language's decimal and thousands separators, so prices and
    // sizes drawn here read like the figures the server writes beside them.
    var NUM = <?php echo encode_json(pg_number_separators()); ?>;

    // A number with the panel separators; grouping off for a value put back
    // into an input box.
    function numberLabel(value, decimals, grouping) {
        var parts = Math.abs(value).toFixed(decimals).split('.');
        if (grouping !== false) { parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, NUM.thousands); }
        return ((value < 0) ? '-' : '') + parts[0] + ((parts.length > 1) ? NUM.decimal + parts[1] : '');
    }

    // Changing what the backup directory holds -- upload, extract, compress,
    // permissions, rename, duplicate, delete -- is the Administrator's
    // (pg_backup_change_role_allowed()); a Designer sees, takes and downloads.
    // The handlers refuse the request for anybody else anyway.
    var canChangeBackups = <?php echo pg_backup_change_role_allowed($user['role']) ? 'true' : 'false'; ?>;

    // Visual pages are added by designers, into a design they choose
    // (pg_designer_target_modal()); the store has none.
    var canVisualPages = <?php echo (($user['role'] < 2) && ($explorer_area != 'catalog')) ? 'true' : 'false'; ?>;

    // A file sent to a Workspace channel as a copy; not from the Workspace's
    // own folder, whose files already belong to a conversation.
    var wsSend = <?php echo $explorer_ws_send ? 'true' : 'false'; ?>;
    var wsFolderId = <?php echo (int) $explorer_ws_folder_id; ?>;

    // Without hover a list row draws the selection circle a tile has.
    var touchOnly = !!(window.matchMedia && window.matchMedia('(hover: none)').matches);
    var SEL_DOT_HTML = '<span class="sel-dot" data-role="sel"><span class="bi bi-check-lg"></span></span>';

    // The narrowest and widest a list column may be made.
    var COLUMN_MIN_WIDTH = 48;
    var COLUMN_MAX_WIDTH = 1200;

    var state = {
        area: '<?php echo $explorer_area; ?>',
        mode: '<?php echo $initial_mode; ?>',
        allFilter: '<?php echo $initial_filter; ?>',
        fileScope: '<?php echo $initial_scope; ?>',
        // The Artifacts view: the kind chosen ('' is all), how many there are
        // of each, and its own order, newest change first until another is
        // picked; the other views' order is kept aside while it is on screen.
        artifactKind: '<?php echo $initial_kind; ?>',
        artifactCounts: null,
        artifactSort: null,
        sortOutsideArtifacts: null,
        sharedGroups: [],
        backupPath: '',
        backupCrumbs: [],
        backupZip: true,
        backupTotal: '',
        // The ERP documents: the virtual folder that is open ('' is the top),
        // the branch with its counts, and how many the open folder holds in
        // all -- a folder is listed two hundred at a time. The sort order the
        // folders had is kept aside while they are here.
        erpAllowed: <?php echo $explorer_erp ? 'true' : 'false'; ?>,
        erpFolder: '<?php echo h($initial_erp_folder); ?>',
        erpFolderLabel: '',
        erpFolderNote: '',
        erpTree: [],
        erpTotal: 0,
        erpSort: null,
        sortOutsideErp: null,
        folderId: <?php echo (int) $initial_folder_id; ?>,
        groupId: <?php echo (int) $initial_group_id; ?>,
        catalogCurrent: null,
        catalogCrumbs: [],
        viewType: 'grid',
        viewTypeExplicit: false,
        // Read back from the browser at boot; the server has no opinion about
        // how large one operator likes their tiles.
        tileSize: 'medium',
        // What the listing is narrowed to beyond the search box, as a set of
        // named tests. In memory only: a filter that came back after a reload
        // would be a folder that looks half empty for reasons nobody can see.
        filters: {},
        current: null,
        breadcrumb: [],
        // The shape a listing answers, so a first load that fails still draws
        // its message and the bar under it.
        items: { folders: [], pages: [], files: [] },
        ordered: [],
        // The part of `ordered` that is in the page: from, up to but not
        // including to (drawMore()).
        drawnFrom: 0,
        drawnTo: 0,
        drawnKey: '',
        selection: {},
        lastIndex: -1,
        // Where the keyboard is standing. Separate from lastIndex, which is
        // the far end of a shift-selection and stays put while the cursor
        // walks; they agree whenever a single row is picked.
        cursor: -1,
        clipboard: null,
        caps: {},
        sort: { key: 'name', dir: 'asc' },
        filter: '',
        pendingRename: null,
        pendingSelect: <?php echo ($initial_file_id > 0) ? "{ kind: 'file', id: " . $initial_file_id . ' }' : 'null'; ?>,
        diskUsage: '',
        progress: null,
        recycle: { available: false, folder_id: 0, retention_days: 0, inside: false, count: 0 },
        binEntries: {}
    };

    function insideBin() { return !!(state.recycle && state.recycle.inside); }

    var dragState = null;
    var dragPreviewHold = false;
    var menuActionAt = 0;
    var loadSeq = 0;
    // The two areas keep their own addresses, so a link, a refresh and the back
    // button all land where the operator was, and the left menu keeps the right
    // entry highlighted.
    var explorerArea = state.area;
    var explorerUrl = path + software_directory + ((explorerArea === 'catalog') ? '/view_product_groups.php' : '/view_folders.php');
    var explorerCatalogUrl = path + software_directory + '/view_product_groups.php';

    // Bootstrap Icons filetype glyphs (subset that exists in the shipped
    // icon font); anything unknown falls back to a plain file icon.
    var FILETYPE_ICONS = {
        aac: 'bi-filetype-aac', ai: 'bi-filetype-ai', bmp: 'bi-filetype-bmp', cs: 'bi-filetype-cs',
        css: 'bi-filetype-css', csv: 'bi-filetype-csv', doc: 'bi-filetype-doc', docx: 'bi-filetype-docx',
        exe: 'bi-filetype-exe', gif: 'bi-filetype-gif', heic: 'bi-filetype-heic', html: 'bi-filetype-html',
        java: 'bi-filetype-java', jpg: 'bi-filetype-jpg', jpeg: 'bi-filetype-jpg', js: 'bi-filetype-js',
        json: 'bi-filetype-json', key: 'bi-filetype-key', md: 'bi-filetype-md', mov: 'bi-filetype-mov',
        mp3: 'bi-filetype-mp3', mp4: 'bi-filetype-mp4', otf: 'bi-filetype-otf', pdf: 'bi-filetype-pdf',
        php: 'bi-filetype-php', png: 'bi-filetype-png', ppt: 'bi-filetype-ppt', pptx: 'bi-filetype-pptx',
        psd: 'bi-filetype-psd', py: 'bi-filetype-py', raw: 'bi-filetype-raw', rb: 'bi-filetype-rb',
        sass: 'bi-filetype-sass', scss: 'bi-filetype-scss', sh: 'bi-filetype-sh', sql: 'bi-filetype-sql',
        svg: 'bi-filetype-svg', tiff: 'bi-filetype-tiff', ttf: 'bi-filetype-ttf', txt: 'bi-filetype-txt',
        wav: 'bi-filetype-wav', woff: 'bi-filetype-woff', xls: 'bi-filetype-xls', xlsx: 'bi-filetype-xlsx',
        xml: 'bi-filetype-xml', yml: 'bi-filetype-yml', zip: 'bi-file-earmark-zip', webp: 'bi-file-earmark-image',
        avi: 'bi-file-earmark-play', webm: 'bi-file-earmark-play', mpg: 'bi-file-earmark-play', mpeg: 'bi-file-earmark-play',
        wmv: 'bi-file-earmark-play', wma: 'bi-file-earmark-music', ogg: 'bi-file-earmark-music'
    };

    var OPTIMIZABLE_TYPES = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'webp'];
    // The types whose own address is answered with WebP when a browser asks
    // for it (pg_explorer_webp_source_types()).
    var WEBP_SOURCE_TYPES = ['jpg', 'jpeg', 'jpe', 'png'];

    // ── Small helpers ───────────────────────────────────────────────────

    function esc(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    // Close a Bootstrap modal and mean it.
    //
    // Modal.hide() returns without doing anything while the window is still
    // fading in -- Bootstrap guards it with _isTransitioning. Every window on
    // this screen is closed by something that finished after it opened, so a
    // fast answer from the server lands inside that gap and the window stays
    // on top of a job that has already been done. It has been reported twice
    // as "it did nothing", once for the upload window and once for the delete
    // confirmation, which is why this is here rather than at either call.
    //
    // The open state is the tell: hide() drops it at once when it is heard,
    // so a window still open did not hear us, and is asked again the moment
    // it has finished arriving. kind is the pgUI kind, 'dialog' by default.
    function hideModal(modal, elementId, kind) {

        if (!modal) { return; }

        var element = document.getElementById(elementId);

        kind = kind || 'dialog';
        modal.hide();

        if ((!element) || (!pgUI.isOpen(kind, element))) { return; }

        pgUI.on(element, kind, 'shown', function () { modal.hide(); }, { once: true });
    }

    function fmt(template, values) {
        var result = String(template);
        values.forEach(function (value, index) {
            result = result.split('{var:' + (index + 1) + '}').join(value);
        });
        return result;
    }

    // A download is the uploaded file itself: without f=original a JPEG or
    // PNG may come back as its WebP copy (get_file.php, by Accept).
    function originalUrl(url) {
        url = String(url || '');
        return url + ((url.indexOf('?') === -1) ? '?' : '&') + 'f=original';
    }

    // The extensions the web server refuses by the address alone, as the
    // rule of includes/server_config.php writes them for this server.
    var ADDRESS_REFUSED = <?php echo encode_json(array('extensions' => pg_server_config_refused_extensions(), 'any_case' => pg_server_config_refuses_any_case())); ?>;

    // What is said of a name whose address the web server refuses, '' for
    // one that opens there.
    function addressRefusedText(name) {

        var dot = String(name || '').lastIndexOf('.');
        var extension = (dot === -1) ? '' : String(name).slice(dot + 1);
        var asked = ADDRESS_REFUSED.any_case ? extension.toLowerCase() : extension;

        return (ADDRESS_REFUSED.extensions.indexOf(asked) === -1) ? '' : fmt(L.address_refused, ['.' + extension]);
    }

    // The same of a listed item: a file that is served at its own address.
    // A backup, an ERP document and a short link are not.
    function itemAddressRefused(item) {
        return (item && (item.kind === 'file') && !item.backup && !item.erp && !item.short_link)
            ? addressRefusedText(String(item.url || '').split('?')[0]) : '';
    }

    // Says it in place of opening or downloading such a file; true when it
    // was said.
    function sayAddressRefused(item) {

        var text = itemAddressRefused(item);

        if (text !== '') { toast(text, true, null, { tone: 'warning', sticky: true }); }

        return (text !== '');
    }

    function storageGet(key) {
        try { return window.localStorage.getItem(key); } catch (e) { return null; }
    }

    function storageSet(key, value) {
        try { window.localStorage.setItem(key, value); } catch (e) { }
    }

    // Putting text on the clipboard.
    //
    // navigator.clipboard exists only in a secure context, and a fair number
    // of the sites this software runs on are still served over http -- so the
    // old textarea and execCommand path is kept as the fallback rather than
    // the feature simply being missing there.
    function copyText(text, message) {

        function fallback() {

            var area = document.createElement('textarea');

            area.value = text;
            area.setAttribute('readonly', 'readonly');
            area.style.position = 'fixed';
            area.style.top = '-1000px';
            document.body.appendChild(area);
            area.select();

            var ok = false;

            try { ok = document.execCommand('copy'); } catch (e) { ok = false; }

            area.remove();
            toast(ok ? (message || L.copied) : L.copy_failed, ok);
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function () {
                toast(message || L.copied);
            }, fallback);
            return;
        }

        fallback();
    }

    // The three shapes an address is asked for.
    //
    // The full one is for pasting into a browser or a message; the site path
    // is what page content carries, so it survives a move to another domain;
    // the HTML is the tag somebody was about to type by hand around it.
    function itemAddress(item, shape) {

        var raw = item.url || '';

        if (raw === '') { return ''; }

        if (shape === 'full') { return new URL(raw, window.location.href).href; }
        if (shape === 'path') { return raw; }

        if (item.is_image) {
            return '<img src="' + esc(raw) + '" alt="' + esc(item.description || '') + '"' +
                ((item.image_width > 0) ? (' width="' + item.image_width + '" height="' + item.image_height + '"') : '') + ' />';
        }

        return '<a href="' + esc(raw) + '">' + esc(item.name || raw) + '</a>';
    }

    function copyAddresses(items, shape) {

        // An address that answers 403 is not copied; the others are.
        var refused = items.filter(function (item) { return itemAddressRefused(item) !== ''; });
        var lines = items.filter(function (item) { return refused.indexOf(item) === -1; })
            .map(function (item) { return itemAddress(item, shape); }).filter(function (line) { return line !== ''; });

        if (refused.length > 0) { sayAddressRefused(refused[0]); }
        if ((lines.length === 0) && (refused.length > 0)) { return; }

        if (lines.length === 0) { toast(L.copy_failed, false); return; }

        copyText(lines.join('\n'), L.copied);
    }

    // A notice, and optionally the one thing to do about it.
    //
    // The third argument is { label, run }. An action makes the notice the
    // only place that offer appears, so it is given longer to be read: three
    // and a half seconds is enough to register "moved" and not enough to
    // decide it was the wrong folder.
    //
    // The fourth argument is { html, tone, sticky, stacked }: html sets the
    // message as markup (a server message, escaped by whoever wrote it), tone
    // overrides the colour ('warning'), sticky keeps the toast until it is
    // closed and stacked puts the action under a long text.
    function toast(message, ok, action, options) {
        options = options || {};
        // Drawn by the panel's pgToast() in this screen's own corner (one
        // look for every toast; it hosts the stack in the top dialog, so an
        // open dialog's backdrop does not cover it, and shows a toast asked
        // for before Bootstrap's deferred module has run once it has).
        var element = window.pgToast.make({
            message: options.html ? null : message,
            html: options.html ? message : null,
            variant: options.tone || (ok === false ? 'danger' : 'success'),
            sticky: !!options.sticky,
            className: (action && options.stacked) ? 'explorer-toast-stacked' : '',
            delay: (action || options.html) ? 9000 : 3500,
            action: action ? { label: action.label, onClick: action.run } : null,
            container: document.getElementById('explorer_toasts')
        }).element;

        // The container is a polite live region, so a notice added to it is
        // read; a failure is an alert, read at once. A notice is not a live
        // region of its own inside it, or it would be read twice.
        element.removeAttribute('aria-live');
        element.removeAttribute('aria-atomic');
        if (ok === false) { element.setAttribute('role', 'alert'); } else { element.removeAttribute('role'); }
    }

    // One api.php request of this screen, through the page's token holder: a
    // refusal for a stale form token renews the token and sends the request
    // once more (window.pgPanelToken, backend.src.js), so a screen left open
    // overnight goes on working. The answer is handed on as it came, an HTML
    // error page included: load() reads that as a failed load.
    function sendPanelRequest(body, done, fail) {
        window.pgPanelToken.ask(function () {
            return new Promise(function (resolve, reject) {
                $.ajax({
                    url: 'api.php',
                    type: 'POST',
                    contentType: 'application/json',
                    data: JSON.stringify(Object.assign({}, body, { token: software_token })),
                    success: resolve,
                    error: reject
                });
            });
        }).then(done, fail);
    }

    function api(payload, done, fail) {
        sendPanelRequest(Object.assign({ action: 'file_explorer' }, payload), function (response) {
            // A server that refuses the request because of its size tells us what it can take,
            // and the screen keeps that number so the next file is checked before it is sent.
            if ((response) && (response.upload_limit_bytes)) {
                state.caps.upload_max_bytes = response.upload_limit_bytes;
                state.caps.upload_max_label = Math.round(response.upload_limit_bytes / (1024 * 1024)) + ' MB';
            }

            done && done(response || {});

            // Files that stopped being public were cleared at Cloudflare, or
            // could not be: said beside what the action itself says.
            if (response && response.cdn_message) {
                toast(response.cdn_message, true, null, response.cdn_cleared ? null : { tone: 'warning', sticky: true });
            }
        }, function (xhr) {
            // A caller that works through a queue has to hear about this, otherwise the queue
            // stops half way and the screen sits there with a bar that never moves again.
            if (fail) { fail(xhr); return; }
            toast(failedText(xhr), false);
        });
    }

    // The rows of a long listing, put together again from its columns: the
    // other half of pg_explorer_rows_packed(). What few rows share (a style,
    // a score with its labels) is one object in all of them, never changed.
    function unpackRows(packed) {

        if (!packed || Array.isArray(packed)) { return packed || []; }

        var rows = [];

        var names = Object.keys(packed.columns);

        for (var index = 0; index < packed.count; index++) { rows.push({}); }

        names.forEach(function (name) {

            var column = packed.columns[name];

            rows.forEach(function (row, at) {
                row[name] = column.each ? column.each[at] : (column.set ? column.set[column.at[at]] : column.all);
            });

            (column.but || []).forEach(function (other) { rows[other[0]][name] = other[1]; });
        });

        // A text made of the row's other columns, once those are in place.
        names.forEach(function (name) {

            var of = packed.columns[name].of;

            if (!of) { return; }

            rows.forEach(function (row) {

                var texts = row[name];

                if (!Array.isArray(texts)) { return; }

                row[name] = of.reduce(function (text, own, at) {
                    var value = (own === 'timestamp') ? (new Date(row[own] * 1000).toISOString().slice(0, 19) + 'Z') : row[own];
                    return text + value + texts[at + 1];
                }, texts[0]);
            });
        });

        return rows;
    }

    // ── The visits of a long listing's pages ────────────────────────────
    //
    // A listing of more pages than the server sums the visits of at once comes
    // without them. Wherever the Impact of such a page is drawn stands a mark
    // (impactCellHtml()), and the figures are asked for the marks in the page;
    // sorted by Impact, for every page once.
    var visitsAsked = {};
    var visitsTimer = null;

    function askPageVisits() {

        window.clearTimeout(visitsTimer);
        visitsTimer = window.setTimeout(function () {

            var sorted = (state.sort.key === 'impact') && (!!state.items) &&
                state.items.pages.some(function (page) { return page.visits_wait; });
            var ids = [];

            if (visitsAsked.all) { return; }

            if (sorted) {
                visitsAsked.all = true;
            } else {
                document.querySelectorAll('[data-visits-of]').forEach(function (mark) {
                    var id = Number(mark.getAttribute('data-visits-of'));
                    if ((!visitsAsked[id]) && (ids.length < 500)) { visitsAsked[id] = true; ids.push(id); }
                });

                if (ids.length === 0) { return; }
            }

            var seq = loadSeq;

            // Without an answer the marks stay and the next draw asks again.
            var failed = function () {
                if (seq !== loadSeq) { return; }
                delete visitsAsked.all;
                ids.forEach(function (id) { delete visitsAsked[id]; });
            };

            api({ type: 'explorer_list', page_visits: sorted ? 'all' : ids }, function (response) {
                if (seq !== loadSeq) { return; }
                if (response.status !== 'success') { failed(); return; }
                showPageVisits(response, sorted ? null : ids);
            }, failed);
        }, 60);
    }

    // Gives the pages their figures: those asked for, or every page (null).
    function showPageVisits(response, ids) {

        var places = {};
        var asked = {};
        var pages = {};

        response.ids.forEach(function (id, at) { places[id] = at; });
        (ids || []).forEach(function (id) { asked[id] = true; });

        state.items.pages.forEach(function (page) {

            if (ids && (!asked[page.id])) { return; }

            var at = places[page.id];

            page.impact = (at === undefined) ? null : response.impact[at];
            page.views = (at === undefined) ? 0 : response.views[at];
            page.visits_wait = false;
            pages[page.id] = page;
        });

        // The order was waiting for the figures too.
        if ((!ids) && (state.sort.key === 'impact')) {
            renderContent();
            applySelectionClasses();
        }

        document.querySelectorAll('[data-visits-of]').forEach(function (mark) {
            var page = pages[mark.getAttribute('data-visits-of')];
            if (page) { mark.outerHTML = impactCellHtml(page, mark.hasAttribute('data-inline')); }
        });

        askPageVisits();
    }

    // What a request without a usable answer is told as. A 503 is the server
    // saying that it, or its database, is away for a moment; the action may
    // have been carried out before that. A 413 with no sentence of ours is the
    // web server's: it takes less in one request than PHP does (nginx stops
    // at 1 MB unless it is told otherwise), and trying again does not help.
    function failedText(xhr) {
        var status = Number(xhr && xhr.status) || 0;

        if (status === 413) { return L.upload_too_large_server; }

        return (status === 503) ? L.server_busy : L.request_failed;
    }

    function itemKey(item) { return item.kind + ':' + item.id; }

    function findItem(kind, id) {
        for (var i = 0; i < state.ordered.length; i++) {
            if (state.ordered[i].kind === kind && String(state.ordered[i].id) === String(id)) {
                return state.ordered[i];
            }
        }
        return null;
    }

    function selectedItems() {
        return state.ordered.filter(function (item) { return state.selection[itemKey(item)]; });
    }

    function accessLabel(type) {
        return L[type] || type;
    }

    function currentSendTo() {
        if (insideCatalog()) {

            // Back to the screen the operator left, flat lists included: adding
            // a product from All Products and landing on the top group instead
            // would lose their place.
            if (state.allFilter === 'products') { return explorerCatalogUrl + '?view=products'; }
            if (state.allFilter === 'variants') { return explorerCatalogUrl + '?view=variants'; }
            if (state.allFilter === 'recycled') { return explorerCatalogUrl + '?view=bin'; }

            return explorerCatalogUrl + (state.groupId > 0 ? ('?group=' + state.groupId) : '');
        }

        // Coming back from the short link editor has to land in the short link
        // list, not in whichever folder was open before it.
        if (insideShortLinks()) { return explorerUrl + '?view=short_links'; }

        // The same for the views across every file: whoever left from
        // Pictures, or from Files narrowed to documents, comes back there.
        if (state.mode === 'all') {
            return explorerUrl + '?view=' + (state.allFilter || 'files') +
                (((state.allFilter === '') && state.fileScope) ? ('&scope=' + encodeURIComponent(state.fileScope)) : '') +
                artifactKindQuery();
        }

        return explorerUrl + (state.folderId > 0 ? ('?folder=' + state.folderId) : '');
    }

    // ── Loading and rendering ───────────────────────────────────────────

    // A folder listing that could not be fetched, drawn where the grid would
    // be, with the one thing to do about it.
    //
    // A gateway or server timeout during a long bulk run -- Cloudflare's 524
    // after about a hundred seconds, an IIS/FastCGI activity timeout -- answers
    // with an HTML error page, not the JSON this screen expects. Without this
    // the screen kept whatever folder was already open and said nothing, so
    // every breadcrumb and tree click fired another request that failed the
    // same way and the operator was left with a screen only a full page reload
    // could clear. The retry re-runs the same load, so a folder comes back the
    // moment the server does, without losing the place in the tree.
    function renderLoadError(folderId, done, message) {
        var container = document.getElementById('explorer_content');

        if (container) {
            container.innerHTML = '<div class="text-center my-12 empty-note">' +
                '<span class="bi bi-wifi-off pg-display-4 d-block mb-3"></span>' +
                esc(message || L.load_failed) +
                '<div class="mt-5"><button type="button" class="btn btn-outline theme-secondary btn-sm" data-role="load-retry">' +
                '<span class="bi bi-arrow-clockwise me-1"></span>' + esc(L.load_retry) + '</button></div></div>';

            var retry = container.querySelector('[data-role="load-retry"]');

            if (retry) {
                retry.addEventListener('click', function () { load(folderId, done); });
            }
        }

        renderStatusbar();
    }

    // The address follows the view the screen shows, without a page load;
    // the main menu then marks the entry of its panel that is that view
    // again (pgMenu.refreshCurrent(), backend.src.js), as on a full load.
    function setAddress(url) {
        window.history.replaceState(null, '', url);

        if (window.pgMenu && (typeof window.pgMenu.refreshCurrent === 'function')) {
            window.pgMenu.refreshCurrent();
        }
    }

    // The toolbar search narrows the folder it was typed in, and nothing
    // else: it is a way of finding a file in a long listing, not a filter
    // the operator switched on. It is let go the moment the listing shows a
    // different folder, the way a desktop file manager drops its search when
    // another folder is opened. Left in place it hid every folder of the
    // parent whose name did not contain the words typed two levels down, and
    // the grid read as an empty folder -- across the breadcrumb, across the
    // tree, until a full page reload started the screen over. A refresh of
    // the same folder (after an optimise run, a rename, a paste) keeps it:
    // the operator is still looking at the list they narrowed.
    function clearSearch() {
        state.filter = '';

        var input = document.getElementById('filter_input');

        if (input) { input.value = ''; }
    }

    // What makes one listing a different listing from the last: the mode
    // (a folder, a flat view, the store, backups, short links), the flat
    // view's own narrowing, the backup path and the folder or group asked
    // for. The same key twice in a row is a refresh and keeps the search.
    var lastListingKey = null;

    function listingKey(id) {
        return [state.mode, state.allFilter, state.fileScope, state.backupPath, state.erpFolder, id].join('|');
    }

    function load(folderId, done) {
        var seq = ++loadSeq;

        // Leaving the ERP folders gives the folders their own order back, and
        // so does leaving the Artifacts view.
        leaveErpSort();
        if (insideArtifacts()) { enterArtifactSort(); } else { leaveArtifactSort(); }

        var key = listingKey(folderId);

        if (key !== lastListingKey) { clearSearch(); }

        lastListingKey = key;

        // The shared overview is a report, not a folder listing: its own
        // endpoint, its own rendering, and none of the folder chrome.
        if (state.mode === 'shared') {
            loadShared(seq, done);
            return;
        }

        if (state.mode === 'backups') {
            loadBackups(seq, done);
            return;
        }

        if (state.mode === 'short_links') {
            loadShortLinks(seq, done);
            return;
        }

        if (state.mode === 'erp') {
            loadErp(seq, done, false);
            return;
        }

        if (state.mode === 'catalog') {
            loadCatalog(seq, folderId, done);
            return;
        }

        var payload = { type: 'explorer_list', rows_packed: 1 };

        if (state.mode === 'all') {
            payload.view_mode = 'all_files';

            if (state.allFilter !== '') { payload.file_filter = state.allFilter; }
            if ((state.allFilter === '') && (state.fileScope !== '')) { payload.file_scope = state.fileScope; }
        } else {
            payload.folder_id = folderId;
        }

        // Only send the view when the person picked one this session, so the
        // server-side remembered view wins on the first load.
        if (state.viewTypeExplicit) { payload.view_type = state.viewType; }

        api(payload, function (response) {
            // A newer navigation superseded this answer while it was in
            // flight; rendering it now would flip the screen back.
            if (seq !== loadSeq) { return; }

            // Not the JSON listing this screen asked for: a gateway or server
            // timeout answered with an HTML error page, which jQuery hands back
            // as a string. A response with no status field is a failed load,
            // not an empty folder -- show the error and a retry.
            if ((typeof response !== 'object') || (response === null) || (typeof response.status === 'undefined')) {
                renderLoadError(folderId, done, L.load_failed);
                return;
            }

            if (response.status !== 'success') {
                toast(response.message || L.request_failed, false);
                if (folderId > 0) { load(0, done); }
                return;
            }

            state.folderId = response.current.id;
            // The request named the folder as the operator did (0 for the
            // top); the answer names it as the server does. Remember the
            // latter, so a refresh of this folder is seen as the same listing.
            lastListingKey = listingKey(state.folderId);
            state.viewType = response.view_type;
            state.current = response.current;
            state.breadcrumb = response.breadcrumb || [];
            state.caps = response.capabilities || {};
            state.diskUsage = response.disk_usage || '';
            state.items = { folders: response.folders || [], pages: unpackRows(response.pages), files: unpackRows(response.files) };
            visitsAsked = {};
            state.recycle = response.recycle || { available: false, folder_id: 0, retention_days: 0, inside: false, count: 0 };
            state.binEntries = response.bin_entries || {};
            state.selection = {};
            state.lastIndex = -1;
            state.artifactCounts = response.artifact_counts || null;

            // A kind with nothing in it has no chip: an old link to it, or
            // the last one of it deleted, shows all of them.
            if (!artifactCount(state.artifactKind)) { state.artifactKind = ''; }

            var query = (state.mode === 'all') ? ('?view=' + (state.allFilter || 'files')) : (state.folderId > 0 ? ('?folder=' + state.folderId) : '');

            if ((state.mode === 'all') && (state.allFilter === '') && (state.fileScope !== '')) { query += '&scope=' + encodeURIComponent(state.fileScope); }

            setAddress('view_folders.php' + query + artifactKindQuery());

            document.getElementById('new_page_item').classList.toggle('d-none', !state.caps.can_create_pages);
            dragPreviewHold = false;
            seoDetailCache = {};
            syncTreeToPath();
            renderRecycleChrome();
            updateCreateLinks();
            renderBreadcrumb();
            renderContent();
            renderPreview(null);
            renderStatusbar();
            syncViewButtons();

            if (state.pendingRename) {
                var pending = state.pendingRename;
                state.pendingRename = null;
                var item = findItem(pending.kind, pending.id);
                if (item) {
                    setSelection([item], item);
                    beginRename(item);
                }
            }

            if (state.pendingSelect) {
                var wanted = findItem(state.pendingSelect.kind, state.pendingSelect.id);
                state.pendingSelect = null;
                if (wanted) {
                    setSelection([wanted], wanted);
                    state.cursor = state.ordered.indexOf(wanted);
                    revealCursor();
                }
            }

            if (done) { done(); }
        }, function (xhr) {
            // Transport failure or a non-2xx answer (the gateway/IIS
            // timeout case). Same persistent error and retry as a
            // non-JSON body, instead of a toast that leaves a dead screen.
            if (seq !== loadSeq) { return; }
            renderLoadError(folderId, done, L.load_failed);
        });
    }

    // ── Backups browser ─────────────────────────────────────────────────
    //
    // A window onto data/backups. Those files have no database records and
    // live outside the web root, so every action here is a filesystem
    // operation addressed by path - but they are drawn, sorted, searched and
    // selected by the same code as the rest of the manager, because to the
    // person using it a backup is just a folder.

    function enterBackups(path) {
        if (state.area === 'catalog') { return; }
        state.mode = 'backups';
        state.allFilter = '';
        state.backupPath = path || '';
        load(0, highlightTree);
    }

    function insideBackups() { return state.mode === 'backups'; }

    // Short links are a flat list with no folder above them: one name, one
    // destination. They ride the ordinary grid because the server dresses them
    // as files, the way a backup entry is dressed as one.
    function insideShortLinks() { return state.mode === 'short_links'; }

    // ── ERP documents ───────────────────────────────────────────────────
    //
    // The ERP module's invoices, delivery notes, e-documents and letters, in
    // virtual folders that exist only on this screen. The server dresses each
    // document as a file row -- can_edit false, a negative id, the real id in
    // erp_id -- so the grid, the list, the sort and the selection draw them
    // with the code they already have, and every editing action stays off
    // them by the same test that keeps a locked file locked. What is special
    // about them is answered here: what they are called, where they open, and
    // the screens they belong to.
    //
    // Nothing is rendered ahead of a click. A document with no kept copy is a
    // PDF run when it is opened, and an e-document a call to the provider, so
    // the preview of one waits for its button; only a copy that is already
    // kept is shown by itself, since that is a file read like any other.

    var erpSearchTimer = null;
    var searchStatusTimer = null;

    // The ERP search narrows the listing on the server, so its count is said
    // when the answer arrives. Only the reload a search started speaks; going
    // into a folder, switching the view or loading more stays silent.
    var erpSearchSeq = 0;

    // The status bar's "{shown} of {total} shown" is never read out; the same
    // count goes into a hidden status region a moment after the typing stops,
    // so it is said once per search rather than on every key.
    function announceSearchCount() {
        if (searchStatusTimer) { window.clearTimeout(searchStatusTimer); }
        searchStatusTimer = window.setTimeout(function () {
            searchStatusTimer = null;
            var region = document.getElementById('explorer_search_status');
            if (!region) { return; }
            if (!state.filter || !state.items) {
                region.textContent = '';
                return;
            }
            var listed = (state.items.folders || []).length + (state.items.pages || []).length + (state.items.files || []).length;
            region.textContent = fmt(L.filters_showing, [state.ordered.length, listed]);
        }, 700);
    }

    function insideErp() { return state.mode === 'erp'; }

    // Documents are read newest first. The order an operator picked for the
    // folders is put aside while they are here and given back on the way out.
    function enterErp(folder) {
        if ((state.area === 'catalog') || !state.erpAllowed) { return; }

        if (!insideErp()) {
            leaveArtifactSort();
            state.sortOutsideErp = state.sort;
            state.sort = state.erpSort || { key: 'date', dir: 'desc' };
        }

        state.mode = 'erp';
        state.allFilter = '';
        state.fileScope = '';
        state.erpFolder = folder || '';
        load(0, highlightTree);
    }

    function leaveErpSort() {
        if (insideErp() || !state.sortOutsideErp) { return; }
        state.erpSort = state.sort;
        state.sort = state.sortOutsideErp;
        state.sortOutsideErp = null;
    }

    // ── The files made in the Artifact Canvas ──────────────────────────

    function insideArtifacts() { return (state.mode === 'all') && (state.allFilter === 'artifacts'); }

    function enterArtifactSort() {
        if (state.sortOutsideArtifacts) { return; }
        state.sortOutsideArtifacts = state.sort;
        state.sort = state.artifactSort || { key: 'timestamp', dir: 'desc' };
    }

    function leaveArtifactSort() {
        if (!state.sortOutsideArtifacts) { return; }
        state.artifactSort = state.sort;
        state.sort = state.sortOutsideArtifacts;
        state.sortOutsideArtifacts = null;
    }

    // The part of the address that keeps the chosen kind.
    function artifactKindQuery() {
        return (insideArtifacts() && state.artifactKind) ? ('&kind=' + state.artifactKind) : '';
    }

    // How many the view holds of a kind, of all of them for ''.
    function artifactCount(kind) {
        return (state.artifactCounts && state.artifactCounts[kind || 'all']) || 0;
    }

    var artifactKindsDrawn = '';

    // The chips over the view; a kind the site has none of is left out.
    function renderArtifactKinds() {
        var bar = document.getElementById('explorer_artifact_kinds');
        var shown = insideArtifacts() && (artifactCount('') > 0);

        bar.classList.toggle('d-none', !shown);

        // Drawn again only when a count changed, so a pressed chip keeps the
        // focus.
        var html = !shown ? '' : ('<div class="pg-seg" role="group" aria-label="' + esc(L.artifacts) + '">' +
            Object.keys(L.artifact_chips).filter(artifactCount).map(function (kind) {
                return '<button type="button" class="pg-seg-item" data-artifact-kind="' + kind + '">' +
                    esc(L.artifact_chips[kind]) + ' <span class="pg-seg-count">' + artifactCount(kind) + '</span></button>';
            }).join('') + '</div>');

        if (html !== artifactKindsDrawn) {
            bar.innerHTML = html;
            artifactKindsDrawn = html;
        }

        bar.querySelectorAll('[data-artifact-kind]').forEach(function (chip) {
            var chosen = (chip.getAttribute('data-artifact-kind') === state.artifactKind);
            chip.setAttribute('aria-pressed', String(chosen));
            if (chosen) { chip.scrollIntoView({ block: 'nearest', inline: 'nearest' }); }
        });
    }

    // Another kind of the same list: nothing is asked of the server, and the
    // search stays.
    function chooseArtifactKind(kind) {
        state.artifactKind = kind;

        setAddress(currentSendTo());
        updateCreateLinks();
        renderContent();
        applySelectionClasses();
        renderStatusbar();

        var chosenItems = selectedItems();
        renderPreview(chosenItems.length === 1 ? chosenItems[0] : null);
    }

    // The badge of a file made in the Artifact Canvas, in every view.
    var ARTIFACT_ICONS = { picture: 'bi-brush', animation: 'bi-collection-play', video: 'bi-film', presentation: 'bi-file-earmark-slides' };

    function artifactBadgeHtml(item) {
        if (!ARTIFACT_ICONS[item.artifact]) { return ''; }

        return '<span class="artifact-badge bi ' + ARTIFACT_ICONS[item.artifact] + '" role="img" aria-label="' +
            esc(L.artifact_made + ': ' + L.artifact_kinds[item.artifact]) + '"></span>';
    }

    // Whether the file has the menu's "Edit in Artifact Canvas".
    function itemCanvasDoor(item) {
        return (item.kind === 'file') && !item.erp && !item.backup && !item.closed && !item.short_link &&
            (!!item.pptx_canvas || itemCanvasVideo(item) || itemCanvasPdf(item) || (!!item.is_image && !!item.can_edit));
    }

    function openItemCanvas(item) {
        if (item.pptx_canvas && !item.erp) {
            openDesignCanvasFor(item);
        } else if (itemCanvasVideo(item)) {
            openVideoCanvasFor(item);
        } else {
            openImageEditorFor(item);
        }
    }

    // After the canvas made a file in a folder: the Artifacts view lists it
    // where it stands, any other place shows the folder it landed in.
    function showCanvasFile(folderId) {
        if (insideArtifacts() || (folderId === state.folderId)) { reload(); } else { exitAllFiles(folderId); }
    }

    // One listing: the folders at the top, one folder's documents, or a
    // search. The search runs on the server, over the document number, the
    // GİB number and ETTN, the account and its tax number, the order, the
    // carrier and the plate -- a document's file name is its number, so a
    // search of what is on screen would find almost nothing. At the top it
    // runs across every folder.
    function loadErp(seq, done, append) {
        var payload = {
            type: 'explorer_erp_list',
            folder: state.erpFolder || '',
            search: state.filter || '',
            offset: append ? state.items.files.length : 0
        };

        if (state.viewTypeExplicit) { payload.view_type = state.viewType; }

        api(payload, function (response) {
            if (seq !== loadSeq) { return; }

            if ((typeof response !== 'object') || (response === null) || (typeof response.status === 'undefined')) {
                renderLoadError(0, done, L.load_failed);
                return;
            }

            if (response.status !== 'success') {
                toast(response.message || L.request_failed, false);
                state.mode = 'browse';
                load(0, highlightTree);
                return;
            }

            state.erpTree = response.tree || [];
            renderErpTree();

            if (append) {
                state.items.files = state.items.files.concat(response.files || []);
                state.erpTotal = response.total || 0;
                renderContent();
                applySelectionClasses();
                renderStatusbar();
                if (done) { done(); }
                return;
            }

            state.folderId = 0;
            state.viewType = response.view_type;
            state.current = null;
            state.breadcrumb = [];

            // This view can be opened straight from a link, so it carries the
            // settings the renderer reads with it.
            if (response.capabilities) { state.caps = Object.assign({}, state.caps, response.capabilities); }

            state.erpFolder = response.folder || '';
            state.erpFolderLabel = response.folder_label || '';
            state.erpFolderNote = response.folder_note || '';
            state.erpTotal = response.total || 0;
            state.items = { folders: response.folders || [], pages: [], files: response.files || [] };
            state.selection = {};
            state.lastIndex = -1;
            lastListingKey = listingKey(0);

            setAddress('view_folders.php?view=erp' + (state.erpFolder ? ('&erp=' + encodeURIComponent(state.erpFolder)) : ''));

            updateCreateLinks();
            renderBreadcrumb();
            renderContent();
            renderPreview(null);
            renderStatusbar();
            syncViewButtons();
            highlightTree();

            if (seq === erpSearchSeq) {
                erpSearchSeq = 0;
                // A count still waiting from the folders' own search would
                // otherwise be said over this one.
                if (searchStatusTimer) {
                    window.clearTimeout(searchStatusTimer);
                    searchStatusTimer = null;
                }
                var searchRegion = document.getElementById('explorer_search_status');
                if (searchRegion) { searchRegion.textContent = state.filter ? erpCountText() : ''; }
            }

            if (done) { done(); }
        }, function () {
            if (seq !== loadSeq) { return; }
            renderLoadError(0, done, L.load_failed);
        });
    }

    // The count the status bar shows for the ERP folders, and the one a
    // search there announces.
    function erpCountText() {
        if ((state.erpFolder !== '') && (state.erpTotal > state.items.files.length)) {
            return fmt(L.erp_showing, [state.items.files.length, state.erpTotal]);
        }

        return (state.items.folders.length > 0)
            ? fmt(L.erp_folders_count, [state.items.folders.length])
            : fmt(L.erp_docs_count, [state.items.files.length]);
    }

    // The next page of the open folder, under the rows already drawn.
    function erpLoadMore() {
        if (!insideErp() || (state.erpFolder === '')) { return; }
        loadErp(++loadSeq, null, true);
    }

    // The sidebar branch. Its rows carry data-erp-folder rather than
    // data-folder-id: the folder tree's own handlers, its menu and the drop
    // targets all reach for that attribute, and none of them applies here.
    function renderErpTree() {
        var list = document.getElementById('erp_tree');

        if (!list) { return; }

        var html = '';

        (state.erpTree || []).forEach(function (node) {
            html += '<li><div class="tree-row erp-tree-row' + ((node.count > 0) ? '' : ' is-empty') + '" role="link" tabindex="0" data-erp-folder="' + esc(node.key) + '" title="' + esc(node.note || node.label) + '">' +
                '<span class="tree-toggle"></span><i class="bi ' + esc(node.icon || 'bi-folder') + ' fg-primary" aria-hidden="true"></i>' +
                '<span class="tree-label">' + esc(node.label) + '</span><span class="tree-count">' + (parseInt(node.count, 10) || 0) + '</span></div></li>';
        });

        list.innerHTML = html;
        highlightErpTree();
    }

    function highlightErpTree() {
        var root = document.getElementById('erp_quick');

        if (!root) { return; }

        markTreeRow(root, insideErp() && (state.erpFolder === ''));

        document.querySelectorAll('#erp_tree [data-erp-folder]').forEach(function (row) {
            markTreeRow(row, insideErp() && (row.getAttribute('data-erp-folder') === state.erpFolder));
        });
    }

    function erpTreeOpen() {
        var list = document.getElementById('erp_tree');
        return !!(list && (list.style.display !== 'none'));
    }

    function setErpTreeOpen(open) {
        var root = document.getElementById('erp_quick');
        var list = document.getElementById('erp_tree');

        if (!root || !list) { return; }

        syncTreeToggle(root.querySelector('.tree-toggle'), open);
        list.style.display = open ? 'block' : 'none';
        storageSet('pg_explorer_erp_open', open ? '1' : '0');

        // The counts arrive with every ERP listing; opened from anywhere
        // else, the branch asks for them once.
        if (open && ((state.erpTree || []).length === 0) && !insideErp()) { loadErpTree(); }
    }

    function loadErpTree() {
        api({ type: 'explorer_erp_tree' }, function (response) {
            if (response.status !== 'success') { return; }
            state.erpTree = response.tree || [];
            renderErpTree();
        }, function () { });
    }

    // What a document is, in the words of the module that issued it.
    function erpTypeLabel(item) {
        if (item.kind === 'folder') { return L.folder; }

        switch (item.erp_kind) {
            case 'erp_invoice':
                if (item.source === 'draft') { return L.erp_draft_invoice; }
                if (item.doc_class === 'return') { return L.erp_return_invoice; }
                if (item.doc_class === 'purchase') { return L.erp_purchase_invoice; }
                return L.erp_sales_invoice;
            case 'erp_edoc':
                if (item.edoc_kind === 'einvoice') { return L.erp_einvoice; }
                if (item.edoc_kind === 'earchive') { return L.erp_earchive; }
                return L.erp_edoc;
            case 'erp_waybill': return L.erp_waybill;
            case 'erp_ewaybill': return L.erp_ewaybill;
            case 'erp_reconciliation': return L.erp_letter;
            case 'erp_expense': return L.erp_expense;
        }

        return (item.type || '').toUpperCase();
    }

    function erpIconHtml(item, big) {
        var sizeClass = big ? 'item-icon' : 'list-icon';

        if (item.kind === 'folder') {
            return '<span class="' + sizeClass + ' bi bi-folder-fill private">' +
                '<span class="access-badge bi ' + esc(item.erp_icon || 'bi-safe2') + ' fg-primary"></span></span>';
        }

        // The corner says the one thing about the document worth seeing
        // from across the room: cancelled, official, still a draft.
        var mark = 'bi-lock-fill';
        var markClass = '';

        if (item.cancelled) { mark = 'bi-x-circle-fill'; markClass = ' fg-danger'; }
        else if (item.erp_kind === 'erp_edoc') { mark = 'bi-patch-check-fill'; markClass = ' fg-success'; }
        else if (item.source === 'draft') { mark = 'bi-pencil-fill'; markClass = ' fg-secondary'; }

        var glyph = (item.type === 'pdf') ? 'bi-filetype-pdf' : (item.picture ? 'bi-file-earmark-image' : 'bi-file-earmark-text');

        return '<span class="' + sizeClass + ' bi ' + glyph + ' private">' +
            '<span class="access-badge bi ' + mark + markClass + '"></span></span>';
    }

    function erpFlagsHtml(item) {
        if (item.kind === 'folder') { return ''; }

        var flags = [];

        if (item.cancelled) {
            flags.push('<i class="bi bi-x-octagon fg-danger" title="' + esc(item.status_label || L.erp_cancelled) + '"></i>');
        } else if (item.status === 'paid') {
            flags.push('<i class="bi bi-check2-circle fg-success" title="' + esc(item.status_label) + '"></i>');
        } else if (item.status === 'partially_paid') {
            flags.push('<i class="bi bi-circle-half fg-warning" title="' + esc(item.status_label) + '"></i>');
        }

        if ((item.erp_kind === 'erp_invoice') && item.gib_number && (item.edoc_status && (item.edoc_status !== 'none'))) {
            flags.push('<i class="bi bi-send-check fg-success" title="' + esc(L.erp_edoc + ': ' + (item.edoc_status_label || '')) + '"></i>');
        }

        var amount = item.total_label || item.balance_label || '';

        if (amount !== '') { flags.push('<span class="erp-amount">' + esc(amount) + '</span>'); }

        return flags.join(' ');
    }

    function erpStatusBadge(item) {
        if (item.kind === 'folder') { return ''; }

        if (item.erp_kind === 'erp_reconciliation') {
            return '<span class="list-badge badge-on">' + esc(L.erp_sent) + '</span>';
        }

        if (!item.status_label) { return ''; }

        var tone = '';

        if (item.cancelled) { tone = ' badge-danger'; }
        else if (item.status === 'paid') { tone = ' badge-on'; }
        else if (item.status === 'partially_paid') { tone = ' badge-off'; }

        return '<span class="list-badge' + tone + '">' + esc(item.status_label) + '</span>';
    }

    // The screen a document belongs to, named for what it is: the invoice,
    // the delivery note, the draft in its editor, the reconciliation.
    function erpGotoLabel(item) {
        if (item.erp_kind === 'erp_reconciliation') { return L.erp_goto_reconciliation; }
        if (item.erp_kind === 'erp_expense') { return L.erp_goto_expense; }
        if ((item.erp_kind === 'erp_waybill') || (item.erp_kind === 'erp_ewaybill')) { return L.erp_goto_waybill; }
        if (item.source === 'draft') { return L.erp_goto_draft; }
        return L.erp_goto_invoice;
    }

    function erpGotoIcon(item) {
        if (item.erp_kind === 'erp_reconciliation') { return 'bi-envelope-paper'; }
        if (item.erp_kind === 'erp_expense') { return 'bi-receipt-cutoff'; }
        if ((item.erp_kind === 'erp_waybill') || (item.erp_kind === 'erp_ewaybill')) { return 'bi-truck'; }
        if (item.source === 'draft') { return 'bi-pencil-square'; }
        return 'bi-receipt';
    }

    // The related screens, in the order they are wanted: the document's own,
    // then who it was for, then where it came from.
    function erpGotoLinks(item) {
        var links = [];

        if (item.edit_url) { links.push({ icon: erpGotoIcon(item), label: erpGotoLabel(item), url: item.edit_url, action: 'erp_goto_doc', primary: true }); }
        if (item.invoice_url) { links.push({ icon: 'bi-receipt', label: L.erp_goto_invoice, url: item.invoice_url, action: 'erp_goto_invoice' }); }
        if (item.account_url) { links.push({ icon: 'bi-person-vcard', label: L.erp_goto_account, url: item.account_url, action: 'erp_goto_account', detail: item.account_title || '' }); }
        if (item.order_url) { links.push({ icon: 'bi-bag', label: L.erp_goto_order, url: item.order_url, action: 'erp_goto_order', detail: item.order_number || '' }); }

        return links;
    }

    function erpDownload(item) {
        if (!item || !item.download_url) { return; }

        var link = document.createElement('a');
        link.href = item.download_url;
        link.download = item.name || '';
        document.body.appendChild(link);
        link.click();
        link.remove();
    }

    function erpSourceHtml(item) {
        switch (item.source) {
            case 'kept': return esc(L.erp_source_kept) + (item.kept_label ? (' · ' + item.kept_label) : '');
            case 'generated': return esc(L.erp_source_generated);
            case 'provider': return esc(L.erp_source_provider);
            case 'draft': return esc(L.erp_source_draft);
            case 'record': return esc(L.erp_source_record);
            case 'missing': return esc(L.erp_source_missing);
        }
        return '';
    }

    function renderErpPreview(item, pane) {
        var rows = '';

        // The document sits at the top of the panel; a panel left scrolled
        // down by the last one would open this one on its details.
        pane.scrollTop = 0;

        function row(label, value, raw) {
            if ((value === '') || (value === null) || (value === undefined)) { return; }
            rows += '<tr><th>' + esc(label) + '</th><td class="text-break">' + (raw ? value : esc(String(value))) + '</td></tr>';
        }

        if (item.kind === 'folder') {
            row(L.name, item.name);
            row(L.size, fmt(L.erp_docs_count, [item.counts.files]));

            pane.innerHTML =
                '<div class="text-center my-5">' + erpIconHtml(item, true) + '</div>' +
                '<div class="d-grid mb-5"><button type="button" class="btn btn-sm btn-outline theme-primary" data-role="erp-open-folder">' +
                    '<i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>' + esc(L.open_folder) + '</button></div>' +
                (item.note ? ('<p class="small fg-secondary">' + esc(item.note) + '</p>') : '') +
                '<table class="table table-sm"><tbody>' + rows + '</tbody></table>';

            pane.querySelector('[data-role="erp-open-folder"]').addEventListener('click', function () { enterErp(item.erp_folder); });
            return;
        }

        var viewable = ((item.type === 'pdf') && !!item.url);
        var media;

        // An expense's receipt can be a photograph: the kept file itself,
        // read from the disk, so it is shown straight away like a kept PDF.
        if (item.picture && item.kept && item.url) {
            media = '<img src="' + esc(item.url) + '" alt="" class="img-fluid rounded-4 border" style="max-height:24rem;" />';
        } else if (viewable && item.kept) {
            media = '<iframe loading="lazy" src="' + esc(item.url) + '" title="' + esc(item.name) + '"></iframe>';
        } else if (viewable) {
            media = '<div class="erp-preview-wait text-center">' +
                '<span class="bi bi-filetype-pdf pg-display-5 d-block mb-3 private"></span>' +
                '<p class="small fg-secondary mb-3">' + esc((item.source === 'provider') ? L.erp_preview_provider : L.erp_preview_generated) + '</p>' +
                '<button type="button" class="btn btn-sm btn-outline theme-secondary no-popover" data-role="erp-preview"><i class="bi bi-eye me-1" aria-hidden="true"></i>' + esc(L.erp_show_preview) + '</button></div>';
        } else if (item.source === 'record') {
            // A purchase invoice is its record: the supplier's e-document is
            // the invoice, reached from the invoice screen.
            media = '<div class="text-center empty-note my-5"><span class="bi bi-receipt fs-4xl d-block mb-3"></span>' +
                esc(L.erp_source_record) + '</div>';
        } else {
            media = '<div class="text-center empty-note my-5"><span class="bi ' + ((item.source === 'draft') ? 'bi-pencil-square' : 'bi-file-earmark-x') + ' fs-4xl d-block mb-3"></span>' +
                esc((item.source === 'draft') ? L.erp_source_draft : L.no_preview) + '</div>';
        }

        var tools = '<div class="btn-group btn-group-sm w-100 mb-3">' +
            (item.url ? ('<a class="btn btn-outline theme-secondary no-popover" href="' + esc(item.url) + '" target="_blank" rel="noopener" title="' + esc(L.open_in_new_tab) + '"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>') : '') +
            (item.download_url ? ('<a class="btn btn-outline theme-secondary no-popover" href="' + esc(item.download_url) + '" download="' + esc(item.name || '') + '" title="' + esc(L.download) + '"><i class="bi bi-download" aria-hidden="true"></i></a>') : '') +
            (quickLookable(item) ? ('<button type="button" class="btn btn-outline theme-secondary no-popover" data-role="erp-quick-look" title="' + esc(L.quick_look) + '"><i class="bi bi-eye" aria-hidden="true"></i></button>') : '') +
            '<button type="button" class="btn btn-outline theme-secondary no-popover" data-role="erp-copy-number" title="' + esc(L.erp_copy_number) + '"' + (item.number ? '' : ' disabled') + '><i class="bi bi-123" aria-hidden="true"></i></button>' +
            '</div>';

        // Real links, so the operator can open any of them in a tab of its
        // own; the menu and the strip below go to the same addresses.
        var goto = '';

        erpGotoLinks(item).forEach(function (link) {
            goto += '<a class="btn btn-sm ' + (link.primary ? 'btn-outline theme-primary' : 'btn-outline theme-secondary') + ' text-start d-flex align-items-center no-popover" href="' + esc(link.url) + '">' +
                '<i class="bi ' + link.icon + ' me-3" aria-hidden="true"></i><span class="text-truncate">' + esc(link.label) + '</span>' +
                (link.detail ? ('<span class="ms-auto ps-3 small text-truncate erp-goto-detail">' + esc(link.detail) + '</span>') : '') + '</a>';
        });

        row(L.type, erpTypeLabel(item));
        row(L.erp_number, item.number);
        row(L.erp_gib_number, item.gib_number);
        if (item.ettn) { row(L.erp_ettn, '<code class="erp-ettn">' + esc(item.ettn) + '</code>', true); }
        row(L.erp_date, item.date_label);
        row(L.erp_ship_date, item.ship_date_label);
        row(L.erp_account, item.account_title);
        row(L.erp_supplier, item.supplier);
        row(L.erp_category, item.category_name);
        if (item.recipient && (item.recipient !== item.account_title)) { row(L.erp_recipient, item.recipient); }
        row(L.erp_tax_number, item.tax_number);
        row(L.amount, item.total_label);
        row(L.erp_balance, item.balance_label);
        row(L.status, erpStatusBadge(item), true);

        if (item.edoc_status && (item.edoc_status !== 'none') && (item.erp_kind === 'erp_invoice')) {
            row(L.erp_edoc, item.edoc_status_label);
        }

        row(L.erp_order, item.order_number);
        row(L.erp_invoice, item.invoice_number);
        row(L.erp_carrier, item.carrier);
        row(L.erp_plate, item.plate);
        row(L.erp_sent_to, item.sent_to);

        if ((state.erpFolder === '') && item.folder_name) { row(L.folder, item.folder_name); }

        row(L.size, item.size_known ? item.size_label : '—');
        row(L.erp_source, erpSourceHtml(item), true);

        if (item.modified) {
            row(L.last_modified, item.modified + modifiedByHtml(item), true);
        }

        pane.innerHTML =
            '<div class="mb-3">' + media + '</div>' +
            tools +
            (goto ? ('<div class="d-grid gap-1 mb-5 erp-goto">' + goto + '</div>') : '') +
            '<h6 class="text-uppercase fg-secondary fw-bold" style="font-size:.72rem;letter-spacing:.05em;">' + esc(L.details) + '</h6>' +
            '<table class="table table-sm"><tbody>' + rows + '</tbody></table>' +
            '<p class="small fg-secondary mb-0"><i class="bi bi-lock me-1" aria-hidden="true"></i>' + esc(L.erp_read_only_note) + '</p>';

        var previewButton = pane.querySelector('[data-role="erp-preview"]');

        if (previewButton) {
            previewButton.addEventListener('click', function () {
                var wait = pane.querySelector('.erp-preview-wait');
                if (wait) { wait.outerHTML = '<iframe src="' + esc(item.url) + '" title="' + esc(item.name) + '"></iframe>'; }
            });
        }

        var lookButton = pane.querySelector('[data-role="erp-quick-look"]');

        if (lookButton) { lookButton.addEventListener('click', function () { openQuickLook(item); }); }

        var numberButton = pane.querySelector('[data-role="erp-copy-number"]');

        if (numberButton) { numberButton.addEventListener('click', function () { if (item.number) { copyText(item.number, L.copied); } }); }
    }

    // What the Recycle Bin calls this row.
    //
    // A short link travels dressed as a file so the grid can draw it, but the
    // bin keeps one restore record per kind and 'file' means a different table.
    // Asked here rather than at each call site, because getting it wrong
    // restores nothing and says nothing.
    function binKindOf(item) {
        return (item && item.short_link) ? 'short_link' : item.kind;
    }
    function insideCatalog() { return state.mode === 'catalog'; }

    function enterAllProducts() {
        if (state.area !== 'catalog') { return; }
        state.mode = 'catalog';
        state.allFilter = 'products';
        state.groupId = 0;
        load(0, highlightTree);
    }

    function enterAllVariantSets() {
        if (state.area !== 'catalog') { return; }
        state.mode = 'catalog';
        state.allFilter = 'variants';
        state.groupId = 0;
        load(0, highlightTree);
    }

    // Back to the top of the tree, from All Products, All Variant Sets or the
    // bin -- what the first crumb in the breadcrumb does, reachable from the
    // menu as well because on a phone that menu is the navigation.
    function enterCatalogRoot() {
        if (state.area !== 'catalog') { return; }
        state.mode = 'catalog';
        state.allFilter = '';
        state.groupId = 0;
        load(0, highlightTree);
    }

    // ── Catalog: bin, restore, and leaving a group ──────────────────────

    // Paste in the store.
    //
    // Cut a group and it changes parent; copy one and it is duplicated with
    // everything under it. Cut a product and its membership moves out of the
    // group it was listed in and into this one; copy it and this group simply
    // lists it too. The product itself is never duplicated -- the same item
    // appearing in several categories is what the catalog is for.
    function catalogPaste(targetGroupId) {

        if ((!state.clipboard) || (targetGroupId <= 0)) { return; }

        var payload = state.clipboard.items.map(function (entry) { return { kind: entry.kind, id: entry.id }; });
        var mode = state.clipboard.mode;
        var sourceGroupId = state.clipboard.sourceGroupId || 0;

        api({
            type: 'explorer_catalog_paste',
            target_group_id: targetGroupId,
            source_group_id: sourceGroupId,
            mode: mode,
            items: payload
        }, function (response) {

            toast(response.message || L.request_failed, response.status !== 'error');

            if (response.status === 'error') { return; }

            if ((response.undo_steps) && (response.undo_steps.length > 0)) {
                pushUndo({ undo: { type: 'catalog_steps', steps: response.undo_steps }, redo: null });
            }

            // A cut is spent once it lands; a copy stays on the clipboard so the
            // same thing can be listed in several groups in a row.
            if (mode === 'cut') { state.clipboard = null; }

            reload();
        });
    }

    // What a menu entry acts on.
    //
    // The right click has already put the clicked row into the selection, so
    // the selection is the answer whenever there is one. Reaching for the
    // clicked row instead deleted a single tile out of a grid the operator had
    // just selected whole -- the folder menu has always worked on the
    // selection, and so does this one.
    function catalogTargets(item) {

        var selected = selectedItems();

        if (selected.length > 0) { return selected; }

        return item ? [item] : [];
    }

    function catalogRecycle(items) {

        items = (items || []).filter(function (entry) {
            return ((entry) && ((entry.kind === 'group') || (entry.kind === 'product')));
        });

        if (items.length === 0) { return; }

        var groups = items.filter(function (entry) { return entry.kind === 'group'; });
        var products = items.filter(function (entry) { return entry.kind === 'product'; });

        // A single row goes without a question, the way a file does: undo puts
        // it straight back. More than one, or a group that still lists
        // products, is worth stopping for.
        var carriesProducts = groups.some(function (entry) {
            return ((entry.counts) && ((entry.counts.products_deep > 0) || (entry.counts.groups > 0)));
        });

        function send(payload, done) {

            api({ type: 'explorer_catalog_recycle', items: payload }, function (response) {

                if (done) { done(); }

                if (response.status === 'error') { toast(response.message || L.request_failed, false); return; }

                // The bin is a place, so the undo entry is the same shape the
                // file manager uses: one step back puts these rows exactly
                // where they were, with the published state they had.
                binToast(response, payload.length, pushUndo({
                    undo: { type: 'catalog_restore', items: payload },
                    redo: { type: 'catalog_recycle', items: payload }
                }), true);

                reload();
            });
        }

        if ((items.length > 1) || carriesProducts) {
            openDeleteSelectionModal(items, 'bin', send);
            return;
        }

        send(items.map(function (entry) { return { kind: entry.kind, id: entry.id }; }));
    }

    function catalogRestore(items) {

        items = (items || []).filter(function (entry) {
            return ((entry) && ((entry.kind === 'group') || (entry.kind === 'product')));
        });

        if (items.length === 0) { return; }

        var payload = items.map(function (entry) { return { kind: entry.kind, id: entry.id }; });

        api({ type: 'explorer_catalog_restore', items: payload }, function (response) {
            toast(response.message || L.request_failed, response.status !== 'error');
            if (response.status !== 'error') { reload(); }
        });
    }

    // Leaving a group is not deleting, and the confirmation says so in those
    // words -- an operator who reads "delete" here would expect the product to
    // be gone from the shop, which is the opposite of what happens.
    // The offers that need a new product once these products are deleted for
    // good (state.binOffers), as one sentence: the first five names and the
    // count of the rest. '' when there are none.
    function catalogPurgeOfferNote(offers, items, all) {

        var ids = (items || []).filter(function (entry) { return entry.kind === 'product'; }).map(function (entry) { return Number(entry.id); });
        var names = [];

        (offers || []).forEach(function (offer) {
            var gone = all || offer.products.every(function (id) { return ids.indexOf(Number(id)) >= 0; });
            if (gone && (names.indexOf(offer.code) < 0)) { names.push(offer.code); }
        });

        if (names.length === 0) { return ''; }

        return (names.length <= 5)
            ? fmt(L.catalog_purge_offers, [names.join(', ')])
            : fmt(L.catalog_purge_offers_more, [names.slice(0, 5).join(', '), String(names.length - 5)]);
    }

    // The last step out of the store's bin. It goes through the same deletes
    // the edit screens use, so a group loses its images, attributes, short
    // links and tag clouds exactly as it would there. Products under a purged
    // group are left alone: binning the group never binned them.
    function catalogPurge(items, all) {

        var payload = (items || []).map(function (entry) { return { kind: entry.kind, id: entry.id }; });

        if (!all && (payload.length === 0)) { return; }

        function send(done) {

            api(all ? { type: 'explorer_catalog_purge', all: true } : { type: 'explorer_catalog_purge', items: payload }, function (response) {
                if (done) { done(); }
                toast(response.message || L.request_failed, response.status !== 'error');
                reload();
            });
        }

        // Emptying the whole bin has nothing to list, so it keeps the short
        // question; a picked set goes through the modal like every other
        // delete on this screen.
        var offerNote = catalogPurgeOfferNote(state.binOffers, payload, all);

        if (all) {
            if (!window.confirm(fmt(L.bin_confirm_empty, [state.recycle.count]) + (offerNote ? '\n\n' + offerNote : ''))) { return; }
            send();
            return;
        }

        openDeleteSelectionModal(items, 'purge', function (confirmed, done) { send(done); }, offerNote);
    }

    // Publish or unpublish what is selected.
    //
    // The clicked row decides the direction, the way the design flag does among
    // the files: a mixed selection then ends up all one way, which is what the
    // operator asked for by picking that row's entry.
    function catalogSetEnabled(items, enabled) {

        items = (items || []).filter(function (entry) {
            return ((entry) && ((entry.kind === 'group') || (entry.kind === 'product')));
        });

        if (items.length === 0) { return; }

        var payload = items.map(function (entry) { return { kind: entry.kind, id: entry.id }; });

        api({ type: 'explorer_catalog_enable', items: payload, enabled: enabled }, function (response) {

            if (response.status === 'error') { toast(response.message || L.request_failed, false); return; }

            // A group takes what is in it along, so the server names the rows
            // it really switched, and one step back switches those and no
            // other: what was already off inside the group stays off.
            var switched = response.switched || [];

            if (switched.length === 0) { toast(response.message || L.updated); reload(); return; }

            var entry = pushUndo({
                undo: { type: 'catalog_enable', items: switched, enabled: !enabled, exact: true },
                redo: { type: 'catalog_enable', items: switched, enabled: enabled, exact: true }
            });

            // A product switched off that is still sold elsewhere: the
            // server's own markup with the links, kept until closed.
            if (response.message_html) {
                toast(response.message_html, true, { label: L.undo, run: function () { undoEntry(entry); } }, { html: true, tone: 'warning', sticky: true, stacked: true });
            } else {
                undoToast(response.message || L.updated, entry);
            }

            reload();
        });
    }

    function catalogRemoveFromGroup(item) {

        if ((!item) || (item.kind !== 'product') || (state.groupId <= 0)) { return; }

        if (window.confirm(fmt(L.remove_from_group_confirm, [item.name])) === false) { return; }

        api({ type: 'explorer_catalog_membership_remove', product_id: item.id, group_id: state.groupId }, function (response) {
            toast(response.message || L.request_failed, response.status !== 'error');
            if (response.status !== 'error') { reload(); }
        });
    }

    function enterCatalogBin() {
        state.mode = 'catalog';
        state.allFilter = 'recycled';
        state.groupId = 0;
        load(0, highlightTree);
    }

    function insideCatalogBin() { return (insideCatalog() && (state.allFilter === 'recycled')); }

    // A group is a folder you walk into; a variant set is one sellable thing
    // whose members are its variants. Same table, same operations, different
    // meaning on screen -- and the storefront treats them apart too, which is
    // why display_type is not a cosmetic setting.
    function isVariantSet(item) { return (item && item.catalog_role === 'variant_set'); }

    // The short description, when it says something the name does not.
    function catalogSubName(item) {

        // An ERP document's name is its number; the tile says who it was for
        // under it. The list has a column of its own for that.
        if (item && item.erp && (item.kind === 'file')) { return String(item.account_title || item.recipient || '').trim(); }

        if ((!item) || ((item.kind !== 'group') && (item.kind !== 'product'))) { return ''; }

        var text = String(item.short_description || '').trim();

        if ((text === '') || (text === String(item.name || '').trim())) { return ''; }

        return text;
    }

    // Sold out, the storefront's own rule: stock is tracked, none is left, and
    // back orders are off. A product on back order can still be ordered, so it
    // does not carry the mark. A group carries it when anything under it does,
    // counted by the server in the query it already runs for the tile.
    function outOfStock(item) {

        if (!item) { return false; }

        if (item.kind === 'product') { return (!!item.inventory) && (item.quantity <= 0) && (!item.backorder); }

        if (item.kind === 'group') { return ((item.out_of_stock || 0) > 0); }

        return false;
    }

    function stockDotHtml(item) {

        if (!outOfStock(item)) { return ''; }

        var title = (item.kind === 'group') ? fmt(L.out_of_stock_in_group, [item.out_of_stock]) : L.out_of_stock;

        return '<span class="stock-dot" role="img" aria-label="' + esc(title) + '" title="' + esc(title) + '"></span>';
    }

    // A whole amount of a shop whose currency has no decimals prints without
    // them (pg_money_decimals()).
    var MONEY_DECIMALS = <?php echo (int) pg_currency_decimals(pg_shop_currency_code()); ?>;

    function moneyDecimals(cents) {
        return ((MONEY_DECIMALS === 0) && (Number(cents) % 100 === 0)) ? 0 : 2;
    }

    function moneyLabel(cents) {
        if ((cents === null) || (cents === undefined)) { return ''; }
        return numberLabel(cents / 100, moneyDecimals(cents));
    }

    function priceRangeLabel(item) {
        if ((item.price_min === null) || (item.price_min === undefined)) { return ''; }
        if (item.price_min === item.price_max) { return moneyLabel(item.price_min); }
        return moneyLabel(item.price_min) + ' – ' + moneyLabel(item.price_max);
    }

    function loadBackups(seq, done) {
        var payload = { type: 'explorer_backups_list', path: state.backupPath || '' };

        if (state.viewTypeExplicit) { payload.view_type = state.viewType; }

        api(payload, function (response) {
            if (seq !== loadSeq) { return; }

            if (response.status !== 'success') {
                toast(response.message || L.request_failed, false);
                state.mode = 'browse';
                load(0, highlightTree);
                return;
            }

            // Dressed as ordinary folders and files by the server, so the
            // normal renderer, sorter, search box and selection all work on
            // them without knowing they came off the disk.
            state.folderId = 0;
            state.viewType = response.view_type;
            state.current = null;
            state.breadcrumb = [];
            state.items = { folders: response.folders || [], pages: [], files: response.files || [] };
            state.selection = {};
            state.lastIndex = -1;
            state.backupPath = response.path || '';

            // this view can be opened straight from a link, so it carries the limits with it
            if (response.capabilities) { state.caps = Object.assign({}, state.caps, response.capabilities); }
            state.backupCrumbs = response.breadcrumb || [];
            state.backupZip = !!response.zip_available;
            state.backupTotal = response.total_label || '';

            setAddress('view_folders.php?view=backups');

            updateCreateLinks();
            renderBreadcrumb();
            renderContent();
            renderPreview(null);
            renderStatusbar();
            syncViewButtons();
            highlightTree();

            if (done) { done(); }
        });
    }

    function backupDownloadUrl(path) {
        return 'view_folders.php?backup_download=' + encodeURIComponent(path) + '&token=' + encodeURIComponent(software_token);
    }

    // Every backup action is addressed by path, not by id.
    function backupAction(type, item, extra, done) {
        var payload = { type: type, path: item.path };

        if (extra) {
            Object.keys(extra).forEach(function (key) { payload[key] = extra[key]; });
        }

        api(payload, function (response) {
            toast(response.message || L.request_failed, response.status !== 'error');

            if (done) { done(response); }

            if (response.status !== 'error') { reload(); }
        });
    }

    function compressBackup(item) {
        toast(L.compressing + '...');

        api({ type: 'explorer_backup_zip', path: item.path }, function (response) {
            toast(response.message || L.request_failed, response.status !== 'error');

            if (response.status === 'success') {
                // The archive is written next to the backup and the download
                // starts on its own, so the operator does not have to hunt
                // for the row that just appeared.
                window.location.href = backupDownloadUrl(response.path);
                window.setTimeout(reload, 1500);
            }
        });
    }

    function openPermissionsPanel(item) {
        var body = document.getElementById('perm_offcanvas_body');
        var isFolder = (item.kind === 'folder');
        var current = item.permissions || '';

        body.innerHTML =
            '<h6 class="text-break mb-1"><span class="bi ' + (isFolder ? 'bi-folder-fill fg-warning' : 'bi-file-earmark') + ' me-3"></span>' + esc(item.name) + '</h6>' +
            '<div class="form-text mb-5">' + esc(L.current_permissions) + ': <code>' + esc(current) + '</code></div>' +
            '<div class="mb-5">' +
            '<label class="form-label" for="perm_folder_mode">' + esc(L.folders) + '</label>' +
            '<input type="text" id="perm_folder_mode" class="form-control" inputmode="numeric" maxlength="3" value="755" />' +
            '</div>' +
            '<div class="mb-5">' +
            '<label class="form-label" for="perm_file_mode">' + esc(L.files) + '</label>' +
            '<input type="text" id="perm_file_mode" class="form-control" inputmode="numeric" maxlength="3" value="644" />' +
            '</div>' +
            (isFolder
                ? ('<div class="form-field mb-5">' +
                    '<div class="switch"><input class="" type="checkbox" role="switch" id="perm_recursive" checked /></div>' +
                    '<label class="" for="perm_recursive">' + esc(L.apply_to_contents) + '</label>' +
                    '</div>')
                : '') +
            '<div class="form-text mb-5">' + esc(L.permissions_note) + '</div>' +
            '<div class="text-end"><button type="button" id="perm_save_button" class="btn btn-solid theme-success"><span class="bi bi-save me-3"></span>' + esc(L.save) + '</button></div>';

        document.getElementById('perm_save_button').addEventListener('click', function () {
            var recursive = document.getElementById('perm_recursive');

            api({
                type: 'explorer_backup_chmod',
                path: item.path,
                folder_mode: document.getElementById('perm_folder_mode').value,
                file_mode: document.getElementById('perm_file_mode').value,
                recursive: (recursive && recursive.checked) ? '1' : '0'
            }, function (response) {
                toast(response.message || L.request_failed, response.status !== 'error');

                if (response.status === 'success') {
                    permOffcanvas.hide();
                    reload();
                }
            });
        });

        if (!permOffcanvas) {
            permOffcanvas = pgUI.drawer.get(document.getElementById('perm_offcanvas'));
        }

        permOffcanvas.show();
    }

    // ── Shared folders overview ─────────────────────────────────────────
    //
    // Not a directory: a report of which closed folders were opened to which
    // people. It lives outside the tree on purpose - these folders are all
    // somewhere in the tree already, and showing them twice as if they were
    // places would invite somebody to file content "into" the report.

    // The catalog, through the same shell.
    //
    // Groups land in the folders bucket and products in the pages bucket, so
    // the sorter, the search box, selection, the clipboard and the renderer all
    // work on them without being told anything new -- the same trick the
    // backups view uses to feed this screen from the filesystem.
    function loadCatalog(seq, groupId, done) {

        var payload = { type: 'explorer_catalog_list' };

        if (state.allFilter === 'recycled') {
            payload.view_mode = 'recycled';
        } else if (state.allFilter === 'products') {
            payload.view_mode = 'all_products';
        } else if (state.allFilter === 'variants') {
            payload.view_mode = 'variant_sets';
        } else {
            payload.group_id = ((groupId === undefined) || (groupId === null)) ? (state.groupId || 0) : groupId;
        }

        api(payload, function (response) {
            if (seq !== loadSeq) { return; }

            if (response.status !== 'success') {
                toast(response.message || L.request_failed, false);
                if (done) { done(); }
                return;
            }

            state.groupId = response.group_id || 0;
            lastListingKey = listingKey(state.groupId);
            state.folderId = 0;
            state.catalogCurrent = response.current || null;
            state.catalogCrumbs = response.breadcrumb || [];
            state.catalogTotals = response.catalog_totals || { groups: 0, products: 0 };
            state.current = null;
            state.breadcrumb = [];
            state.items = { folders: response.groups || [], pages: response.products || [], files: [] };
            state.selection = {};
            state.lastIndex = -1;

            if (response.capabilities) { state.caps = Object.assign({}, state.caps, response.capabilities); }
            if (response.recycle) { state.recycle = response.recycle; }
            state.binEntries = response.bin_entries || {};
            state.binOffers = response.bin_offers || [];

            var query = (state.allFilter === 'products')
                ? '?view=products'
                : ((state.allFilter === 'variants')
                    ? '?view=variants'
                    : ((state.allFilter === 'recycled') ? '?view=bin' : (state.groupId > 0 ? ('?group=' + state.groupId) : '')));
            setAddress('view_product_groups.php' + query);

            var countElement = document.getElementById('all_products_count');
            if (countElement) { countElement.textContent = state.catalogTotals.products || ''; }

            var variantCountElement = document.getElementById('all_variant_sets_count');
            if (variantCountElement) { variantCountElement.textContent = state.catalogTotals.variant_sets || ''; }

            updateCreateLinks();
            renderRecycleChrome();
            renderBreadcrumb();
            renderContent();
            renderPreview(null);
            renderStatusbar();
            syncViewButtons();
            syncTreeToPath();

            // A row that was just created is selected and put straight into its
            // name box. Without this a new group appears somewhere in a grid of
            // thirteen others called "New Product Group" and the operator has to
            // go looking for the thing they just made.
            if (state.pendingRename) {

                var pending = state.pendingRename;
                state.pendingRename = null;

                var created = findItem(pending.kind, pending.id);

                if (created) {
                    setSelection([created], created);
                    beginRename(created);
                }
            }

            if (done) { done(); }
        });
    }

    // Which pages actually show this group or product.
    //
    // A group can be the subject of a legacy catalog page and at the same time
    // be listed by a widget living in a page style that several pages share, so
    // there is no single address to send the operator to. The panel asks for
    // the list only when it is open, because both routes scan text columns.
    function loadCatalogPages(item, container) {

        if (!container) { return; }

        container.innerHTML = '<span class="fg-secondary small">' + esc(L.appears_loading) + '</span>';

        api({ type: 'explorer_catalog_pages', item_kind: item.kind, item_id: item.id }, function (response) {

            // The panel may have moved on to another item while this was out.
            if (container.getAttribute('data-for') !== itemKey(item)) { return; }

            if ((response.status !== 'success') || (!response.pages) || (response.pages.length === 0)) {
                container.innerHTML = '<span class="fg-secondary small">' + esc(L.appears_nowhere) + '</span>';
                return;
            }

            var html = '';

            response.pages.forEach(function (page) {
                html += '<div class="prev-row"><a href="edit_page.php?id=' + page.id + '" class="text-truncate">' +
                    '<span class="bi bi-window-stack me-1"></span>' + esc(page.name) + '</a></div>';
            });

            container.innerHTML = html;
        });
    }

    function loadShortLinks(seq, done) {

        var payload = { type: 'explorer_short_links_list', rows_packed: 1 };

        if (state.viewTypeExplicit) { payload.view_type = state.viewType; }

        api(payload, function (response) {

            if (seq !== loadSeq) { return; }

            if (response.status !== 'success') {
                toast(response.message || L.request_failed, false);
                state.mode = 'browse';
                load(0, highlightTree);
                return;
            }

            state.folderId = 0;
            state.viewType = response.view_type;
            state.current = null;
            state.breadcrumb = [];

            // This view can be opened straight from a link, so it carries the
            // settings the renderer reads with it.
            if (response.capabilities) { state.caps = Object.assign({}, state.caps, response.capabilities); }
            if (response.recycle) { state.recycle = response.recycle; }

            state.items = { folders: [], pages: [], files: unpackRows(response.files) };
            state.selection = {};
            state.lastIndex = -1;

            setAddress('view_folders.php?view=short_links');

            updateCreateLinks();
            renderBreadcrumb();
            renderContent();
            renderPreview(null);
            renderStatusbar();
            renderRecycleChrome();
            syncViewButtons();
            highlightTree();

            // Named after the wizard finished, in place: the row exists by the
            // time this runs, so this is the first moment it can be renamed.
            if (state.pendingShortLinkRename) {

                var pending = state.pendingShortLinkRename;
                state.pendingShortLinkRename = null;

                var target = findItem('file', pending);

                if (target) {
                    setSelection([target], target);
                    beginRename(target);
                }
            }

            if (done) { done(); }
        });
    }

    function loadShared(seq, done) {
        api({ type: 'explorer_shared_list' }, function (response) {
            if (seq !== loadSeq) { return; }

            if (response.status !== 'success') {
                toast(response.message || L.request_failed, false);
                state.mode = 'browse';
                load(0, highlightTree);
                return;
            }

            state.folderId = 0;
            state.current = null;
            state.breadcrumb = [];
            state.items = { folders: [], pages: [], files: [] };
            state.ordered = [];
            state.selection = {};
            state.lastIndex = -1;
            state.sharedGroups = response.groups || [];

            setAddress('view_folders.php?view=shared');

            updateCreateLinks();
            renderBreadcrumb();
            renderShared();
            renderPreview(null);
            renderStatusbar();

            // The shared report draws its own markup rather than going through
            // renderContent(), which is where the filter button is hidden and
            // shown -- without this it would still be sitting in the toolbar,
            // left over from the view before, narrowing a list it knows nothing
            // about.
            renderFilterChrome();
            highlightTree();

            if (done) { done(); }
        });
    }

    function renderShared() {
        var container = document.getElementById('explorer_content');
        var groups = state.sharedGroups || [];

        if (groups.length === 0) {
            container.innerHTML = '<div class="text-center my-12 empty-note"><span class="bi bi-shield-lock fs-4xl d-block mb-3"></span>' + esc(L.shared_empty) + '</div>' +
                '<div id="explorer_upload_overlay"></div>';
            return;
        }

        var html = '<div id="shared_list">' +
            '<p class="empty-note px-1 pt-1" style="font-size:.8rem;">' + esc(L.shared_note) + '</p>';

        groups.forEach(function (group) {
            var rows = '';

            group.grants.forEach(function (grant) {
                var rightsLabel = (grant.rights === 2) ? L.edit_access : L.view_access;
                var rightsClass = (grant.rights === 2) ? 'theme-primary' : 'theme-secondary';
                var expiry = '';

                if (grant.expiration_date) {
                    expiry = '<span class="badge ' + (grant.expired ? 'theme-danger' : 'theme-warning') + ' ms-3">' +
                        '<span class="bi bi-hourglass-split me-1" aria-hidden="true"></span>' +
                        esc(grant.expired ? fmt(L.access_expired_on, [grant.expiration_label || grant.expiration_date]) : fmt(L.access_until, [grant.expiration_label || grant.expiration_date])) + '</span>';
                }

                // The contact is the person behind the account; without one
                // the row still has to name somebody, so the username stands
                // on its own rather than leaving an empty column.
                var contact = grant.contact_name
                    ? ('<a class="pg-link-secondary text-decoration-none" href="edit_contact.php?id=' + grant.contact_id + '">' +
                        '<span class="bi bi-person-lines-fill me-1"></span>' + esc(grant.contact_name) + '</a>')
                    : '<span class="empty-note">' + esc(L.no_contact) + '</span>';

                rows += '<tr>' +
                    '<td class="py-1"><a class="pg-link-body-emphasis text-decoration-none" href="edit_user.php?id=' + grant.user_id + '">' +
                    '<span class="bi bi-person-badge me-1"></span>' + esc(grant.username) + '</a></td>' +
                    '<td class="py-1">' + contact + '</td>' +
                    '<td class="py-1"><span class="badge ' + rightsClass + '">' + esc(rightsLabel) + '</span>' + expiry + '</td>' +
                    '</tr>';
            });

            html += '<div class="shared-group">' +
                '<div class="shared-group-head">' +
                '<span class="bi bi-folder-fill me-3 ' + group.access_control_type + '"></span>' +
                '<button type="button" class="btn btn-link p-0 text-decoration-none fw-semibold shared-open" data-folder-id="' + group.id + '">' + esc(group.name) + '</button>' +
                '<span class="badge ms-3 ' + group.access_control_type + '" style="background:var(--pg-bg-2);">' +
                '<span class="bi ' + group.access_icon + ' me-1"></span>' + esc(accessLabel(group.access_control_type)) + '</span>' +
                (group.archived ? '<span class="badge theme-secondary ms-3"><span class="bi bi-archive me-1"></span>' + esc(L.archived) + '</span>' : '') +
                '<span class="badge badge-subtle theme-secondary ms-3">' + esc(fmt(L.people_count, [group.grants.length])) + '</span>' +
                (group.can_edit ? '<button type="button" class="btn btn-sm btn-outline theme-secondary ms-auto shared-access" data-folder-id="' + group.id + '"><span class="bi bi-shield-lock me-1"></span>' + esc(L.access_permissions) + '</button>' : '') +
                '</div>' +
                '<div class="shared-group-path empty-note">' + esc(group.path) + '</div>' +
                '<table class="table table-sm mb-0"><thead><tr>' +
                '<th>' + esc(L.user_column) + '</th>' +
                '<th>' + esc(L.contact_column) + '</th>' +
                '<th>' + esc(L.rights_column) + '</th>' +
                '</tr></thead><tbody>' + rows + '</tbody></table>' +
                '</div>';
        });

        html += '</div><div id="explorer_upload_overlay"></div>';
        container.innerHTML = html;

        container.querySelectorAll('.shared-open').forEach(function (button) {
            button.addEventListener('click', function () {
                exitAllFiles(parseInt(button.getAttribute('data-folder-id'), 10));
            });
        });

        container.querySelectorAll('.shared-access').forEach(function (button) {
            button.addEventListener('click', function () {
                openAccessPanel({ id: parseInt(button.getAttribute('data-folder-id'), 10) });
            });
        });
    }

    function reload(done) {
        load(insideCatalog() ? state.groupId : state.folderId, done);
    }

    // A group or a product was changed elsewhere (pg_record_follow.js): the
    // listing is read again and what was selected stays selected. While a
    // name is typed it waits for the box to be left.
    document.getElementById('explorer_app').pgRecordsList = {
        again: function again() {
            var typing = document.activeElement;

            if (state.mode !== 'catalog') { return; }
            if (typing && typing.closest('#explorer_content') && /^(INPUT|TEXTAREA)$/.test(typing.tagName)) {
                typing.addEventListener('blur', function () { window.setTimeout(again, 1000); }, { once: true });
                return;
            }

            var kept = selectedItems();

            return new Promise(function (done) {
                reload(function () {
                    kept = kept.map(function (item) { return findItem(item.kind, item.id); }).filter(Boolean);
                    if (kept.length) { setSelection(kept, kept[0]); }
                    done();
                });
            });
        }
    };

    // Expansion follows navigation: exactly the folders on the current path
    // stay open, so stepping back up folds what was opened on the way down.
    function syncTreeToPath() {
        if (insideCatalog()) {
            treeExpanded = {};
            (state.catalogCrumbs || []).forEach(function (crumb) { treeExpanded[crumb.id] = true; });
            saveTreeExpanded();
            loadTreeChildren(treeRootList, 0, highlightTree);
            return;
        }

        if (state.mode !== 'all') {
            treeExpanded = {};
            state.breadcrumb.forEach(function (crumb) { treeExpanded[crumb.id] = true; });
            saveTreeExpanded();
        }

        loadTreeChildren(treeRootList, 0, highlightTree);
    }

    function canWriteCurrent() {
        return !!(state.current && state.current.id > 0 && state.current.can_edit && !insideBin() && !insideShared() && !insideBackups());
    }

    // Where a paste can land.
    //
    // Among files that is a folder the operator may write to. The store has no
    // folder row to carry a permission: standing inside a group is what makes
    // it a target, and neither the flat product list nor the bin is one.
    function canPasteHere() {

        if (insideCatalog()) { return ((state.groupId > 0) && (state.allFilter === '')); }

        return canWriteCurrent();
    }

    // What the "New" menu can offer where we are standing.
    //
    // Inside a folder it is the whole menu, as long as the folder can be written to. Files,
    // Images and Pages are views across every folder rather than folders of their own, so
    // there they offer what fits what is listed and nothing else: an upload wherever files or
    // images are shown, a blank file only among files (a text file is not an image), a page
    // only among pages. Uploading and adding a page both open a screen of their own that asks
    // for the folder, and a file created from these views goes to the top folder, which is
    // the one every page and folder can reach.
    //
    // Shared, Backups and the bin take nothing: nothing in this menu belongs in any of them.
    function newActions() {

        // A short link belongs to no folder, so it is not one of the four
        // below and is offered wherever making one makes sense: among the
        // short links themselves, and among the pages -- which is where
        // somebody is standing when they think "this page needs a short
        // address". A plain user is not offered it, because the server
        // refuses the create for that role.
        var shortLink = (state.caps.role < 3) && (insideShortLinks() || ((state.mode === 'all') && (state.allFilter === 'pages')));

        // The backup folder creates none of the four, and two things nothing
        // else does: a backup, and a file put there by hand -- an archive
        // brought back from another host, or the .htaccess that keeps the
        // folder off the web. A backup is only ever taken at the top: one
        // inside another is not a backup of the site, and createBackup()
        // refuses it anyway.
        if (insideBackups()) {
            return {
                folder: false, file: false, page: false, short_link: false, image: false,
                upload: canChangeBackups,
                backup: ((state.backupPath || '') === '')
            };
        }

        // The ERP folders are read-only: nothing is made or put there.
        if (insideErp()) {
            return { folder: false, upload: false, file: false, page: false, image: false, short_link: false };
        }

        if (insideBin() || insideShared() || insideShortLinks()) {
            return { folder: false, upload: false, file: false, page: false, image: false, short_link: shortLink };
        }

        // In the store the two halves of the menu are a new group and a new
        // product. There is nothing to upload into a group and nothing to
        // create as a file, and the bin is a place to take things out of.
        //
        // A new group needs a parent, so it is offered only while standing in
        // one. A product does not: the screen that creates it asks which groups
        // it belongs to, so All Products and All Variant Sets keep offering it
        // -- those are exactly the screens an operator is on when they think
        // "another product".
        if (insideCatalog()) {

            var inGroup = ((state.groupId > 0) && (state.allFilter === ''));
            var flatList = ((state.allFilter === 'products') || (state.allFilter === 'variants'));

            return { folder: inGroup, upload: false, file: false, image: false, page: (inGroup || flatList) };
        }

        if (state.mode === 'all') {

            var listingImages = (state.allFilter === 'images');
            var listingPages  = (state.allFilter === 'pages');
            var listingArtifacts = insideArtifacts();

            return {
                folder: false,
                upload: (!listingPages && !listingArtifacts),
                file:   (!listingPages && !listingImages && !listingArtifacts),
                // A picture drawn here lands as a picture, so unlike a new
                // text file it is at home in the Pictures view as well: the
                // only list it would not show up in is the one of pages.
                image:  !listingPages,
                page:   (listingPages && !!state.caps.can_create_pages),
                short_link: shortLink
            };
        }

        var writable = canWriteCurrent();

        return {
            folder: writable,
            upload: writable,
            file:   writable,
            image:  writable,
            page:   (writable && !!state.caps.can_create_pages),
            short_link: shortLink
        };
    }

    // What the transfer button offers where you are standing.
    //
    // Importing a ZIP brings in pages, styles and files, so it belongs to the
    // folder side and to the role that owns the design: import_zip.php has
    // always asked for a designer at its own door, and an entry that leads to
    // "access denied" is worse than no entry.
    function transferActions() {

        var siteSide = (!insideCatalog() && !insideBackups() && !insideShortLinks() && !insideShared() && !insideBin() && !insideErp());

        // The catalog pair asks for nothing beyond standing in the store: the
        // screen itself is behind validate_ecommerce_access(), and so are
        // import_products.php and export_products.php, so anybody who can see
        // this menu here can already use both. The bin is left out -- what is
        // in it is on its way out and is not a catalog to export.
        var catalogSide = (insideCatalog() && !insideCatalogBin());

        return {
            import_zip: (siteSide && !!state.caps.is_designer),
            import_products: catalogSide,
            export_products: catalogSide
        };
    }

    function updateTransferMenu() {

        var actions = transferActions();
        var any = actions.import_zip || actions.import_products || actions.export_products;

        document.getElementById('import_zip_item').classList.toggle('d-none', !actions.import_zip);
        // Same places the plain ZIP import is offered.
        document.getElementById('import_design_zip_item').classList.toggle('d-none', !actions.import_zip);
        document.getElementById('import_products_item').classList.toggle('d-none', !actions.import_products);
        document.getElementById('export_products_divider').classList.toggle('d-none', !actions.export_products);
        document.getElementById('export_products_csv_item').classList.toggle('d-none', !actions.export_products);
        document.getElementById('export_products_xlsx_item').classList.toggle('d-none', !actions.export_products);

        var wrap = document.getElementById('explorer_transfer_wrap');
        var button = document.getElementById('transfer_menu_button');

        // Nothing on offer here, so the button stands down rather than opening
        // an empty menu.
        wrap.classList.toggle('d-none', !any);
        button.disabled = !any;
    }

    // Asking export_products.php for a file.
    //
    // A form post rather than a link: a selection of several thousand products
    // does not fit in a query string, and a download still carries the token.
    // The response is a file, so the page it is aimed at never paints -- the
    // browser hands the file over and the explorer stays where it was.
    function submitProductExport(format, ids, groupIds) {

        var form = document.getElementById('export_products_form');

        form.querySelector('input[name="format"]').value = (format === 'xlsx') ? 'xlsx' : 'csv';
        form.querySelector('input[name="scope"]').value = ((ids && ids.length) || (groupIds && groupIds.length)) ? 'selected' : 'all';
        form.querySelector('input[name="ids"]').value = (ids || []).join(',');
        form.querySelector('input[name="group_ids"]').value = (groupIds || []).join(',');

        form.submit();
    }

    // The rows a right-click export acts on, split the way the endpoint reads
    // them: products by id, groups by id and expanded to their whole branch
    // there rather than here.
    function productExportTargets(item) {

        var ids = [];
        var groupIds = [];

        catalogTargets(item).forEach(function (entry) {

            if (!entry) { return; }

            if (entry.kind === 'product') { ids.push(entry.id); }
            else if (entry.kind === 'group') { groupIds.push(entry.id); }
        });

        return { ids: ids, groups: groupIds };
    }

    // Where a blank file goes. In a folder, that folder; in a view across folders, the top one.
    function createFileFolderId() {
        return (state.mode === 'all') ? (state.caps.root_folder_id || 0) : state.folderId;
    }

    function renderRecycleChrome() {
        var binButton = document.getElementById('recycle_bin_button');
        var binCount = document.getElementById('recycle_bin_count');
        var banner = document.getElementById('recycle_banner');

        // Every area uses the same button in the same corner. It is the bin of
        // this screen either way; only what it holds differs.
        var inBin = insideCatalog() ? insideCatalogBin() : insideBin();

        var showButton = insideCatalog()
            ? (state.recycle.available && state.caps.role < 3)
            : (state.recycle.available && state.recycle.folder_id > 0 && state.caps.role < 3);

        binButton.classList.toggle('d-none', !showButton);
        binButton.classList.toggle('active', inBin);

        if (state.recycle.count > 0) {
            binCount.textContent = state.recycle.count;
            binCount.classList.remove('d-none');
        } else {
            binCount.classList.add('d-none');
        }

        banner.classList.toggle('d-none', !inBin);
        banner.classList.toggle('d-flex', inBin);

        // Nothing to empty: left live, the button did nothing when pressed.
        document.getElementById('empty_bin_button').disabled = (state.recycle.count === 0);

        if (inBin) {
            // Both bins empty themselves after the same number of days, so
            // both say the same sentence.
            document.getElementById('recycle_banner_text').textContent = fmt(L.bin_banner, [state.recycle.retention_days]);
        }
    }

    function updateCreateLinks() {
        var sendTo = currentSendTo();

        updateTransferMenu();

        // The importer returns here rather than to the page list when the file
        // manager is the screen that sent it.
        document.getElementById('import_zip_send_to').value = sendTo;
        document.getElementById('import_design_zip_send_to').value = sendTo;
        document.getElementById('new_page_button').href = (insideCatalog() ? 'add_product.php?send_to=' : 'add_page.php?folder=' + (state.mode === 'all' ? 0 : state.folderId) + '&send_to=') + encodeURIComponent(sendTo);
        // New Page belongs with the other three: everything under "New" needs a folder to
        // create into, and Files / Images / Pages, Shared and Backups are views across
        // folders rather than a folder of their own.  Left out of this list it stayed the one
        // live item in a menu where nothing else could be clicked, and in Backups it offered
        // to make a page in a place that holds no pages at all.
        var actions = newActions();

        // The store has no files in it, so those two entries are taken out of
        // the menu rather than shown greyed for ever. New Page is the reverse:
        // it starts hidden because a role may not create pages, and in the
        // store it is the New Product entry, which every catalog role has.
        var catalogArea = insideCatalog();
        var backupArea = insideBackups();

        document.getElementById('upload_file_item').classList.toggle('d-none', catalogArea);
        document.getElementById('create_file_item').classList.toggle('d-none', catalogArea || backupArea);
        // A new workbook or document is a file made where a file is made.
        officeNewItems().forEach(function (item) { item.classList.toggle('d-none', catalogArea || backupArea); });
        // A new image is a file in a folder: neither the backups nor the short
        // links have one to put it in.
        document.getElementById('new_image_item').classList.toggle('d-none', catalogArea || backupArea || insideShortLinks());
        // A presentation is a canvas too, made where a new image is.
        document.getElementById('new_presentation_item').classList.toggle('d-none', catalogArea || backupArea || insideShortLinks());

        // The canvas's two doors come first in the Artifacts view.
        var newMenu = document.getElementById('new_image_item').parentNode;
        var canvasBefore = insideArtifacts() ? newMenu.firstElementChild : document.getElementById('new_visual_page_item');

        if (canvasBefore !== document.getElementById('new_image_item')) {
            newMenu.insertBefore(document.getElementById('new_image_item'), canvasBefore);
            newMenu.insertBefore(document.getElementById('new_presentation_item'), canvasBefore);
        }

        // Taking a backup is offered only where backups live.
        document.getElementById('create_backup_item').classList.toggle('d-none', !backupArea);

        // Among the short links the menu holds one entry, and it is not one of
        // the four above: nothing here lives in a folder. Among the pages the
        // entry joins them rather than replacing them.
        var shortLinkArea = insideShortLinks();

        document.getElementById('new_short_link_item').classList.toggle('d-none', !actions.short_link);
        // Nothing here lives in a folder among the short links, and a folder
        // made in the backup directory would be a folder the site knows
        // nothing about.
        document.getElementById('new_folder_button').parentNode.classList.toggle('d-none', shortLinkArea || backupArea);

        if (shortLinkArea) {
            document.getElementById('new_page_item').classList.add('d-none');
            document.getElementById('upload_file_item').classList.add('d-none');
            document.getElementById('create_file_item').classList.add('d-none');
            officeNewItems().forEach(function (item) { item.classList.add('d-none'); });
        }

        if (catalogArea) { document.getElementById('new_page_item').classList.remove('d-none'); }
        if (backupArea) { document.getElementById('new_page_item').classList.add('d-none'); }

        // The visual page goes wherever the classic one is offered, outside
        // the store.
        var visualPageOn = canVisualPages && !catalogArea && !document.getElementById('new_page_item').classList.contains('d-none');

        document.getElementById('new_visual_page_item').classList.toggle('d-none', !visualPageOn);
        document.getElementById('new_visual_page_button').disabled = !actions.page;

        // The same two buttons, named for what they make here.
        var newFolderLabel = document.querySelector('#new_folder_button');
        var newPageLabel = document.querySelector('#new_page_button');

        if (newFolderLabel) {
            newFolderLabel.lastChild.textContent = insideCatalog() ? L.new_product_group : L.new_folder;
        }

        if (newPageLabel) {
            newPageLabel.lastChild.textContent = insideCatalog() ? L.new_product : (canVisualPages ? L.new_page_legacy : L.new_page);
        }

        document.getElementById('new_folder_button').classList.toggle('disabled', !actions.folder);
        document.getElementById('create_file_button').classList.toggle('disabled', !actions.file);
        officeNewItems().forEach(function (item) { item.firstChild.classList.toggle('disabled', !actions.file); });
        document.getElementById('new_image_button').classList.toggle('disabled', !actions.image);
        document.getElementById('new_presentation_button').classList.toggle('disabled', !actions.image);

        // Upload opens a window on this screen, so it is a real button and takes a real
        // disabled attribute -- which the keyboard honours by itself.
        document.getElementById('upload_file_button').disabled = !actions.upload;

        // New Page is still a link, and the "disabled" class only stops the mouse: it works
        // by switching pointer events off, which the keyboard never goes through.  A greyed
        // out link would still open if it were tabbed to and entered, so it is taken out of
        // the tab order as well.
        var newPageLink = document.getElementById('new_page_button');

        newPageLink.classList.toggle('disabled', !actions.page);
        newPageLink.setAttribute('aria-disabled', actions.page ? 'false' : 'true');

        if (actions.page) { newPageLink.removeAttribute('tabindex'); } else { newPageLink.setAttribute('tabindex', '-1'); }

        // With nothing on offer the button itself goes quiet rather than opening a menu of
        // four greyed out lines. Disabling the button is also what stops the dropdown: that
        // is Bootstrap's own rule for a disabled toggle.
        document.getElementById('create_backup_button').classList.toggle('disabled', !actions.backup);

        var anyAction = actions.folder || actions.upload || actions.file || actions.image || actions.page || actions.short_link || actions.backup;
        var newButton = document.getElementById('new_menu_button');

        newButton.disabled = !anyAction;
        newButton.classList.toggle('disabled', !anyAction);
    }

    // The bar is a horizontal scroll container with a hidden scrollbar; drawn
    // from its start, a narrow toolbar would hide the open folder's name, so
    // every draw ends scrolled to the last crumb.
    function renderBreadcrumb() {
        drawBreadcrumb();
        fitBreadcrumb();
        showBreadcrumbEnd();
    }

    // When the crumbs do not fit, the leading ones go under a "..." menu one
    // by one, from the left, until the rest fits; the open folder always
    // stays. Scrolled alone, the bar showed a crumb cut in the middle of a
    // word ("erim / ...") behind its fade. The hidden crumbs stay in the
    // markup and the menu entries click them, so each keeps its own action
    // (folder, catalog group, backup path, ERP folder).
    var breadcrumbFitWidth = -1;

    function refitBreadcrumb() {
        if (document.getElementById('explorer_breadcrumb').clientWidth !== breadcrumbFitWidth) {
            fitBreadcrumb();
        }
        showBreadcrumbEnd();
    }

    function fitBreadcrumb() {
        var bar = document.getElementById('explorer_breadcrumb');
        var list = bar.querySelector('.breadcrumb');

        breadcrumbFitWidth = bar.clientWidth;

        if (!list) { return; }

        // Measured with the open folder's name at its full width, so the
        // crumbs before it fold first; the name is cut at its end only when
        // nothing is left to fold, and its title then holds the whole of it.
        list.classList.add('crumb-measure');
        foldBreadcrumb(list);
        list.classList.remove('crumb-measure');

        var last = list.querySelector('.breadcrumb-item.active:last-child');

        if (last) {
            last.title = (last.scrollWidth > last.clientWidth) ? (last.textContent || '').trim() : '';
        }
    }

    function foldBreadcrumb(list) {
        list.querySelectorAll('.crumb-overflow-entry').forEach(function (entry) { entry.remove(); });
        list.querySelectorAll('.crumb-overflow').forEach(function (entry) { entry.remove(); });
        list.querySelectorAll('.breadcrumb-item.crumb-folded').forEach(function (crumb) { crumb.classList.remove('crumb-folded', 'd-none'); });

        if (list.scrollWidth <= list.clientWidth + 1) { return; }

        var crumbs = Array.prototype.slice.call(list.children);
        var last = crumbs[crumbs.length - 1];
        var existing = list.querySelector('.breadcrumb-item.pg-menu-wrap');
        var foldable = crumbs.filter(function (crumb) {
            return (crumb !== last) && (crumb !== existing) && crumb.classList.contains('breadcrumb-item');
        });

        if (!foldable.length) { return; }

        // The deep-path "..." menu, when there is one, takes the folded
        // crumbs too, so the bar never shows two of them.
        var holder = existing;

        if (!holder) {
            holder = document.createElement('li');
            holder.className = 'breadcrumb-item pg-menu-wrap crumb-overflow';
            holder.innerHTML = '<a href="#" draggable="false" class="pg-link-secondary" data-bs-toggle="menu" data-bs-display="static" aria-expanded="false" role="button" aria-label="' + esc(L.more) + '">&hellip;</a><ul class="menu shadow" style="border-radius:.75rem;"></ul>';
            list.insertBefore(holder, foldable[0]);
        }

        var menu = holder.querySelector('ul');
        var before = menu.firstChild;

        foldable.some(function (crumb) {
            if (list.scrollWidth <= list.clientWidth + 1) { return true; }

            var target = crumb.querySelector('a, button');
            var entry = document.createElement('li');
            var label = (crumb.textContent || '').trim();

            entry.className = 'crumb-overflow-entry';
            entry.innerHTML = '<a href="#" draggable="false" class="menu-item"><span class="bi bi-folder me-3"></span>' + esc(label) + '</a>';
            entry.firstChild.addEventListener('click', function (event) {
                event.preventDefault();
                if (target) { target.click(); }
            });

            // Crumbs left of the existing menu come before its entries, the
            // ones right of it after, so the menu keeps the path's order.
            var leftOfMenu = !!(existing && (crumb.compareDocumentPosition(existing) & Node.DOCUMENT_POSITION_FOLLOWING));

            if (leftOfMenu) { menu.insertBefore(entry, before); } else { menu.appendChild(entry); }

            crumb.classList.add('crumb-folded', 'd-none');

            return false;
        });
    }

    // Scrolls the bar to its end and fades its left edge while crumbs are
    // hidden there. Reading scrollWidth lays the new markup out first.
    function showBreadcrumbEnd() {
        var list = document.querySelector('#explorer_breadcrumb .breadcrumb');

        if (!list) { return; }

        list.scrollLeft = list.scrollWidth;
        document.getElementById('explorer_breadcrumb').classList.toggle('is-scrolled', list.scrollLeft > 0);
    }

    function drawBreadcrumb() {
        if (state.mode === 'catalog') {

            var catalogCrumbs = '<li class="breadcrumb-item"><a href="#" draggable="false" data-catalog-id="0" class="pg-link-secondary"><span class="bi bi-boxes me-1"></span>' + esc(L.catalog_root) + '</a></li>';

            if (state.allFilter === 'products') {

                catalogCrumbs += '<li class="breadcrumb-item active fg-body fw-semibold" aria-current="page">' + esc(L.all_products) + '</li>';

            } else if (state.allFilter === 'variants') {

                catalogCrumbs += '<li class="breadcrumb-item active fg-body fw-semibold" aria-current="page"><span class="bi bi-collection-fill me-1"></span>' + esc(L.all_variant_sets) + '</li>';

            } else if (state.allFilter === 'recycled') {

                catalogCrumbs += '<li class="breadcrumb-item active fg-body fw-semibold" aria-current="page"><span class="bi bi-trash me-1"></span>' + esc(L.recycle_bin) + '</li>';

            } else {

                (state.catalogCrumbs || []).forEach(function (crumb, index) {
                    var last = (index === (state.catalogCrumbs.length - 1));
                    catalogCrumbs += last
                        ? ('<li class="breadcrumb-item active fg-body fw-semibold" aria-current="page">' + esc(crumb.name) + '</li>')
                        : ('<li class="breadcrumb-item"><a href="#" draggable="false" data-catalog-id="' + crumb.id + '" class="pg-link-secondary">' + esc(crumb.name) + '</a></li>');
                });
            }

            var catalogBar = document.getElementById('explorer_breadcrumb');
            catalogBar.innerHTML = '<nav><ol class="breadcrumb">' + catalogCrumbs + '</ol></nav>';

            catalogBar.querySelectorAll('[data-catalog-id]').forEach(function (element) {
                element.addEventListener('click', function (event) {
                    event.preventDefault();
                    state.allFilter = '';
                    load(parseInt(element.getAttribute('data-catalog-id'), 10) || 0, highlightTree);
                });
            });

            return;
        }

        if (state.mode === 'backups') {
            var backupCrumbs = '<li class="breadcrumb-item"><a href="#" draggable="false" data-folder-id="0" class="pg-link-secondary"><span class="bi bi-hdd me-1"></span>' + esc(L.root) + '</a></li>' +
                '<li class="breadcrumb-item"><button type="button" class="btn btn-link p-0 pg-link-secondary text-decoration-none backup-crumb" data-path=""><span class="bi bi-database me-1"></span>' + esc(L.backups) + '</button></li>';

            (state.backupCrumbs || []).forEach(function (crumb, index) {
                var last = (index === (state.backupCrumbs.length - 1));
                backupCrumbs += last
                    ? ('<li class="breadcrumb-item active fg-body fw-semibold" aria-current="page">' + esc(crumb.name) + '</li>')
                    : ('<li class="breadcrumb-item"><button type="button" class="btn btn-link p-0 pg-link-secondary text-decoration-none backup-crumb" data-path="' + esc(crumb.path) + '">' + esc(crumb.name) + '</button></li>');
            });

            var bar = document.getElementById('explorer_breadcrumb');
            bar.innerHTML = '<nav><ol class="breadcrumb">' + backupCrumbs + '</ol></nav>';

            bar.querySelectorAll('.backup-crumb').forEach(function (button) {
                button.addEventListener('click', function () { enterBackups(button.getAttribute('data-path')); });
            });

            return;
        }

        if (state.mode === 'erp') {
            var erpCrumbs = '<li class="breadcrumb-item"><a href="#" draggable="false" data-folder-id="0" class="pg-link-secondary"><span class="bi bi-hdd me-1"></span>' + esc(L.root) + '</a></li>';

            if (state.erpFolder === '') {
                erpCrumbs += '<li class="breadcrumb-item active fg-body fw-semibold" aria-current="page"><i class="bi bi-safe2 me-1" aria-hidden="true"></i>' + esc(L.erp_files) + '</li>';
            } else {
                erpCrumbs += '<li class="breadcrumb-item"><button type="button" class="btn btn-link p-0 pg-link-secondary text-decoration-none" data-erp-crumb="1"><i class="bi bi-safe2 me-1" aria-hidden="true"></i>' + esc(L.erp_files) + '</button></li>' +
                    '<li class="breadcrumb-item active fg-body fw-semibold" aria-current="page">' + esc(state.erpFolderLabel || state.erpFolder) + '</li>';
            }

            var erpBar = document.getElementById('explorer_breadcrumb');
            erpBar.innerHTML = '<nav><ol class="breadcrumb">' + erpCrumbs + '</ol></nav>';

            var erpTop = erpBar.querySelector('[data-erp-crumb]');

            if (erpTop) { erpTop.addEventListener('click', function () { enterErp(''); }); }

            return;
        }

        if (state.mode === 'short_links') {
            document.getElementById('explorer_breadcrumb').innerHTML =
                '<nav><ol class="breadcrumb">' +
                '<li class="breadcrumb-item"><a href="#" draggable="false" data-folder-id="0" class="pg-link-secondary"><span class="bi bi-hdd me-1"></span>' + esc(L.root) + '</a></li>' +
                '<li class="breadcrumb-item active fg-body fw-semibold" aria-current="page"><span class="bi bi-link-45deg me-1"></span>' + esc(L.short_links) + '</li>' +
                '</ol></nav>';
            return;
        }

        if (state.mode === 'shared') {
            document.getElementById('explorer_breadcrumb').innerHTML =
                '<nav><ol class="breadcrumb">' +
                '<li class="breadcrumb-item"><a href="#" draggable="false" data-folder-id="0" class="pg-link-secondary"><span class="bi bi-hdd me-1"></span>' + esc(L.root) + '</a></li>' +
                '<li class="breadcrumb-item active fg-body fw-semibold" aria-current="page"><span class="bi bi-shield-lock me-1"></span>' + esc(L.shared_folders) + '</li>' +
                '</ol></nav>';
            return;
        }

        if (state.mode === 'all') {
            var allIcon = { images: 'bi-images', artifacts: L.image_editor_icon, pages: 'bi-window-stack' }[state.allFilter] || 'bi-file-earmark-image';
            var allName = { images: L.pictures, artifacts: L.artifacts, pages: L.pages }[state.allFilter] || (state.fileScope ? fileScopeLabel(state.fileScope) : L.files);

            document.getElementById('explorer_breadcrumb').innerHTML =
                '<nav><ol class="breadcrumb">' +
                '<li class="breadcrumb-item"><a href="#" draggable="false" data-folder-id="0" class="pg-link-secondary"><span class="bi bi-hdd me-1"></span>' + esc(L.root) + '</a></li>' +
                '<li class="breadcrumb-item active fg-body fw-semibold" aria-current="page">' + menuIcon(allIcon, 'me-1') + esc(allName) + '</li>' +
                '</ol></nav>';
            return;
        }

        var crumbs = [{ id: 0, name: L.root, icon: 'bi-hdd' }];

        state.breadcrumb.forEach(function (crumb) {
            crumbs.push({ id: crumb.id, name: crumb.name });
        });

        // Deep paths collapse the middle into a "..." menu, the way current
        // desktop file managers keep the bar on one line.
        var collapsed = [];

        if (crumbs.length > 4) {
            collapsed = crumbs.splice(1, crumbs.length - 3);
        }

        var html = '<nav><ol class="breadcrumb">';

        crumbs.forEach(function (crumb, index) {
            var last = (index === crumbs.length - 1);
            var icon = crumb.icon ? '<span class="bi ' + crumb.icon + ' me-1"></span>' : '';

            if (last && crumb.id !== 0) {
                html += '<li class="breadcrumb-item active fg-body fw-semibold" aria-current="page">' + icon + esc(crumb.name) + '</li>';
            } else {
                html += '<li class="breadcrumb-item"><a href="#" draggable="false" data-folder-id="' + crumb.id + '" class="pg-link-secondary" title="' + esc(crumb.name) + '">' + icon + esc(crumb.name) + '</a></li>';
            }

            if ((index === 0) && (collapsed.length > 0)) {
                var menu = '';
                collapsed.forEach(function (middle) {
                    menu += '<li><a href="#" draggable="false" class="menu-item" data-folder-id="' + middle.id + '"><span class="bi bi-folder me-3"></span>' + esc(middle.name) + '</a></li>';
                });
                html += '<li class="breadcrumb-item pg-menu-wrap"><a href="#" draggable="false" class="pg-link-secondary" data-bs-toggle="menu" data-bs-display="static" aria-expanded="false" role="button">&hellip;</a><ul class="menu shadow" style="border-radius:.75rem;">' + menu + '</ul></li>';
            }
        });

        html += '</ol></nav>';
        document.getElementById('explorer_breadcrumb').innerHTML = html;
    }

    // Lowers a text for matching so İ, I, ı and i are one letter: the Turkish
    // rules turn İ into i and I into ı, and ı is then written as i. Every
    // character stays one character, so an index into the folded text is an
    // index into the original (bulkRenameReplace() slices by it).
    function foldText(text) {
        return String(text || '').toLocaleLowerCase('tr').replace(/\u0131/g, 'i');
    }

    // How the searches read a text: foldText(), then every accented Latin
    // letter as its base letter, one character for one, as the file picker
    // and the server's fold_keyword_for_matching() read names. A stored file
    // name is ASCII (prepare_file_name() writes Türkçe as Turkce), so a word
    // typed with ü, ç, ş, ğ or ö never found one. A letter that would become
    // two (æ, œ, ß) stays as it is. The bulk-rename find keeps foldText()
    // alone: there an "s" must not replace the "ş" of a folder name.
    var SEARCH_FOLD_EXTRA = { '\u00f8': 'o', '\u0111': 'd', '\u0127': 'h', '\u0142': 'l', '\u0167': 't' };
    var searchFoldLetters = {};

    function searchFold(text) {
        return foldText(text).replace(/[\u00e0-\u024f\u1e00-\u1eff]/g, function (letter) {
            if (searchFoldLetters[letter] === undefined) {
                var base = SEARCH_FOLD_EXTRA[letter] || (letter.normalize ? letter.normalize('NFD').charAt(0) : letter);
                searchFoldLetters[letter] = /^[a-z]$/.test(base) ? base : letter;
            }
            return searchFoldLetters[letter];
        });
    }

    // Text sort keys follow the panel language's order (Ç after C, not after
    // Z) and read digits as numbers, as the panel table sorter does. Null
    // where the browser has no Intl, and sortItems() compares code units.
    var sortCollator;

    function textCollator() {
        if (sortCollator === undefined) {
            sortCollator = (typeof Intl !== 'undefined' && Intl.Collator)
                ? new Intl.Collator(document.documentElement.lang || undefined, { numeric: true, sensitivity: 'base' })
                : null;
        }
        return sortCollator;
    }

    // A page sorts by the type name it shows ("Page", "Page · Custom Form"),
    // so the order matches the column; the rest by their stored type.
    function typeSortValue(item) {
        return (item.kind === 'page') ? itemTypeLabel(item) : (item.type || '');
    }

    function sortItems(list) {
        var key = state.sort.key;
        var dir = state.sort.dir === 'desc' ? -1 : 1;
        var collator = textCollator();

        return list.slice().sort(function (a, b) {
            var va, vb;
            if (key === 'size') { va = a.size || 0; vb = b.size || 0; }
            else if (key === 'timestamp') { va = a.timestamp || 0; vb = b.timestamp || 0; }
            else if (key === 'type') { va = typeSortValue(a); vb = typeSortValue(b); }
            // Keys the table has and the menu does not: a heading can be
            // clicked for any column that holds something worth ordering by.
            else if (key === 'folder') { va = (a.folder_name || ''); vb = (b.folder_name || ''); }
            // The ERP columns. A date is ISO, so it sorts as written; a
            // letter carries a balance where an invoice carries a total.
            else if (key === 'date') { va = a.date || ''; vb = b.date || ''; }
            else if (key === 'total') { va = (typeof a.total === 'number') ? a.total : (a.balance || 0); vb = (typeof b.total === 'number') ? b.total : (b.balance || 0); }
            else if (key === 'account') { va = (a.account_title || a.recipient || ''); vb = (b.account_title || b.recipient || ''); }
            else if (key === 'status') { va = (a.status_label || ''); vb = (b.status_label || ''); }
            else if (key === 'access') { va = (a.access_control_type || ''); vb = (b.access_control_type || ''); }
            else if (key === 'enabled') { va = (a.enabled === false) ? 0 : 1; vb = (b.enabled === false) ? 0 : 1; }
            else if (key === 'quantity') { va = (a.kind === 'product') ? (a.quantity || 0) : ((a.counts && a.counts.products_deep) || 0); vb = (b.kind === 'product') ? (b.quantity || 0) : ((b.counts && b.counts.products_deep) || 0); }
            else if (key === 'impact') { va = ((a.impact === null || a.impact === undefined) ? -1 : a.impact); vb = ((b.impact === null || b.impact === undefined) ? -1 : b.impact); }
            else if (key === 'seo') { va = ((a.seo && a.seo.score) || -1); vb = ((b.seo && b.seo.score) || -1); }
            // A group has no price of its own, so it sorts by the cheapest
            // thing under it -- the same figure its tile already shows.
            else if (key === 'price') { va = (a.kind === 'group') ? (a.price_min || 0) : (a.price || 0); vb = (b.kind === 'group') ? (b.price_min || 0) : (b.price || 0); }
            else { va = (a.name || ''); vb = (b.name || ''); }
            if (collator && (key !== 'date') && (typeof va === 'string') && (typeof vb === 'string')) {
                return collator.compare(va, vb) * dir;
            }
            if (!collator && (typeof va === 'string') && (typeof vb === 'string')) { va = va.toLowerCase(); vb = vb.toLowerCase(); }
            if (va < vb) { return -1 * dir; }
            if (va > vb) { return 1 * dir; }
            return 0;
        });
    }

    // ── Narrowing by what things are ────────────────────────────────────
    //
    // Each entry is one test over a row that is already on screen. They are
    // combined with AND: every filter switched on narrows further, which is
    // the only reading that stays predictable once there are two of them.
    //
    // 'kinds' says what a filter is about, and one rule covers the rest: a row
    // of a kind the filter names is tested, a row of any other kind is hidden,
    // and a container -- a folder, a product group -- is kept whatever the
    // filter is about. The last part is not an exception for its own sake:
    // the pictures somebody is hunting for are usually one level down, and a
    // filter that swept the folders away would take the way to them with it.
    var FILTER_DEFS = [
        { key: 'images', area: 'files', group: 'files', kinds: ['file'], label: function () { return L.filter_images; },
            test: function (item) { return !!item.is_image; } },
        { key: 'unoptimized', area: 'files', group: 'files', kinds: ['file'], label: function () { return L.filter_unoptimized; },
            test: function (item) { return item.is_image && (!item.optimized); } },
        { key: 'large', area: 'files', group: 'files', kinds: ['file'], label: function () { return L.filter_large_files; },
            test: function (item) { return (item.size || 0) > 1048576; } },
        { key: 'no_description', area: 'files', group: 'files', kinds: ['file'], label: function () { return L.filter_no_description; },
            test: function (item) { return String(item.description || '').trim() === ''; } },
        { key: 'design', area: 'files', group: 'files', kinds: ['file'], label: function () { return L.filter_design; },
            test: function (item) { return !!item.design; } },
        { key: 'not_in_sitemap', area: 'files', group: 'pages', kinds: ['page'], label: function () { return L.filter_not_in_sitemap; },
            test: function (item) { return !item.sitemap; } },
        { key: 'low_seo', area: 'files', group: 'pages', kinds: ['page'], label: function () { return L.filter_low_seo; },
            test: function (item) { return (!!item.seo) && item.seo.scored && (item.seo.score < 50); } },
        { key: 'archived', area: 'files', group: 'any', kinds: ['file', 'page', 'folder'], label: function () { return L.filter_archived; },
            test: function (item) { return !!item.archived; } },

        // A group is out of stock when something under it is, which is how
        // the tile already reads -- so here the filter is about both kinds.
        { key: 'out_of_stock', area: 'catalog', group: 'any', kinds: ['product', 'group'], label: function () { return L.filter_out_of_stock; },
            test: function (item) { return (item.kind === 'product') ? outOfStock(item) : ((item.out_of_stock || 0) > 0); } },
        { key: 'unpublished', area: 'catalog', group: 'any', kinds: ['product', 'group'], label: function () { return L.filter_unpublished; },
            test: function (item) { return item.enabled === false; } },
        { key: 'low_seo_catalog', area: 'catalog', group: 'any', kinds: ['product', 'group'], label: function () { return L.filter_low_seo; },
            test: function (item) { return (!!item.seo) && item.seo.scored && (item.seo.score < 50); } },
        { key: 'no_image', area: 'catalog', group: 'products', kinds: ['product'], label: function () { return L.filter_no_image; },
            test: function (item) { return String(item.image_name || '') === ''; } },
        { key: 'no_price', area: 'catalog', group: 'products', kinds: ['product'], label: function () { return L.filter_no_price; },
            test: function (item) { return !((item.price || 0) > 0); } },
        { key: 'variant_sets', area: 'catalog', group: 'groups', kinds: ['group'], label: function () { return L.filter_variant_sets; },
            test: function (item) { return isVariantSet(item); } }
    ];

    function filterKeeps(def, item) {

        if (def.kinds.indexOf(item.kind) !== -1) { return def.test(item); }

        return ((item.kind === 'folder') || (item.kind === 'group'));
    }

    // The backup browser lists files off the disk and the shared report lists
    // rights; neither carries the fields these tests read.
    function filtersAvailable() {
        return (!insideBackups()) && (!insideShared()) && (!insideErp());
    }

    function activeFilters() {

        if (!filtersAvailable()) { return []; }

        var area = insideCatalog() ? 'catalog' : 'files';

        return FILTER_DEFS.filter(function (def) { return (def.area === area) && !!state.filters[def.key]; });
    }

    function toggleFilter(key) {

        if (state.filters[key]) { delete state.filters[key]; } else { state.filters[key] = true; }

        renderFilterChrome();
        renderContent();
        applySelectionClasses();
        renderStatusbar();
    }

    function clearFilters() {

        state.filters = {};

        renderFilterChrome();
        renderContent();
        applySelectionClasses();
        renderStatusbar();
    }

    function renderFilterChrome() {

        renderArtifactKinds();

        var wrap = document.getElementById('explorer_filter_wrap');
        var badge = document.getElementById('explorer_filter_count');
        var bar = document.getElementById('explorer_filters_bar');
        var active = activeFilters();

        wrap.classList.toggle('d-none', !filtersAvailable());
        badge.classList.toggle('d-none', active.length === 0);
        badge.textContent = String(active.length);

        // The menu is rebuilt rather than ticked in place: which filters exist
        // depends on the area, and the areas share one shell.
        var area = insideCatalog() ? 'catalog' : 'files';
        // The tests that apply to anything come first and unlabelled; a group
        // header would be naming a kind they are not about, and put last they
        // read as belonging to whichever heading they happen to sit under.
        var groups = insideCatalog()
            ? [['any', ''], ['products', L.products_word], ['groups', L.product_groups_word]]
            : [['any', ''], ['files', L.files], ['pages', L.pages]];

        var menu = '';

        groups.forEach(function (group) {

            var defs = FILTER_DEFS.filter(function (def) { return (def.area === area) && (def.group === group[0]); });

            if (defs.length === 0) { return; }

            if (group[1] !== '') { menu += '<li><h6 class="menu-header">' + esc(group[1]) + '</h6></li>'; }

            defs.forEach(function (def) {
                menu += '<li><button type="button" class="menu-item" data-filter="' + esc(def.key) + '" aria-pressed="' + (state.filters[def.key] ? 'true' : 'false') + '">' +
                    '<i class="bi bi-check2 me-3' + (state.filters[def.key] ? '' : ' opacity-0') + '" aria-hidden="true"></i>' + esc(def.label()) + '</button></li>';
            });
        });

        if (active.length > 0) {
            menu += '<li><hr class="menu-divider" /></li>' +
                '<li><button type="button" class="menu-item" data-filter-clear="1"><i class="bi bi-x-lg me-3"></i>' + esc(L.clear_filters) + '</button></li>';
        }

        document.getElementById('explorer_filter_menu').innerHTML = menu;

        if (active.length === 0) {
            bar.classList.add('d-none');
            bar.classList.remove('d-flex');
            bar.innerHTML = '';
            return;
        }

        var total = insideArtifacts() ? artifactCount(state.artifactKind)
            : (state.items.folders.length + state.items.pages.length + state.items.files.length);

        var chips = '<span class="fg-secondary"><i class="bi bi-sliders me-1"></i>' +
            esc(fmt(L.filters_on, [active.length])) + ' · ' + esc(fmt(L.filters_showing, [state.ordered.length, total])) + '</span>';

        active.forEach(function (def) {
            chips += '<button type="button" class="btn btn-sm btn-outline theme-primary rounded-pill py-0 px-3 no-popover" data-filter="' + esc(def.key) + '" aria-label="' + esc(fmt(L.remove_filter, [def.label()])) + '">' +
                esc(def.label()) + '<i class="bi bi-x ms-1" aria-hidden="true"></i></button>';
        });

        chips += '<button type="button" class="btn btn-sm btn-text theme-secondary no-popover ms-auto" data-filter-clear="1">' + esc(L.clear_filters) + '</button>';

        bar.innerHTML = chips;
        bar.classList.remove('d-none');
        bar.classList.add('d-flex');
    }

    function visibleItems() {
        var filter = searchFold(state.filter);
        var narrowing = activeFilters();
        var kind = insideArtifacts() ? state.artifactKind : '';

        function match(item) {

            if (kind && (item.artifact !== kind)) { return false; }

            for (var index = 0; index < narrowing.length; index++) {
                if (!filterKeeps(narrowing[index], item)) { return false; }
            }

            // The ERP folders are searched on the server, over fields a
            // document's name does not carry; what came back already matched.
            if ((!filter) || insideErp()) { return true; }
            return searchFold(item.name).indexOf(filter) !== -1
                || searchFold(item.description).indexOf(filter) !== -1
                || searchFold(item.short_description).indexOf(filter) !== -1;
        }

        return sortItems(state.items.folders.filter(match))
            .concat(sortItems(state.items.pages.filter(match)))
            .concat(sortItems(state.items.files.filter(match)));
    }

    // Whether a row in the table may carry a product picture.
    //
    // A tile in the grid is a picture by nature -- that is what a grid is for.
    // A table row is not, and on a shop with ten thousand products every row
    // carrying an <img> is ten thousand requests and ten thousand decodes for
    // a thumbnail forty pixels wide.
    //
    // "Show Product Images in Tables" in the eCommerce settings, the same
    // switch view_products.php has always read. It says products, so it is
    // asked about products: a file or a page thumbnail in the file manager is
    // not what it was written for and is not covered by it.
    function productImagesOn() {
        return (state.caps.show_product_images !== false);
    }

    // After an edit that kept the file name, the picture on disk has changed
    // and its address has not -- so a reload draws the copy the browser is
    // already holding. A stamp per file id is what makes the tile and the
    // preview ask for it again; it lives here rather than on the item because
    // the item is rebuilt from the server on every listing.
    var imageVersions = {};

    function imageUrl(item) {

        if ((item.kind !== 'file') || (!item.id)) { return item.url; }

        // The stamp above only knows about edits made on this screen, in this
        // visit. Everything else -- an edit made yesterday, in another tab, or
        // before the page was last reloaded -- has to come from the file's own
        // modified time, which the listing carries.
        //
        // Without it the browser never asks: get_file.php sends
        // "Cache-Control: public, max-age=604800", so for a week the address
        // is answered from the copy the browser is holding. The tile then
        // shows the picture as it was, and -- worse -- the image editor, which
        // opens the same address, loads those same old bytes and writes them
        // back over the new ones, so the operator's work disappears one edit
        // at a time.
        var stamp = imageVersions[item.id] || item.timestamp;

        if (!stamp) { return item.url; }

        return item.url + ((item.url.indexOf('?') === -1) ? '?' : '&') + 'v=' + stamp;
    }

    // The address a tile draws a picture from: its 320 px derivative, as
    // WebP for a JPEG or PNG, rather than the original, which for a camera
    // photo is megabytes for a box 116 px wide. A GIF (it may move), a vector
    // or an address that already asks for a width or format stays as it is.
    // With frames, an MP4 or WebM gets its frame as WebP at the same width.
    // Twin of pg_image_panel_thumb_url() (includes/image_engine.php).
    function thumbUrl(url, frames) {
        url = String(url || '');

        var fragment = '';
        var hash = url.indexOf('#');

        if (hash !== -1) {
            fragment = url.slice(hash);
            url = url.slice(0, hash);
        }

        var question = url.indexOf('?');
        var urlPath = (question === -1) ? url : url.slice(0, question);
        var query = (question === -1) ? '' : url.slice(question + 1);

        if (/(^|&)(w|f)=/i.test(query)) { return url + fragment; }

        var dot = urlPath.lastIndexOf('.');
        var extension = (dot === -1) ? '' : urlPath.slice(dot + 1).toLowerCase();
        var add = '';

        if ((['jpg', 'jpeg', 'jpe', 'png'].indexOf(extension) !== -1)
            || (frames && (['mp4', 'm4v', 'webm'].indexOf(extension) !== -1))) {
            add = 'w=320&f=webp';
        } else if (extension === 'webp') {
            add = 'w=320';
        } else {
            return url + fragment;
        }

        return url + ((question === -1) ? '?' : '&') + add + fragment;
    }

    // A thumbnail that loads on demand rather than the moment it is drawn.
    //
    // The address goes in data-src, not src, so the browser does not fetch it
    // until armThumbLoader() hands it over -- a few at a time, and only as the
    // tile nears the viewport. A folder of three hundred pictures is otherwise
    // three hundred requests at once, each one a database-backed get_file.php
    // call holding a connection for its whole transfer, which is what took the
    // storefront's connection pool down on a busy site.
    function lazyThumb(src, cls, fallback) {
        return '<img draggable="false" class="item-thumb pg-lazy' + (cls ? (' ' + cls) : '') +
            '" data-src="' + esc(src) + '"' + (fallback ? (' data-fallback="' + esc(fallback) + '"') : '') + ' alt="" />';
    }

    // A video's frame where the host reads one (item.video_frame), with the
    // play mark and the length over it on a tile; a list row draws the small
    // frame alone. The marks show only once the frame is in, and a frame
    // that will not come gives the file icon back (thumbBroken()).
    function videoThumbHtml(item, big, badge) {
        var sizeClass = big ? 'item-icon' : 'list-icon';
        var fallback = sizeClass + ' bi ' + (FILETYPE_ICONS[item.type] || 'bi-file-earmark-play') + ' ' + item.access_control_type;
        var marks = '';

        if (big) {
            marks += '<span class="video-play" aria-hidden="true"><span class="bi bi-play-fill"></span></span>';

            if (item.length_label) {
                marks += '<span class="video-length"><span aria-hidden="true">' + esc(item.length_label) + '</span>' +
                    '<span class="visually-hidden">' + esc(item.length_spoken || '') + '</span></span>';
            }
        }

        return '<span class="thumb-wrap video-thumb ' + item.access_control_type + '">' +
            lazyThumb(thumbUrl(imageUrl(item), true), '', fallback) + marks + badge + '</span>';
    }

    // How many thumbnail requests may be in the air at once. The cap, not the
    // folder size, is what the server sees: a folder of one picture and a
    // folder of a thousand both ask for at most this many at a time, and a
    // second look is served by the browser's own cache for nothing.
    var THUMB_MAX_INFLIGHT = 6;
    var thumbQueue = [];
    var thumbInFlight = 0;
    var thumbObserver = null;

    function thumbPump() {
        while ((thumbInFlight < THUMB_MAX_INFLIGHT) && (thumbQueue.length > 0)) {
            var img = thumbQueue.shift();

            // A tile the render replaced while it waited is skipped rather than
            // fetched into nothing.
            if (!img || !img.isConnected || !img.getAttribute('data-src')) { continue; }

            thumbInFlight++;
            thumbStart(img);
        }
    }

    function thumbStart(img) {
        var src = img.getAttribute('data-src');
        img.removeAttribute('data-src');

        function done() {
            thumbInFlight--;
            thumbPump();
        }

        img.addEventListener('load', function () {
            img.classList.remove('pg-lazy');
            img.classList.add('is-loaded', 'thumb-appear');
            done();
        }, { once: true });

        img.addEventListener('error', function () {
            thumbBroken(img);
            done();
        }, { once: true });

        img.src = src;
    }

    // A picture that will not load becomes the file glyph in the same box, so a
    // screen of missing files is never a screen of the browser's broken-image
    // icons. The wrapper keeps its badges.
    function thumbBroken(img) {
        var wrap = img.parentNode;
        var fallback = img.getAttribute('data-fallback');

        // A video's frame: the icon the file had before, its marks gone and
        // its badges kept.
        if (fallback && wrap && wrap.parentNode && wrap.classList.contains('thumb-wrap')) {
            var plain = document.createElement('span');

            plain.className = fallback;
            wrap.querySelectorAll('.access-badge, .artifact-badge').forEach(function (keep) { plain.appendChild(keep); });
            wrap.parentNode.replaceChild(plain, wrap);
            return;
        }

        var glyph = document.createElement('span');
        glyph.className = 'item-thumb-fallback bi bi-file-earmark-image';

        if (img.parentNode) { img.parentNode.insertBefore(glyph, img); }
        img.remove();
    }

    function ensureThumbObserver() {
        if (thumbObserver || (typeof IntersectionObserver === 'undefined')) { return; }

        var root = document.getElementById('explorer_content');

        // rootMargin starts a tile loading before it is quite on screen, so a
        // steady scroll meets pictures already there rather than a column of
        // shimmer that fills in behind the scrollbar.
        thumbObserver = new IntersectionObserver(function (entries) {

            entries.forEach(function (entry) {
                if (!entry.isIntersecting) { return; }

                thumbObserver.unobserve(entry.target);

                if (entry.target.getAttribute('data-src')) { thumbQueue.push(entry.target); }
            });

            thumbPump();

        }, { root: root || null, rootMargin: '320px 0px', threshold: 0.01 });
    }

    // Run after every render and every portion added to it: hand each fresh
    // tile, once, to the observer. Where IntersectionObserver is missing, every
    // tile still goes through the same in-flight cap, so the burst is bounded
    // even without the visibility part.
    function armThumbLoader() {
        var pending = document.querySelectorAll('#explorer_content img.pg-lazy[data-src]:not([data-armed])');

        Array.prototype.forEach.call(pending, function (img) { img.setAttribute('data-armed', ''); });

        if (typeof IntersectionObserver === 'undefined') {
            Array.prototype.forEach.call(pending, function (img) { thumbQueue.push(img); });
            thumbPump();
            return;
        }

        ensureThumbObserver();
        Array.prototype.forEach.call(pending, function (img) { thumbObserver.observe(img); });
    }

    function itemIconHtml(item, big) {
        var sizeClass = big ? 'item-icon' : 'list-icon';

        if (item.short_link) { return shortLinkIconHtml(item, big); }
        if (item.erp) { return erpIconHtml(item, big); }

        // A page style waiting in the Recycle Bin: it has no folder and no
        // address, only a restore record.
        if (item.kind === 'style') { return '<span class="' + sizeClass + ' bi bi-palette fg-primary"></span>'; }

        var catalogRow = ((item.kind === 'group') || (item.kind === 'product'));
        var withPicture = (big || !catalogRow || productImagesOn());

        // Catalog rows carry no access control type, so they are drawn before
        // the badge below is built out of one.
        if (item.kind === 'group') {

            var groupIcon = isVariantSet(item) ? 'bi-collection-fill' : 'bi-boxes';

            // A category that has a picture should show it: that picture is what
            // the visitor sees on the site, and which groups have one and which
            // do not is otherwise invisible from here. The small glyph in the
            // corner keeps it readable as a group rather than a product.
            if (item.image_name && withPicture) {
                return '<span class="thumb-wrap">' +
                    lazyThumb(thumbUrl(item.image_url)) +
                    '<span class="access-badge bi ' + groupIcon + ' fg-primary"></span></span>';
            }

            return '<span class="' + sizeClass + ' bi ' + groupIcon + ' fg-primary"></span>';
        }

        if (item.kind === 'product') {

            // With a picture on it a product tile looked like any other picture
            // in the grid. It carries the same corner glyph a group does, so
            // the two are told apart at a glance.
            if (item.image_name && withPicture) {
                return '<span class="thumb-wrap">' +
                    lazyThumb(thumbUrl(item.image_url)) +
                    '<span class="access-badge bi bi-box2-heart fg-secondary"></span></span>';
            }

            return '<span class="' + sizeClass + ' bi bi-box2-heart fg-secondary"></span>';
        }

        var badge = '<span class="access-badge bi ' + item.access_icon + ' ' + item.access_control_type + '"></span>';

        if (item.kind === 'folder') {
            return '<span class="' + sizeClass + ' bi bi-folder-fill ' + item.access_control_type + '">' + badge + '</span>';
        }

        if (item.kind === 'page') {
            // A draft is a page kept off the site: its own picture, so it
            // reads as one in every view, not only inside the drafts folder.
            var icon = item.home ? 'bi-house-door-fill' : (item.draft ? 'bi-window-dash' : 'bi-window-fullscreen');
            return '<span class="' + sizeClass + ' bi ' + icon + ' ' + item.access_control_type + '"' +
                (item.draft ? ' title="' + esc(L.draft_hint) + '"' : '') + '>' + badge + '</span>';
        }

        badge += artifactBadgeHtml(item);

        if (item.video_frame && !item.erp && withPicture) { return videoThumbHtml(item, big, badge); }

        if (item.is_image && withPicture) {
            // draggable="false" keeps the browser from starting its own image
            // drag (whose URL payload would navigate the tab on a missed
            // drop) — the tile itself is the draggable thing.
            return '<span class="thumb-wrap ' + item.access_control_type + '">' +
                lazyThumb(item.erp ? imageUrl(item) : thumbUrl(imageUrl(item))) + badge + '</span>';
        }

        var typeIcon = FILETYPE_ICONS[item.type] || 'bi-file-earmark';
        return '<span class="' + sizeClass + ' bi ' + typeIcon + ' ' + item.access_control_type + '">' + badge + '</span>';
    }

    // Score ring for pages — the same drawing the editor toolbar uses
    // (pg_seo_page_toolbar): pathLength normalises the circumference to 100
    // so the dash array is the percentage itself. The band hex comes from
    // the server, so the ring here cannot drift from the other screens.
    function seoChipHtml(item, size) {
        // Groups and products are scored the same way pages are, and the ring is
        // the same drawing, so it is gated on the payload rather than the kind.
        if (!item.seo || !item.seo.scored) { return ''; }

        size = size || 26;

        var scored = item.seo.scored;
        var score = scored ? item.seo.score : 0;
        var hex = scored ? item.seo.hex : '#adb5bd';
        var title = scored ? (L.seo_score_label + ': ' + score + '/100') : L.seo_not_ready;

        if (scored && item.seo.labels && item.seo.labels.length > 0) {
            title += ' — ' + item.seo.labels.join(' · ');
        }

        return '<span class="seo-ring" title="' + esc(title) + '">' +
            '<svg width="' + size + '" height="' + size + '" viewBox="0 0 36 36" aria-hidden="true">' +
            '<circle class="seo-ring-track" cx="18" cy="18" r="15.5" fill="none" stroke-width="3.6"></circle>' +
            '<circle cx="18" cy="18" r="15.5" fill="none" stroke="' + esc(hex) + '" stroke-width="3.6" stroke-linecap="round"' +
            ' pathLength="100" stroke-dasharray="' + (scored ? score : 0) + ' 100" transform="rotate(-90 18 18)"></circle>' +
            '<text x="18" y="19.5" text-anchor="middle" dominant-baseline="middle" font-size="13.5" font-weight="700" fill="' + esc(hex) + '"' +
            ' font-family="system-ui,-apple-system,Segoe UI,Roboto,sans-serif">' + (scored ? score : '–') + '</text>' +
            '</svg></span>';
    }

    // How long this row has left in the bin. Both areas draw it, so it lives
    // on its own rather than at the bottom of the flag list -- the store
    // returns from that list early, which is how the badge went missing from
    // the store's bin the first time.
    function binCountdownHtml(item) {

        if (!insideBin() && !insideCatalogBin()) { return ''; }

        var entry = state.binEntries[itemKey(item)];

        if (!entry) { return ''; }

        var title = fmt(L.days_left, [entry.days_left]) + (entry.origin_name ? ' \u2014 ' + entry.origin_name : '');

        return '<span class="badge theme-warning bin-badge" title="' + esc(title) + '"><span class="bi bi-hourglass-split" aria-hidden="true"></span> ' + entry.days_left +
            '<span class="visually-hidden"> ' + esc(title) + '</span></span>';
    }

    function itemFlagsHtml(item) {
        var flags = [];

        if (item.erp) { return erpFlagsHtml(item); }

        if ((item.kind === 'group') || (item.kind === 'product')) {

            if (item.enabled === false) {
                flags.push('<span class="bi bi-slash-circle fg-warning" title="' + esc(L.group_disabled) + '"></span>');
            }

            if (item.featured) {
                flags.push('<span class="bi bi-star-fill fg-warning" title="' + esc(L.featured) + '"></span>');
            }

            // A product in more than one group is the difference between this
            // screen and a folder tree, so it is said on the tile rather than
            // left for the operator to discover when a "move" changes two places.
            if ((item.kind === 'product') && (item.group_count > 1)) {
                flags.push('<span class="catalog-chip" title="' + esc(L.member_of) + '"><span class="bi bi-diagram-3 me-1"></span>' + item.group_count + '</span>');
            }

            if ((item.kind === 'product') && outOfStock(item)) {
                flags.push('<span class="catalog-chip fg-danger" title="' + esc(L.out_of_stock) + '">0</span>');
            }

            var countdown = binCountdownHtml(item);

            if (countdown !== '') { flags.push(countdown); }

            return flags.join(' ');
        }

        if (item.kind === 'page' && item.home) { flags.push('<span class="bi bi-house fg-success" title="' + esc(L.home_page) + '"></span>'); }
        if (item.kind === 'page' && item.draft) { flags.push('<span class="badge rounded-pill theme-warning" title="' + esc(L.draft_hint) + '"><span class="bi bi-eye-slash me-1"></span>' + esc(L.draft) + '</span>'); }
        if (item.archived) { flags.push('<span class="bi bi-archive" title="' + esc(L.archived) + '"></span>'); }
        if (item.kind === 'file' && item.design) { flags.push('<span class="bi bi-palette2" title="' + esc(L.design_file) + '"></span>'); }
        if (item.kind === 'file' && item.optimized) { flags.push('<span class="bi bi-check2-circle fg-success" title="' + esc(L.optimized) + '"></span>'); }
        if (item.style_name) { flags.push('<span class="bi bi-palette" title="' + esc(L.style + ': ' + item.style_name) + '"></span>'); }
        if (item.kind === 'file' && item.timestamp && (Date.now() / 1000 - item.timestamp) < 900) {
            flags.push('<span class="bi bi-clock-history" title="' + esc(L.new_file) + '"></span>');
        }

        var binCountdown = binCountdownHtml(item);

        if (binCountdown !== '') { flags.push(binCountdown); }

        return flags.join(' ');
    }

    var SHORT_LINK_ICONS = {
        page: 'bi-window-fullscreen',
        product_group: 'bi-boxes',
        product: 'bi-box2-heart',
        file: 'bi-file-earmark',
        url: ''
    };

    function shortLinkTypeLabel(type) {
        return ({
            page: L.page,
            product_group: L.product_group_word,
            product: L.product,
            url: L.url_word,
            file: L.file
        })[type] || String(type || '');
    }

    function shortLinkIconHtml(item, big) {

        var sizeClass = big ? 'item-icon' : 'list-icon';
        var target = SHORT_LINK_ICONS[item.destination_type];

        // An address off the site is not one of our things, so there is
        // nothing to draw on the far end of the arrow.
        if (!target) {
            return '<span class="' + sizeClass + ' short-link-icon"><span class="bi bi-link-45deg"></span></span>';
        }

        return '<span class="' + sizeClass + ' short-link-icon" title="' + esc(shortLinkTypeLabel(item.destination_type)) + '">' +
            '<span class="bi bi-link-45deg"></span>' +
            '<span class="bi bi-arrow-right-short sl-arrow"></span>' +
            '<span class="bi ' + target + ' sl-target"></span></span>';
    }

    // A page loaded by the preview pane or Quick look: the marker tells the
    // site not to count the draw as a visit (pg_request_is_panel_preview()).
    function pagePreviewUrl(url) {
        url = String(url || '');
        if (url === '') { return url; }
        return url + ((url.indexOf('?') === -1) ? '?' : '&') + 'pg_preview=1';
    }

    function itemTypeLabel(item) {
        if (item.short_link) { return shortLinkTypeLabel(item.destination_type); }
        if (item.erp) { return erpTypeLabel(item); }
        if (item.kind === 'style') { return L.page_style; }
        if (item.kind === 'group') { return isVariantSet(item) ? L.variant_set : L.category; }
        if (item.kind === 'product') { return L.product; }
        if (item.kind === 'folder') { return L.folder; }
        if (item.kind === 'page') { return L.page + (item.type_name ? ' · ' + item.type_name : ''); }
        return (item.type || '').toUpperCase();
    }

    // ── A long listing is drawn in portions ─────────────────────────────
    //
    // state.ordered holds every item of the listing; the page holds the part
    // of it from drawnFrom to drawnTo. Drawing twenty thousand rows took eight
    // seconds. The rest is drawn as the pane is scrolled near either end of
    // the part, and an item somebody jumps to (End, a typed letter, a name
    // just given) brings the part around it. The selection, the search, the
    // order and the counts are read from state, never from the page, so they
    // cover the items not drawn yet; whatever needs an item's element asks
    // drawnElement().
    var DRAW_ITEMS = 200;     // items drawn at a time
    var DRAW_AHEAD = 1200;    // px past the pane's edges that are kept drawn

    function itemsHost() {
        return document.querySelector('#explorer_list_table tbody') || document.getElementById('explorer_grid');
    }

    function itemsHtml(from, to) {

        var html = '';
        var columns = (state.viewType === 'grid') ? null : listColumns();

        state.ordered.slice(from, to).forEach(function (item, offset) {

            var index = from + offset;

            if (!columns) {
                var classes = itemClasses(item);
                html += '<div class="explorer-item' + classes + (catalogSubName(item) !== '' ? ' has-subname' : '') + '" draggable="true" data-kind="' + item.kind + '" data-id="' + item.id + '" data-index="' + index + '"' + assistantRefAttrs(item) + '>' +
                    '<div class="item-card hover-lift" title="' + esc(item.name + (catalogSubName(item) !== '' ? ' — ' + catalogSubName(item) : '')) + '">' +
                    SEL_DOT_HTML +
                    stockDotHtml(item) +
                    seoChipHtml(item) +
                    '<div class="item-thumb-area">' + itemIconHtml(item, true) + '</div>' +
                    '<div class="item-name" data-role="name">' + esc(item.name) + '</div>' +
                    (catalogSubName(item) !== '' ? ('<div class="item-subname">' + esc(catalogSubName(item)) + '</div>') : '') +
                    '<div class="item-flags">' + itemFlagsHtml(item) + '</div>' +
                    '</div></div>';
                return;
            }

            html += '<tr class="explorer-item' + itemClasses(item) + '" draggable="true" data-kind="' + item.kind + '" data-id="' + item.id + '" data-index="' + index + '" aria-rowindex="' + (index + 2) + '"' + assistantRefAttrs(item) + '>';

            columns.forEach(function (column) {

                var cls = 'py-1 ' + (column.cls ? (column.cls + ' ') : '') + (column.at ? ('pg-at-' + column.at) : '');

                html += '<td class="' + cls + '" data-col-id="' + column.id + '">' + column.cell(item) + '</td>';
            });

            html += '</tr>';
        });

        return html;
    }

    // The part a full draw starts with. A redraw of the same listing (a
    // reload, a column switched) keeps the part that was drawn, so the pane
    // stays where it was scrolled to; any other starts at its first item.
    // Says whether the part was kept.
    function drawnPartStart(container) {

        var key = [lastListingKey, state.viewType, state.filter, state.artifactKind, activeFilters().join(','), state.sort.key, state.sort.dir].join('|');
        var kept = (key === state.drawnKey) && (container.scrollTop > 0) && (state.drawnFrom < state.ordered.length);

        if (!kept) { state.drawnFrom = 0; state.drawnTo = 0; }

        state.drawnKey = key;
        state.drawnTo = Math.min(state.ordered.length, Math.max(state.drawnTo, state.drawnFrom + DRAW_ITEMS));

        return kept;
    }

    // One portion more, below the part drawn or above it. Whole rows of tiles
    // are added above, so the tiles already there keep their places, and the
    // pane is scrolled by the height added: what is on screen does not move.
    function drawMore(above) {

        var host = itemsHost();
        var pane = document.getElementById('explorer_content');
        var from = state.drawnTo;
        var to = Math.min(state.ordered.length, from + DRAW_ITEMS);
        var shift = 0;

        if (above) {
            to = state.drawnFrom;
            from = Math.max(0, to - (Math.ceil(DRAW_ITEMS / gridColumns()) * gridColumns()));
        }

        if ((!host) || (to <= from)) { return false; }

        if (above) {

            var first = host.firstElementChild;
            var top = first ? first.getBoundingClientRect().top : 0;

            host.insertAdjacentHTML('afterbegin', itemsHtml(from, to));
            state.drawnFrom = from;

            shift = first ? (first.getBoundingClientRect().top - top) : 0;
            pane.scrollTop += shift;

        } else {
            host.insertAdjacentHTML('beforeend', itemsHtml(from, to));
            state.drawnTo = to;
        }

        armThumbLoader();
        askPageVisits();
        marqueeGrown(shift);

        return true;
    }

    // Draws until the pane has DRAW_AHEAD pixels of items past both edges, or
    // the listing ends. A pane that is not shown has no height and waits.
    function drawAround() {

        var pane = document.getElementById('explorer_content');

        if ((!pane) || (pane.clientHeight === 0)) { return; }

        while ((state.drawnTo < state.ordered.length) &&
            ((pane.scrollHeight - pane.scrollTop - pane.clientHeight) < DRAW_AHEAD) && drawMore(false)) { }

        while ((state.drawnFrom > 0) && (pane.scrollTop < DRAW_AHEAD) && drawMore(true)) { }
    }

    // Sees to it that the item at this place is drawn: the part grows to it
    // when it is near, else the part around it takes the drawn one's place.
    function drawItemAt(index) {

        var host = itemsHost();

        if ((!host) || (index < 0) || (index >= state.ordered.length)) { return; }

        if ((index >= (state.drawnFrom - DRAW_ITEMS)) && (index < (state.drawnTo + DRAW_ITEMS))) {
            while ((index < state.drawnFrom) && drawMore(true)) { }
            while ((index >= state.drawnTo) && drawMore(false)) { }
            return;
        }

        var start = Math.max(0, index - (DRAW_ITEMS / 2));

        state.drawnFrom = start - (start % gridColumns());
        state.drawnTo = Math.min(state.ordered.length, state.drawnFrom + DRAW_ITEMS);

        hideRowTips(host);
        host.innerHTML = itemsHtml(state.drawnFrom, state.drawnTo);
        armThumbLoader();
        askPageVisits();
        document.getElementById('explorer_content').scrollTop = 0;
        drawAround();
    }

    // The name an inline rename turns into a box, brought into view: an item
    // just made can stand anywhere in the listing.
    function drawnNameElement(item) {

        var element = drawnElement(item);

        revealVertically(element);

        return element ? element.querySelector('[data-role="name"]') : null;
    }

    // An item's element, drawn first when it was not in the page yet.
    function drawnElement(item) {

        drawItemAt(state.ordered.indexOf(item));

        return document.querySelector('#explorer_content .explorer-item[data-kind="' + item.kind + '"][data-id="' + item.id + '"]');
    }

    function renderContent() {
        var container = document.getElementById('explorer_content');
        var cursorItem = state.ordered[state.cursor];

        state.ordered = visibleItems();

        // The listing is rebuilt from scratch on every draw -- a reload, a
        // filter, a change of sort order -- so the cursor is re-found by which
        // row it was on rather than by the number it had. A reload also builds
        // fresh objects, so the match is on the key rather than on identity.
        // Narrowing the list out from under the cursor drops it rather than
        // leaving it standing on a stranger.
        state.cursor = -1;

        if (cursorItem) {

            var cursorKey = itemKey(cursorItem);

            state.ordered.forEach(function (item, index) {
                if ((state.cursor === -1) && (itemKey(item) === cursorKey)) { state.cursor = index; }
            });
        }

        var keptPart = drawnPartStart(container);
        var html = '';

        if (state.ordered.length === 0) {

            // An empty bin is not an empty group and must not say it is: what
            // the operator needs to read there is what the bin is for.
            var emptyIcon = insideShortLinks() ? 'bi-link-45deg'
                : (insideCatalogBin() ? 'bi-trash3' : (insideCatalog() ? 'bi-boxes' : (insideBin() ? 'bi-trash3' : 'bi-folder2-open')));
            var emptyText = insideShortLinks() ? L.short_links_empty
                : (insideCatalogBin() ? L.bin_empty_note : (insideCatalog() ? L.catalog_empty : (insideBin() ? L.bin_files_empty_note : L.empty_folder)));

            // An empty ERP folder says why when there is a reason (no
            // provider sends e-Delivery Notes yet); a search that found
            // nothing says that instead.
            if (insideErp()) {
                emptyIcon = (state.filter !== '') ? 'bi-search' : 'bi-folder2-open';
                emptyText = (state.filter !== '') ? L.search_nothing_matches : (state.erpFolderNote || L.erp_folder_empty);
            }

            // "This folder is empty" is not true when a filter emptied it, and
            // sending somebody to look for files that are sitting right there
            // behind a switch they forgot is the whole hazard of having filters.
            if ((activeFilters().length > 0) && ((state.items.folders.length + state.items.pages.length + state.items.files.length) > 0)) {
                emptyIcon = 'bi-sliders';
                emptyText = L.filter_nothing_matches;
            }

            // The same for the search box: a folder with content and a word
            // nothing in it matches is not an empty folder, and saying so is
            // what sends the operator to the box that has to be cleared. The
            // filters keep their own sentence when both are in play.
            else if ((state.filter !== '') && ((state.items.folders.length + state.items.pages.length + state.items.files.length) > 0)) {
                emptyIcon = 'bi-search';
                emptyText = L.search_nothing_matches;
            }

            else if (insideArtifacts()) {
                emptyIcon = '';
                emptyText = L.artifacts_empty;
            }

            html = '<div class="text-center my-12 empty-note">' +
                (emptyIcon ? ('<span class="bi ' + emptyIcon + ' pg-display-4 d-block mb-3 ' +
                    esc((state.current && !insideCatalog() && !insideBin()) ? state.current.access_control_type : '') + '"></span>')
                    : ('<span class="pg-display-4 d-block mb-3">' + L.image_editor_icon + '</span>')) +
                esc(emptyText) +
                // The canvas's two doors, as in the New menu.
                (emptyIcon ? '' : ('<div class="d-flex flex-wrap justify-content-center gap-3 mt-5">' +
                    '<button type="button" class="pg-button pg-button-quiet" data-role="artifact-new">' + menuIcon(L.image_editor_icon, '') + esc(L.new_image) + '</button>' +
                    '<button type="button" class="pg-button pg-button-quiet" data-role="artifact-new-presentation">' + menuIcon('bi-file-earmark-slides', '') + esc(L.new_presentation) + '</button></div>')) +
                '</div>';
        } else if (state.viewType === 'grid') {
            html = '<div id="explorer_grid">' + itemsHtml(state.drawnFrom, state.drawnTo) + '</div>';
        } else {
            // Backups have no site columns to show, and the catalog has its own.
            var siteColumns = !insideBackups() && !insideCatalog();
            var catalogColumns = insideCatalog();

            var columns = listColumns();
            var sortCaret = (state.sort.dir === 'desc') ? 'bi-caret-down-fill' : 'bi-caret-up-fill';

            html = '<table id="explorer_list_table" aria-rowcount="' + (state.ordered.length + 1) + '"><colgroup>';

            // Only the columns this viewport actually shows get a <col>. A
            // narrow screen hides the cells of the rest with d-none, which
            // takes them out of the table altogether -- but a <col> declares a
            // column whether any cell lands in it or not. Declaring all eleven
            // on a phone left the three visible cells sitting in the first
            // three slots, wearing the wrong widths, with the other eight
            // columns stretching off the side as empty white space.
            columns.forEach(function (column) {
                if (!listBreakpointMet(column.at)) { return; }
                html += '<col data-col-id="' + column.id + '" style="width:' + column.w + 'px;" />';
            });

            html += '</colgroup><thead><tr>';

            columns.forEach(function (column) {

                var cls = (column.cls ? (column.cls + ' ') : '') + (column.at ? ('pg-at-' + column.at) : '');
                var sorted = (column.key && (state.sort.key === column.key));

                // The order is said by aria-sort on the sorted heading only;
                // the caret is its picture. The grip stays outside the button:
                // it is a control of its own.
                var label = '<span class="th-label" title="' + esc(column.label || '') + '">' + esc(column.label || '') + '</span>' +
                    (sorted ? ('<span class="bi ' + sortCaret + ' th-caret" aria-hidden="true"></span>') : '');

                html += '<th class="' + cls + (column.key ? ' th-sortable' : '') + '"' +
                    (column.key ? (' data-sort-key="' + column.key + '"') : '') +
                    (sorted ? (' aria-sort="' + ((state.sort.dir === 'desc') ? 'descending' : 'ascending') + '"') : '') + '>' +
                    (column.key ? ('<button type="button" class="th-sort" data-sort-key="' + column.key + '">' + label + '</button>') : label) +
                    ((column.id !== 'icon') ? ('<span class="col-grip" data-col-id="' + column.id + '" role="separator" aria-orientation="vertical" tabindex="0"' +
                        ' aria-valuemin="' + COLUMN_MIN_WIDTH + '" aria-valuemax="' + COLUMN_MAX_WIDTH + '" aria-valuenow="' + clampColumnWidth(column.w) + '"' +
                        ' aria-label="' + esc(fmt(L.column_resize, [column.label || ''])) + '"></span>') : '') +
                    '</th>';
            });

            html += '</tr></thead><tbody>';

            html += itemsHtml(state.drawnFrom, state.drawnTo);
            html += '</tbody></table>';
        }

        // An ERP folder is listed a page at a time; the rest follows on request.
        if (insideErp() && (state.erpFolder !== '') && (state.erpTotal > state.items.files.length)) {
            html += '<div class="text-center my-5"><button type="button" class="btn btn-sm btn-outline theme-secondary rounded-pill no-popover" data-role="erp-more">' +
                '<i class="bi bi-chevron-double-down me-1" aria-hidden="true"></i>' + esc(fmt(L.erp_load_more, [state.items.files.length, state.erpTotal])) + '</button></div>';
        }

        // A flat view spans every folder, so a drop there cannot promise "this
        // folder": the window that opens on it asks which one.
        html += '<div id="explorer_upload_overlay"><div class="text-center fw-bold fg-primary"><span class="bi bi-cloud-arrow-up fs-4xl d-block"></span>' + esc((state.mode === 'all') ? L.drop_to_pick_folder : L.drop_to_upload) + '</div></div>';
        hideRowTips(container);
        container.innerHTML = html;

        // Another listing, or another order of it, opens at its top when only
        // its first part is drawn.
        if ((!keptPart) && (state.drawnTo < state.ordered.length)) { container.scrollTop = 0; }

        // The tiles just drawn carry their address in data-src; hand them to
        // the loader so they fetch a few at a time as they come into view.
        armThumbLoader();

        var listTable = document.getElementById('explorer_list_table');

        if (listTable) {

            syncListMinWidth(listTable);
            attachColumnResize(listTable);

            // A press from the keyboard (detail 0) redraws the table and
            // wants its heading focused again; a mouse click does not.
            listTable.querySelectorAll('button.th-sort').forEach(function (button) {

                button.addEventListener('click', function (event) {
                    sortByColumn(button.getAttribute('data-sort-key'), event.detail === 0);
                });
            });
        }

        drawAround();
        askPageVisits();

        // Last, because the chip strip says how many rows came through
        // the filters and that number is only known once they have run.
        renderFilterChrome();
    }

    // ── The list view's columns ─────────────────────────────────────────
    //
    // One description per column, and the header, the widths and the cells are
    // all read off it. They used to be written out twice -- once as <th>, once
    // as <td> -- and the two drifted apart every time a column was added.
    //
    //   id     what the saved width is filed under
    //   key    the sort key, when this column can be sorted by
    //   at     the breakpoint below which the column is not drawn
    //   w      its width in pixels before anyone drags it
    //   cell   what goes in it
    //
    // The table is laid out fixed, from a <colgroup>: that is what makes a
    // dragged edge mean something, and what stops eleven columns from
    // squeezing a name down to one letter per line.

    var LIST_BREAKPOINTS = { md: 768, lg: 1024, xl: 1280, xxl: 1536 };

    // Whether a column that asks for a minimum width gets one.
    //
    // Below the first breakpoint the answer is always yes: a phone keeps every
    // column and scrolls the table sideways instead of trimming it. There is
    // nowhere else for the detail to go at that width -- the tree and preview
    // panes are hidden under 1024px too -- and a name that does not fit is
    // already cut with an ellipsis rather than breaking the row.
    //
    // Between the breakpoints the table still trims, because there the panes
    // are back and the window can simply be widened.
    function listBreakpointMet(at) {
        if (!at) { return true; }
        if (!window.matchMedia('(min-width: ' + LIST_BREAKPOINTS.md + 'px)').matches) { return true; }
        return window.matchMedia('(min-width: ' + LIST_BREAKPOINTS[at] + 'px)').matches;
    }

    // The <colgroup> is built for the width the page was rendered at, so a
    // viewport that crosses a breakpoint has to redraw the table: the columns
    // that just appeared would otherwise take their width from whichever <col>
    // happened to sit in their slot. Watching the queries rather than every
    // resize event means one redraw per crossing instead of one per pixel.
    function watchListBreakpoints() {

        Object.keys(LIST_BREAKPOINTS).forEach(function (name) {

            var query = window.matchMedia('(min-width: ' + LIST_BREAKPOINTS[name] + 'px)');

            var redraw = function () {
                // Only when a list is what is actually on screen -- the grid
                // needs no redraw, and the shared screen is not renderContent's
                // to replace.
                if (!document.getElementById('explorer_list_table')) { return; }
                renderContent();
                applySelectionClasses();
            };

            if (query.addEventListener) { query.addEventListener('change', redraw); }
            else if (query.addListener) { query.addListener(redraw); }
        });
    }

    function listColumnWidths() {
        try { return JSON.parse(storageGet('pg_explorer_columns') || '{}') || {}; } catch (e) { return {}; }
    }

    function saveListColumnWidth(id, width) {
        var widths = listColumnWidths();
        widths[id] = Math.round(width);
        storageSet('pg_explorer_columns', JSON.stringify(widths));
    }

    // defaults: leave the remembered widths out, for the width a column is
    // put back to.
    function listColumnsAll(defaults) {

        var catalogColumns = insideCatalog();
        var siteColumns = !insideBackups() && !insideCatalog() && !insideShortLinks() && !insideErp();
        var shortLinkColumns = insideShortLinks();
        // The Pages view lists nothing but pages: no size to show, a type
        // worth naming only when it is not a standard page, and the folder
        // and the last change are what the rows are told apart by.
        var pagesColumns = (state.mode === 'all') && (state.allFilter === 'pages');
        // The Files and Pictures views list nothing but files: the styles,
        // impact and features of folders and pages stay empty there, and the
        // SEO score the marks column sorts by is a page's.
        var filesColumns = (state.mode === 'all') && ((state.allFilter === '') || (state.allFilter === 'images') || insideArtifacts());
        var columns = [];

        columns.push({ id: 'icon', w: touchOnly ? 76 : 46, cls: 'text-center', cell: function (item) { return (touchOnly ? SEL_DOT_HTML : '') + itemIconHtml(item, false); } });

        columns.push({
            id: 'name', key: 'name', label: L.name, w: 260,
            cell: function (item) {
                return stockDotHtml(item) +
                    '<span class="list-name" data-role="name" title="' + esc(item.name) + '">' + esc(item.name) + '</span>' +
                    catalogSubNameHtml(item);
            }
        });

        // The marks that say something about the state of the row: the score
        // ring, the design flag, the home flag, the bin countdown. They used to
        // ride inside the name cell and were the reason a name had no room --
        // and a mark nobody can line up with the mark on the row above is not
        // doing its job either.
        columns.push({
            id: 'flags', key: (filesColumns ? undefined : 'seo'), label: L.flags, at: 'md', w: (pagesColumns ? 150 : 104), cls: 'text-center text-nowrap',
            cell: function (item) { return seoChipHtml(item, 20) + ' <span class="item-flags">' + itemFlagsHtml(item) + '</span>'; }
        });

        columns.push({
            id: 'type', key: 'type', label: L.type, at: 'md', w: 120,
            cell: function (item) {
                if (pagesColumns && (item.kind === 'page') && !item.type_name) { return ''; }
                return '<span class="list-badge">' + esc(itemTypeLabel(item)) + '</span>';
            }
        });

        // What an operator reads a list of documents by: who, when, how much,
        // and where it stands.
        if (insideErp()) {

            columns.push({
                id: 'erp_account', key: 'account', label: L.erp_account, at: 'md', w: 200,
                cell: function (item) {
                    var who = item.account_title || item.recipient || '';
                    return (who !== '') ? ('<span class="cell-clip" title="' + esc(who) + '">' + esc(who) + '</span>') : '';
                }
            });

            columns.push({ id: 'erp_date', key: 'date', label: L.erp_date, at: 'md', w: 110, cls: 'text-nowrap',
                cell: function (item) { return esc(item.date_label || ''); } });

            columns.push({ id: 'erp_total', key: 'total', label: L.amount, at: 'md', w: 130, cls: 'text-end text-nowrap',
                cell: function (item) { return esc(item.total_label || item.balance_label || ''); } });

            columns.push({ id: 'erp_status', key: 'status', label: L.status, at: 'lg', w: 130,
                cell: function (item) { return erpStatusBadge(item); } });
        }

        if (!pagesColumns) columns.push({
            id: 'size', key: 'size', label: (catalogColumns ? L.contents : (shortLinkColumns ? L.destination : L.size)), at: 'md', w: 140,
            cell: function (item) {

                if (item.short_link) { return '<span class="cell-clip" title="' + esc(item.destination || '') + '">' + esc(item.destination || '') + '</span>'; }
                if (item.kind === 'group') { return esc(fmt(L.catalog_counts, [item.counts.groups, item.counts.products_deep])); }
                if (item.erp && (item.kind === 'folder')) { return esc(fmt(L.erp_docs_count, [item.counts.files])); }

                // A document with no kept copy has no size until it is made.
                if (item.erp && !item.size_known) {
                    var why = (item.source === 'provider') ? L.erp_source_provider : ((item.source === 'generated') ? L.erp_source_generated : '');
                    return '<span class="fg-secondary"' + (why ? (' title="' + esc(why) + '"') : '') + '>—</span>';
                }

                // A video whose facts were read: "12 MB · 0:42".
                if ((item.kind === 'file') && item.length_label) {
                    return esc(item.size_label || '') + ' · <span aria-hidden="true">' + esc(item.length_label) + '</span>' +
                        '<span class="visually-hidden">' + esc(item.length_spoken || '') + '</span>';
                }
                if ((item.kind === 'file') || (item.kind === 'style')) { return esc(item.size_label || ''); }
                if ((item.kind === 'folder') && (!item.backup)) { return esc(fmt(L.counts_label, [item.counts.folders, item.counts.pages, item.counts.files])); }

                return '';
            }
        });

        // A search at the top of the ERP folders runs across all of them, so
        // there, too, each row says where it was found.
        if ((state.mode === 'all') || (insideErp() && (state.erpFolder === '') && (state.filter !== ''))) {
            columns.push({
                id: 'folder', key: 'folder', label: L.folder, w: 150,
                cell: function (item) {
                    // The icon goes inside the clip: the clip is a block, so
                    // an icon before it stood on a line of its own.
                    return '<span class="cell-clip" title="' + esc(item.folder_name || '') + '"><span class="bi bi-folder me-1 ' + esc(item.access_control_type || '') + '"></span>' +
                        esc(item.folder_name || '') + '</span>';
                }
            });
        }

        if (catalogColumns) {

            columns.push({
                id: 'price', key: 'price', label: L.price, at: 'md', w: 120, cls: 'text-nowrap',
                cell: function (item) {
                    if (item.kind !== 'product') { return esc(priceRangeLabel(item)); }
                    return editableCellHtml(item, 'price', moneyLabel(item.price));
                }
            });

            columns.push({
                id: 'quantity', key: 'quantity', label: L.quantity, at: 'lg', w: 96,
                cell: function (item) {
                    if (item.kind !== 'product') { return esc(String(item.counts.products_deep)); }
                    if (!item.inventory) { return esc(L.not_tracked); }
                    return editableCellHtml(item, 'quantity', String(item.quantity));
                }
            });

            columns.push({
                id: 'status', key: 'enabled', label: L.status, at: 'md', w: 116,
                cell: function (item) {
                    return (item.enabled === false)
                        ? ('<span class="list-badge badge-off">' + esc(L.group_disabled) + '</span>')
                        : ('<span class="list-badge badge-on">' + esc(L.group_published) + '</span>');
                }
            });
        }

        if (siteColumns && !filesColumns) {

            columns.push({ id: 'style_desktop', label: L.desktop_style_short, at: 'xl', w: 130, cls: 'small',
                cell: function (item) { return ((item.kind === 'folder') || (item.kind === 'page')) ? styleCellHtml(item.style_desktop) : ''; } });

            columns.push({ id: 'style_mobile', label: L.mobile_style_short, at: 'xxl', w: 130, cls: 'small',
                cell: function (item) { return ((item.kind === 'folder') || (item.kind === 'page')) ? styleCellHtml(item.style_mobile) : ''; } });

            columns.push({ id: 'impact', key: 'impact', label: L.impact, at: 'lg', w: 92, cls: 'text-center',
                cell: function (item) { return impactCellHtml(item); } });

            columns.push({ id: 'features', label: L.features, at: 'lg', w: 108, cls: 'text-center text-nowrap',
                cell: function (item) { return pageFeatureIcons(item); } });
        }

        if (siteColumns) {

            columns.push({ id: 'access', key: 'access', label: L.access_control, at: 'xl', w: 132,
                cell: function (item) { return '<span class="list-badge ' + item.access_control_type + '">' + esc(accessLabel(item.access_control_type)) + '</span>'; } });
        }

        columns.push({
            id: 'modified', key: 'timestamp', label: L.last_modified, at: 'lg', w: 170, cls: 'text-nowrap',
            cell: function (item) { return (item.modified || '') + modifiedByHtml(item); }
        });

        // In the Pages view the folder and the last change follow the marks,
        // so they are on screen without scrolling the table sideways.
        if (pagesColumns) {
            var leading = columns.filter(function (column) { return (column.id === 'folder') || (column.id === 'modified'); });
            var rest = columns.filter(function (column) { return (column.id !== 'folder') && (column.id !== 'modified'); });
            var at = rest.map(function (column) { return column.id; }).indexOf('flags') + 1;

            columns = rest.slice(0, at).concat(leading, rest.slice(at));
        }

        var saved = defaults ? {} : listColumnWidths();

        columns.forEach(function (column) {
            if (saved[column.id] > 40) { column.w = saved[column.id]; }
        });

        return columns;
    }

    // ── Which columns are drawn ─────────────────────────────────────
    //
    // Eleven columns arrive by viewport width alone, and half of them are
    // about things a given operator never touches -- a shop has no use for
    // the two style columns, and somebody sorting files has none for the
    // SEO ring. The choice is theirs and it is kept per area: the store and
    // the file manager share a shell but not a set of columns.
    //
    // The icon and the name are not on the list. A row has to say which row
    // it is.
    function columnHiddenKey() {
        return 'pg_explorer_cols_hidden_' + state.area;
    }

    function columnsHidden() {

        try {
            var list = JSON.parse(storageGet(columnHiddenKey()) || '[]');
            return Array.isArray(list) ? list : [];
        } catch (e) {
            return [];
        }
    }

    function columnToggle(id) {

        var hidden = columnsHidden();
        var without = hidden.filter(function (each) { return each !== id; });

        if (without.length === hidden.length) { without.push(id); }

        storageSet(columnHiddenKey(), JSON.stringify(without));
        renderContent();
        applySelectionClasses();
    }

    function columnsReset() {
        storageSet(columnHiddenKey(), '[]');
        renderContent();
        applySelectionClasses();
    }

    function listColumns() {

        var hidden = columnsHidden();

        return listColumnsAll().filter(function (column) {
            return (column.id === 'icon') || (column.id === 'name') || (hidden.indexOf(column.id) === -1);
        });
    }

    // Only the columns this viewport could show are offered: a tick that
    // changes nothing because the screen is too narrow for that column is a
    // control that lies about what it does.
    function columnMenu() {

        var hidden = columnsHidden();
        var html = '';

        listColumnsAll().forEach(function (column) {

            if ((column.id === 'icon') || (column.id === 'name')) { return; }
            if (!listBreakpointMet(column.at)) { return; }

            html += menuCheckItem(column.label || column.id, 'col_' + column.id, hidden.indexOf(column.id) === -1);
        });

        if (hidden.length > 0) {
            html += menuDivider() + menuItem('bi-arrow-counterclockwise', L.columns_reset, 'columns_reset');
        }

        if (Object.keys(listColumnWidths()).length > 0) {
            html += ((hidden.length > 0) ? '' : menuDivider()) + menuItem('bi-arrows-collapse-vertical', L.columns_widths_reset, 'columns_widths_reset');
        }

        return html;
    }

    // Clicking a heading sorts by it, and clicking the same one again turns the
    // order around -- the way every list in every file manager has worked for
    // thirty years.
    //
    // It writes into the same state.sort the menu reads, so the two agree
    // wherever they overlap. Where they do not -- a table column the menu does
    // not offer, such as the folder or the access rule -- the menu simply shows
    // none of its entries ticked, which is true: the list is sorted by
    // something that is not on that menu.
    function sortByColumn(key, refocus) {

        if (!key) { return; }

        if (state.sort.key === key) {
            state.sort.dir = (state.sort.dir === 'asc') ? 'desc' : 'asc';
        } else {
            state.sort.key = key;
            state.sort.dir = 'asc';
        }

        renderContent();
        applySelectionClasses();

        // renderContent() replaced the heading that had the focus.
        if (refocus) {
            var button = document.querySelector('#explorer_list_table button.th-sort[data-sort-key="' + key + '"]');
            if (button) { button.focus(); }
        }
    }

    // The edge of a heading. A drag from any pointer (mouse, pen, finger)
    // moves it; on the focused edge Left/Right narrow and widen it by 16 px
    // (Shift: 64 px) and Home puts the default back; a double click fits the
    // column to its widest cell. The width is written onto the <col>, so one
    // number moves the whole column, and it is remembered per column for the
    // next visit.
    function attachColumnResize(table) {

        table.querySelectorAll('.col-grip').forEach(function (grip) {

            var id = grip.getAttribute('data-col-id');

            grip.addEventListener('pointerdown', function (event) {

                if ((event.pointerType === 'mouse') && (event.button !== 0)) { return; }

                var col = table.querySelector('col[data-col-id="' + id + '"]');

                if (!col) { return; }

                // Also keeps the compatibility mousedown away from the band
                // selection and the row drag.
                event.preventDefault();
                event.stopPropagation();

                var pointerId = event.pointerId;
                var startX = event.clientX;
                var startWidth = parseInt(col.style.width, 10) || 100;

                try { grip.setPointerCapture(pointerId); } catch (e) { /* the pointer is already gone */ }

                function move(moveEvent) {
                    if (moveEvent.pointerId !== pointerId) { return; }
                    col.style.width = clampColumnWidth(startWidth + (moveEvent.clientX - startX)) + 'px';
                }

                function up(upEvent) {
                    if (upEvent.pointerId !== pointerId) { return; }
                    grip.removeEventListener('pointermove', move);
                    grip.removeEventListener('pointerup', up);
                    grip.removeEventListener('pointercancel', up);
                    document.body.classList.remove('col-resizing');
                    setColumnWidth(table, id, parseInt(col.style.width, 10) || 100);
                }

                document.body.classList.add('col-resizing');
                grip.addEventListener('pointermove', move);
                grip.addEventListener('pointerup', up);
                grip.addEventListener('pointercancel', up);
            });

            // The grip is not inside the heading's button, but a click on it
            // must never reach anything that sorts or selects.
            grip.addEventListener('click', function (event) { event.stopPropagation(); });

            grip.addEventListener('keydown', function (event) {

                var col = table.querySelector('col[data-col-id="' + id + '"]');

                if (!col || event.altKey || event.ctrlKey || event.metaKey) { return; }

                var step = event.shiftKey ? 64 : 16;
                var width = parseInt(col.style.width, 10) || 100;

                if (event.key === 'ArrowLeft') { width -= step; }
                else if (event.key === 'ArrowRight') { width += step; }
                else if (event.key === 'Home') { width = defaultColumnWidth(id); }
                else { return; }

                event.preventDefault();
                event.stopPropagation();

                setColumnWidth(table, id, width);
            });

            grip.addEventListener('dblclick', function (event) {

                event.preventDefault();
                event.stopPropagation();

                setColumnWidth(table, id, fitColumnWidth(table, id));
            });
        });
    }

    function clampColumnWidth(width) {
        return Math.max(COLUMN_MIN_WIDTH, Math.min(COLUMN_MAX_WIDTH, Math.round(width)));
    }

    // One width onto the <col>, the grip's value, the table's minimum and the
    // remembered widths. The default width is not remembered, so a column put
    // back follows a later change of its default.
    function setColumnWidth(table, id, width) {

        var col = table.querySelector('col[data-col-id="' + id + '"]');
        var grip = table.querySelector('.col-grip[data-col-id="' + id + '"]');

        if (!col) { return; }

        width = clampColumnWidth(width);
        col.style.width = width + 'px';
        if (grip) { grip.setAttribute('aria-valuenow', String(width)); }

        if (width === defaultColumnWidth(id)) {
            var widths = listColumnWidths();
            delete widths[id];
            storageSet('pg_explorer_columns', JSON.stringify(widths));
        } else {
            saveListColumnWidth(id, width);
        }

        syncListMinWidth(table);
    }

    function defaultColumnWidth(id) {

        var width = 100;

        listColumnsAll(true).forEach(function (column) {
            if (column.id === id) { width = column.w; }
        });

        return width;
    }

    // The width the column needs to show its heading and the widest of the
    // rows drawn without an ellipsis. Cells clip their text in a .cell-clip
    // or in the cell itself; whichever clips reports the full width as its
    // scrollWidth.
    function fitColumnWidth(table, id) {

        var heading = table.querySelector('.col-grip[data-col-id="' + id + '"]');
        var width = COLUMN_MIN_WIDTH;

        heading = heading ? heading.closest('th') : null;

        if (heading) {
            var label = heading.querySelector('.th-label');
            var caret = heading.querySelector('.th-caret');
            if (label) {
                // The label is held under the width less 1.4rem for the caret.
                width = Math.max(width, label.scrollWidth + (caret ? caret.offsetWidth + 8 : 0) + (heading.offsetWidth - label.offsetWidth) + 2);
            }
        }

        var cells = table.querySelectorAll('tbody td[data-col-id="' + id + '"]');

        for (var index = 0; (index < cells.length) && (index < 500); index++) {

            var cell = cells[index];
            var clip = cell.querySelector('.cell-clip');

            width = Math.max(width, cell.scrollWidth + 2);
            if (clip) { width = Math.max(width, clip.scrollWidth + (cell.clientWidth - clip.clientWidth) + 2); }
        }

        return width;
    }

    function columnWidthsReset() {
        storageSet('pg_explorer_columns', '{}');
        renderContent();
        applySelectionClasses();
    }

    // The width below which the table stops being readable: the sum of the
    // columns actually on screen at this size. Under it the content pane
    // scrolls sideways instead of crushing everything.
    function syncListMinWidth(table) {

        var total = 0;

        table.querySelectorAll('col[data-col-id]').forEach(function (col) {
            total += parseInt(col.style.width, 10) || 100;
        });

        table.style.minWidth = total + 'px';
    }

    // A file's or a page's record tag (<#file:N>, <#page:N>), as a panel
    // list's row carries it (pg_list_table_ref()): dragged into the
    // Assistant column's field, or "Ask the assistant" of the menu, puts it
    // there (assets/js/workspace_ref_drag.js). Not for what has no record
    // of its own here: the bin, backups, ERP documents, the store, short
    // links.
    function assistantRef(item) {
        if (!item || ((item.kind !== 'file') && (item.kind !== 'page')) || item.short_link || !/^[1-9][0-9]{0,9}$/.test(String(item.id))) { return null; }
        if (insideBin() || insideBackups() || insideErp() || insideCatalog() || insideShortLinks()) { return null; }

        return { token: '<#' + item.kind + ':' + item.id + '>', label: String(item.name || ''), icon: (item.kind === 'page') ? 'bi-window' : 'bi-file-earmark' };
    }

    // The tags of the picked items and how many are picked, in the order of
    // the list; null for an item that is not one of them.
    function assistantPicked(item) {
        if (!item || !state.selection[itemKey(item)]) { return null; }

        var picked = selectedItems();

        return { refs: picked.map(assistantRef).filter(Boolean), count: picked.length };
    }

    // What "Ask the assistant" carries: the picked items' tags, else the
    // item's own; null with none.
    function assistantAsked(item) {
        var picked = assistantPicked(item);

        return (picked && window.PGWsRefDrag) ? window.PGWsRefDrag.gather(picked.refs, picked.count) : assistantRef(item);
    }

    function assistantRefAttrs(item) {
        var ref = assistantRef(item);

        return ref ? (' data-pg-ref="' + esc(ref.token) + '" data-pg-ref-label="' + esc(ref.label) + '" data-pg-ref-icon="' + ref.icon + '"') : '';
    }

    function itemClasses(item) {
        var classes = '';
        if (state.selection[itemKey(item)]) { classes += ' selected'; }
        if (item.archived) { classes += ' archived'; }
        if ((item.kind === 'page') && item.draft) { classes += ' page-draft'; }
        if (((item.kind === 'group') || (item.kind === 'product')) && (item.enabled === false)) { classes += ' catalog-off'; }
        if (item.kind === 'file' && item.design) { classes += ' design'; }
        if (item.erp && item.cancelled) { classes += ' erp-cancelled'; }
        if (state.clipboard && state.clipboard.mode === 'cut' && state.clipboard.keys[itemKey(item)]) { classes += ' cut-ghost'; }
        return classes;
    }

    // A long job runs file by file, so the status bar carries a small bar next to the disk figure
    // that says what is running and how far along it is.  Without it the screen looks idle while
    // twenty images are being rewritten.
    function progressHtml() {
        var progress = state.progress;

        if (!progress) { return ''; }

        var bar = '';

        if (progress.total > 0) {
            var percent = Math.max(4, Math.round((progress.done / progress.total) * 100));

            bar = '<div class="progress" style="width:110px;height:6px;"><div class="progress-bar" style="width:' + percent + '%"></div></div>' +
                  '<span class="font-monospace">' + progress.done + '/' + progress.total + '</span>';
        } else {
            bar = '<div class="progress" style="width:110px;height:6px;"><div class="progress-bar progress-bar-striped progress-bar-animated" style="width:100%"></div></div>';
        }

        return '<span class="d-flex align-items-center gap-3 ms-auto fg-secondary">' +
               '<span>' + esc(progress.label) + '</span>' + bar + '</span>';
    }

    // the disk figure gives up its own push when the progress strip is there, so the two sit side
    // by side at the right end instead of drifting apart
    function pushRightClass() {
        return state.progress ? '' : 'ms-auto';
    }

    function setProgress(label, done, total) {
        state.progress = { label: label, done: done, total: total };
        renderStatusbar();
    }

    function clearProgress() {
        state.progress = null;
        renderStatusbar();
    }

    // Leaving in the middle of a job.
    //
    // Every long job on this screen -- an upload, an optimise or webp run, a
    // backup, a compress, an extract -- draws the same progress bar, so the
    // one flag behind it is also the answer to "is anything in flight". The
    // work is a queue driven from this page: close the tab and the queue stops
    // where it is, with some files done and the rest not. Asked only while
    // that is true, so a finished job leaves without a word.
    //
    // The text is written out for the browsers that still show it; every
    // current one ignores it and shows its own wording, but returning a string
    // is what makes the prompt appear at all.
    // The file window with a change nobody saved asks as well: its close
    // button does, and leaving the page closes it too.
    window.addEventListener('beforeunload', function (event) {

        if (!state.progress && !(fileEdit && (fileEdit.saving || fileEditDirty()))) { return; }

        event.preventDefault();
        event.returnValue = L.leave_during_job;

        return L.leave_during_job;
    });

    // ── The selection strip ─────────────────────────────────────────────
    //
    // What is picked out, and the things to do with it, along the bottom of
    // the screen. Until now every one of these lived behind the right mouse
    // button alone: on a touch screen that is a long press onto a menu, and on
    // a desktop it is a menu somebody has to already know is there.
    //
    // Nothing here is a second implementation. Every button hands its name to
    // runMenuAction(), the same function the context menu calls, so the two
    // can never drift apart and a new action reaches both at once.

    function runSelectionAction(action) {

        var selected = selectedItems();
        var first = selected[0];

        // runMenuAction() reads its target off the menu element, which is how
        // a right click tells it which row was under the pointer. A strip
        // button has no pointer target, so the first picked row stands in --
        // the same row a right click would have made the selection.
        menuElement.setAttribute('data-target-source', 'content');
        menuElement.setAttribute('data-target-kind', first ? first.kind : '');
        menuElement.setAttribute('data-target-id', first ? first.id : '');

        runMenuAction(action);
    }

    // The buttons a selection is offered, in the order they are wanted.
    // Everything past the fourth goes into the overflow menu -- four is what
    // fits beside a count on a narrow screen, and a strip of eleven buttons is
    // a menu that forgot to close.
    function selectionActions(selected) {

        var single = (selected.length === 1);
        var first = selected[0];
        var actions = [];

        if (insideCatalogBin() || insideBin()) {
            actions.push({ icon: 'bi-arrow-counterclockwise', label: L.restore, action: insideCatalogBin() ? 'catalog_restore' : 'restore' });
            actions.push({ icon: 'bi-trash', label: L.delete_permanently, action: insideCatalogBin() ? 'catalog_purge' : 'delete_permanent' });
            return actions;
        }

        if (insideCatalog()) {

            var allProducts = selected.every(function (each) { return each.kind === 'product'; });
            var anyOff = selected.some(function (each) { return each.enabled === false; });

            actions.push({ icon: 'bi-pencil', label: L.edit, action: 'catalog_edit', off: !single });
            actions.push({ icon: 'bi-eye', label: L.quick_look, action: 'quick_look', off: !single || !quickLookable(first) });
            actions.push(anyOff
                ? { icon: 'bi-eye', label: L.publish_item, action: 'catalog_publish' }
                : { icon: 'bi-eye-slash', label: L.unpublish_item, action: 'catalog_unpublish' });
            actions.push({ icon: 'bi-folder-symlink', label: transferMenuLabel(), action: 'move_to' });
            actions.push({ icon: 'bi-trash', label: L.delete, action: 'catalog_recycle' });
            actions.push({ icon: 'bi-copy', label: L.duplicate, action: 'duplicate', off: !single || !itemDuplicable(first) });
            actions.push({ icon: 'bi-clipboard', label: L.copy_name, action: 'copy_name' });
            actions.push({ icon: 'bi-input-cursor', label: L.bulk_rename, action: 'bulk_rename', off: single || (bulkRenameTargets().length === 0) });
            actions.push({ icon: 'bi-ui-checks', label: L.bulk_edit_products, action: 'bulk_products', off: !allProducts });
            actions.push({ icon: 'bi-filetype-csv', label: L.export_csv, action: 'catalog_export_csv' });
            actions.push({ icon: 'bi-file-earmark-excel', label: L.export_excel, action: 'catalog_export_xlsx' });

            if (allProducts && (state.groupId > 0) && (state.allFilter === '')) {
                actions.push({ icon: 'bi-box-arrow-left', label: L.remove_from_group, action: 'catalog_membership_remove', off: !single });
            }

            return actions;
        }

        if (insideShortLinks()) {
            actions.push({ icon: 'bi-box-arrow-up-right', label: L.visit, action: 'short_link_visit', off: !single });
            actions.push({ icon: 'bi-pencil', label: L.edit, action: 'short_link_edit', off: !single });
            actions.push({ icon: 'bi-files', label: L.duplicate, action: 'short_link_duplicate' });
            actions.push({ icon: 'bi-trash', label: L.delete, action: 'short_link_delete' });
            return actions;
        }

        // Reading, and going to the screen a document belongs to. Everything
        // that would change one is left off: it is read-only here.
        if (insideErp()) {

            if (first && (first.kind === 'folder')) {
                actions.push({ icon: 'bi-box-arrow-up-right', label: L.open_folder, action: 'open', off: !single });
                return actions;
            }

            actions.push({ icon: 'bi-box-arrow-up-right', label: L.open_in_new_tab, action: 'erp_open', off: !single || !first.url });
            actions.push({ icon: 'bi-eye', label: L.quick_look, action: 'quick_look', off: !single || !quickLookable(first) });
            actions.push({ icon: first ? erpGotoIcon(first) : 'bi-receipt', label: first ? erpGotoLabel(first) : L.erp_goto_invoice, action: 'erp_goto_doc', off: !single || !first.edit_url });
            actions.push({ icon: 'bi-download', label: L.download, action: 'erp_download', off: !single || !first.download_url });
            actions.push({ icon: 'bi-person-vcard', label: L.erp_goto_account, action: 'erp_goto_account', off: !single || !first.account_url });
            actions.push({ icon: 'bi-bag', label: L.erp_goto_order, action: 'erp_goto_order', off: !single || !first.order_url });

            if (first && first.invoice_url) {
                actions.push({ icon: 'bi-receipt', label: L.erp_goto_invoice, action: 'erp_goto_invoice', off: !single });
            }

            if (state.erpFolder === '') {
                actions.push({ icon: 'bi-folder2-open', label: L.open_containing_folder, action: 'erp_open_folder', off: !single });
            }

            actions.push({ icon: 'bi-clipboard', label: L.copy_name, action: 'copy_name' });
            actions.push({ icon: 'bi-123', label: L.erp_copy_number, action: 'erp_copy_number' });
            return actions;
        }

        if (insideBackups()) {
            actions.push({ icon: 'bi-download', label: L.download, action: 'backup_download', off: !single || (first.kind === 'folder') });
            actions.push({ icon: 'bi-box-arrow-up-right', label: L.open_folder, action: 'backup_open', off: !single || (first.kind !== 'folder') });
            if (canChangeBackups) {
                actions.push({ icon: 'bi-file-earmark-zip', label: L.compress_and_download, action: 'backup_zip', off: !single || (first.kind !== 'folder') || !state.backupZip });
                actions.push({ icon: 'bi-trash', label: L.delete, action: 'backup_delete' });
                actions.push({ icon: 'bi-key', label: L.permissions, action: 'backup_permissions', off: !single });
                actions.push({ icon: 'bi-input-cursor-text', label: L.rename, action: 'backup_rename', off: !single });
                actions.push({ icon: 'bi-copy', label: L.duplicate, action: 'backup_copy', off: !single });
            }
            return actions;
        }

        var allPages = selected.every(function (each) { return each.kind === 'page'; });
        var allFiles = selected.every(function (each) { return each.kind === 'file'; });
        var addressable = selected.every(function (each) { return (each.kind === 'file') || (each.kind === 'page'); });

        var compressible = selected.filter(function (each) {
            return ((each.kind === 'file') || (each.kind === 'folder')) && each.can_edit;
        });

        var optimizable = selected.filter(function (each) {
            return each.can_edit && !each.optimized && OPTIMIZABLE_TYPES.indexOf(each.type) !== -1;
        });

        actions.push({ icon: 'bi-box-arrow-up-right', label: (first && first.kind === 'folder') ? L.open_folder : L.open_in_new_tab, action: 'open', off: !single || !!first.closed });
        actions.push({ icon: 'bi-eye', label: L.quick_look, action: 'quick_look', off: !single || !quickLookable(first) });
        actions.push({ icon: 'bi-folder-symlink', label: L.move_to, action: 'move_to', off: !itemsMovable(selected) });
        actions.push({ icon: 'bi-file-earmark-arrow-down', label: L.download, action: 'download', off: !single || (first.kind !== 'file') || !!first.closed });
        actions.push({ icon: 'bi-trash', label: L.delete, action: 'delete', off: !itemsDeletable(selected) });
        actions.push({ icon: 'bi-link-45deg', label: L.copy_address, action: 'copy_url_full', off: !addressable });
        actions.push({ icon: 'bi-folder-plus', label: L.copy_to, action: 'copy_to', off: !itemsCopyable(selected) });
        actions.push({ icon: 'bi-scissors', label: L.cut, action: 'cut', off: !itemsMovable(selected) });
        actions.push({ icon: 'bi-copy', label: L.copy, action: 'copy', off: !itemsCopyable(selected) });
        actions.push({ icon: 'bi-input-cursor-text', label: L.rename, action: 'rename', off: !single || !itemRenamable(first) });
        actions.push({ icon: 'bi-input-cursor', label: L.bulk_rename, action: 'bulk_rename', off: single || (bulkRenameTargets().length === 0) });
        actions.push({ icon: 'bi-file-earmark-zip', label: fmt(L.compress_zip, [compressible.length]), action: 'zip_create', off: (compressible.length === 0) || !canWriteCurrent() });

        if (allPages) {
            actions.push({ icon: 'bi-ui-checks', label: L.bulk_edit_pages, action: 'bulk_pages' });
        }

        if (allFiles) {
            actions.push({ icon: 'bi-ui-checks', label: L.bulk_edit_files, action: 'bulk_files' });
            actions.push({ icon: 'bi-fast-forward-circle', label: fmt(L.optimize_all, [optimizable.length]), action: 'bulk_optimize', off: optimizable.length === 0 });
        }

        return actions;
    }

    function selectionBarHtml(selected) {

        if ((selected.length === 0) || insideShared()) { return ''; }

        var actions = selectionActions(selected).filter(function (entry) { return !!entry; });
        var primary = actions.slice(0, 4);
        var overflow = actions.slice(4);

        // What is on the clipboard is still worth saying while something is
        // picked out -- cutting or copying leaves the selection standing, so
        // this strip is what is on screen at the moment it happens.
        var clipboardNote = state.clipboard
            ? ('<span class="fg-emphasis-warning text-nowrap">' +
                esc(fmt(state.clipboard.mode === 'cut' ? L.clipboard_cut : L.clipboard_copy, [state.clipboard.items.length])) + '</span>')
            : '';

        var html = '<span class="fg-primary text-nowrap">' + esc(fmt(L.items_selected, [selected.length])) + '</span>' +
            '<button type="button" class="btn btn-sm btn-text theme-secondary no-popover py-0 px-1" data-role="clear-selection" title="' + esc(L.clear_selection) + '"><i class="bi bi-x-lg"></i></button>' +
            clipboardNote +
            progressHtml() +
            '<span class="selection-actions ms-auto">';

        primary.forEach(function (entry) {
            html += '<button type="button" class="btn btn-sm btn-text theme-secondary no-popover text-nowrap" data-selection-action="' + esc(entry.action) + '"' +
                (entry.off ? ' disabled' : '') + ' title="' + esc(entry.label) + '">' +
                '<i class="bi ' + entry.icon + '"></i><span class="selection-action-label ms-1">' + esc(entry.label) + '</span></button>';
        });

        if (overflow.length > 0) {

            // Placed by Floating UI rather than displayed statically: the bar
            // is the last row of #explorer_app, which clips its overflow, so a
            // static menu dropped below the button and was cut off under the
            // page footer. The fixed strategy takes it out of that clip, and
            // flip/shift keep it inside the window -- above the button, at the
            // right edge -- however tall the menu or narrow the screen.
            html += '<span class="pg-menu-wrap">' +
                '<button type="button" class="btn btn-sm btn-text theme-secondary no-popover" data-bs-toggle="menu" data-bs-placement="top-end" data-bs-strategy="fixed" aria-expanded="false" aria-label="' + esc(L.more_actions) + '"><i class="bi bi-three-dots-vertical"></i></button>' +
                '<ul class="menu shadow" style="border-radius:.75rem;">';

            overflow.forEach(function (entry) {
                html += '<li><button type="button" class="menu-item' + (entry.off ? ' disabled' : '') + '" data-selection-action="' + esc(entry.action) + '"' +
                    (entry.off ? ' disabled' : '') + '><i class="bi ' + entry.icon + ' me-3"></i>' + esc(entry.label) + '</button></li>';
            });

            html += '</ul></span>';
        }

        return html + '</span>';
    }

    function renderStatusbar() {

        // A selection has more to say than a count does, so while there is one
        // the strip belongs to it. The counts come back the moment it is let
        // go, which is also what the × does.
        var picked = selectedItems();
        var pickedBar = selectionBarHtml(picked);

        if (pickedBar !== '') {
            document.getElementById('explorer_statusbar').innerHTML = pickedBar;
            return;
        }

        if (state.mode === 'catalog') {

            var catalogSelected = selectedItems();
            var totals = state.catalogTotals || { groups: 0, products: 0 };

            var catalogCount = (state.allFilter === 'variants')
                ? fmt(L.variant_sets_count, [state.items.folders.length])
                : fmt(L.catalog_counts, [state.items.folders.length, state.items.pages.length]);

            document.getElementById('explorer_statusbar').innerHTML =
                '<span>' + esc(catalogCount) + '</span>' +
                ((catalogSelected.length > 0) ? ('<span class="fg-primary">' + esc(catalogSelected.length + ' ' + L.items + ' ' + L.selected) + '</span>') : '') +
                progressHtml() +
                '<span class="' + pushRightClass() + '">' + esc(fmt(L.catalog_totals, [totals.products, totals.groups])) + '</span>';
            return;
        }

        if (insideErp()) {

            var erpCount = erpCountText();

            document.getElementById('explorer_statusbar').innerHTML =
                '<span>' + esc(erpCount) + '</span>' +
                progressHtml() +
                '<span class="' + pushRightClass() + '"><i class="bi bi-lock me-1" aria-hidden="true"></i>' + esc(L.erp_read_only) + '</span>';
            return;
        }

        if (state.mode === 'backups') {
            // loadBackups() hands the listing over as folders and files.
            var backupCount = state.items.folders.length + state.items.files.length;

            document.getElementById('explorer_statusbar').innerHTML =
                '<span>' + esc(fmt(L.backups_counts, [backupCount])) + '</span>' +
                progressHtml() +
                '<span class="' + pushRightClass() + '" title="' + esc(L.backups_rowless_note) + '"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>' + esc(L.backups_rowless) + '</span>' +
                '<span>' + esc(L.disk_usage) + ': ' + esc(state.backupTotal) + '</span>';
            return;
        }

        if (state.mode === 'short_links') {

            var shortLinkSelected = selectedItems();

            var shortLinkClipboard = ((state.clipboard) && (state.clipboard.area === 'short_links'))
                ? ('<span>' + esc(fmt(L.clipboard_copy, [state.clipboard.items.length])) + '</span>') : '';

            document.getElementById('explorer_statusbar').innerHTML =
                '<span>' + esc(fmt(L.short_links_count, [state.items.files.length])) + '</span>' +
                ((shortLinkSelected.length > 0) ? ('<span class="fg-primary">' + esc(shortLinkSelected.length + ' ' + L.items + ' ' + L.selected) + '</span>') : '') +
                shortLinkClipboard +
                progressHtml();
            return;
        }

        if (state.mode === 'shared') {
            var groups = state.sharedGroups || [];
            var people = 0;

            groups.forEach(function (group) { people += group.grants.length; });

            // No disk figure here: the report is about rights, not bytes.
            document.getElementById('explorer_statusbar').innerHTML =
                '<span>' + esc(fmt(L.shared_counts, [groups.length, people])) + '</span>' +
                progressHtml();
            return;
        }

        var counts = fmt(L.counts_label, [state.items.folders.length, state.items.pages.length, state.items.files.length]);

        // The bin lists page styles and short links among its files; each
        // kind is counted under its own name.
        if (insideBin()) {
            var binStyles = state.items.files.filter(function (entry) { return entry.kind === 'style'; }).length;
            var binLinks = state.items.files.filter(function (entry) { return !!entry.short_link; }).length;
            counts = fmt(L.counts_label, [state.items.folders.length, state.items.pages.length, state.items.files.length - binStyles - binLinks]);
            if (binStyles > 0) { counts += ', ' + fmt(L.counts_styles, [binStyles]); }
            if (binLinks > 0) { counts += ', ' + fmt(L.counts_short_links, [binLinks]); }
        }

        var listed = state.items.folders.length + state.items.pages.length + state.items.files.length;

        // A search or a filter shows part of the folder: say how much.
        if (state.ordered.length < listed) {
            counts = fmt(L.filters_showing, [state.ordered.length, listed]);
        }

        var selected = selectedItems();
        var selectedInfo = selected.length > 0 ? (selected.length + ' ' + L.items + ' ' + L.selected) : '';
        var clipboardInfo = '';

        if (state.clipboard) {
            clipboardInfo = fmt(state.clipboard.mode === 'cut' ? L.clipboard_cut : L.clipboard_copy, [state.clipboard.items.length]);
        }

        document.getElementById('explorer_statusbar').innerHTML =
            '<span>' + esc(counts) + '</span>' +
            (selectedInfo ? '<span class="fg-primary">' + esc(selectedInfo) + '</span>' : '') +
            (clipboardInfo ? '<span class="fg-emphasis-warning">' + esc(clipboardInfo) + '</span>' : '') +
            progressHtml() +
            '<span class="' + pushRightClass() + '">' + esc(L.disk_usage) + ': ' + esc(state.diskUsage) + '</span>';
    }

    // ── How big the tiles are ───────────────────────────────────────────
    //
    // A folder of three hundred photographs and a folder of stylesheets want
    // opposite things from the same grid: one wants the picture big enough to
    // recognise, the other wants as many names on screen as will fit. The four
    // steps move the column, the picture box and the glyph together, so a tile
    // stays in proportion rather than growing a large frame around a small icon.
    var TILE_SIZES = [
        { key: 'small', tile: '104px', thumb: '62px', icon: '2.2rem' },
        { key: 'medium', tile: '136px', thumb: '84px', icon: '3rem' },
        { key: 'large', tile: '184px', thumb: '118px', icon: '4rem' },
        { key: 'xlarge', tile: '248px', thumb: '168px', icon: '5.4rem' }
    ];

    function tileSizeLabel(key) {
        if (key === 'small') { return L.tile_small; }
        if (key === 'large') { return L.tile_large; }
        if (key === 'xlarge') { return L.tile_xlarge; }
        return L.tile_medium;
    }

    function tileSizeIndex() {

        for (var index = 0; index < TILE_SIZES.length; index++) {
            if (TILE_SIZES[index].key === state.tileSize) { return index; }
        }

        return 1;
    }

    function applyTileSize() {

        var size = TILE_SIZES[tileSizeIndex()];
        var app = document.getElementById('explorer_app');

        app.style.setProperty('--pg-tile', size.tile);
        app.style.setProperty('--pg-tile-thumb', size.thumb);
        app.style.setProperty('--pg-tile-icon', size.icon);
    }

    function setTileSize(key) {

        state.tileSize = key;
        storageSet('pg_explorer_tile', key);
        applyTileSize();

        // The grid measures its own columns for the arrow keys, and the
        // thumbnail loader hands out pictures as tiles near the viewport --
        // both read sizes that have just changed.
        armThumbLoader();
    }

    function stepTileSize(delta) {

        var next = Math.max(0, Math.min(TILE_SIZES.length - 1, tileSizeIndex() + delta));

        if (TILE_SIZES[next].key === state.tileSize) { return; }

        setTileSize(TILE_SIZES[next].key);
    }

    // Offered inside the View submenu, under the two that choose between the
    // grid and the list -- and only in the grid, because that is the only
    // place a tile has a size.
    // The list's own half of the View submenu. Only there: the grid has no
    // columns, and offering the choice where it cannot apply is the same
    // lie as offering a column the viewport will not draw.
    function columnSubmenu() {

        if (state.viewType !== 'list') { return ''; }

        var inner = columnMenu();

        return (inner === '') ? '' : (menuDivider() + menuSubmenu('bi-layout-three-columns', L.columns, inner));
    }

    function tileSizeMenu() {

        if (state.viewType !== 'grid') { return ''; }

        var html = menuDivider();

        TILE_SIZES.forEach(function (size) {
            html += menuCheckItem(tileSizeLabel(size.key), 'tile_' + size.key, state.tileSize === size.key);
        });

        return html;
    }

    function syncViewButtons() {
        document.getElementById('view_grid_button').classList.toggle('active', state.viewType === 'grid');
        document.getElementById('view_list_button').classList.toggle('active', state.viewType === 'list');
        document.getElementById('view_grid_button').setAttribute('aria-pressed', (state.viewType === 'grid') ? 'true' : 'false');
        document.getElementById('view_list_button').setAttribute('aria-pressed', (state.viewType === 'list') ? 'true' : 'false');

        // Every mode's loader comes through here, which makes it the one
        // place that can hide the narrowing button on the views it does not
        // belong to.
        syncFileScope();

        // And the one place the search box can say what it searches: in the
        // ERP folders it is the documents' numbers and parties, not names.
        var searchInput = document.getElementById('filter_input');

        if (searchInput) {
            if (!searchInput.hasAttribute('data-default-placeholder')) { searchInput.setAttribute('data-default-placeholder', searchInput.placeholder || ''); }
            searchInput.placeholder = insideErp() ? L.erp_search_placeholder : searchInput.getAttribute('data-default-placeholder');
        }
    }

    // ── Selection ───────────────────────────────────────────────────────

    function setSelection(items, anchorItem) {
        state.selection = {};
        items.forEach(function (item) { state.selection[itemKey(item)] = true; });
        if (anchorItem) { state.lastIndex = state.ordered.indexOf(anchorItem); }
        applySelectionClasses();
        renderStatusbar();
        renderPreview(items.length === 1 ? items[0] : null);
    }

    function applySelectionClasses() {
        document.querySelectorAll('#explorer_content .explorer-item').forEach(function (element) {
            var key = element.getAttribute('data-kind') + ':' + element.getAttribute('data-id');
            element.classList.toggle('selected', !!state.selection[key]);
        });
    }

    function toggleItemSelection(item) {
        var key = itemKey(item);
        if (state.selection[key]) { delete state.selection[key]; } else { state.selection[key] = true; }
        state.lastIndex = state.ordered.indexOf(item);
        state.cursor = state.lastIndex;
        applySelectionClasses();
        renderStatusbar();
        var selected = selectedItems();
        renderPreview(selected.length === 1 ? selected[0] : null);
    }

    // Everything between the anchor and here. Shared by the shift-click and the
    // shift-arrow, so the two can never disagree about what a range is.
    function selectRange(anchorIndex, index, additive) {

        var from = Math.min(anchorIndex, index);
        var to = Math.max(anchorIndex, index);

        if (!additive) { state.selection = {}; }

        state.ordered.slice(from, to + 1).forEach(function (rangeItem) { state.selection[itemKey(rangeItem)] = true; });
    }

    function handleItemClick(item, event) {
        var index = state.ordered.indexOf(item);

        state.cursor = index;

        if (event.shiftKey && state.lastIndex >= 0) {
            selectRange(state.lastIndex, index, (event.ctrlKey || event.metaKey));
        } else if (event.ctrlKey || event.metaKey) {
            toggleItemSelection(item);
            return;
        } else {
            state.selection = {};
            state.selection[itemKey(item)] = true;
            state.lastIndex = index;
        }

        applySelectionClasses();
        renderStatusbar();
        var selected = selectedItems();
        renderPreview(selected.length === 1 ? selected[0] : null);
    }

    // ── Walking the listing from the keyboard ───────────────────────────
    //
    // A file manager that can only be driven with a mouse is half a file
    // manager: picking twelve pictures out of three hundred, or stepping down a
    // folder looking at each preview in turn, is arrow-key work everywhere else
    // and was pointer work here.

    // How many tiles sit on a row. The grid is laid out with
    // repeat(auto-fill, ...), and the computed value of grid-template-columns
    // is the resolved track list rather than the shorthand, so counting the
    // tracks is counting the columns. A table is one item per row.
    function gridColumns() {

        var grid = document.getElementById('explorer_grid');

        if (!grid) { return 1; }

        var tracks = window.getComputedStyle(grid).gridTemplateColumns;

        if ((!tracks) || (tracks === 'none')) { return 1; }

        return Math.max(1, tracks.split(' ').filter(function (track) { return track !== ''; }).length);
    }

    function cursorElement() {

        var item = state.ordered[state.cursor];

        if (!item) { return null; }

        return drawnElement(item);
    }

    // Brings an item into view up or down only. A list row is as wide as the
    // table, which overflows the pane when its columns do, so scrollIntoView()
    // lined the row's left edge up with the pane's: picking a row moved the
    // whole table sideways past the pane's padding and cut its icons.
    function revealVertically(element) {

        if ((!element) || (!element.scrollIntoView)) { return; }

        var pane = document.getElementById('explorer_content');
        var left = pane ? pane.scrollLeft : 0;

        element.scrollIntoView({ block: 'nearest', inline: 'nearest' });

        if (pane) { pane.scrollLeft = left; }
    }

    function revealCursor() {

        revealVertically(cursorElement());
    }

    // Put the cursor on a row and say what that does to the selection.
    function moveCursorTo(index, extend) {

        if (state.ordered.length === 0) { return; }

        index = Math.max(0, Math.min(state.ordered.length - 1, index));

        var item = state.ordered[index];

        state.cursor = index;

        if (extend && (state.lastIndex >= 0)) {
            selectRange(state.lastIndex, index, false);
        } else {
            state.selection = {};
            state.selection[itemKey(item)] = true;
            state.lastIndex = index;
        }

        applySelectionClasses();
        renderStatusbar();

        var selected = selectedItems();

        renderPreview(selected.length === 1 ? selected[0] : null);
        revealCursor();
    }

    function moveCursorBy(step, extend) {

        // Nothing picked yet: the first press lands on the first row rather
        // than a row's worth into the grid, which is what every list does.
        if (state.cursor < 0) {
            moveCursorTo((step > 0) ? 0 : (state.ordered.length - 1), extend);
            return;
        }

        moveCursorTo(state.cursor + step, extend);
    }

    // Typing letters jumps to the row that starts with them.
    //
    // The comparison folds through searchFold(): İ, I, ı and i are one
    // letter, so "İs" finds "is" and "img" typed with the i key finds
    // IMG_0001.JPG, and "ç" finds the c of a stored file name.
    var typeAheadBuffer = '';
    var typeAheadAt = 0;

    function typeAheadJump(character) {

        var now = Date.now();

        typeAheadBuffer = ((now - typeAheadAt) > 900) ? character : (typeAheadBuffer + character);
        typeAheadAt = now;

        var needle = searchFold(typeAheadBuffer);
        var count = state.ordered.length;

        if (count === 0) { return; }

        // One repeated letter walks the rows that begin with it; anything else
        // stays put while the word is still being typed.
        var repeated = (typeAheadBuffer.length > 1) && (typeAheadBuffer.split('').every(function (each) { return each === typeAheadBuffer.charAt(0); }));

        if (repeated) { needle = searchFold(typeAheadBuffer.charAt(0)); }

        var start = (state.cursor >= 0) ? state.cursor : -1;

        // A letter on its own, or the same letter again, walks to the next
        // match. A word being typed out has to be allowed to match the row it
        // is already on -- "a" lands on avatar-1.png and "av" must not step
        // off it onto avatar-2.png.
        var scanFrom = (repeated || (typeAheadBuffer.length === 1)) ? start : (start - 1);

        if (scanFrom < -1) { scanFrom = -1; }

        function scan(test) {

            for (var step = 1; step <= count; step++) {

                var index = (scanFrom + step + count * 2) % count;
                var name = searchFold(state.ordered[index].name);

                if (test(name)) { return index; }
            }

            return -1;
        }

        // Starting with it is what was meant; containing it is better than
        // doing nothing when a file is named "01_kapak.jpg".
        var found = scan(function (name) { return name.indexOf(needle) === 0; });

        if (found === -1) { found = scan(function (name) { return name.indexOf(needle) !== -1; }); }

        if (found !== -1) { moveCursorTo(found, false); }
    }

    // Walking into a group.
    //
    // All Products, All Variant Sets and the bin are views across the whole
    // catalog rather than places a group lives, so stepping into a group steps
    // out of them first -- the listing builds its request from that filter, so
    // without this the group id would be dropped and the flat list reloaded.
    // From the bin there is nothing to step into: the row is deleted, and
    // opening it as a live group would say otherwise.
    function openCatalogGroup(item) {

        if (insideCatalogBin()) { return; }

        if (state.allFilter !== '') { state.allFilter = ''; }

        load(item.id, highlightTree);
    }

    function openItem(item) {
        if (!item) { return; }

        // A short link is an address, so opening it means following it. It
        // redirects off the site: noopener keeps the panel window out of
        // reach of the destination page.
        if (item.short_link) { window.open(item.url, '_blank', 'noopener'); return; }

        // A binned page style has nothing to open until it is restored.
        if (item.kind === 'style') { return; }

        // An ERP folder is walked into; a document opens as itself, in a tab
        // of its own -- a draft opens in its editor, which is its url.
        if (item.erp) {
            if (item.kind === 'folder') { enterErp(item.erp_folder); return; }
            if (item.url) { window.open(item.url, '_blank'); }
            return;
        }

        if (item.backup) {
            if (item.kind === 'folder') { enterBackups(item.path); } else { window.location.href = backupDownloadUrl(item.path); }
            return;
        }

        if (item.kind === 'group') { openCatalogGroup(item); return; }
        if (item.kind === 'product') { window.location.href = item.edit_url + '&send_to=' + encodeURIComponent(currentSendTo()); return; }
        if (item.kind === 'folder') { load(item.id, highlightTree); return; }
        if (item.closed) { toast(L.file_closed, false); return; }
        if (sayAddressRefused(item)) { return; }
        window.open(item.url, '_blank');
    }

    // Double click follows the platform decision: folders enter, pages open
    // their own page (that is where page content is edited), files open the
    // file edit screen when allowed.
    function activateItem(item) {
        if (!item) { return; }

        // Double click opens the editor rather than following the link: the
        // link itself is one click away in the menu, and a double click that
        // navigated away from the list would be a trap.
        if (item.short_link) { openShortLinkWizard(item); return; }
        if (item.kind === 'style') { return; }

        if (item.backup) { openItem(item); return; }
        if (item.erp) { openItem(item); return; }

        // A group is walked into; a product opens the screen that edits it.
        // Neither gets a "view on site" here: a product group can be published
        // through several pages at once, so the preview panel lists them and
        // lets the operator pick instead of guessing one.
        if (item.kind === 'group') { openCatalogGroup(item); return; }
        if (item.kind === 'product') { window.location.href = item.edit_url + '&send_to=' + encodeURIComponent(currentSendTo()); return; }

        if (item.kind === 'folder') { load(item.id, highlightTree); return; }
        if (item.kind === 'page') { window.open(item.url, '_blank'); return; }

        // A file made in the Artifact Canvas opens there with its layers;
        // its file window is in the context menu and the details.
        if (item.artifact && !insideBin() && itemCanvasDoor(item)) { openItemCanvas(item); return; }

        // Any other file opens in the file window, on this screen; one you may only
        // look at, or one in the bin (whose window would rename or rewrite
        // it), opens as itself, as the bin's Open in new tab does.
        if (item.can_edit && !insideBin()) {
            openFileEditor(item);
        } else if (!sayAddressRefused(item)) {
            window.open(item.url, '_blank');
        }
    }

    // ── Preview panel ───────────────────────────────────────────────────

    // The panel for a group or a product.
    //
    // No "view on site" button here on purpose: the same group can be published
    // through a legacy catalog page and through a widget that lives in a page
    // style several pages share, so a single link would be a guess. The pages
    // are listed instead and the operator picks. Likewise a product may belong
    // to several groups at once, so its groups are listed rather than summed
    // into one path.
    function renderCatalogPreview(item, pane) {

        var rows = '';

        function row(label, value) {
            if ((value === '') || (value === null) || (value === undefined)) { return; }
            rows += '<div class="prev-kv"><span>' + esc(label) + '</span><span>' + value + '</span></div>';
        }

        var head = '<div class="text-center my-5"><span class="bi ' +
            ((item.kind === 'product')
                ? 'bi-box2-heart'
                : (isVariantSet(item) ? 'bi-collection-fill' : 'bi-boxes')) +
            ' pg-display-4 fg-primary"></span></div>';

        if ((item.kind === 'product') && item.image_name) {
            head = '<img class="preview-media" draggable="false" src="' + esc(item.image_url) + '" alt="" />';
        }

        // First, because on the site this is the row's name.
        if (String(item.short_description || '').trim() !== '') {
            row((item.kind === 'product') ? L.product_name : L.short_description, esc(item.short_description));
        }

        row(L.type, esc(itemTypeLabel(item)));
        row(L.status, (item.enabled === false)
            ? ('<span class="fg-emphasis-warning">' + esc(L.group_disabled) + '</span>')
            : ('<span class="fg-success">' + esc(L.group_published) + '</span>'));

        if (item.kind === 'group') {
            row(L.display_type, esc((item.display_type === 'select') ? L.display_select : L.display_browse));
            row(L.direct_products, item.counts.products);
            row(L.deep_products, item.counts.products_deep);
            row(L.price_range, esc(priceRangeLabel(item)));

            if (outOfStock(item)) {
                row(L.out_of_stock, '<span class="fg-danger">' + esc(String(item.out_of_stock)) + '</span>');
            }

        } else {
            row(L.price, esc(moneyLabel(item.price)));

            // Nothing left but back orders are on: the shelf is empty and the
            // product is still orderable. Saying only "out of stock" there
            // sends the operator to restock something that is still selling.
            row(L.quantity, item.inventory
                ? ((item.quantity > 0)
                    ? esc(String(item.quantity))
                    : (item.backorder
                        ? ('<span class="fg-emphasis-warning">' + esc(L.backorder_label) + '</span>')
                        : ('<span class="fg-danger">' + esc(L.out_of_stock) + '</span>')))
                : esc(L.not_tracked));
        }

        if (item.address_name) { row(L.address, esc(item.address_name)); }
        if (item.modified) { row(L.last_modified, esc(item.modified)); }

        // The group a restore puts a binned group under, and why when that is
        // not the one it came from. A product names none: it keeps its groups.
        if (insideCatalogBin()) { row(L.bin_restores_to, esc((state.binEntries[itemKey(item)] || {}).origin_name || '')); }

        var groups = '';

        if ((item.kind === 'product') && (item.groups) && (item.groups.length > 0)) {

            groups = '<div class="prev-group"><div class="prev-group-title">' + esc(L.member_of) + '</div>';

            item.groups.forEach(function (group) {
                groups += '<div class="prev-row"><a href="#" data-catalog-jump="' + group.id + '" class="text-truncate">' +
                    '<span class="bi ' + ((group.catalog_role === 'variant_set') ? 'bi-collection-fill' : 'bi-boxes') + ' me-1"></span>' +
                    esc(group.name) + '</a></div>';
            });

            groups += '</div>';
        }

        var seo = '';

        // The same checklist the Products screen opens in its panel, not just
        // the ring: a score on its own says something is wrong without saying
        // what, and the operator is already looking at the record.
        if (item.seo && item.seo.scored) {
            seo = '<div class="prev-group"><div class="prev-group-title">' + esc(L.seo_score_label) + '</div>' +
                '<div class="text-center my-3">' + seoChipHtml(item, 46) + '</div>' +
                '<div id="preview_seo_detail"><div class="text-center my-3"><span class="spinner-border spinner-border-sm fg-secondary"></span></div></div></div>';
        }

        pane.innerHTML =
            head +
            '<div class="prev-title">' + esc(item.name) + '</div>' +
            rows +
            groups +
            seo +
            '<div class="prev-group"><div class="prev-group-title">' + esc(L.appears_on) + '</div>' +
            '<div id="catalog_pages_list" data-for="' + esc(itemKey(item)) + '"></div></div>' +
            '<div class="d-grid gap-3 mt-5">' +
            '<a class="btn btn-sm btn-outline theme-secondary" href="' + esc(item.edit_url) + '&send_to=' + encodeURIComponent(currentSendTo()) + '">' +
            '<span class="bi bi-pencil me-1"></span>' + esc(L.edit) + '</a></div>';

        if (item.seo && item.seo.scored) {
            queueSeoDetail(item.kind, item.id);
        }

        pane.querySelectorAll('[data-catalog-jump]').forEach(function (element) {
            element.addEventListener('click', function (event) {
                event.preventDefault();
                state.allFilter = '';
                load(parseInt(element.getAttribute('data-catalog-jump'), 10) || 0, highlightTree);
            });
        });

        loadCatalogPages(item, document.getElementById('catalog_pages_list'));
    }

    // ── Quick look ──────────────────────────────────────────────────────
    //
    // The preview panel is a description; this is the thing itself, as large
    // as the screen will draw it, with the folder still underneath so the
    // arrow keys can walk it. Space opens it and Space closes it -- the same
    // key twice, because that is how every file manager that has one works.

    var quickLookItem = null;
    var quickLookReturnFocus = null;
    var quickLookHead = null;

    function quickLookable(item) {

        if ((!item) || item.backup || item.short_link) { return false; }

        // Looking at an ERP document is opening it, so it is offered only on
        // a PDF, one at a time, when asked for.
        if (item.erp) { return ((item.kind === 'file') && ((item.type === 'pdf') || !!item.picture) && !!item.url); }

        return ((item.kind === 'file') || (item.kind === 'page') || (item.kind === 'product') || (item.kind === 'group'));
    }

    function quickLookMediaHtml(item) {

        if ((item.kind === 'product') || (item.kind === 'group')) {

            return item.image_name
                ? ('<img draggable="false" src="' + esc(item.image_url) + '" alt="" />')
                : ('<div class="text-center empty-note"><i class="bi ' + ((item.kind === 'group') ? 'bi-boxes' : 'bi-box2-heart') + ' pg-display-1 d-block mb-3"></i>' + esc(L.no_preview) + '</div>');
        }

        if (item.kind === 'page') { return '<iframe loading="lazy" src="' + esc(pagePreviewUrl(item.url)) + '" title="' + esc(item.name) + '" referrerpolicy="no-referrer"></iframe>'; }
        // A file in the Recycle Bin this person may not open asks for nothing.
        if (item.closed) {
            return '<div class="text-center empty-note"><i class="bi bi-lock pg-display-1 d-block mb-3" aria-hidden="true"></i>' + esc(L.file_closed) + '</div>';
        }
        // An ERP picture has no thumbnail sizes; the kept file is shown as is.
        if (item.erp && item.picture) { return '<img draggable="false" src="' + esc(item.url) + '" alt="" />'; }
        if (item.is_image) { return '<img draggable="false" src="' + esc(imageUrl(item)) + '" alt="" />'; }
        if (item.type === 'pdf') { return '<iframe loading="lazy" src="' + esc(item.url) + '" title="' + esc(item.name) + '"></iframe>'; }
        if (isOfficePreviewType(item.type) && !item.erp) { return '<div class="office-view" id="quicklook_office"></div>'; }
        if (PREVIEW_VIDEO_TYPES.indexOf(item.type) !== -1) { return '<video controls autoplay preload="metadata" src="' + esc(item.url) + '"></video>'; }
        if (PREVIEW_AUDIO_TYPES.indexOf(item.type) !== -1) { return '<audio controls autoplay preload="metadata" src="' + esc(item.url) + '" style="width:min(32rem,80vw);"></audio>'; }

        return '<div class="text-center empty-note"><i class="bi ' + (FILETYPE_ICONS[item.type] || 'bi-file-earmark') +
            ' pg-display-1 d-block mb-3"></i>' + esc(L.no_preview) + '</div>';
    }

    function quickLookMeta(item) {

        if (item.erp) {
            return [erpTypeLabel(item), item.account_title || item.recipient || '', item.total_label || item.balance_label || '']
                .filter(function (part) { return part !== ''; }).join(' · ');
        }

        if (item.kind === 'product') { return moneyLabel(item.price); }
        if (item.kind === 'group') { return fmt(L.catalog_counts, [item.counts.groups, item.counts.products_deep]); }

        if (item.kind === 'file') {
            return (item.size_label || '') + ((item.is_image && (item.image_width > 0))
                ? (' · ' + item.image_width + ' × ' + item.image_height + ' px') : '');
        }

        return itemTypeLabel(item);
    }

    // The tile of what Quick Look shows: the file window's icon and tone
    // for a file, the listing's glyph for a page, a product or a group.
    function quickLookKind(item) {

        if (item.kind === 'page') { return { icon: item.home ? 'bi-house-door-fill' : (item.draft ? 'bi-window-dash' : 'bi-window-fullscreen'), tone: 'blue' }; }
        if (item.kind === 'product') { return { icon: 'bi-box2-heart', tone: 'teal' }; }
        if (item.kind === 'group') { return { icon: isVariantSet(item) ? 'bi-collection-fill' : 'bi-boxes', tone: 'teal' }; }
        if (item.erp) { return { icon: (item.type === 'pdf') ? 'bi-filetype-pdf' : 'bi-file-earmark-image', tone: 'rose' }; }

        var kind = item.is_image ? 'image' : ((item.type === 'pdf') ? 'pdf'
            : ((PREVIEW_VIDEO_TYPES.indexOf(item.type) !== -1) ? 'video' : ((PREVIEW_AUDIO_TYPES.indexOf(item.type) !== -1) ? 'audio' : '')));

        return { icon: FILETYPE_ICONS[item.type] || 'bi-file-earmark', tone: fileEditTone(item, kind) };
    }

    // A file fetched by the browser as a download, from the head's button.
    function quickLookDownload(url, name) {

        var link = document.createElement('a');

        link.href = url;
        link.setAttribute('download', name || '');
        link.rel = 'noopener';
        document.body.appendChild(link);
        link.click();
        link.remove();
    }

    // Quick Look's head (pgDocHead), drawn again for each item: the tile,
    // the name, the meta; Download; the edit door, quiet (the file window,
    // a product's or group's screen, an ERP document's screen); in the menu
    // Open in new tab, Copy address and, under 1024 px, Details; Close.
    // Editing goes through the same door the panel and the menu use, so
    // there is one file window rather than a second one that drifts.
    function drawQuickLookHead(item) {

        if (quickLookHead) { quickLookHead.destroy(); quickLookHead = null; }

        var host = document.getElementById('quicklook_head');

        document.getElementById('quicklook_name').textContent = item.name || '';

        if (!window.pgDocHead || !host) { return; }

        var tile = quickLookKind(item);
        var download = null;
        var main = null;
        var menu = { own: [] };

        if (item.erp) {
            if (item.download_url) { download = { onClick: function () { quickLookDownload(item.download_url, item.name); } }; }
            if (item.edit_url) {
                main = { label: erpGotoLabel(item), icon: erpGotoIcon(item), style: 'quiet', onClick: function () { window.location.href = item.edit_url; } };
            }
        } else if ((item.kind === 'file') && item.can_edit && !item.closed) {
            download = { onClick: function () { if (!sayAddressRefused(item)) { quickLookDownload(originalUrl(item.url), item.name); } } };
            main = { label: L.edit, icon: 'bi-pencil-square', style: 'quiet', onClick: function () {
                var editing = quickLookItem;
                closeQuickLook();
                if (editing) { openFileEditor(editing); }
            } };
        } else if ((item.kind === 'product') || (item.kind === 'group')) {
            main = { label: L.edit, icon: 'bi-pencil-square', style: 'quiet', onClick: function () {
                window.location.href = item.edit_url + '&send_to=' + encodeURIComponent(currentSendTo());
            } };
        }

        if (item.url && !item.closed) {
            menu.open = { label: L.open_in_new_tab, onClick: function () { if (!sayAddressRefused(item)) { window.open(item.url, '_blank', 'noopener'); } } };
        }

        if (((item.kind === 'file') || (item.kind === 'page')) && !item.erp) {
            menu.copyLink = { label: L.copy_address, onClick: function () { copyAddresses([item], 'full'); } };
        }

        // Below 1024 px the preview panel is a sheet opened on request.
        if (detailsSheetWidth()) {
            menu.own.push({ icon: 'bi-info-circle', label: L.details, onClick: function () { openDetailsSheet(item); } });
        }

        quickLookHead = window.pgDocHead.build({
            kind: { icon: tile.icon, tone: tile.tone, label: itemTypeLabel(item) },
            name: item.name || '',
            meta: quickLookMeta(item),
            download: download,
            main: main,
            menu: menu,
            close: { label: L.close, onClick: function () { closeQuickLook(); } }
        });

        var close = quickLookHead.root.querySelector('.pg-doc-head-close');

        if (close) { close.id = 'quicklook_close'; }

        host.appendChild(quickLookHead.root);
    }

    // Close takes the focus when the overlay opens and when stepping left
    // the focused control disabled. Under 640 px the head hides Close and
    // draws Back in its place, which takes it then.
    function focusQuickLookClose() {

        var close = document.getElementById('quicklook_close');

        if (close && !close.getClientRects().length) {
            close = document.querySelector('#explorer_quicklook .pg-doc-head-back');
        }

        if (close) { close.focus({ preventScroll: true }); }
    }

    function renderQuickLook() {

        var item = quickLookItem;

        if (!item) { return; }

        document.getElementById('quicklook_media').innerHTML = quickLookMediaHtml(item);

        if (document.getElementById('quicklook_office')) {
            loadOfficePreview(document.getElementById('quicklook_office'), item.id);
        }

        // A picture is asked whether it is a canvas of several scenes, with
        // the preview's view rights; then its scenes show as Slides.
        if ((item.kind === 'file') && item.is_image && !item.erp && (String(item.type || '').toLowerCase() === 'png') && window.pgImageEditor) {
            api({ type: 'explorer_office_preview', id: item.id, canvas: 1 }, function (response) {

                if ((quickLookItem !== item) || !response || (response.status !== 'success') || !response.canvas_doc) { return; }

                loadCanvasSlides(document.getElementById('quicklook_media'), response.canvas_doc, response.can_edit ? function () {
                    closeQuickLook();
                    openImageEditorFor(item);
                } : null, function () {
                    return quickLookItem === item;
                });
            });
        }

        drawQuickLookHead(item);

        var at = state.ordered.indexOf(item);

        document.getElementById('quicklook_prev').disabled = (at <= 0);
        document.getElementById('quicklook_next').disabled = ((at < 0) || (at >= (state.ordered.length - 1)));

        // Stepping to the first or last item disables the button that did it
        // and the browser drops its focus on the page behind; Close takes it.
        var overlay = document.getElementById('explorer_quicklook');

        if (!overlay.contains(document.activeElement) || document.activeElement.disabled) {
            focusQuickLookClose();
        }
    }

    function openQuickLook(item) {

        if (!quickLookable(item)) { return; }

        if (!quickLookIsOpen()) { quickLookReturnFocus = document.activeElement; }

        quickLookItem = item;
        document.getElementById('explorer_quicklook').classList.remove('d-none');
        renderQuickLook();
        focusQuickLookClose();
    }

    function closeQuickLook() {

        var wasOpen = quickLookIsOpen();

        quickLookItem = null;

        // Emptied rather than just hidden: a video left in the markup keeps
        // playing behind a screen nobody can see.
        document.getElementById('quicklook_media').innerHTML = '';
        document.getElementById('explorer_quicklook').classList.add('d-none');

        if (quickLookHead) { quickLookHead.destroy(); quickLookHead = null; }

        if (wasOpen) { restoreFocus(quickLookReturnFocus); }
        quickLookReturnFocus = null;
    }

    // Tab and Shift+Tab walk the overlay's own controls and wrap: the page
    // behind it is covered and aria-modal.
    function trapQuickLookTab(event) {

        var overlay = document.getElementById('explorer_quicklook');
        // The PDF and page frames and the Office preview's scrolling boxes and
        // cells take part; a roving tabindex's inactive members (-1) do not.
        var controls = Array.prototype.filter.call(overlay.querySelectorAll('button, a[href], video[controls], audio[controls], iframe, [tabindex]'), function (element) {
            return !element.disabled && (element.offsetParent !== null) && (element.getAttribute('tabindex') !== '-1') && (element !== overlay);
        });

        event.preventDefault();

        if (controls.length === 0) { return; }

        var at = controls.indexOf(document.activeElement);
        var next = event.shiftKey
            ? ((at <= 0) ? controls.length - 1 : at - 1)
            : (((at < 0) || (at >= controls.length - 1)) ? 0 : at + 1);

        controls[next].focus();
    }

    // Focus goes back to what had it when an overlay opened. Nothing focused
    // then (the listing has no focusable rows) means the page itself, where
    // the shortcuts listen.
    function restoreFocus(element) {

        if (element && (element !== document.body) && document.body.contains(element) && (element.offsetParent !== null) && !element.disabled) {
            element.focus({ preventScroll: true });
            return;
        }

        if (document.activeElement && (document.activeElement !== document.body) && document.activeElement.blur) {
            document.activeElement.blur();
        }
    }

    // ── Details sheet (narrow screens) ──────────────────────────────────
    //
    // Below 1024 px the preview panel has no room beside the grid. The same
    // panel, filled by renderPreview(), then opens over the right-hand side
    // on request and closes with its button, the backdrop or Escape.
    var detailsSheetReturnFocus = null;

    function detailsSheetWidth() {
        return !!(window.matchMedia && window.matchMedia('(max-width: 1023.98px)').matches);
    }

    function detailsSheetIsOpen() {
        return document.getElementById('explorer_app').classList.contains('details-sheet-open');
    }

    function openDetailsSheet(item) {
        if (!item) { return; }

        if (quickLookIsOpen()) { closeQuickLook(); }

        detailsSheetReturnFocus = document.activeElement;
        setSelection([item], item);
        document.getElementById('explorer_app').classList.add('details-sheet-open');
        document.getElementById('explorer_details_close').focus({ preventScroll: true });
    }

    function closeDetailsSheet() {
        if (!detailsSheetIsOpen()) { return; }

        document.getElementById('explorer_app').classList.remove('details-sheet-open');
        restoreFocus(detailsSheetReturnFocus);
        detailsSheetReturnFocus = null;
    }

    function quickLookIsOpen() {
        return !document.getElementById('explorer_quicklook').classList.contains('d-none');
    }

    // Walking the folder from inside the overlay. The selection follows, so
    // closing it leaves the operator standing on what they were looking at.
    function stepQuickLook(delta) {

        if (!quickLookItem) { return; }

        var at = state.ordered.indexOf(quickLookItem);

        if (at < 0) { return; }

        for (var next = at + delta; (next >= 0) && (next < state.ordered.length); next += delta) {

            if (!quickLookable(state.ordered[next])) { continue; }

            moveCursorTo(next, false);
            quickLookItem = state.ordered[next];
            renderQuickLook();
            return;
        }
    }

    // ── Where a file or a page is used ──────────────────────────────────
    //
    // The answer is drawn where the question was asked -- in the panel, under
    // the item it is about -- rather than in a window that has to be closed
    // again before the operator can act on what it said.
    function loadFileUsage(item, container) {

        if (!container) { return; }

        container.innerHTML = '<div class="text-center small fg-secondary py-3">' +
            '<span class="spinner-border spinner-border-sm me-3"></span>' + esc(L.where_used_looking) + '</div>';

        var request = (item.kind === 'page')
            ? { type: 'explorer_page_usage', page_id: item.id }
            : { type: 'explorer_file_usage', file_id: item.id };

        api(request, function (response) {

            // The panel may have moved on to another file while this was out.
            if (!container.isConnected) { return; }

            if (response.status !== 'success') {
                container.innerHTML = '<div class="small fg-danger">' + esc(response.message || L.request_failed) + '</div>';
                return;
            }

            if (!response.total) {
                container.innerHTML = '<div class="small fg-secondary"><i class="bi bi-check2 me-1"></i>' + esc((item.kind === 'page') ? L.where_used_none_page : L.where_used_none) + '</div>';
                return;
            }

            container.innerHTML = fileUsageHtml(response, true);
        });
    }

    // What "Where is it used?" found, as the panel and the question before a
    // rename draw it; linked: whether a name leads to its screen.
    function fileUsageHtml(response, linked) {
        var html = '<div class="prev-group-title mb-1">' + esc(fmt(L.where_used_count, [response.total])) + '</div>';

        (response.groups || []).forEach(function (group) {

            html += '<div class="prev-group-title" style="margin-top:.5rem;">' + esc(group.label) + '</div>';

            (group.items || []).forEach(function (entry) {

                // Not everything found has a screen of its own: a shared
                // component is edited inside whichever design uses it, and
                // a setting is a value rather than a record. Those are
                // named without a link rather than given one that goes
                // nowhere.
                var label = esc(entry.name) + (entry.note ? (' <span class="fg-secondary">· ' + esc(entry.note) + '</span>') : '');

                html += '<div class="prev-row text-truncate">' +
                    ((linked && entry.url) ? ('<a href="' + esc(entry.url) + '">' + label + '</a>') : label) +
                    '</div>';
            });
        });

        if (response.truncated) {
            html += '<div class="form-text mt-1">' + esc(L.where_used_more) + '</div>';
        }

        return html;
    }

    function renderPreview(item) {
        // While a drag is in flight the pane must not change: injecting an
        // iframe or image mid-drag stalls the renderer on some machines.
        if (dragPreviewHold) { return; }

        var pane = document.getElementById('explorer_preview_pane');

        if (!item) {
            pane.innerHTML = '<div class="text-center empty-note my-12"><span class="bi bi-eye fs-4xl d-block mb-3"></span>' + esc(L.preview) + '</div>';
            return;
        }

        if ((item.kind === 'group') || (item.kind === 'product')) {
            renderCatalogPreview(item, pane);
            return;
        }

        // A short link has nothing to preview -- it is an address, not a thing
        // with content. What is worth showing is where it lands, and the two
        // ways of getting there: follow it, or open the screen that changes it.
        if (item.short_link) {

            var shortLinkRows =
                '<tr><th>' + esc(L.name) + '</th><td class="text-break">' + esc(item.name) + '</td></tr>' +
                '<tr><th>' + esc(L.destination_type) + '</th><td>' + esc(shortLinkTypeLabel(item.destination_type)) + '</td></tr>' +
                '<tr><th>' + esc(L.destination) + '</th><td class="text-break">' + esc(item.destination || '') + '</td></tr>' +
                // The answer visitors get, when it is a redirect.
                (item.answer ? ('<tr><th>' + esc(L.link_answer) + '</th><td>' + esc(item.answer) + '</td></tr>') : '') +
                (item.tracking_code ? ('<tr><th>' + esc(L.tracking_code) + '</th><td><code>' + esc(item.tracking_code) + '</code></td></tr>') : '') +
                (item.link_note ? ('<tr><th>' + esc(L.link_state) + '</th><td>' + esc(item.link_note) + '</td></tr>') : '') +
                ((item.link_mode && item.link_mode !== 'permanent') ? ('<tr><th>' + esc(L.link_uses) + '</th><td>' + esc(String(item.use_count || 0)) + '</td></tr>') : '') +
                (item.modified ? ('<tr><th>' + esc(L.last_modified) + '</th><td>' + item.modified + modifiedByHtml(item) + '</td></tr>') : '');

            // In the bin the link answers nobody and its record is closed to
            // editing: the panel offers what the bin's menu offers.
            if (insideBin()) {
                pane.innerHTML =
                    '<div class="text-center my-5">' + shortLinkIconHtml(item, true) + '</div>' +
                    binActionsHtml() +
                    '<table class="table table-sm"><tbody>' + binRowsHtml(item) + shortLinkRows + '</tbody></table>';
                bindBinActions(pane);
                return;
            }

            pane.innerHTML =
                '<div class="text-center my-5">' + shortLinkIconHtml(item, true) + '</div>' +
                '<div class="text-center mb-5">' + (item.url ? ('<a class="btn btn-sm btn-outline theme-primary" href="' + esc(item.url) + '" target="_blank" rel="noopener">' +
                    '<span class="bi bi-box-arrow-up-right me-1"></span>' + esc(L.visit) + '</a> ') : '') +
                    '<button type="button" class="btn btn-sm btn-outline theme-secondary" data-role="short-link-edit">' +
                    '<span class="bi bi-pencil me-1"></span>' + esc(L.edit) + '</button></div>' +
                '<table class="table table-sm"><tbody>' + shortLinkRows + '</tbody></table>';

            var shortLinkEditButton = pane.querySelector('[data-role="short-link-edit"]');

            if (shortLinkEditButton) {
                shortLinkEditButton.addEventListener('click', function () { openShortLinkWizard(item); });
            }

            return;
        }

        if (item.erp) {
            renderErpPreview(item, pane);
            return;
        }

        var media = '';

        if (item.backup) {
            media = (item.kind === 'folder')
                ? ('<div class="text-center my-5"><span class="bi bi-folder-fill pg-display-4 fg-warning"></span></div>')
                : ('<div class="text-center my-5"><span class="bi bi-file-earmark-zip pg-display-4 d-block mb-3"></span>' +
                    '<a class="btn btn-sm btn-outline theme-primary" href="' + esc(backupDownloadUrl(item.path)) + '"><span class="bi bi-download me-1"></span>' + esc(L.download) + '</a></div>');

        } else if (item.kind === 'page') {
            media = '<iframe loading="lazy" src="' + esc(pagePreviewUrl(item.url)) + '" title="' + esc(item.name) + '" referrerpolicy="no-referrer"></iframe>';
        } else if (item.closed) {
            media = '<div class="text-center empty-note my-5"><span class="bi bi-lock fs-4xl d-block mb-3" aria-hidden="true"></span>' + esc(L.file_closed) + '</div>';
        } else if (item.kind === 'file' && item.is_image) {
            media = '<a href="' + esc(imageUrl(item)) + '" target="_blank" draggable="false" aria-label="' + esc(L.open_in_new_tab + ': ' + item.name) + '"><img class="preview-media" draggable="false" src="' + esc(imageUrl(item)) + '" alt="" /></a>';
        } else if (item.kind === 'file' && item.type === 'pdf') {
            media = '<iframe loading="lazy" src="' + esc(item.url) + '" title="' + esc(item.name) + '"></iframe>';
        } else if (item.kind === 'file' && isOfficePreviewType(item.type)) {
            // A Word or Excel file (and the other kinds Quick Look reads on
            // the server) is drawn by the same view, filled once the pane
            // stands (loadOfficePreview() below).
            media = '<div class="office-view preview-office" data-role="preview-office"></div>';
        } else if (item.kind === 'file' && PREVIEW_VIDEO_TYPES.indexOf(item.type) !== -1) {
            media = '<video controls preload="metadata" style="width:100%;border-radius:.6rem;" src="' + esc(item.url) + '"></video>';
        } else if (item.kind === 'file' && PREVIEW_AUDIO_TYPES.indexOf(item.type) !== -1) {
            media = '<audio controls preload="metadata" style="width:100%;" src="' + esc(item.url) + '"></audio>';
        } else if (item.kind === 'folder') {
            media = '<div class="text-center my-5"><span class="bi bi-folder-fill pg-display-4 ' + item.access_control_type + '"></span></div>';
        } else {
            media = '<div class="text-center empty-note my-5"><span class="bi ' + (FILETYPE_ICONS[item.type] || 'bi-file-earmark') + ' fs-4xl d-block mb-3"></span>' + esc(L.no_preview) + '</div>';
        }

        var rows = '';
        // In the bin the rows that describe the item on the site (its
        // address, the bin's access, live status, sitemap, search) mean
        // nothing; what the bin keeps (when, who, where it goes back) is said.
        var binned = insideBin() && !item.backup;

        rows += '<tr><th>' + esc(L.name) + '</th><td class="text-break">' + esc(item.name) + '</td></tr>';
        rows += '<tr><th>' + esc(L.type) + '</th><td>' + esc(itemTypeLabel(item)) + '</td></tr>';

        if (binned) { rows += binRowsHtml(item); }

        if (item.kind === 'file') {
            rows += '<tr><th>' + esc(L.size) + '</th><td>' + esc(item.size_label || '') + '</td></tr>';
            if (item.is_image && item.image_width > 0) {
                rows += '<tr><th>' + esc(L.dimensions) + '</th><td>' + item.image_width + ' × ' + item.image_height + ' px</td></tr>';
            }
            // A video's facts, once its first frame has read them.
            if (item.length_label) {
                rows += '<tr><th>' + esc(L.video_length) + '</th><td>' + esc(item.length_label) + '</td></tr>';
            }
            if (item.video_width > 0) {
                rows += '<tr><th>' + esc(L.video_pixels) + '</th><td>' + item.video_width + ' × ' + item.video_height + ' px</td></tr>';
            }
            if (item.description) {
                rows += '<tr><th>' + esc(L.description) + '</th><td class="text-break">' + esc(item.description) + '</td></tr>';
            }
            if (item.artifact) {
                rows += '<tr><th>' + esc(L.artifact_made) + '</th><td>' + esc(L.artifact_kinds[item.artifact]) + ' · ' +
                    esc(fmt(L.artifact_versions, [item.artifact_versions])) + '</td></tr>';
            }
        }

        if (item.kind === 'folder' && !item.backup) {
            rows += '<tr><th>' + esc(L.size) + '</th><td>' + esc(fmt(L.counts_label, [item.counts.folders, item.counts.pages, item.counts.files])) + '</td></tr>';

            // Everything under it, at any depth: what a delete, a move or an
            // access change would touch.
            if (item.counts.total) {
                var total = item.counts.total;
                rows += '<tr><th>' + esc(L.folder_total) + '</th><td>' + esc(fmt(L.counts_label, [total.folders, total.pages, total.files])) +
                    (item.size_label ? ' · ' + esc(item.size_label) : '') + '</td></tr>';
            }

            // Who holds a right on the folder itself, with the drawer that
            // lists and changes them.
            if ((typeof item.counts.rights_users === 'number') && ((item.counts.rights_users > 0) || (item.access_control_type === 'private') || (item.access_control_type === 'membership'))) {
                rows += '<tr><th>' + esc(L.access_user_rights) + '</th><td>' + esc(fmt(L.rights_users_count, [item.counts.rights_users || 0])) +
                    (item.can_edit ? ' · <a href="#" draggable="false" class="pg-link-secondary" data-role="open-access">' + esc(L.access_permissions) + '</a>' : '') + '</td></tr>';
            }
        }

        if (item.backup) {
            // One location row, the folders down to the entry; its own name
            // is the Name row. A folder gets the bytes its files take.
            if ((item.kind === 'folder') && item.size_label) {
                rows += '<tr><th>' + esc(L.size) + '</th><td>' + esc(item.size_label) + '</td></tr>';
            }
            if (item.backup_note) {
                rows += '<tr><th>' + esc(L.backup_kind) + '</th><td>' + esc(item.backup_note) + '</td></tr>';
            }
            rows += '<tr><th>' + esc(L.location) + '</th><td class="text-break">' + esc(item.location || '') + '</td></tr>';
            rows += '<tr><th>' + esc(L.permissions) + '</th><td><code>' + esc(item.permissions || '') + '</code></td></tr>';
        }

        if (item.kind === 'file') {
            if (item.design) {
                rows += '<tr><th>' + esc(L.design_file) + '</th><td>' + esc(L.yes) + '</td></tr>';
            }
            // The devices it is activated for; the bin refuses such a file.
            if (item.live_theme) {
                rows += '<tr><th>' + esc(L.live_theme) + '</th><td>' + (state.caps.is_designer
                    ? '<a href="view_themes.php" draggable="false" class="pg-link-secondary">' + esc(item.live_theme) + '</a>'
                    : esc(item.live_theme)) + '</td></tr>';
            }
            if (item.is_image) {
                rows += '<tr><th>' + esc(L.optimized) + '</th><td>' + (item.optimized
                    ? '<span class="bi bi-check2-circle fg-success me-1"></span>' + esc(L.yes)
                    : esc(L.no)) + '</td></tr>';
            }
            if (item.attachment) {
                rows += '<tr><th>' + esc(L.form_attachment) + '</th><td>' + esc(L.yes) +
                    '<div class="form-text mt-0">' + esc(L.form_attachment_hint) + '</div></td></tr>';
            }
        }

        // The folder a page or file lives in, one click away: the flat views
        // (Pages, Files) list them without their folders.
        if (((item.kind === 'file') || (item.kind === 'page')) && item.folder_name && !item.short_link && !binned && !item.backup) {
            rows += '<tr><th>' + esc(L.folder) + '</th><td><a href="#" draggable="false" class="pg-link-secondary" data-role="open-folder">' +
                '<span class="bi bi-folder me-1 ' + esc(item.access_control_type || '') + '"></span>' + esc(item.folder_name) + '</a></td></tr>';
        }

        if ((item.kind === 'page') && item.home && !item.backup) {
            rows += '<tr><th>' + esc(L.home_page) + '</th><td><span class="bi bi-house-door me-1"></span>' + esc(L.yes) + '</td></tr>';
        }

        if (((item.kind === 'file') || (item.kind === 'page')) && item.url && !item.backup && !item.short_link && !binned) {
            var refusedText = itemAddressRefused(item);
            rows += '<tr><th>' + esc(L.address) + '</th><td>' + (refusedText
                ? '<span class="small" data-role="address-refused">' + esc(refusedText) + '</span>'
                : '<code class="text-break user-select-all small">' + esc(fullAddress(item.url)) + '</code>') + '</td></tr>';
        }

        if (!item.backup && !binned) {
            rows += '<tr><th>' + esc(L.access_control) + '</th><td><span class="' + item.access_control_type + '"><span class="bi ' + item.access_icon + ' me-1"></span>' + esc(accessLabel(item.access_control_type)) + '</span></td></tr>';
        }

        // Folder and page details: styles, order and archive state, the way
        // the edit screens report them but without leaving the manager.
        if (((item.kind === 'folder') || (item.kind === 'page')) && !item.backup) {
            if (item.kind === 'folder') {
                rows += '<tr><th>' + esc(L.sorting) + '</th><td>' + esc(String(item.order)) + '</td></tr>';
            }

            if (!binned) {
                rows += '<tr><th>' + esc(L.archive) + '</th><td>' + esc(item.archived ? L.yes : L.no) + '</td></tr>';
            }
            rows += '<tr><th>' + esc(L.desktop_style) + '</th><td>' + styleCellHtml(item.style_desktop) + '</td></tr>';
            rows += '<tr><th>' + esc(L.mobile_style) + '</th><td>' + styleCellHtml(item.style_mobile) + '</td></tr>';
        }

        if ((item.kind === 'page') && !item.backup && !binned) {
            // A page in an archived folder answers visitors with 410 (gone),
            // draft or not: get_page.php closes it before anything else.
            rows += '<tr><th>' + esc(L.status) + '</th><td>' + (item.archived
                ? '<span class="badge rounded-pill theme-secondary"><span class="bi bi-archive me-1"></span>' + esc(L.archived_status) + '</span>'
                : (item.draft
                    ? '<span class="badge rounded-pill theme-warning" title="' + esc(L.draft_hint) + '"><span class="bi bi-eye-slash me-1"></span>' + esc(L.draft_status) + '</span>'
                    : esc(L.live_on_site))) + '</td></tr>';
            // Without an SEO section the figure stays here; with one it is
            // written there, beside the score it is made of.
            if (!item.seo) {
                rows += '<tr><th>' + esc(L.impact) + '</th><td>' + impactCellHtml(item) + '</td></tr>';
            }
            // Both settings are kept but do nothing while the folder is archived.
            var archivedNote = item.archived ? ('<div class="form-text mt-0">' + esc(L.archived_no_effect) + '</div>') : '';
            rows += '<tr><th>' + esc(L.sitemap_label) + '</th><td>' + esc(item.sitemap ? L.yes : L.no) + (item.sitemap ? archivedNote : '') + '</td></tr>';
            rows += '<tr><th>' + esc(L.searchable_label) + '</th><td>' + esc(item.searchable ? L.yes : L.no) + (item.searchable ? archivedNote : '') + '</td></tr>';
            rows += '<tr><th>' + esc(L.comments_label) + '</th><td>' + esc(item.comments ? L.yes : L.no) + '</td></tr>';
        }

        if (item.modified) {
            rows += '<tr><th>' + esc(L.last_modified) + '</th><td>' + (item.modified_exact ? esc(item.modified_exact) + ' · ' : '') + (item.modified || '') + modifiedByHtml(item) + '</td></tr>';
        }

        var seoSection = '';

        if (item.kind === 'page' && item.seo) {
            var chip = seoChipHtml(item, 34);
            var flagNotes = (item.seo.scored && item.seo.labels && item.seo.labels.length > 0)
                ? '<div class="form-text mt-0 mb-3">' + esc(item.seo.labels.join(' · ')) + '</div>' : '';

            seoSection =
                '<h6 class="text-uppercase fg-secondary fw-bold mt-5" style="font-size:.72rem;letter-spacing:.05em;">' + esc(L.seo_detail) + '</h6>' +
                '<div class="d-flex align-items-center gap-3 mb-1">' + chip +
                (item.seo.scored ? '<span class="small fg-secondary">' + esc(L.seo_score_label) + ': ' + item.seo.score + '/100</span>'
                    : '<span class="small fg-secondary">' + esc(L.seo_not_ready) + '</span>') +
                '</div>' + flagNotes +
                '<div class="small mb-3"><span class="fg-secondary">' + esc(L.impact) + ':</span> ' + impactCellHtml(item, true) +
                '<div class="form-text mt-0">' + esc(L.impact_hint) + '</div></div>' +
                '<div id="preview_seo_detail"><div class="text-center my-3"><span class="spinner-border spinner-border-sm fg-secondary"></span></div></div>';
        }

        // The file window, from here as well as from the menu and the double
        // click -- the panel is where somebody is looking when they decide
        // the description is wrong.
        var editButton = ((item.kind === 'file') && item.can_edit && !item.backup && !item.short_link && !binned)
            ? '<div class="d-grid mb-5"><button type="button" class="btn btn-sm btn-outline theme-secondary" data-role="file-edit">' +
                '<span class="bi bi-pencil-square me-1"></span>' + esc(L.edit) + '</button></div>'
            : '';

        // The three things somebody does with what they are looking at, next
        // to the thing itself. The panel is where the decision is made, and
        // until now the only way to act on it was to go back and right-click
        // the tile.
        var quickTools = '';

        if (binned) {
            // The park address a binned item has stops working on restore.
            quickTools = binActionsHtml();
        } else if (((item.kind === 'file') || (item.kind === 'page')) && !item.backup && !item.short_link && !itemAddressRefused(item)) {

            quickTools =
                '<div class="btn-group btn-group-sm w-100 mb-5">' +
                '<button type="button" class="btn btn-outline theme-secondary no-popover" data-role="copy-address" title="' + esc(L.copy_address) + '"><i class="bi bi-link-45deg"></i></button>' +
                (((item.kind === 'file') && !item.closed)
                    ? ('<a class="btn btn-outline theme-secondary no-popover" href="' + esc(originalUrl(item.url)) + '" download title="' + esc(L.download) + '"><i class="bi bi-download"></i></a>')
                    : '') +
                (item.closed ? '' : ('<a class="btn btn-outline theme-secondary no-popover" href="' + esc(item.url) + '" target="_blank" rel="noopener" title="' + esc(L.open_in_new_tab) + '"><i class="bi bi-box-arrow-up-right"></i></a>')) +
                '</div>';
        }

        // "Can I delete this?" -- the question the panel could not answer, and
        // the way it was answered instead was by deleting the file and waiting
        // to see what broke. Behind a button rather than loaded with the panel:
        // it walks several text columns without an index, which is fine for a
        // press and would not be for every click on a grid.
        var usageBlock = (((item.kind === 'file') || (item.kind === 'page')) && !item.backup && !item.short_link)
            ? ('<div id="preview_usage" class="mb-5"><button type="button" class="btn btn-sm btn-outline theme-secondary w-100 no-popover" data-role="where-used">' +
                '<i class="bi bi-diagram-3 me-1"></i>' + esc(L.where_used) + '</button></div>')
            : '';

        pane.innerHTML =
            '<div class="mb-3">' + media + '</div>' +
            quickTools +
            editButton +
            usageBlock +
            '<h6 class="text-uppercase fg-secondary fw-bold" style="font-size:.72rem;letter-spacing:.05em;">' + esc(L.details) + '</h6>' +
            '<table class="table table-sm"><tbody>' + rows + '</tbody></table>' +
            seoSection;

        askPageVisits();
        bindBinActions(pane);

        var fileEditButton = pane.querySelector('[data-role="file-edit"]');

        if (fileEditButton) {
            fileEditButton.addEventListener('click', function () { openFileEditor(item); });
        }

        var copyAddressButton = pane.querySelector('[data-role="copy-address"]');

        if (copyAddressButton) {
            copyAddressButton.addEventListener('click', function () { copyAddresses([item], 'full'); });
        }

        var accessLink = pane.querySelector('[data-role="open-access"]');

        if (accessLink) {
            accessLink.addEventListener('click', function (event) {
                event.preventDefault();
                openAccessPanel(item);
            });
        }

        var folderLink = pane.querySelector('[data-role="open-folder"]');

        if (folderLink) {
            folderLink.addEventListener('click', function (event) {
                event.preventDefault();
                exitAllFiles(item.folder_id);
            });
        }

        var usageButton = pane.querySelector('[data-role="where-used"]');

        if (usageButton) {
            usageButton.addEventListener('click', function () { loadFileUsage(item, pane.querySelector('#preview_usage')); });
        }

        var officeBox = pane.querySelector('[data-role="preview-office"]');

        if (officeBox) {
            loadOfficePreview(officeBox, item.id);
        }

        if (item.kind === 'page' && item.seo) {
            queueSeoDetail(item.kind, item.id);
        }
    }

    // The bin's own rows for an item in it: when and by whom it was deleted,
    // the folder a restore puts it back in and the days before the daily
    // purge removes it for good.
    function binRowsHtml(item) {

        var entry = state.binEntries[itemKey(item)];

        if (!entry) { return ''; }

        var html = '<tr><th>' + esc(L.bin_deleted) + '</th><td>' + esc(entry.deleted_exact || '') +
            (entry.deleted_by ? (' · ' + esc(fmt(L.bin_deleted_by, [entry.deleted_by]))) : '') + '</td></tr>';

        if (entry.origin_name) {
            html += '<tr><th>' + esc(L.bin_restores_to) + '</th><td class="text-break">' + esc(entry.origin_name) + '</td></tr>';
        }

        html += '<tr><th>' + esc(L.bin_purged_in) + '</th><td>' + esc(fmt(L.days_left, [entry.days_left])) + '</td></tr>';

        return html;
    }

    // Restore and Delete Permanently, the two actions the bin's menu offers.
    function binActionsHtml() {
        return '<div class="btn-group btn-group-sm w-100 mb-5">' +
            '<button type="button" class="btn btn-outline theme-secondary no-popover" data-role="bin-restore"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>' + esc(L.restore) + '</button>' +
            '<button type="button" class="btn btn-outline theme-danger no-popover" data-role="bin-delete"><i class="bi bi-x-octagon me-1" aria-hidden="true"></i>' + esc(L.delete_permanently) + '</button>' +
            '</div>';
    }

    // The panel shows the selected item, so both act on the selection.
    function bindBinActions(pane) {
        var restoreButton = pane.querySelector('[data-role="bin-restore"]');
        var deleteButton = pane.querySelector('[data-role="bin-delete"]');

        if (restoreButton) { restoreButton.addEventListener('click', function () { restoreSelection(); }); }
        if (deleteButton) { deleteButton.addEventListener('click', function () { permanentDeleteSelection(); }); }
    }

    function styleCellHtml(info) {
        if (!info) { return ''; }

        var name = info.name || L.default;

        return esc(name) + (info.inherited ? ' <span class="fg-secondary">(' + esc(L.inherited_style) + ')</span>' : '');
    }

    // " by <name>" beside a change: the editor's contact name, else the
    // username.
    function modifiedByHtml(item) {
        var who = item.editor || item.username || '';

        return who ? (' ' + fmt(L.modified_by, [esc(who)])) : '';
    }

    // The full address of a page or file, as text to read and copy; the
    // query a system page carries for the panel is left out.
    function fullAddress(url) {
        return window.location.origin + String(url || '').split('?')[0];
    }

    // The Impact figure the Pages screen shows: how much fixing this page
    // would matter, weighed by its last month of traffic. Null means "cannot
    // say" (never scored, or nobody visited) — printed as a dash, exactly
    // like pg_seo_render_impact().
    // inline: the views on the same line (list rows keep one height, the
    // panel says over which days they were counted).
    function impactCellHtml(item, inline) {
        if (item.kind !== 'page') { return ''; }

        // Asked for once it is drawn (askPageVisits()).
        if (item.visits_wait) {
            return '<span class="fg-secondary" data-visits-of="' + item.id + '"' + (inline ? ' data-inline' : '') + '>…</span>';
        }

        if (item.impact === null || item.impact === undefined) {
            return '<span class="fg-secondary">–</span>';
        }

        if (inline) {
            return '<span class="fw-semibold">' + item.impact + '</span>' +
                ' <span class="small fg-secondary">· ' + esc(fmt(L.views_in_window, [item.views, L.impact_window_days])) + '</span>';
        }

        return '<span class="fw-semibold">' + item.impact + '</span>' +
            ' <span class="small fg-secondary text-nowrap">· ' + esc(fmt(L.views_label, [item.views])) + '</span>';
    }

    // Sitemap / search / comments as three small marks, colored when on.
    function pageFeatureIcons(item) {
        if (item.kind !== 'page') { return ''; }

        function mark(icon, on, label) {
            return '<span class="bi ' + icon + ' mx-1 ' + (on ? 'fg-success' : 'fg-3') + '" title="' +
                esc(label + ': ' + (on ? L.yes : L.no)) + '"></span>';
        }

        return mark('bi-diagram-3', item.sitemap, L.sitemap_label) +
            mark('bi-search', item.searchable, L.searchable_label) +
            mark('bi-chat-dots', item.comments, L.comments_label);
    }

    // The full SEO checklist comes from the same fragment the list screens
    // open in their offcanvas. Fetching it recalculates the record, so the
    // request waits out quick selection changes and the answer is kept for
    // the rest of the visit.
    var seoDetailCache = {};
    var seoDetailTimer = null;

    // get_seo_analysis.php scores three kinds of record; the grid calls two of
    // them by different names.
    var SEO_RECORD_TYPES = { page: 'page', product: 'product', group: 'product_group' };

    function queueSeoDetail(kind, recordId) {

        if (seoDetailTimer) { window.clearTimeout(seoDetailTimer); seoDetailTimer = null; }

        var container = document.getElementById('preview_seo_detail');
        var recordType = SEO_RECORD_TYPES[kind];

        if ((!container) || (!recordType)) { return; }

        var cacheKey = kind + ':' + recordId;

        if (seoDetailCache[cacheKey]) {
            container.innerHTML = seoDetailCache[cacheKey];
            return;
        }

        seoDetailTimer = window.setTimeout(function () {
            seoDetailTimer = null;

            $.ajax({
                url: 'get_seo_analysis.php?type=' + recordType + '&id=' + recordId + '&fragment=checklist&token=' + encodeURIComponent(software_token),
                type: 'GET',
                dataType: 'html'
            }).done(function (html) {
                seoDetailCache[cacheKey] = html;

                // Only paint if this record is still the one being previewed.
                var target = document.getElementById('preview_seo_detail');
                var selected = selectedItems();

                if (target && selected.length === 1 && selected[0].kind === kind && String(selected[0].id) === String(recordId)) {
                    target.innerHTML = html;
                }
            }).fail(function () {
                var target = document.getElementById('preview_seo_detail');
                if (target) { target.innerHTML = '<div class="form-text">' + esc(L.request_failed) + '</div>'; }
            });
        }, 600);
    }

    // The checklist's own "refresh score" / "analyze HTML" buttons — the same
    // delegated handler the list screens emit (pg_seo_render_run_script),
    // repeated here because an injected fragment does not bring its script.
    document.addEventListener('click', function (event) {
        var trigger = event.target.closest('.pg-seo-run');

        if (!trigger) { return; }

        event.preventDefault();

        var wrap = trigger.closest('.pg_seo_panel_wrap');

        if (!wrap || trigger.disabled) { return; }

        var buttons = wrap.querySelectorAll('.pg-seo-run');
        Array.prototype.forEach.call(buttons, function (button) { button.disabled = true; });
        trigger.classList.add('disabled');

        var failed = wrap.querySelector('.pg-seo-run-failed');

        if (failed) { failed.remove(); }

        // A followed redirect is the sign-in page and a refusal is not the
        // checklist: neither is put in place of it.
        fetch(trigger.getAttribute('data-seo-url'), { credentials: 'same-origin' })
            .then(function (response) {
                if (!response.ok || response.redirected) { throw response; }
                return response.text();
            })
            .then(function (html) {
                // The stored copy is stale the moment a re-run lands.
                seoDetailCache = {};

                var holder = document.createElement('div');
                holder.innerHTML = html;
                var fresh = holder.querySelector('.pg_seo_panel_wrap');

                if (fresh) { wrap.replaceWith(fresh); } else { wrap.innerHTML = html; }
            })
            .catch(function (error) {
                Array.prototype.forEach.call(buttons, function (button) { button.disabled = false; });
                trigger.classList.remove('disabled');

                var alert = document.createElement('div');
                alert.className = 'alert theme-danger small mt-3 mb-0 pg-seo-run-failed';
                alert.setAttribute('role', 'alert');
                alert.textContent = (error && ((error.status === 401) || (error.status === 403) || error.redirected)) ? L.session_expired : L.request_failed;
                trigger.parentNode.appendChild(alert);
            });
    });

    // ── Context menu (content items, background, tree nodes) ────────────

    var menuElement = document.getElementById('explorer_menu');

    // What had the focus when the menu took it, so closing gives it back.
    var menuReturnFocus = null;
    var menuOpenedAt = 0;

    function hideMenu() {
        var hadFocus = menuElement.contains(document.activeElement);

        menuElement.style.display = 'none';

        if (hadFocus) { restoreFocus(menuReturnFocus); }
        menuReturnFocus = null;
    }

    function menuIsOpen() { return menuElement.style.display === 'block'; }

    // The entries of one level of the menu the keyboard can land on: the
    // enabled ones, in order. A submenu's entries are a level of their own.
    function menuEntries(list) {
        var entries = [];

        Array.prototype.forEach.call(list.children, function (li) {
            var entry = li.firstElementChild;

            if (entry && entry.classList.contains('menu-item') && !entry.classList.contains('disabled') && (entry.offsetParent !== null)) { entries.push(entry); }
        });

        return entries;
    }

    // Focus the entry at index (negative counts from the end); the menu
    // itself when the level has none, so the keys still reach menuKeydown().
    function focusMenuEntry(list, index) {
        var entries = menuEntries(list);

        if (entries.length === 0) { menuElement.focus({ preventScroll: true }); return; }

        entries[(index < 0) ? Math.max(0, entries.length + index) : Math.min(index, entries.length - 1)].focus({ preventScroll: true });
    }

    function openSubmenu(li) {
        menuElement.querySelectorAll('li.has-submenu.open').forEach(function (other) {
            if (other !== li) { other.classList.remove('open'); }
        });

        if (li.classList.contains('open')) { return; }

        li.classList.add('open');
        placeSubmenu(li);
    }

    // Keeps an open flyout inside the viewport: flipped left when it would
    // leave the right edge, lifted when it would run past the bottom (the
    // New submenu of a menu opened low in the window), never above the top.
    function placeSubmenu(li) {
        var flyout = li.querySelector('.pg-submenu');
        if (!flyout) { return; }

        li.classList.remove('submenu-left');
        flyout.style.top = '';

        var rect = flyout.getBoundingClientRect();
        if (rect.right > window.innerWidth - 8) { li.classList.add('submenu-left'); }

        var lift = Math.min(rect.bottom - (window.innerHeight - 8), rect.top - 8);
        if (lift > 0) { flyout.style.top = (flyout.offsetTop - lift) + 'px'; }
    }

    // The ContextMenu key and Shift+F10: the same menu a right click opens,
    // for the item under the listing cursor (else the one selected item,
    // else the folder itself), put where that item is on screen.
    function openMenuFromKeyboard() {
        var item = state.ordered[state.cursor] || null;

        if (!item) {
            var selected = selectedItems();
            if (selected.length === 1) { item = selected[0]; }
        }

        var element = null;

        if (item) {
            if (!state.selection[itemKey(item)]) { setSelection([item], item); }

            element = drawnElement(item);

            revealVertically(element);
        }

        var rect = (element || document.getElementById('explorer_content')).getBoundingClientRect();

        menuReturnFocus = document.activeElement;
        showMenu({
            clientX: Math.round(rect.left + Math.min(48, rect.width / 2)),
            clientY: Math.round(rect.top + Math.min(28, rect.height / 2))
        }, item);
        focusMenuEntry(menuElement, 0);
    }

    // The menu's keys, taken on the window in the capture phase: the menu is
    // a .menu, and Bootstrap's own capture handler for .menu would otherwise
    // reach them first and look for a toggle this menu does not have.
    function menuKeydown(event) {

        if (!menuIsOpen() || !menuElement.contains(event.target)) { return; }

        event.stopPropagation();

        var key = event.key;
        var entry = event.target.closest('.menu-item');
        var list = entry ? entry.parentElement.parentElement : menuElement;
        var entries = menuEntries(list);
        var at = entries.indexOf(entry);

        if (key === 'ArrowDown') { event.preventDefault(); focusMenuEntry(list, ((at < 0) || (at >= entries.length - 1)) ? 0 : at + 1); return; }
        if (key === 'ArrowUp') { event.preventDefault(); focusMenuEntry(list, (at <= 0) ? -1 : at - 1); return; }
        if (key === 'Home') { event.preventDefault(); focusMenuEntry(list, 0); return; }
        if (key === 'End') { event.preventDefault(); focusMenuEntry(list, -1); return; }

        if (entry && entry.hasAttribute('data-submenu') && ((key === 'ArrowRight') || (key === 'Enter') || (key === ' '))) {
            event.preventDefault();
            if (entry.classList.contains('disabled')) { return; }
            openSubmenu(entry.parentElement);
            focusMenuEntry(entry.parentElement.querySelector('.pg-submenu'), 0);
            return;
        }

        var parentItem = (list !== menuElement) ? list.closest('li.has-submenu') : null;

        if (parentItem && ((key === 'ArrowLeft') || (key === 'Escape'))) {
            event.preventDefault();
            parentItem.classList.remove('open');
            parentItem.firstElementChild.focus({ preventScroll: true });
            return;
        }

        if ((key === 'Escape') || (key === 'Tab')) { event.preventDefault(); hideMenu(); }
    }

    window.addEventListener('keydown', menuKeydown, true);

    function menuItem(icon, label, action, disabled) {
        return '<li><button type="button" class="menu-item' + (disabled ? ' disabled' : '') + '" data-menu-action="' + action + '">' +
            menuIcon(icon, 'me-3') + esc(label) + '</button></li>';
    }

    // A Bootstrap icon by name, or the markup of a drawn one (L.image_editor_icon).
    function menuIcon(icon, space) {
        if (icon.charAt(0) === '<') {
            return icon.replace('<svg class="', '<svg class="' + space + ' ');
        }

        return '<span class="bi ' + icon + ' ' + space + '"></span>';
    }

    function menuDivider() { return '<li><hr class="menu-divider" /></li>'; }

    function menuCheckItem(label, action, checked, disabled) {
        return '<li><button type="button" class="menu-item' + (disabled ? ' disabled' : '') + '" data-menu-action="' + action + '" aria-pressed="' + (checked ? 'true' : 'false') + '">' +
            '<span class="menu-check bi ' + (checked ? 'bi-check2' : '') + '" aria-hidden="true"></span>' + esc(label) + '</button></li>';
    }

    function menuSubmenu(icon, label, innerHtml, disabled) {
        return '<li class="has-submenu"><button type="button" class="menu-item' + (disabled ? ' disabled' : '') + '" data-submenu="1">' +
            '<span class="bi ' + icon + ' me-3"></span>' + esc(label) +
            '<span class="submenu-arrow bi bi-chevron-right"></span></button>' +
            '<ul class="pg-submenu menu">' + innerHtml + '</ul></li>';
    }

    function positionMenu(event) {
        menuOpenedAt = Date.now();
        menuElement.style.display = 'block';
        var x = Math.min(event.clientX, window.innerWidth - menuElement.offsetWidth - 8);
        var y = Math.min(event.clientY, window.innerHeight - menuElement.offsetHeight - 8);
        menuElement.style.left = Math.max(0, x) + 'px';
        menuElement.style.top = Math.max(0, y) + 'px';
    }

    function showMenu(event, item) {
        var html = '';
        var selected = selectedItems();
        var writable = canWriteCurrent();

        // The store offers only what actually works on a group or a product.
        // Falling through to the folder menu handed an operator Cut, Duplicate,
        // Compress and Delete for a product group -- every one of them aimed at
        // the folder tables with an id that means something else there, and a
        // group id can collide with a real folder id. A menu that looks alive
        // and is not is the worse half of that: this one is short and true.
        if (insideCatalog()) {

            var catalogMenu = '';
            var catalogMulti = multiSelected(selected);
            var catalogPasteOff = (!state.clipboard) || (state.clipboard.area !== 'catalog') || (!canPasteHere());

            if (item) {

                if (insideCatalogBin()) {

                    catalogMenu += menuItem('bi-arrow-counterclockwise', L.restore_item, 'catalog_restore');
                    catalogMenu += menuItem('bi-trash', L.delete_permanently, 'catalog_purge', selected.length === 0);
                    catalogMenu += menuDivider();

                } else {

                    if (item.kind === 'group') {
                        catalogMenu += menuItem('bi-box-arrow-up-right', L.open_folder, 'catalog_open', catalogMulti);
                        catalogMenu += menuItem(isPinned(item.id) ? 'bi-pin-angle-fill' : 'bi-pin-angle',
                            isPinned(item.id) ? L.unpin_here : L.pin_here, 'pin_toggle', catalogMulti);
                    }

                    catalogMenu += menuItem('bi-pencil', L.edit, 'catalog_edit', catalogMulti);
                    catalogMenu += menuItem('bi-eye', L.quick_look + ' (' + L.space_key + ')', 'quick_look', catalogMulti || !quickLookable(item));

                    // The three figures a shop changes all day, without the
                    // product screen. Only on a product: a group has no price
                    // and no stock of its own.
                    if ((!catalogMulti) && (item.kind === 'product') && (state.viewType === 'list')) {
                        catalogMenu += menuSubmenu('bi-pencil-square', L.edit_here,
                            menuItem('bi-tag', L.price, 'quick_edit_price', !quickEditReachable(item, 'price')) +
                            menuItem('bi-box-seam', L.quantity, 'quick_edit_quantity', !quickEditReachable(item, 'quantity')) +
                            menuItem('bi-card-text', L.product_name, 'quick_edit_short', !quickEditReachable(item, 'short_description')));
                    }
                    catalogMenu += (item.enabled === false)
                        ? menuItem('bi-eye', L.publish_item, 'catalog_publish')
                        : menuItem('bi-eye-slash', L.unpublish_item, 'catalog_unpublish');
                    catalogMenu += menuItem('bi-input-cursor-text', L.rename + ' (F2)', 'rename', catalogMulti || !itemRenamable(item));

                    if (catalogMulti) {
                        catalogMenu += menuItem('bi-input-cursor', fmt(L.bulk_rename_menu, [bulkRenameTargets().length]), 'bulk_rename', bulkRenameTargets().length === 0);
                    }
                    catalogMenu += menuDivider();
                    catalogMenu += menuItem('bi-scissors', L.cut, 'cut');
                    catalogMenu += menuItem('bi-copy', L.copy, 'copy');

                    // Paste into the group under the pointer, without having to
                    // walk into it first -- the same shortcut a folder offers.
                    if (item.kind === 'group') {
                        catalogMenu += menuItem('bi-clipboard-check', L.paste, 'paste_into', catalogMulti || (!state.clipboard) || (state.clipboard.area !== 'catalog'));
                    } else {
                        catalogMenu += menuItem('bi-clipboard-check', L.paste, 'paste', catalogPasteOff);
                    }

                    // One window for both, because in the store they are two
                    // different results rather than one with a modifier key:
                    // moving takes the product out of the group it is shown in,
                    // adding leaves it there as well.
                    catalogMenu += menuItem('bi-folder-symlink', transferMenuLabel(), 'move_to');
                    catalogMenu += menuItem('bi-clipboard', L.copy_name, 'copy_name');

                    catalogMenu += menuItem('bi-copy', L.duplicate, 'duplicate', catalogMulti || !itemDuplicable(item));
                    catalogMenu += menuDivider();

                    // Taking the picked rows out as a file. A product stands
                    // for itself and a group for everything under it, so this
                    // is offered on both -- and on a mixed selection, which is
                    // the union of the two.
                    catalogMenu += menuSubmenu('bi-box-arrow-up', L.export_selected,
                        menuItem('bi-filetype-csv', L.export_csv, 'catalog_export_csv') +
                        menuItem('bi-file-earmark-excel', L.export_excel, 'catalog_export_xlsx'));

                    catalogMenu += menuDivider();

                    // Bulk edit for a selection that is all products. Groups
                    // are left out on purpose: a group has no price, no stock
                    // and no barcode, and a panel that silently skipped half
                    // the selection would be worse than not being offered.
                    if (catalogMulti && selected.every(function (each) { return each.kind === 'product'; })) {
                        catalogMenu += menuItem('bi-ui-checks', fmt(L.bulk_edit_products_menu, [selected.length]), 'bulk_products');
                        catalogMenu += menuDivider();
                    }

                    // Taking a product out of the group it is shown in is not a
                    // delete and must not read like one: the product keeps
                    // selling and keeps its other groups. Only offered where
                    // there is a group to leave -- not in the flat list.
                    if ((item.kind === 'product') && (state.groupId > 0) && (state.allFilter === '')) {
                        catalogMenu += menuItem('bi-box-arrow-left', L.remove_from_group, 'catalog_membership_remove', catalogMulti);
                    }

                    catalogMenu += menuItem('bi-trash', L.delete, 'catalog_recycle');
                    catalogMenu += menuDivider();
                }
            }

            if (!item) {

                // How the grid is drawn and how it is ordered belong to the
                // screen, not to what is listed on it, so the store carries the
                // same two submenus as the folders do. Size is left out: a
                // group has none, and price is what an operator sorts a catalog
                // by instead.
                catalogMenu += menuSubmenu('bi-grid-3x3-gap', L.view_label,
                    menuCheckItem(L.grid_view, 'view_grid', state.viewType === 'grid') +
                    menuCheckItem(L.list_view, 'view_list', state.viewType === 'list') +
                    tileSizeMenu() + columnSubmenu());

                catalogMenu += menuSubmenu('bi-sort-alpha-down', L.sort_by,
                    menuCheckItem(L.name, 'sort_name', state.sort.key === 'name') +
                    menuCheckItem(L.type, 'sort_type', state.sort.key === 'type') +
                    menuCheckItem(L.price, 'sort_price', state.sort.key === 'price') +
                    menuCheckItem(L.last_modified, 'sort_timestamp', state.sort.key === 'timestamp') +
                    menuDivider() +
                    menuCheckItem(L.ascending, 'sort_asc', state.sort.dir === 'asc') +
                    menuCheckItem(L.descending, 'sort_desc', state.sort.dir === 'desc'));

                catalogMenu += menuDivider();

                if (insideCatalogBin()) {

                    catalogMenu += menuItem('bi-x-octagon', L.empty_bin, 'catalog_purge_all', state.recycle.count === 0);
                    catalogMenu += menuDivider();

                } else {

                    var catalogActions = newActions();

                    catalogMenu += menuSubmenu('bi-plus-lg', L.new_label,
                        menuItem('bi-boxes', L.new_product_group, 'new_folder', !catalogActions.folder) +
                        menuItem('bi-box2-heart', L.new_product, 'new_page_link', !catalogActions.page),
                        !catalogActions.folder && !catalogActions.page);

                    catalogMenu += menuItem('bi-clipboard-check', L.paste, 'paste', catalogPasteOff);

                    // The same file the toolbar offers, for the operator who
                    // works from the right button rather than the top of the
                    // screen. Nothing is picked out here, so it is the whole
                    // catalog.
                    catalogMenu += menuSubmenu('bi-box-arrow-up', L.export_products,
                        menuItem('bi-filetype-csv', L.export_csv, 'catalog_export_all_csv') +
                        menuItem('bi-file-earmark-excel', L.export_excel, 'catalog_export_all_xlsx'));

                    catalogMenu += menuDivider();
                }
            }

            catalogMenu += menuItem('bi-arrow-clockwise', L.refresh, 'refresh');

            // Select all is offered wherever there is a list to select, the
            // clicked row included: a right click sets the selection to that
            // one row, and taking the whole grid from there is the quickest
            // way to act on everything in the group.
            var catalogAllSelected = (state.ordered.length > 0) && (selected.length === state.ordered.length);

            catalogMenu += menuItem(catalogAllSelected ? 'bi-square' : 'bi-check2-square', catalogAllSelected ? L.deselect_all : L.select_all, 'select_all_toggle', state.ordered.length === 0);

            menuElement.innerHTML = catalogMenu;
            menuElement.setAttribute('data-target-source', 'content');
            menuElement.setAttribute('data-target-kind', item ? item.kind : '');
            menuElement.setAttribute('data-target-id', item ? item.id : '');
            positionMenu(event);
            return;
        }

        // The shared report has nothing to act on; the backup browser has
        // disk entries, which can do a few things but not the database ones.
        if (insideShared()) {
            menuElement.innerHTML = menuItem('bi-arrow-clockwise', L.refresh, 'refresh');
            menuElement.setAttribute('data-target-source', 'content');
            menuElement.setAttribute('data-target-kind', '');
            menuElement.setAttribute('data-target-id', '');
            positionMenu(event);
            return;
        }

        // Short links answer to a menu of their own. Everything on the folder
        // menu below is aimed at the folder tables, and a short link is not in
        // them: it has no folder to be moved into, nothing to compress, and no
        // bin to be restored from.
        if (insideShortLinks()) {

            var shortLinkMenu = '';
            var shortLinkMulti = (selected.length > 1);
            var shortLinkPasteOff = ((!state.clipboard) || (state.clipboard.area !== 'short_links'));

            if (item) {

                shortLinkMenu += menuItem('bi-box-arrow-up-right', L.visit, 'short_link_visit', shortLinkMulti);
                shortLinkMenu += menuItem('bi-pencil', L.edit, 'short_link_edit', shortLinkMulti);
                shortLinkMenu += menuItem('bi-input-cursor-text', L.rename + ' (F2)', 'rename', shortLinkMulti);
                shortLinkMenu += menuDivider();
                shortLinkMenu += menuItem('bi-copy', L.copy, 'short_link_copy');
                shortLinkMenu += menuItem('bi-clipboard-check', L.paste, 'short_link_paste', shortLinkPasteOff);
                shortLinkMenu += menuItem('bi-files', L.duplicate, 'short_link_duplicate');
                shortLinkMenu += menuDivider();
                shortLinkMenu += menuItem('bi-trash', L.delete, 'short_link_delete', selected.length === 0);

            } else {

                shortLinkMenu += menuSubmenu('bi-plus-lg', L.new_label, menuItem('bi-link-45deg', L.short_link, 'new_short_link'));
                shortLinkMenu += menuDivider();

                shortLinkMenu += menuSubmenu('bi-grid-3x3-gap', L.view_label,
                    menuCheckItem(L.grid_view, 'view_grid', state.viewType === 'grid') +
                    menuCheckItem(L.list_view, 'view_list', state.viewType === 'list') +
                    tileSizeMenu() + columnSubmenu());

                shortLinkMenu += menuSubmenu('bi-sort-alpha-down', L.sort_by,
                    menuCheckItem(L.name, 'sort_name', state.sort.key === 'name') +
                    menuCheckItem(L.last_modified, 'sort_timestamp', state.sort.key === 'timestamp') +
                    menuDivider() +
                    menuCheckItem(L.ascending, 'sort_asc', state.sort.dir === 'asc') +
                    menuCheckItem(L.descending, 'sort_desc', state.sort.dir === 'desc'));

                shortLinkMenu += menuDivider();
                shortLinkMenu += menuItem('bi-clipboard-check', L.paste, 'short_link_paste', shortLinkPasteOff);
                shortLinkMenu += menuItem('bi-arrow-clockwise', L.refresh, 'refresh');
                shortLinkMenu += menuItem(
                    ((state.ordered.length > 0) && (selected.length === state.ordered.length)) ? 'bi-square' : 'bi-check2-square',
                    ((state.ordered.length > 0) && (selected.length === state.ordered.length)) ? L.deselect_all : L.select_all,
                    'select_all_toggle', state.ordered.length === 0);
            }

            menuElement.innerHTML = shortLinkMenu;
            menuElement.setAttribute('data-target-source', 'content');
            menuElement.setAttribute('data-target-kind', item ? item.kind : '');
            menuElement.setAttribute('data-target-id', item ? item.id : '');
            positionMenu(event);
            return;
        }

        // The ERP folders read, open and lead elsewhere; they change nothing.
        // The documents are the module's records, and every entry on the
        // folder menu below would be aimed at the files table with an id that
        // is not a file's.
        if (insideErp()) {

            var erpMenu = '';
            var erpMulti = multiSelected(selected);
            var erpAllSelected = (state.ordered.length > 0) && (selected.length === state.ordered.length);

            if (item && (item.kind === 'folder')) {

                erpMenu += menuItem('bi-box-arrow-up-right', L.open_folder, 'open', erpMulti);
                erpMenu += menuDivider();

            } else if (item) {

                erpMenu += menuItem('bi-box-arrow-up-right', L.open_in_new_tab, 'erp_open', erpMulti || !item.url);
                erpMenu += menuItem('bi-eye', L.quick_look + ' (' + L.space_key + ')', 'quick_look', erpMulti || !quickLookable(item));
                erpMenu += menuItem('bi-download', L.download, 'erp_download', erpMulti || !item.download_url);
                erpMenu += menuDivider();

                erpGotoLinks(item).forEach(function (link) {
                    erpMenu += menuItem(link.icon, link.label, link.action, erpMulti);
                });

                if ((state.erpFolder === '') && item.erp_folder) {
                    erpMenu += menuItem('bi-folder2-open', L.open_containing_folder, 'erp_open_folder', erpMulti);
                }

                erpMenu += menuDivider();
                erpMenu += menuItem('bi-clipboard', L.copy_name, 'copy_name');
                erpMenu += menuItem('bi-123', L.erp_copy_number, 'erp_copy_number', !item.number);
                erpMenu += menuDivider();

            } else {

                erpMenu += menuSubmenu('bi-grid-3x3-gap', L.view_label,
                    menuCheckItem(L.grid_view, 'view_grid', state.viewType === 'grid') +
                    menuCheckItem(L.list_view, 'view_list', state.viewType === 'list') +
                    tileSizeMenu() + columnSubmenu());

                erpMenu += menuSubmenu('bi-sort-alpha-down', L.sort_by,
                    menuCheckItem(L.name, 'sort_name', state.sort.key === 'name') +
                    menuCheckItem(L.erp_date, 'sort_date', state.sort.key === 'date') +
                    menuCheckItem(L.amount, 'sort_total', state.sort.key === 'total') +
                    menuCheckItem(L.last_modified, 'sort_timestamp', state.sort.key === 'timestamp') +
                    menuDivider() +
                    menuCheckItem(L.ascending, 'sort_asc', state.sort.dir === 'asc') +
                    menuCheckItem(L.descending, 'sort_desc', state.sort.dir === 'desc'));

                erpMenu += menuDivider();
            }

            erpMenu += menuItem('bi-arrow-clockwise', L.refresh, 'refresh');
            erpMenu += menuItem(erpAllSelected ? 'bi-square' : 'bi-check2-square', erpAllSelected ? L.deselect_all : L.select_all, 'select_all_toggle', state.ordered.length === 0);

            menuElement.innerHTML = erpMenu;
            menuElement.setAttribute('data-target-source', 'content');
            menuElement.setAttribute('data-target-kind', item ? item.kind : '');
            menuElement.setAttribute('data-target-id', item ? item.id : '');
            positionMenu(event);
            return;
        }

        if (insideBackups()) {
            var backupMenu = '';

            // Taking a backup belongs at the top of this menu whether or not
            // the pointer was over an entry, because it is about the folder
            // rather than about anything in it.  Only at the top level: the
            // folders further in are the insides of one backup, and there is
            // nothing to take a backup of down there.
            if ((state.backupPath || '') === '') {
                backupMenu += menuItem('bi-database-add', L.create_backup, 'backup_create');
            }

            // Putting a file here is about the folder too, and it works at
            // every level: an archive belongs at the top, a replaced file
            // belongs inside the backup it came from.
            if (canChangeBackups) {
                backupMenu += menuItem('bi-upload', L.upload_file, 'upload_link');
            }
            backupMenu += menuDivider();

            if (item) {
                if (item.kind === 'folder') {
                    backupMenu += menuItem('bi-box-arrow-up-right', L.open_folder, 'backup_open', multiSelected(selected));
                    if (canChangeBackups) {
                        backupMenu += menuItem('bi-file-earmark-zip', L.compress_and_download, 'backup_zip', multiSelected(selected) || !state.backupZip);
                    }
                } else {
                    backupMenu += menuItem('bi-download', L.download, 'backup_download', multiSelected(selected));

                    if ((item.type === 'zip') && canChangeBackups) {
                        backupMenu += menuItem('bi-box-arrow-down', L.extract_here, 'backup_extract', multiSelected(selected) || !state.backupZip);
                    }
                }

                if (canChangeBackups) {
                    backupMenu += menuDivider();
                    backupMenu += menuItem('bi-key', L.permissions, 'backup_permissions', multiSelected(selected));
                    backupMenu += menuItem('bi-input-cursor-text', L.rename + ' (F2)', 'backup_rename', multiSelected(selected));
                    backupMenu += menuItem('bi-copy', L.duplicate, 'backup_copy', multiSelected(selected));
                    backupMenu += menuDivider();
                    backupMenu += menuItem('bi-trash', L.delete, 'backup_delete', selected.length === 0);
                }
            } else {
                var allBackupsSelected = (state.ordered.length > 0) && (selected.length === state.ordered.length);

                backupMenu += menuSubmenu('bi-grid-3x3-gap', L.view_label,
                    menuCheckItem(L.grid_view, 'view_grid', state.viewType === 'grid') +
                    menuCheckItem(L.list_view, 'view_list', state.viewType === 'list') +
                    tileSizeMenu() + columnSubmenu());

                backupMenu += menuSubmenu('bi-sort-alpha-down', L.sort_by,
                    menuCheckItem(L.name, 'sort_name', state.sort.key === 'name') +
                    menuCheckItem(L.size, 'sort_size', state.sort.key === 'size') +
                    menuCheckItem(L.last_modified, 'sort_timestamp', state.sort.key === 'timestamp') +
                    menuDivider() +
                    menuCheckItem(L.ascending, 'sort_asc', state.sort.dir === 'asc') +
                    menuCheckItem(L.descending, 'sort_desc', state.sort.dir === 'desc'));

                backupMenu += menuDivider();
                backupMenu += menuItem('bi-arrow-clockwise', L.refresh, 'refresh');
                backupMenu += menuItem(allBackupsSelected ? 'bi-square' : 'bi-check2-square', allBackupsSelected ? L.deselect_all : L.select_all, 'select_all_toggle', state.ordered.length === 0);
            }

            menuElement.innerHTML = backupMenu;
            menuElement.setAttribute('data-target-source', 'content');
            menuElement.setAttribute('data-target-kind', item ? item.kind : '');
            menuElement.setAttribute('data-target-id', item ? item.id : '');
            positionMenu(event);
            return;
        }

        if (!item) {
            var allSelected = (state.ordered.length > 0) && (selected.length === state.ordered.length);

            var viewMenu =
                menuCheckItem(L.grid_view, 'view_grid', state.viewType === 'grid') +
                menuCheckItem(L.list_view, 'view_list', state.viewType === 'list') +
                tileSizeMenu() + columnSubmenu();

            var sortMenu =
                menuCheckItem(L.name, 'sort_name', state.sort.key === 'name') +
                menuCheckItem(L.type, 'sort_type', state.sort.key === 'type') +
                menuCheckItem(L.size, 'sort_size', state.sort.key === 'size') +
                menuCheckItem(L.last_modified, 'sort_timestamp', state.sort.key === 'timestamp') +
                menuDivider() +
                menuCheckItem(L.ascending, 'sort_asc', state.sort.dir === 'asc') +
                menuCheckItem(L.descending, 'sort_desc', state.sort.dir === 'desc');

            html += menuSubmenu('bi-grid-3x3-gap', L.view_label, viewMenu);
            html += menuSubmenu('bi-sort-alpha-down', L.sort_by, sortMenu);
            html += menuItem('bi-arrow-clockwise', L.refresh, 'refresh');
            html += menuDivider();

            if (insideBin()) {
                html += menuItem(allSelected ? 'bi-square' : 'bi-check2-square', allSelected ? L.deselect_all : L.select_all, 'select_all_toggle', state.ordered.length === 0);
                html += menuDivider();
                html += menuItem('bi-x-octagon', L.empty_bin, 'empty_bin', state.recycle.count === 0);
            } else {
                var actions = newActions();

                var canvasMenu =
                    menuItem(L.image_editor_icon, L.new_image, 'new_image_link', !actions.image) +
                    menuItem('bi-file-earmark-slides', L.new_presentation, 'new_presentation_link', !actions.image);

                var newMenu =
                    (insideArtifacts() ? canvasMenu : '') +
                    menuItem('bi-folder-plus', L.new_folder, 'new_folder', !actions.folder) +
                    menuItem('bi-upload', L.upload_file, 'upload_link', !actions.upload) +
                    menuItem('bi-file-earmark-plus', L.create_file, 'create_file_link', !actions.file) +
                    menuItem('bi-file-earmark-excel', L.new_name_titles.xlsx, 'new_spreadsheet_link', !actions.file) +
                    menuItem('bi-file-earmark-word', L.new_name_titles.docx, 'new_document_link', !actions.file) +
                    (insideArtifacts() ? '' : canvasMenu) +
                    ((state.caps.can_create_pages && canVisualPages) ? menuItem('bi-magic', L.new_visual_page, 'new_visual_page', !actions.page) : '') +
                    (state.caps.can_create_pages ? menuItem('bi-window-plus', canVisualPages ? L.new_page_legacy : L.new_page, 'new_page_link', !actions.page) : '') +
                    (actions.short_link ? menuItem('bi-link-45deg', L.short_link, 'new_short_link') : '');

                var anyAction = actions.folder || actions.upload || actions.file || actions.image || actions.page || actions.short_link;

                html += menuSubmenu('bi-plus-lg', L.new_label, newMenu, !anyAction);
                html += menuDivider();
                html += menuItem('bi-clipboard-check', L.paste, 'paste', !state.clipboard || !writable);
                html += menuItem(allSelected ? 'bi-square' : 'bi-check2-square', allSelected ? L.deselect_all : L.select_all, 'select_all_toggle', state.ordered.length === 0);
            }
        } else if (insideBin()) {

            // Items sitting in the bin: restore or delete for good.
            html += menuItem('bi-arrow-counterclockwise', L.restore, 'restore');
            html += menuItem('bi-trash', L.delete_permanently, 'delete_permanent', selected.length === 0);

            // A binned short link has nothing to open: its address stopped
            // answering the moment it was deleted, which is what the bin means.
            // Nor has a binned page style, which no address ever served.
            if ((!item.short_link) && (item.kind !== 'style')) {
                html += menuDivider();
                html += menuItem('bi-box-arrow-up-right', item.kind === 'folder' ? L.open_folder : L.open_in_new_tab, 'open', (selected.length > 1) || !!item.closed);
            }
        } else {
            var multi = selected.length > 1;

            html += menuItem('bi-box-arrow-up-right', item.kind === 'folder' ? L.open_folder : L.open_in_new_tab, 'open', multi || !!item.closed);
            html += menuItem('bi-eye', L.quick_look + ' (' + L.space_key + ')', 'quick_look', multi || !quickLookable(item));

            // The preview panel is not on screen below its width; this opens
            // it as a sheet.
            if (detailsSheetWidth()) {
                html += menuItem('bi-info-circle', L.details, 'details', multi);
            }

            if (item.kind === 'file') {
                html += menuItem('bi-pencil', L.edit, 'edit', multi || !item.can_edit);
                if (state.mode === 'all') {
                    html += menuItem('bi-folder2-open', L.open_containing_folder, 'open_containing', multi);
                }
                html += menuItem('bi-diagram-3', L.where_used, 'where_used', multi);
                html += menuItem('bi-file-earmark-arrow-down', L.download, 'download', multi || !!item.closed);
                if (wsSend) {
                    html += menuItem('bi-send', L.ws_send, 'ws_send', multi || insideWorkspaceFolder());
                }
                // An MP4 or WebM opens in the Artifact Canvas too: known by its
                // type here, the file itself is read on the click. So does a
                // PDF the canvas saved.
                if (itemCanvasVideo(item) || itemCanvasPdf(item)) {
                    html += menuItem(L.image_editor_icon, L.image_editor, 'image_editor', multi);
                }
                // A presentation opens as a design, as from its file window,
                // for whoever may add a file to its folder (pptx_canvas).
                if (item.pptx_canvas && !item.erp) {
                    html += menuItem(L.image_editor_icon, L.image_editor, 'image_editor', multi);
                }
                if (item.is_image && item.can_edit) {
                    html += menuItem(L.image_editor_icon, L.image_editor, 'image_editor', multi);
                    // The editor opened on its export panel alone: format,
                    // quality and longest edge, with the size before and after.
                    html += menuItem('bi-sliders', L.image_export, 'image_export', multi);
                    if (!item.optimized && OPTIMIZABLE_TYPES.indexOf(item.type) !== -1) {
                        html += menuItem('bi-fast-forward-circle', L.optimize_image, 'optimize', multi);
                    }
                    // Offered whatever the optimized flag says: compressed
                    // but still oversized is the case this one exists for.
                    if (itemResizable(item)) {
                        html += menuItem('bi-arrows-angle-contract', fmt(L.resize_optimize, [state.caps.resize_target]), 'resize', multi);
                    }
                    if (WEBP_SOURCE_TYPES.indexOf(item.type) !== -1) {
                        html += menuItem('bi-arrow-repeat', L.convert_webp, 'webp', multi);
                    }
                }

                // The design flag is a designer decision, so only designers
                // are offered it; the clicked file decides the direction.
                if (state.caps.is_designer) {
                    html += menuItem('bi-palette2', item.design ? L.design_off : L.design_on, item.design ? 'design_off' : 'design_on');
                }
            }

            if (item.kind === 'page') {
                html += menuItem('bi-pencil', L.edit, 'edit', multi);
                if (state.mode === 'all') {
                    html += menuItem('bi-folder2-open', L.open_containing_folder, 'open_containing', multi);
                }
                html += menuItem('bi-diagram-3', L.where_used, 'where_used', multi);
            }

            // Only on a screen that draws the Assistant column (output.php).
            if (assistantAsked(item) && window.pgAssistantPanel && document.body.classList.contains('pg-assistant-on')) {
                html += menuItem('bi-stars', L.ask_assistant, 'ask_assistant');
            }

            // A folder is edited here, with no screen of its own: renamed in
            // place, its settings and access rules in their drawers.
            if (item.kind === 'folder') {
                html += menuItem('bi-sliders', L.folder_settings, 'folder_settings', multi || !item.can_edit);
                html += menuItem('bi-shield-lock', L.access_permissions, 'access', multi || !item.can_edit);
                html += menuItem(isPinned(item.id) ? 'bi-pin-angle-fill' : 'bi-pin-angle',
                    isPinned(item.id) ? L.unpin_here : L.pin_here, 'pin_toggle', multi);
            }

            // The address of the thing under the pointer, in the shape the
            // operator is about to paste it into. A file's address is the one
            // question this screen could not answer at all, and the answer was
            // a trip to the classic files screen.
            if ((item.kind === 'file') || (item.kind === 'page')) {
                html += menuSubmenu('bi-link-45deg', L.copy_address,
                    menuItem('bi-globe2', L.copy_full_url, 'copy_url_full') +
                    menuItem('bi-slash-lg', L.copy_site_path, 'copy_url_path') +
                    menuItem('bi-code-slash', L.copy_as_html, 'copy_url_html'));
            }

            html += menuDivider();
            html += menuItem('bi-scissors', L.cut, 'cut', !itemsMovable(selected));
            html += menuItem('bi-copy', L.copy, 'copy', !itemsCopyable(selected));

            // Picking the destination instead of dragging onto it. Cut and
            // paste reach the same place in two steps and a walk; these do it
            // in one, which is what a folder the operator cannot see needs.
            html += menuItem('bi-folder-symlink', L.move_to, 'move_to', !itemsMovable(selected));
            html += menuItem('bi-folder-plus', L.copy_to, 'copy_to', !itemsCopyable(selected));

            if (item.kind === 'folder') {
                html += menuItem('bi-clipboard-check', L.paste, 'paste_into', !state.clipboard || multi || !item.can_edit);
            }

            html += menuItem('bi-input-cursor-text', L.rename + ' (F2)', 'rename', multi || !itemRenamable(item));

            // Offered only on a selection: for one row the inline rename is
            // quicker than a panel, and a rule over one name is a rule
            // nobody needed to write.
            if (multi) {
                html += menuItem('bi-input-cursor', fmt(L.bulk_rename_menu, [bulkRenameTargets().length]), 'bulk_rename', bulkRenameTargets().length === 0);
            }
            html += menuItem('bi-copy', L.duplicate, 'duplicate', multi || !itemDuplicable(item));

            // The folder and the pages directly in it, with words found and
            // replaced in the copies (duplicate_folder.php); Duplicate above
            // copies the whole tree as it is.
            if (item.kind === 'folder') {
                html += menuItem('bi-search', L.duplicate_find_replace, 'duplicate_find_replace', multi || !itemDuplicable(item) || !((state.caps.role < 3) || state.caps.can_create_pages));
            }

            // Archives. Compressing needs something with bytes behind it, so
            // a selection of pages alone is not offered it.
            var compressible = selected.filter(function (each) {
                return ((each.kind === 'file') || (each.kind === 'folder')) && each.can_edit;
            });

            html += menuDivider();
            html += menuItem('bi-file-earmark-zip', fmt(L.compress_zip, [compressible.length]), 'zip_create', (compressible.length === 0) || !writable);

            if (!multi && (item.kind === 'file') && (item.type === 'zip') && item.can_edit) {
                html += menuItem('bi-box-arrow-down', L.extract_here, 'zip_extract');
            }

            // Bulk actions for a multi-page selection.
            if (multi && selected.every(function (each) { return each.kind === 'page'; })) {
                var editablePages = selected.filter(function (each) { return each.can_edit !== false; });
                html += menuDivider();
                html += menuItem('bi-ui-checks', fmt(L.bulk_edit_pages_menu, [editablePages.length]), 'bulk_pages', editablePages.length === 0);
            }

            // Bulk actions for a multi-file selection.
            if (multi && selected.every(function (each) { return each.kind === 'file'; })) {
                var optimizable = selected.filter(function (each) {
                    return each.can_edit && !each.optimized && OPTIMIZABLE_TYPES.indexOf(each.type) !== -1;
                });
                var convertible = selected.filter(function (each) {
                    return each.can_edit && WEBP_SOURCE_TYPES.indexOf(each.type) !== -1;
                });
                var resizable = selected.filter(function (each) {
                    return each.can_edit && itemResizable(each);
                });
                var editableFiles = selected.filter(function (each) { return each.can_edit; });
                html += menuDivider();
                html += menuItem('bi-ui-checks', fmt(L.bulk_edit_files_menu, [editableFiles.length]), 'bulk_files', editableFiles.length === 0);
                html += menuItem('bi-fast-forward-circle', fmt(L.optimize_all, [optimizable.length]), 'bulk_optimize', optimizable.length === 0);
                html += menuItem('bi-arrows-angle-contract', fmt(L.resize_optimize_all, [state.caps.resize_target, resizable.length]), 'bulk_resize', resizable.length === 0);
                html += menuItem('bi-arrow-repeat', fmt(L.convert_webp_all, [convertible.length]), 'bulk_webp', convertible.length === 0);
            }

            html += menuDivider();
            html += menuItem('bi-trash', L.delete, 'delete', !itemsDeletable(selected));
        }

        menuElement.innerHTML = html;
        menuElement.setAttribute('data-target-source', 'content');
        menuElement.setAttribute('data-target-kind', item ? item.kind : '');
        menuElement.setAttribute('data-target-id', item ? item.id : '');
        positionMenu(event);
    }

    // The tree gets its own menu: every entry acts on the node, wherever the
    // content area currently stands.
    function showTreeMenu(event, node) {
        var html = '';

        // Every entry below acts on the folder tables. In the store the node is
        // a product group, so it gets the two that do work here rather than a
        // list aimed at tables this row does not live in.
        if (insideCatalog()) {

            var treePasteOff = (!state.clipboard) || (state.clipboard.area !== 'catalog');

            menuElement.innerHTML =
                menuItem('bi-box-arrow-up-right', L.open_folder, 'tree_open') +
                menuItem(isPinned(node.id) ? 'bi-pin-angle-fill' : 'bi-pin-angle',
                    isPinned(node.id) ? L.unpin_here : L.pin_here, 'tree_pin_toggle', node.isRoot) +
                // Open and Edit are the two things done to the row itself, so
                // they sit together at the top; what follows makes or moves
                // something else.
                menuItem('bi-pencil', L.edit, 'tree_catalog_edit') +
                menuItem('bi-boxes', L.new_product_group, 'tree_catalog_new_group') +
                menuDivider() +
                menuItem('bi-clipboard-check', L.paste, 'tree_paste', treePasteOff) +
                menuItem('bi-input-cursor-text', L.rename, 'tree_rename', node.isRoot) +
                menuItem('bi-copy', L.duplicate, 'tree_catalog_duplicate', node.isRoot) +
                (node.enabled
                    ? menuItem('bi-eye-slash', L.unpublish_item, 'tree_catalog_unpublish', node.isRoot)
                    : menuItem('bi-eye', L.publish_item, 'tree_catalog_publish', node.isRoot)) +
                menuDivider() +
                // Only the root is refused. A group with groups under it goes to
                // the bin with all of them, the way a folder does, and comes
                // back the same way.
                menuItem('bi-trash', L.delete, 'tree_catalog_recycle', node.isRoot) +
                menuDivider() +
                menuItem('bi-arrow-clockwise', L.refresh, 'refresh');

            menuElement.setAttribute('data-target-source', 'tree');
            menuElement.setAttribute('data-target-kind', 'group');
            menuElement.setAttribute('data-target-id', node.id);
            positionMenu(event);
            return;
        }

        html += menuItem('bi-box-arrow-up-right', L.open_folder, 'tree_open');
        html += menuItem(isPinned(node.id) ? 'bi-pin-angle-fill' : 'bi-pin-angle',
            isPinned(node.id) ? L.unpin_here : L.pin_here, 'tree_pin_toggle', node.isRoot);
        html += menuItem('bi-folder-plus', L.new_folder, 'tree_new_folder', !node.canEdit);
        html += menuItem('bi-upload', L.upload_file, 'tree_upload', !node.canEdit);
        html += menuDivider();
        html += menuItem('bi-clipboard-check', L.paste, 'tree_paste', !state.clipboard || !node.canEdit);
        // The root folder is renamed and given the site's default page
        // styles here too: no other screen edits it. Its settings are the
        // two styles alone, which only managers and above set.
        html += menuItem('bi-input-cursor-text', L.rename, 'tree_rename', !node.canEdit);
        html += menuItem('bi-sliders', L.folder_settings, 'tree_settings', !node.canEdit || (node.isRoot && !(state.caps.role < 3)));
        html += menuItem('bi-shield-lock', L.access_permissions, 'tree_access', !node.canEdit);
        html += menuItem('bi-copy', L.duplicate, 'tree_duplicate', !node.canEdit || node.isRoot);
        html += menuItem('bi-search', L.duplicate_find_replace, 'tree_duplicate_find_replace', !node.canEdit || node.isRoot || !((state.caps.role < 3) || state.caps.can_create_pages));
        html += menuDivider();
        html += menuItem('bi-trash', L.delete, 'tree_delete', !node.canEdit || node.isRoot);

        menuElement.innerHTML = html;
        menuElement.setAttribute('data-target-source', 'tree');
        menuElement.setAttribute('data-target-kind', 'folder');
        menuElement.setAttribute('data-target-id', node.id);
        positionMenu(event);
    }

    // A video the Artifact Canvas takes (pg_image_editor_clip_types()), told
    // by its type alone: no query per file in the lists.
    function itemCanvasVideo(item) {
        return item.kind === 'file' && item.can_edit && !item.backup && !item.short_link &&
            CANVAS_VIDEO_TYPES.indexOf(item.type) !== -1;
    }

    // A PDF of a canvas's scenes opens as that canvas; any other PDF does not.
    function itemCanvasPdf(item) {
        return !!item.artifact && !!item.can_edit && (item.type === 'pdf');
    }

    // Resize is offered while the image is wider or taller than the
    // configured trigger, optimized or not.
    function itemResizable(item) {
        return item.kind === 'file' && item.is_image && item.can_edit &&
            OPTIMIZABLE_TYPES.indexOf(item.type) !== -1 &&
            item.image_width > 0 &&
            Math.max(item.image_width, item.image_height) > (state.caps.resize_trigger || 0);
    }

    function multiSelected(selected) { return selected.length > 1; }

    function itemRenamable(item) {
        if (insideCatalog()) { return (!insideCatalogBin()) && ((item.kind === 'group') || (item.kind === 'product')); }

        // A binned row is parked under a name nobody types so it holds no
        // address; renaming it there would hand it a live one.
        if (insideBin()) { return false; }

        if (item.kind === 'file') { return !!item.can_edit; }
        if (item.kind === 'folder') { return !!item.can_edit; }
        return canWriteCurrent();
    }

    function itemDuplicable(item) {
        // Copying a group makes a second group holding the same products.
        // Copying a product would only add it to a group it is already in,
        // which is nothing, so it is not offered.
        if (insideCatalog()) { return ((!insideCatalogBin()) && (item.kind === 'group')); }

        if (item.kind === 'folder') { return !!item.can_edit; }
        if (item.kind === 'page') { return !!state.caps.can_create_pages; }
        return !!item.can_edit;
    }

    function itemsMovable(items) {
        if (items.length === 0) { return false; }
        return items.every(function (item) {
            if (item.kind === 'file') { return item.can_edit; }
            if (item.kind === 'folder') { return item.can_edit && !item.is_root; }
            return true;
        });
    }

    function itemsCopyable(items) {
        if (items.length === 0) { return false; }
        return items.every(function (item) {
            if (item.kind === 'folder') { return item.can_edit && !item.is_root; }
            if (item.kind === 'file') { return item.can_edit; }
            return state.caps.can_create_pages;
        });
    }

    function itemsDeletable(items) {
        if (items.length === 0) { return false; }
        return items.every(function (item) {
            if (item.kind === 'file') { return item.can_edit; }
            if (item.kind === 'folder') { return item.can_edit; }
            if (item.kind === 'style') { return !!state.caps.is_designer; }
            return state.caps.can_delete_pages;
        });
    }

    // What a tree row says about itself. Read in one place: the row is turned
    // into a node twice -- once when the menu opens and once when an entry in
    // it runs -- and the two reading it differently is how the menu ended up
    // offering Publish for a group that was already published.
    // The tree is the main menu's panel: when it changes the listing, the
    // phone's drawer and a widened rail make way (pgMenu.dismiss()). Entries
    // that act on the tree itself (rename, a new folder, pin) keep it open.
    function treeMakeWay() {
        if (window.pgMenu && (typeof window.pgMenu.dismiss === 'function')) {
            window.pgMenu.dismiss();
        }
    }

    function treeNodeFromRow(row) {

        if (!row) { return null; }

        return {
            id: parseInt(row.getAttribute('data-folder-id'), 10),
            name: row.getAttribute('data-name') || '',
            parentId: parseInt(row.getAttribute('data-parent-id'), 10) || 0,
            canEdit: row.getAttribute('data-can-edit') === '1',
            isRoot: row.getAttribute('data-is-root') === '1',
            empty: row.getAttribute('data-empty') === '1',
            // Folder rows carry no such flag, so they read as published; the
            // entry that uses it is only drawn in the store anyway.
            enabled: row.getAttribute('data-enabled') !== '0',
            hasChildren: row.getAttribute('data-has-children') === '1',
            row: row
        };
    }

    function treeNodeFromMenu() {
        var id = parseInt(menuElement.getAttribute('data-target-id'), 10);
        return treeNodeFromRow(document.querySelector('#explorer_tree_pane .tree-row[data-folder-id="' + id + '"]'));
    }

    function runMenuAction(action) {
        menuActionAt = Date.now();

        // The backup actions that change the directory, for the Administrator
        // only; the menus leave them out for anybody else, and so does this.
        if (!canChangeBackups && (['backup_zip', 'backup_rename', 'backup_copy', 'backup_permissions', 'backup_extract', 'backup_delete'].indexOf(action) !== -1)) { return; }

        var source = menuElement.getAttribute('data-target-source');
        var kind = menuElement.getAttribute('data-target-kind');
        var id = menuElement.getAttribute('data-target-id');
        var item = (source === 'content' && kind) ? findItem(kind, id) : null;
        var node = (source === 'tree') ? treeNodeFromMenu() : null;
        hideMenu();

        // Column names are not known when this switch is written -- the set
        // depends on the area and the viewport -- so they are answered here
        // rather than in a default that would have to guess what else fell
        // through to it.
        if (action.indexOf('col_') === 0) { columnToggle(action.slice(4)); return; }

        switch (action) {
            case 'catalog_open': activateItem(item); break;
            case 'catalog_publish': catalogSetEnabled(catalogTargets(item), true); break;
            case 'catalog_unpublish': catalogSetEnabled(catalogTargets(item), false); break;
            case 'tree_catalog_publish':
                if (node) { catalogSetEnabled([{ kind: 'group', id: node.id, enabled: false }], true); }
                break;
            case 'tree_catalog_unpublish':
                if (node) { catalogSetEnabled([{ kind: 'group', id: node.id, enabled: true }], false); }
                break;
            case 'catalog_recycle': catalogRecycle(catalogTargets(item)); break;
            case 'catalog_export_csv':
            case 'catalog_export_xlsx':
                var exportTargets = productExportTargets(item);
                if ((exportTargets.ids.length === 0) && (exportTargets.groups.length === 0)) { break; }
                submitProductExport((action === 'catalog_export_xlsx') ? 'xlsx' : 'csv', exportTargets.ids, exportTargets.groups);
                break;
            case 'catalog_export_all_csv': submitProductExport('csv', [], []); break;
            case 'catalog_export_all_xlsx': submitProductExport('xlsx', [], []); break;
            case 'catalog_restore': catalogRestore(catalogTargets(item)); break;
            case 'catalog_purge': catalogPurge(catalogTargets(item)); break;
            case 'catalog_purge_all': catalogPurge([], true); break;
            case 'catalog_membership_remove': catalogRemoveFromGroup(item); break;
            case 'tree_catalog_recycle':
                if (node) { catalogRecycle([{ kind: 'group', id: node.id, name: node.name }]); }
                break;
            case 'catalog_edit':
                if (item) { window.location.href = item.edit_url + '&send_to=' + encodeURIComponent(currentSendTo()); }
                break;
            case 'new_folder': createFolder(); break;
            case 'upload_link': openUploadModal(); break;
            case 'create_file_link': createFile(); break;
            case 'new_spreadsheet_link': createOfficeFile('xlsx'); break;
            case 'new_document_link': createOfficeFile('docx'); break;
            case 'new_image_link': createBlankImage(); break;
            case 'new_presentation_link': createBlankImage(true); break;
            case 'new_page_link': window.location.href = document.getElementById('new_page_button').href; break;
            case 'new_visual_page': openVisualPageChooser(); break;
            case 'select_all_toggle':
                if (selectedItems().length === state.ordered.length) { setSelection([]); } else { setSelection(state.ordered.slice()); }
                break;
            case 'refresh': reload(); break;
            case 'view_grid': state.viewType = 'grid'; state.viewTypeExplicit = true; reload(); break;
            case 'view_list': state.viewType = 'list'; state.viewTypeExplicit = true; reload(); break;
            case 'columns_reset': columnsReset(); break;
            case 'columns_widths_reset': columnWidthsReset(); break;
            case 'tile_small': setTileSize('small'); break;
            case 'tile_medium': setTileSize('medium'); break;
            case 'tile_large': setTileSize('large'); break;
            case 'tile_xlarge': setTileSize('xlarge'); break;
            case 'sort_name': case 'sort_type': case 'sort_size': case 'sort_price': case 'sort_timestamp': case 'sort_date': case 'sort_total':
                state.sort.key = action.substring(5);
                renderContent();
                applySelectionClasses();
                break;
            case 'sort_asc': state.sort.dir = 'asc'; renderContent(); applySelectionClasses(); break;
            case 'sort_desc': state.sort.dir = 'desc'; renderContent(); applySelectionClasses(); break;
            case 'restore': restoreSelection(); break;
            case 'delete_permanent': permanentDeleteSelection(); break;
            case 'empty_bin': emptyRecycleBin(); break;
            case 'open': openItem(item); break;
            case 'quick_look': if (item) { openQuickLook(item); } break;
            case 'details': if (item) { openDetailsSheet(item); } break;
            // Answered in the panel, which is opened first if it is not on
            // screen: the report is about the file that is being looked at.
            case 'pin_toggle': if (item) { togglePin(item.id, item.name); } break;
            case 'tree_pin_toggle': if (node) { togglePin(node.id, node.name); } break;
            case 'ws_send': if (item) { openWsSend(item); } break;
            case 'ask_assistant':
                var asked = assistantAsked(item);

                if (asked && window.pgAssistantPanel) {
                    // Focus comes back to the row when the column shuts.
                    window.pgAssistantPanel.ask(asked, document.querySelector('#explorer_content .explorer-item[data-kind="' + item.kind + '"][data-id="' + item.id + '"]'));
                }
                break;
            case 'where_used':
                if (item) {
                    // Below 1024 px the panel shows only as the Details sheet.
                    if (detailsSheetWidth()) { openDetailsSheet(item); } else { setSelection([item], item); }
                    window.requestAnimationFrame(function () {
                        var pane = document.getElementById('explorer_preview_pane');
                        pane.classList.remove('pane-hidden');
                        syncPaneButtons();
                        loadFileUsage(item, pane.querySelector('#preview_usage'));
                    });
                }
                break;
            case 'quick_edit_price': if (item) { quickEditFromMenu(item, 'price'); } break;
            case 'quick_edit_quantity': if (item) { quickEditFromMenu(item, 'quantity'); } break;
            case 'quick_edit_short': if (item) { quickEditFromMenu(item, 'short_description'); } break;
            case 'open_containing': if (item && item.folder_id) { exitAllFiles(item.folder_id); } break;
            case 'duplicate_find_replace':
                if (item && (item.kind === 'folder')) { window.location.href = 'duplicate_folder.php?id=' + item.id + '&send_to=' + encodeURIComponent(currentSendTo()); }
                break;
            case 'edit':
                if (!item) { break; }
                if (item.kind === 'folder') { openFolderSettings(item.id); }
                else if (item.kind === 'file') { openFileEditor(item); }
                else { window.location.href = item.edit_url + '&send_to=' + encodeURIComponent(currentSendTo()); }
                break;
            case 'download':
                if (item && !sayAddressRefused(item)) {
                    var link = document.createElement('a');
                    link.href = originalUrl(item.url);
                    link.download = item.name;
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                }
                break;
            case 'image_editor':
                if (item) { openItemCanvas(item); }
                break;
            case 'image_export':
                if (item) { openImageEditorFor(item, null, 'optimise'); }
                break;
            case 'optimize':
                // The same run the multi-select uses, for one file: it used
                // to leave for optimize.php and come back through the files
                // screen, which is gone.
                if (item) { runBulkOptimize([{ id: item.id }], 'optimize'); }
                break;
            case 'resize':
                if (item) { runBulkOptimize([{ id: item.id }], 'resize'); }
                break;
            case 'bulk_resize':
                runBulkOptimize(selectedItems().filter(itemResizable).map(function (each) { return { id: each.id }; }), 'resize');
                break;
            case 'access': if (item) { openAccessPanel(item); } break;
            case 'folder_settings': if (item) { openFolderSettings(item.id); } break;
            case 'webp':
                if (item) { runWebpConvert([{ id: item.id }]); }
                break;
            case 'bulk_webp':
                runWebpConvert(selectedItems().filter(function (each) {
                    return each.kind === 'file' && each.can_edit && WEBP_SOURCE_TYPES.indexOf(each.type) !== -1;
                }).map(function (each) { return { id: each.id }; }));
                break;
            case 'bulk_pages':
                openBulkPagesPanel(selectedItems().filter(function (each) { return each.kind === 'page'; }));
                break;
            case 'bulk_files':
                openBulkFilesPanel(selectedItems().filter(function (each) { return (each.kind === 'file') && each.can_edit; }));
                break;
            case 'bulk_products':
                // catalogTargets() rather than the selection alone: the store's
                // rule is "the selection, or the row that was clicked", and
                // every other entry on that menu follows it.
                openBulkProductsPanel(catalogTargets(item).filter(function (each) { return each.kind === 'product'; }));
                break;
            case 'new_short_link': openShortLinkWizard(); break;
            // A one-time link's address was shown once, when it was made.
            case 'short_link_visit': if (item && item.url) { window.open(item.url, '_blank', 'noopener'); } else if (item) { toast(L.link_no_visit, false); } break;
            case 'short_link_edit': if (item) { openShortLinkWizard(item); } break;
            // catalogTargets() is "the selection, or the row that was clicked":
            // the same rule the store uses. Written out longhand here it read
            // `selected`, which this function does not have -- so copy,
            // duplicate and delete all threw before they did anything.
            case 'short_link_copy': copyShortLinks(catalogTargets(item)); break;
            case 'short_link_paste': pasteShortLinks(); break;
            case 'short_link_duplicate': duplicateShortLinks(catalogTargets(item)); break;
            case 'short_link_delete': deleteShortLinks(catalogTargets(item)); break;
            case 'erp_open': if (item && item.url) { window.open(item.url, '_blank'); } break;
            case 'erp_download': erpDownload(item); break;
            // Where a document belongs, in this tab: these are the screens the
            // operator was about to open by hand.
            case 'erp_goto_doc': if (item && item.edit_url) { window.location.href = item.edit_url; } break;
            case 'erp_goto_account': if (item && item.account_url) { window.location.href = item.account_url; } break;
            case 'erp_goto_order': if (item && item.order_url) { window.location.href = item.order_url; } break;
            case 'erp_goto_invoice': if (item && item.invoice_url) { window.location.href = item.invoice_url; } break;
            case 'erp_open_folder': if (item && item.erp_folder) { enterErp(item.erp_folder); } break;
            case 'erp_copy_number':
                var numbersToCopy = selectedItems().map(function (each) { return each.number || ''; }).filter(function (each) { return each !== ''; });
                if (numbersToCopy.length > 0) { copyText(numbersToCopy.join('\n'), L.copied); }
                break;
            case 'backup_create': createBackup(); break;
            case 'backup_open': if (item) { enterBackups(item.path); } break;
            case 'backup_download': if (item) { window.location.href = backupDownloadUrl(item.path); } break;
            case 'backup_zip': if (item) { compressBackup(item); } break;
            case 'backup_rename': if (item) { beginBackupRename(item); } break;
            case 'backup_copy': if (item) { backupAction('explorer_backup_copy', item); } break;
            case 'backup_permissions': if (item) { openPermissionsPanel(item); } break;
            case 'backup_extract':
                if (item) {
                    toast(L.extracting + '...');
                    backupAction('explorer_backup_extract', item);
                }
                break;
            case 'backup_delete':
                (function () {
                    var targets = selectedItems();

                    if (targets.length === 0) { return; }

                    // No bin out here: the recycle bin is a folder inside the
                    // site and these files are not in the site.
                    if (!window.confirm(fmt(L.backup_delete_confirm, [targets.length]))) { return; }

                    var remaining = targets.length;

                    targets.forEach(function (target) {
                        api({ type: 'explorer_backup_delete', path: target.path }, function (response) {
                            remaining--;

                            if (response.status === 'error') { toast(response.message || L.request_failed, false); }
                            if (remaining === 0) { reload(); }
                        });
                    });
                })();
                break;
            case 'zip_create':
                (function () {
                    var parts = selectedItems().filter(function (each) {
                        return ((each.kind === 'file') || (each.kind === 'folder')) && each.can_edit;
                    });

                    if (parts.length === 0) { return; }

                    // One item names the archive after itself, several after
                    // the folder they are sitting in - what a desktop does.
                    var suggested = (parts.length === 1)
                        ? parts[0].name.replace(/\.[^.]+$/, '')
                        : (state.current ? state.current.name : L.archive_name);

                    toast(L.compressing + '...');

                    api({
                        type: 'explorer_zip_create',
                        target_folder_id: state.folderId,
                        name: suggested,
                        items: parts.map(function (each) { return { kind: each.kind, id: each.id }; })
                    }, function (response) {
                        // What was left out is told in a toast that stays.
                        if (response.status === 'partial') {
                            toast(response.message, true, null, { tone: 'warning', sticky: true });
                        } else {
                            toast(response.message || L.request_failed, response.status !== 'error');
                        }

                        if ((response.status !== 'error') && response.created && response.created.length > 0) {
                            if (state.recycle.available) {
                                pushUndo({ undo: { type: 'bin', items: response.created }, redo: null });
                            }

                            // The archive lands among everything else in the
                            // folder, so it is selected and put straight into
                            // rename: the operator names it while they still
                            // know which one it is.
                            state.pendingRename = { kind: 'file', id: response.created[0].id };
                        }

                        reload();
                    });
                })();
                break;
            case 'zip_extract':
                if (item) {
                    if (!window.confirm(fmt(L.extract_confirm, [item.name]))) { break; }

                    toast(L.extracting + '...');

                    api({ type: 'explorer_zip_extract', item_id: item.id }, function (response) {
                        // Names the server had to change are listed, as an
                        // upload lists them, in a toast that stays.
                        if ((response.status !== 'error') && response.renamed && response.renamed.length > 0) {
                            toast(response.message + ' ' + fmt(L.extracted_renamed, [response.renamed.join(', ')]), true, null, { tone: 'warning', sticky: true });
                        } else if (response.status === 'partial') {
                            toast(response.message, true, null, { tone: 'warning', sticky: true });
                        } else {
                            toast(response.message || L.request_failed, response.status !== 'error');
                        }

                        if (response.status !== 'error') {
                            (response.warnings || []).forEach(function (text) { toast(text, true, null, { tone: 'warning', sticky: true }); });
                        }

                        if ((response.status !== 'error') && response.created && response.created.length > 0 && state.recycle.available) {
                            pushUndo({ undo: { type: 'bin', items: response.created }, redo: null });
                        }

                        reload();
                    });
                }
                break;
            case 'design_on':
            case 'design_off':
                (function () {
                    var files = selectedItems().filter(function (each) { return each.kind === 'file'; });

                    if (files.length === 0) { return; }

                    api({
                        type: 'explorer_files_design',
                        design: (action === 'design_on') ? '1' : '0',
                        items: files.map(function (each) { return { id: each.id }; })
                    }, function (response) {
                        toast(response.message || L.request_failed, response.status !== 'error');
                        reload();
                    });
                })();
                break;
            case 'cut': clipboardSet('cut'); break;
            case 'copy': clipboardSet('copy'); break;
            case 'paste': clipboardPaste(insideCatalog() ? state.groupId : state.folderId); break;
            case 'paste_into': if (item) { clipboardPaste(item.id); } break;
            // The destination window works on what is picked out, and a right
            // click has already made the row under the pointer the selection.
            case 'move_to': openTransferDialog(transferSourceItems(), false); break;
            case 'copy_to': openTransferDialog(transferSourceItems(), true); break;
            case 'copy_url_full': copyAddresses(selectedItems(), 'full'); break;
            case 'copy_url_path': copyAddresses(selectedItems(), 'path'); break;
            case 'copy_url_html': copyAddresses(selectedItems(), 'html'); break;
            case 'copy_name':
                var namesToCopy = selectedItems().map(function (each) { return each.name || ''; }).filter(function (each) { return each !== ''; });
                if (namesToCopy.length > 0) { copyText(namesToCopy.join('\n'), L.copied); }
                break;
            case 'rename': if (item) { beginRename(item); } break;
            case 'bulk_rename': openBulkRenamePanel(); break;
            case 'duplicate': if (item) { duplicateItem(item); } break;
            case 'delete': deleteSelection(); break;
            case 'bulk_optimize':
                runBulkOptimize(selectedItems().filter(function (each) {
                    return each.kind === 'file' && each.can_edit && !each.optimized && OPTIMIZABLE_TYPES.indexOf(each.type) !== -1;
                }).map(function (each) { return { id: each.id }; }), 'optimize');
                break;

            case 'tree_open': if (node) { treeMakeWay(); load(node.id, highlightTree); } break;

            // The tree row carries the group id, which is all the edit screen
            // needs -- the group does not have to be in the listing for this.
            case 'tree_catalog_edit':
                if (node) { window.location.href = 'edit_product_group.php?id=' + node.id + '&send_to=' + encodeURIComponent(currentSendTo()); }
                break;
            case 'tree_new_folder': if (node) { createFolderInTree(node); } break;
            case 'tree_catalog_new_group': if (node) { createGroupInTree(node); } break;
            case 'tree_catalog_duplicate':
                if (node) {
                    api({
                        type: 'explorer_catalog_paste',
                        mode: 'copy',
                        target_group_id: (node.parentId || 0),
                        items: [{ kind: 'group', id: node.id }]
                    }, function (response) {
                        toast(response.message || L.request_failed, response.status !== 'error');
                        reload();
                    });
                }
                break;
            case 'tree_upload':
                if (node) {
                    openUploadModal();
                    // Right-clicking a folder in the tree means that folder,
                    // not the one the grid happens to be showing.
                    document.getElementById('upload_folder').value = String(node.id);
                }
                break;
            case 'tree_paste': if (node) { clipboardPaste(node.id); } break;
            case 'tree_rename': if (node) { beginTreeRename(node); } break;
            case 'tree_settings': if (node) { openFolderSettings(node.id); } break;
            case 'tree_access': if (node) { openAccessPanel({ id: node.id }); } break;
            case 'tree_duplicate_find_replace':
                if (node) { window.location.href = 'duplicate_folder.php?id=' + node.id + '&send_to=' + encodeURIComponent(currentSendTo()); }
                break;
            case 'tree_duplicate':
                if (node) {
                    api({ type: 'explorer_paste', target_folder_id: node.parentId, items: [{ kind: 'folder', id: node.id }] }, function (response) {
                        toast(response.message || L.request_failed, response.status !== 'error');

                        if ((response.status !== 'error') && response.created && response.created.length > 0 && state.recycle.available) {
                            pushUndo({ undo: { type: 'bin', items: response.created }, redo: null });
                        }

                        reload();
                    });
                }
                break;
            case 'tree_delete':
                if (node) {
                    // The tree lists no binned folder, so this one is live
                    // whatever the listing shows, the Recycle Bin included.
                    if (state.recycle.available) {
                        // A folder that still has content asks for its name
                        // first; an empty one just goes (undo covers it).
                        if (!node.empty) { openDeleteFolderModal(node.id, 'bin'); break; }
                        api({ type: 'explorer_recycle_delete', items: [{ kind: 'folder', id: node.id }] }, function (response) {
                            toast(response.message || L.request_failed, response.status !== 'error');

                            if (response.status !== 'error') {
                                pushUndo({
                                    undo: { type: 'restore', items: [{ kind: 'folder', id: node.id }] },
                                    redo: { type: 'bin', items: [{ kind: 'folder', id: node.id }] }
                                });
                            }

                            if (String(node.id) === String(state.folderId)) { load(0, highlightTree); } else { reload(); }
                        });
                    } else {
                        openDeleteFolderModal(node.id);
                    }
                }
                break;
        }
    }

    // ── Undo / redo ─────────────────────────────────────────────────────
    //
    // Each entry describes how to reverse an operation ("undo") and how to
    // apply it again ("redo"). Everything runs through the same API calls
    // the original action used, so all server-side access checks apply to
    // undo and redo exactly as they did the first time.

    var undoStack = [];
    var redoStack = [];

    function pushUndo(entry) {
        undoStack.push(entry);
        if (undoStack.length > 20) { undoStack.shift(); }
        redoStack = [];
        return entry;
    }

    // Saying what happened and offering to take it back, in one notice.
    //
    // The button does not call undoLast(): by the time somebody reaches for it
    // they may have moved a second thing, and undoing the top of the stack
    // would then undo the wrong one. The entry itself is remembered and looked
    // up by identity, so the offer either takes back what the notice named or
    // does nothing at all.
    function undoEntry(entry) {

        var at = undoStack.indexOf(entry);

        if (at === -1) { toast(L.nothing_to_undo, false); return; }

        undoStack.splice(at, 1);

        runOperation(entry.undo, function (result) {
            // Without an answer the step waits where it was, to be tried again.
            if (result.lost) { undoStack.splice(at, 0, entry); }
            else if (result.applied && entry.redo) { redoStack.push(entry); }

            operationToast(result, L.undone, L.undone_part);
            reload();
        });
    }

    // partial: some of the items stayed out, and the message says why.
    function undoToast(message, entry, partial) {
        toast(message, true, (entry && entry.undo) ? { label: L.undo, run: function () { undoEntry(entry); } } : null, partial ? { tone: 'warning' } : null);
    }

    // A refusal to bin or delete. One for the site's live theme offers the
    // screen where another theme is activated first; any other is plain text.
    function refusalToast(response) {
        toast(response.message || L.request_failed, false, liveThemeAction(response), { stacked: true });
    }

    function liveThemeAction(response) {
        return response.live_theme_url
            ? { label: L.all_themes, run: function () { window.location.href = response.live_theme_url; } }
            : null;
    }

    // The Undo toast after a move to the bin counts what the server moved,
    // not what was selected. When some items stayed, the server's message
    // carries the reasons: the catalog's already starts with the count, so
    // it becomes the Undo text; the file manager's holds only the reasons,
    // so it follows as a danger toast.
    function binToast(response, selectedCount, entry, catalog) {
        var moved = Number(catalog ? response.count : response.binned);
        var stayed = ((response.status === 'partial') || (Number(response.skipped) > 0));

        if (isNaN(moved)) { moved = selectedCount; }

        // A product in the bin that subscriptions go on renewing: the server's
        // own markup with the link, which says what stayed too, kept until
        // it is closed.
        if (catalog && response.message_html) {
            toast(response.message_html, true, { label: L.undo, run: function () { undoEntry(entry); } }, { html: true, tone: 'warning', sticky: true, stacked: true });
            return;
        }

        if (stayed && catalog && response.message) {
            undoToast(response.message, entry);
            return;
        }

        undoToast(fmt(L.moved_to_bin_count, [moved]), entry);

        if (stayed) { refusalToast(response); }
    }

    // What a delete put in the bin, for its undo: an item that was in the bin
    // already was put there by somebody else and is not taken back.
    function binnedItems(response, items) {
        return Array.isArray(response.binned_items) ? response.binned_items : items;
    }

    // The requests an undo or a redo is made of, in the order they are sent.
    function operationRequests(op) {
        if (!op) { return []; }

        switch (op.type) {

            // The bin takes nothing from a move, only from a delete, so what
            // was dragged out of it goes back by one.
            case 'move-groups':
                return op.groups.map(function (group) {
                    return group.bin
                        ? { type: 'explorer_recycle_delete', items: group.items }
                        : { type: 'explorer_move', target_folder_id: group.target, items: group.items };
                });

            // The server hands back the steps that put a paste back, expressed with
            // the endpoints that already exist, and they are replayed in order.
            case 'catalog_steps':
                return (op.steps || []).map(function (step) {
                    if (step.type === 'paste') {
                        return {
                            type: 'explorer_catalog_paste',
                            target_group_id: step.target_group_id,
                            source_group_id: step.source_group_id,
                            mode: step.mode,
                            items: step.items
                        };
                    }

                    if (step.type === 'recycle') { return { type: 'explorer_catalog_recycle', items: step.items }; }

                    if (step.type === 'membership_remove') {
                        return { type: 'explorer_catalog_membership_remove', product_id: step.product_id, group_id: step.group_id };
                    }

                    return null;
                }).filter(Boolean);

            // A batch rename is undone one name at a time through the same
            // endpoint that made it, in the reverse order: two rows may have
            // swapped names, and putting the second back first frees the name
            // the first one is waiting for.
            case 'rename-many':
                return (op.items || []).map(function (step) {
                    return { type: op.endpoint, item_kind: step.kind, item_id: step.id, name: step.name };
                });

            // The catalog has its own pair: the flag and the published state travel
            // together, so it cannot ride on the folder bin's endpoints.
            case 'catalog_restore': return [{ type: 'explorer_catalog_restore', items: op.items }];
            case 'catalog_recycle': return [{ type: 'explorer_catalog_recycle', items: op.items }];

            case 'catalog_rename': return [{ type: 'explorer_catalog_rename', item_kind: op.kind, item_id: op.id, name: op.name }];
            case 'catalog_enable': return [{ type: 'explorer_catalog_enable', items: op.items, enabled: op.enabled, exact: !!op.exact }];
            case 'catalog_field': return [{ type: 'explorer_catalog_quick_edit', item_id: op.id, field: op.field, value: op.value, was: op.was }];

            case 'restore': return [{ type: 'explorer_recycle_restore', items: op.items }];
            case 'bin': return [{ type: 'explorer_recycle_delete', items: op.items }];
            case 'rename': return [Object.assign({ type: 'explorer_rename', item_kind: op.kind, item_id: op.id, name: op.name }, op.redirect ? { name_redirect: '1' } : {})];
        }

        return [];
    }

    // Sends an operation's requests one after another and hands on what came
    // of them: applied, when any of it was done; refused, the answers that
    // refused all or a part; lost, when a request got no answer, after which
    // nothing more is sent. A refused step does not stop the ones after it.
    function runOperation(op, done) {
        var requests = operationRequests(op);
        var result = { applied: false, refused: [], lost: false };

        (function next() {
            var request = requests.shift();

            if (!request) { done(result); return; }

            api(request, function (response) {
                var ok = (response.status === 'success') || (response.status === 'partial');

                if (ok) { result.applied = true; }
                if (ok && response.message_html) { result.html = response.message_html; }
                if (ok && /_restore$/.test(request.type)) { result.restored = response; }
                if ((response.status !== 'success') || (Number(response.skipped) > 0)) { result.refused.push(response); }

                next();
            }, function (xhr) {
                result.lost = true;
                result.lostText = failedText(xhr);
                done(result);
            });
        })();
    }

    // What an undo or a redo came to. It is told as done only when nothing
    // was refused; otherwise the server's reasons are shown, each once.
    function operationToast(result, doneText, partText) {
        if (result.lost) { toast(result.lostText, false); return; }

        // A restore says itself what came back and what was put elsewhere or
        // renamed, as Restore in the bin does.
        if ((result.refused.length === 0) && result.restored) { restoreToast(result.restored); return; }
        if ((result.refused.length === 0) && result.html) { toast(result.html, true, null, { html: true, tone: 'warning', sticky: true }); return; }
        if (result.refused.length === 0) { toast(doneText); return; }

        var reasons = [];
        var action = null;

        result.refused.forEach(function (response) {
            var reason = response.message || L.request_failed;

            if (reasons.indexOf(reason) === -1) { reasons.push(reason); }
            action = action || liveThemeAction(response);
        });

        toast((result.applied ? [partText] : []).concat(reasons).join(' '), false, action, result.applied ? { tone: 'warning', stacked: true } : { stacked: true });
    }

    function undoLast() { undoEntry(undoStack[undoStack.length - 1]); }

    function redoLast() {
        var entry = redoStack.pop();

        if (!entry) { toast(L.nothing_to_redo, false); return; }

        runOperation(entry.redo, function (result) {
            if (result.lost) { redoStack.push(entry); }
            else if (result.applied) { undoStack.push(entry); }

            operationToast(result, L.redone, L.redone_part);
            reload();
        });
    }

    // Group items by the folder they were in when the operation ran, so the
    // inverse move can put every item back where it came from. What came out
    // of the Recycle Bin makes one group of its own, binned again.
    function moveUndoGroups(items) {
        var groups = {};
        var binned = [];

        items.forEach(function (item) {
            if (item.from_bin) {
                if (['file', 'page', 'folder'].indexOf(item.kind) !== -1) { binned.push({ kind: item.kind, id: item.id }); }
                return;
            }

            var source = item.source_folder_id;
            if (!source || source <= 0) { return; }
            if (!groups[source]) { groups[source] = []; }
            groups[source].push({ kind: item.kind, id: item.id });
        });

        return Object.keys(groups).map(function (key) {
            return { target: parseInt(key, 10), items: groups[key] };
        }).concat((binned.length > 0) ? [{ bin: true, items: binned }] : []);
    }

    // The sent items a move really moved: its answer names them. The others
    // stayed where they were, and Undo has nothing to do with them.
    function itemsMoved(items, response) {
        if (!Array.isArray(response.moved_items)) { return items; }

        return items.filter(function (item) {
            return response.moved_items.some(function (moved) { return (moved.kind === item.kind) && (String(moved.id) === String(item.id)); });
        });
    }

    function sourceFolderOf(item) {
        if (state.mode === 'all' && item.folder_id) { return item.folder_id; }
        return state.folderId;
    }

    // What the entry that opens the destination window should be called here.
    //
    // In the flat catalog lists there is no group to be taken out of, so the
    // window offers the add alone and the entry has to say so: an operator who
    // presses "Move to" and is handed "Add to group" has been told the wrong
    // thing about what is going to happen.
    function transferMenuLabel() {

        if (!insideCatalog()) { return L.move_to; }

        return ((state.groupId > 0) && (state.allFilter === '')) ? L.move_to : L.add_to_group;
    }

    // The selection in the shape a transfer wants it: the folder each item is
    // in today rides along, which is what lets an undo put a mixed selection
    // back folder by folder rather than piling it into one.
    function transferSourceItems() {
        return selectedItems().map(function (item) {
            return { kind: item.kind, id: item.id, name: item.name, source_folder_id: sourceFolderOf(item), from_bin: insideBin() };
        });
    }

    // Putting a set of items somewhere else.
    //
    // Dropping onto a folder and picking a destination from the "Move to"
    // window are the same operation asked for two different ways, so they run
    // the same code: the same endpoints, the same refusals, the same undo
    // entry. The items carry source_folder_id where they have one, which is
    // what lets a move be put back folder by folder.
    function transferItemsTo(targetId, items, copy, done) {

        function finish() { if (done) { done(); } }

        // In the store a drop is the same operation the clipboard performs, so
        // it goes through the same endpoint rather than a second one that could
        // drift from it.
        if (insideCatalog()) {

            api({
                type: 'explorer_catalog_paste',
                target_group_id: targetId,
                source_group_id: state.groupId || 0,
                mode: copy ? 'copy' : 'cut',
                items: items.map(function (each) { return { kind: each.kind, id: each.id }; })
            }, function (response) {

                if (response.status === 'error') { toast(response.message || L.request_failed, false); finish(); return; }

                var entry = ((response.undo_steps) && (response.undo_steps.length > 0))
                    ? pushUndo({ undo: { type: 'catalog_steps', steps: response.undo_steps }, redo: null })
                    : null;

                undoToast(response.message || L.moved, entry);
                reload();
                finish();
            });

            return;
        }

        // Dropping something onto the folder it is already in is a no-op.
        if (!copy && (targetId === state.folderId) && items.every(function (each) { return each.kind !== 'folder'; })) {
            var allHere = items.every(function (each) { return !!findItem(each.kind, each.id); });
            if (allHere) { finish(); return; }
        }

        if (copy) {

            api({ type: 'explorer_paste', target_folder_id: targetId, items: items }, function (response) {

                if (response.status === 'error') { toast(response.message || L.request_failed, false); finish(); return; }

                var entry = (response.created && (response.created.length > 0) && state.recycle.available)
                    ? pushUndo({ undo: { type: 'bin', items: response.created }, redo: null })
                    : null;

                undoToast(response.message || L.pasted, entry, response.status === 'partial');
                reload();
                finish();
            });

            return;
        }

        var plainItems = items.map(function (each) { return { kind: each.kind, id: each.id }; });

        api({ type: 'explorer_move', target_folder_id: targetId, items: plainItems }, function (response) {

            if (response.status === 'error') { toast(response.message || L.request_failed, false); finish(); return; }

            var groups = moveUndoGroups(itemsMoved(items, response));

            var entry = (groups.length > 0)
                ? pushUndo({
                    undo: { type: 'move-groups', groups: groups },
                    redo: { type: 'move-groups', groups: [{ target: targetId, items: itemsMoved(plainItems, response) }] }
                })
                : null;

            undoToast(response.message || L.moved, entry, response.status === 'partial');
            reload();
            finish();
        });
    }

    // ── Choosing a destination ──────────────────────────────────────────

    var transferModal = null;
    var transferState = null;

    // Every place the selection may be put, in tree order with a depth.
    //
    // Both endpoints already exist and are already the authority on who may
    // write where -- explorer_folder_options runs check_edit_access on each
    // row, and the store's group list is the one the bulk panel uses. Asking
    // them rather than deriving a list from what happens to be on screen is
    // what makes a folder four levels down reachable at all.
    function loadTransferTargets(done) {

        if (insideCatalog()) {
            api({ type: 'explorer_bulk_product_options' }, function (response) {
                done((response.status === 'success') ? (response.groups || []) : null, response.message);
            });
            return;
        }

        api({ type: 'explorer_folder_options' }, function (response) {
            done((response.status === 'success') ? (response.folders || []) : null, response.message);
        });
    }

    // Destinations the operation would be refused at, worked out before the
    // list is drawn rather than after the request comes back.
    //
    // A folder cannot be moved into itself or into anything under it, and the
    // list arrives in tree order -- a row's subtree is everything that follows
    // it with a greater depth -- so the block is a single pass.
    function transferBlockedIds(targets, items, copy) {

        var blocked = {};

        var containerKind = insideCatalog() ? 'group' : 'folder';

        items.forEach(function (item) {

            if (item.kind !== containerKind) { return; }

            var at = -1;

            targets.forEach(function (target, index) {
                if ((at === -1) && (String(target.id) === String(item.id))) { at = index; }
            });

            if (at === -1) { return; }

            blocked[targets[at].id] = true;

            for (var index = at + 1; index < targets.length; index++) {
                if (targets[index].depth <= targets[at].depth) { break; }
                blocked[targets[index].id] = true;
            }
        });

        // Moving something into the place it already is does nothing. Copying
        // there is a duplicate, which is a real request, so it stays open.
        if (!copy) {
            blocked[insideCatalog() ? (state.groupId || 0) : state.folderId] = true;
        }

        return blocked;
    }

    // A pick redraws the whole list, which takes the focused row away with
    // it; focus goes back to the row drawn for the same target so the next
    // Tab or arrow starts from the pick, not from the top of the dialog.
    function focusPickerRow(containerId, attribute, id) {
        var row = document.getElementById(containerId).querySelector('[' + attribute + '="' + Number(id) + '"]');
        if (row && !row.disabled) { row.focus(); }
    }

    // The empty text of a picker replaces its rows silently; it is said once
    // through the status region when it appears, not again on every key.
    var pickerEmptySaid = {};

    function announcePickerEmpty(picker, text) {
        if (pickerEmptySaid[picker] === text) { return; }
        pickerEmptySaid[picker] = text;
        if (text === '') { return; }
        var region = document.getElementById('explorer_search_status');
        if (region) { region.textContent = text; }
    }

    function renderTransferTargets() {

        if (!transferState) { return; }

        var container = document.getElementById('transfer_targets');
        var filter = searchFold((document.getElementById('transfer_filter').value || '').trim());
        var here = insideCatalog() ? (state.groupId || 0) : state.folderId;
        var html = '';
        var shown = 0;

        transferState.targets.forEach(function (target) {

            if (filter && (searchFold(target.name).indexOf(filter) === -1)) { return; }

            var blocked = !!transferState.blocked[target.id];
            var indent = 'padding-left:' + (0.75 + (Math.min(target.depth, 8) * 0.9)) + 'rem;';

            shown++;

            html += '<button type="button" class="list-group-item list-group-item-action d-flex align-items-center gap-3' +
                (blocked ? ' disabled' : '') +
                ((String(target.id) === String(transferState.picked)) ? ' active" aria-pressed="true' : '" aria-pressed="false') +
                '" style="' + indent + '" data-target-id="' + target.id + '"' + (blocked ? ' disabled' : '') + '>' +
                '<i class="bi ' + (insideCatalog() ? 'bi-boxes' : 'bi-folder-fill') + '"></i>' +
                '<span class="text-truncate">' + esc(target.name) + '</span>' +
                (target.archived ? ('<span class="badge theme-secondary ms-1">' + esc(L.archived) + '</span>') : '') +
                ((String(target.id) === String(here)) ? ('<span class="ms-auto small fg-secondary">' + esc(L.you_are_here) + '</span>') : '') +
                '</button>';
        });

        container.innerHTML = (shown > 0)
            ? html
            : ('<div class="text-center fg-secondary small py-5">' + esc(L.no_target_match) + '</div>');

        announcePickerEmpty('transfer', (shown > 0) ? '' : L.no_target_match);
        syncTransferButtons();
    }

    function syncTransferButtons() {

        var picked = (transferState && transferState.picked);
        var ready = ((picked !== null) && (picked !== undefined));

        document.getElementById('transfer_confirm_button').disabled = !ready;
        document.getElementById('transfer_secondary_button').disabled = !ready;
    }

    function openTransferDialog(items, copy) {

        if ((!items) || (items.length === 0)) { return; }

        var catalog = insideCatalog();
        var title = document.getElementById('transfer_modal_title');
        var confirmButton = document.getElementById('transfer_confirm_button');
        var secondaryButton = document.getElementById('transfer_secondary_button');
        var container = document.getElementById('transfer_targets');

        // A product lives in as many groups as it was put in, so in the store
        // moving and adding end somewhere different and both are offered by
        // name -- but only where both are true:
        //
        //   A group is not a member of anything, it sits somewhere. Moving one
        //   reparents it; the copy the same endpoint would make is a deep
        //   duplicate of the whole subtree, which is not what "add to group"
        //   says, so a selection with a group in it is offered the move alone.
        //
        //   In the flat lists there is no group to be taken out of, so a move
        //   would do exactly what the add does. Offering both would be two
        //   buttons for one result.
        var allProducts = catalog && items.every(function (each) { return each.kind === 'product'; });
        var hasSourceGroup = catalog && (state.groupId > 0) && (state.allFilter === '');
        var offerAdd = allProducts;
        var offerMove = (!catalog) || (!allProducts) || hasSourceGroup;

        transferState = { items: items, copy: !!copy, targets: [], blocked: {}, picked: null };

        title.textContent = catalog ? L.choose_group : L.choose_folder;
        document.getElementById('transfer_summary').textContent = fmt(L.items_selected, [items.length]);
        document.getElementById('transfer_filter').value = '';

        // Whichever buttons are being shown, said in the same order, because a
        // single sentence under two buttons reads as belonging to the one that
        // was pressed.
        var notes = '';

        if (offerAdd) {
            notes += '<div><i class="bi bi-plus-circle me-1"></i>' + esc(L.add_to_group) + ': ' + esc(L.add_to_group_note) + '</div>';
        }

        if (offerMove && catalog && allProducts) {
            notes += '<div><i class="bi bi-arrow-right-circle me-1"></i>' + esc(L.move_into_group) + ': ' + esc(L.move_into_group_note) + '</div>';
        }

        document.getElementById('transfer_note').innerHTML = notes;
        container.innerHTML = '<div class="text-center py-5"><span class="spinner-border spinner-border-sm fg-secondary"></span></div>';

        confirmButton.innerHTML = '<i class="bi bi-arrow-right-circle me-1"></i>' +
            esc(catalog ? (offerMove ? L.move_into_group : L.add_to_group) : (copy ? L.copy_here : L.move_here));
        secondaryButton.innerHTML = '<i class="bi bi-plus-circle me-1"></i>' + esc(L.add_to_group);
        secondaryButton.classList.toggle('d-none', !(offerAdd && offerMove));
        confirmButton.disabled = true;
        secondaryButton.disabled = true;

        // The main button is the move where one is offered; where it is not,
        // it is the add, and pressing it must not send a cut that the server
        // would quietly turn into one anyway.
        transferState.confirmCopy = catalog ? (!offerMove) : !!copy;

        if (!transferModal) { transferModal = pgUI.dialog.get(document.getElementById('transfer_modal')); }

        transferModal.show();

        loadTransferTargets(function (targets, message) {

            if (!transferState) { return; }

            if (!targets) {
                container.innerHTML = '';
                toast(message || L.request_failed, false);
                hideModal(transferModal, 'transfer_modal');
                return;
            }

            transferState.targets = targets;
            transferState.blocked = transferBlockedIds(targets, items, !!copy);
            pickerEmptySaid.transfer = '';
            renderTransferTargets();
        });
    }

    function runTransferDialog(copy) {

        if ((!transferState) || (transferState.picked === null)) { return; }

        var items = transferState.items;
        var target = transferState.picked;

        hideModal(transferModal, 'transfer_modal');
        transferState = null;

        transferItemsTo(target, items, copy);
    }

    // ── Send to a Workspace channel ─────────────────────────────────────
    //
    // The channels are asked for each time the window opens, so one joined a
    // minute ago is there; ws_library_attach checks the file, the channel and
    // the sender again before it posts the copy.

    var wsSendModal = null;
    var wsSendState = null;

    function insideWorkspaceFolder() {
        if ((wsFolderId <= 0) || (state.mode !== 'browse')) { return false; }
        if (Number(state.folderId) === wsFolderId) { return true; }

        return (state.breadcrumb || []).some(function (crumb) { return Number(crumb.id) === wsFolderId; });
    }

    function wsAction(action, data, done) {
        api(Object.assign({}, data, { action: action }), function (response) {
            if (response.status !== 'success') {
                toast(response.message || L.request_failed, false);
                done(null);
                return;
            }

            done(response.data || {});
        }, function () {
            toast(L.request_failed, false);
            done(null);
        });
    }

    function renderWsSendChannels() {
        if (!wsSendState) { return; }

        var container = document.getElementById('ws_send_channels');
        var filter = searchFold((document.getElementById('ws_send_filter').value || '').trim());
        var html = '';

        wsSendState.channels.forEach(function (channel) {
            if (filter && (searchFold(channel.name).indexOf(filter) === -1)) { return; }

            var tint = /^#[0-9a-f]{3,8}$/i.test(channel.hex || '') ? (' style="color:' + channel.hex + '"') : '';
            var iconName = /^bi-[a-z0-9-]+$/.test(channel.icon || '') ? channel.icon : 'bi-hash';

            // A channel's own icon carries the mark of its kind in its corner
            // (includes/workspace/channel_icons.php).
            var badgeName = /^bi-[a-z0-9-]+$/.test(channel.badge || '') ? channel.badge : '';
            var sign = badgeName
                ? '<span class="ws-icon-badged" aria-hidden="true"' + tint + '><i class="bi ' + iconName + '"></i><i class="bi ' + badgeName + ' ws-icon-badge"></i></span>'
                : '<i class="bi ' + iconName + '"' + tint + ' aria-hidden="true"></i>';

            html += '<button type="button" class="list-group-item list-group-item-action d-flex align-items-center gap-3' +
                ((String(channel.id) === String(wsSendState.picked)) ? ' active" aria-pressed="true' : '" aria-pressed="false') +
                '" data-channel-id="' + Number(channel.id) + '">' +
                sign +
                '<span class="text-truncate">' + esc(channel.name) + '</span></button>';
        });

        var empty = '';

        if (html === '') {
            empty = wsSendState.channels.length ? L.no_target_match : L.ws_send_none;
            html = '<div class="text-center fg-secondary small py-5">' + esc(empty) + '</div>';
        }

        container.innerHTML = html;
        announcePickerEmpty('ws_send', empty);
        document.getElementById('ws_send_confirm_button').disabled = (wsSendState.picked === null) || wsSendState.busy;
    }

    function openWsSend(item) {
        if ((!wsSend) || (!item) || (item.kind !== 'file')) { return; }

        var modalElement = document.getElementById('ws_send_modal');

        if (!wsSendModal) {
            wsSendModal = pgUI.dialog.get(modalElement);

            document.getElementById('ws_send_filter').addEventListener('input', renderWsSendChannels);

            document.getElementById('ws_send_channels').addEventListener('click', function (event) {
                var row = event.target.closest('[data-channel-id]');

                if ((!row) || (!wsSendState)) { return; }

                wsSendState.picked = Number(row.getAttribute('data-channel-id'));
                renderWsSendChannels();
                focusPickerRow('ws_send_channels', 'data-channel-id', wsSendState.picked);
            });

            document.getElementById('ws_send_confirm_button').addEventListener('click', runWsSend);

            pgUI.dialog.on(modalElement, 'shown', function () {
                document.getElementById('ws_send_filter').focus();
            });
        }

        wsSendState = { file: item, channels: [], picked: null, busy: false };

        document.getElementById('ws_send_title').textContent = item.name;
        document.getElementById('ws_send_filter').value = '';
        document.getElementById('ws_send_body').value = '';
        document.getElementById('ws_send_confirm_button').disabled = true;
        document.getElementById('ws_send_channels').innerHTML =
            '<div class="text-center py-5"><span class="spinner-border spinner-border-sm fg-secondary"></span></div>';

        wsSendModal.show();

        wsAction('ws_library_channels', {}, function (data) {
            if (!wsSendState) { return; }

            if (!data) {
                hideModal(wsSendModal, 'ws_send_modal');
                wsSendState = null;
                return;
            }

            wsSendState.channels = data.channels || [];

            // One channel is the choice already made.
            if (wsSendState.channels.length === 1) {
                wsSendState.picked = Number(wsSendState.channels[0].id);
            }

            pickerEmptySaid.ws_send = '';
            renderWsSendChannels();
        });
    }

    function runWsSend() {
        if ((!wsSendState) || (wsSendState.picked === null) || wsSendState.busy) { return; }

        var sending = wsSendState;

        sending.busy = true;
        renderWsSendChannels();

        wsAction('ws_library_attach', {
            channel_id: sending.picked,
            file_id: sending.file.id,
            body: document.getElementById('ws_send_body').value
        }, function (data) {
            sending.busy = false;

            if (!data) {
                renderWsSendChannels();
                return;
            }

            hideModal(wsSendModal, 'ws_send_modal');
            wsSendState = null;

            toast(fmt(L.ws_sent, [(data.channel && data.channel.name) || '']), true, data.url ? {
                label: L.ws_open_channel,
                run: function () { window.open(data.url, '_blank', 'noopener'); }
            } : null);
        });
    }

    // ── Clipboard ───────────────────────────────────────────────────────

    function clipboardSet(mode) {

        if (insideCatalogBin() || insideErp()) { return; }

        // The bin's menu offers Restore and Delete permanently, not Copy or
        // Cut, and the keys follow it: a binned row carries its parked
        // "pgbin_<id>_" name, which a copy or a cut would put on the site.
        if (insideBin()) { toast(L.bin_restore_first, false); return; }

        var items = selectedItems();

        if (items.length === 0) { return; }

        var sourceSnapshot = items.map(function (item) {
            return { kind: item.kind, id: item.id, name: item.name, source_folder_id: sourceFolderOf(item) };
        });

        var keys = {};
        items.forEach(function (item) { keys[itemKey(item)] = true; });

        state.clipboard = {
            mode: mode,
            area: insideCatalog() ? 'catalog' : 'files',
            sourceGroupId: state.groupId || 0,
            keys: keys,
            items: sourceSnapshot.filter(function (item) {
                return items.some(function (kept) { return kept.kind === item.kind && kept.id === item.id; });
            })
        };

        renderContent();
        applySelectionClasses();
        renderStatusbar();
        toast(fmt(mode === 'cut' ? L.clipboard_cut : L.clipboard_copy, [state.clipboard.items.length]));
    }

    function clipboardPaste(targetFolderId) {

        if (!state.clipboard) { toast(L.clipboard_empty, false); return; }

        // The store pastes through its own endpoint, and its two kinds mean
        // different things: a group changes parent or is duplicated, while a
        // product changes which groups list it. Nothing crosses between the
        // two areas -- a clipboard filled among folders has nothing to say to
        // a product group.
        if (insideCatalog()) {

            if (state.clipboard.area !== 'catalog') { toast(L.clipboard_empty, false); return; }

            catalogPaste(targetFolderId);
            return;
        }

        if (state.clipboard.area === 'catalog') { toast(L.clipboard_empty, false); return; }

        var payload = state.clipboard.items.map(function (item) { return { kind: item.kind, id: item.id }; });

        if (state.clipboard.mode === 'cut') {
            var movedItems = state.clipboard.items.slice();

            api({ type: 'explorer_move', target_folder_id: targetFolderId, items: payload }, function (response) {

                if (response.status === 'error') { toast(response.message || L.request_failed, false); return; }

                var groups = moveUndoGroups(itemsMoved(movedItems, response));

                var entry = (groups.length > 0)
                    ? pushUndo({
                        undo: { type: 'move-groups', groups: groups },
                        redo: { type: 'move-groups', groups: [{ target: targetFolderId, items: itemsMoved(payload, response) }] }
                    })
                    : null;

                undoToast(response.message || L.moved, entry, response.status === 'partial');
                state.clipboard = null;
                reload();
            });
        } else {
            api({ type: 'explorer_paste', target_folder_id: targetFolderId, items: payload }, function (response) {

                if (response.status === 'error') { toast(response.message || L.request_failed, false); return; }

                var entry = (response.created && (response.created.length > 0) && state.recycle.available)
                    ? pushUndo({ undo: { type: 'bin', items: response.created }, redo: null })
                    : null;

                undoToast(response.message || L.pasted, entry, response.status === 'partial');
                reload();
            });
        }
    }

    function duplicateItem(item) {

        // A group is copied next to itself, the way a folder is: the copy
        // endpoint is the store's own, because a group id means nothing in
        // the folder tables.
        if (insideCatalog()) {

            api({
                type: 'explorer_catalog_paste',
                mode: 'copy',
                target_group_id: (item.parent_id || state.groupId || 0),
                items: [{ kind: item.kind, id: item.id }]
            }, function (response) {
                toast(response.message || L.request_failed, response.status !== 'error');
                reload();
            });

            return;
        }

        // A copy belongs beside the original, not beside wherever the operator
        // happens to be standing. The two are the same thing inside a folder,
        // and not the same thing at all in the Files, Pictures and Pages views:
        // those list every folder at once, so there is no folder being stood in
        // and state.folderId is zero there. A duplicate asked for from one of
        // those lists therefore arrived with no destination and came back as
        // "Invalid request." Every row carries the folder it lives in, which is
        // the only answer that is right in both places.
        var target = (item.kind === 'folder') ? item.parent_id : (item.folder_id || state.folderId);

        api({ type: 'explorer_paste', target_folder_id: target, items: [{ kind: item.kind, id: item.id }], duplicate: true }, function (response) {
            toast(response.message || L.request_failed, response.status !== 'error', null, (response.status === 'partial') ? { tone: 'warning' } : null);

            if ((response.status !== 'error') && response.created && response.created.length > 0 && state.recycle.available) {
                pushUndo({ undo: { type: 'bin', items: response.created }, redo: null });
            }

            reload();
        });
    }

    // ── Taking a backup ─────────────────────────────────────────────────
    //
    // Seven server steps rather than one request.  A large site would run past
    // the time limit in a single call, so the work is cut into pieces and each
    // piece hands the next the name the first one settled on.  The name is
    // left empty here: the server then makes one out of the host and the
    // minute, exactly as the Backups screen does.
    //
    // It goes through the same action that screen posts to, so there is one
    // implementation of taking a backup and not a second one living in here.
    var BACKUP_STEPS = [
        { step: 'create_backup_folder', share: 15 },
        { step: 'create_mysql_dumb', share: 30 },
        { step: 'clear_files_and_layouts', share: 45 },
        { step: 'move_files', share: 60 },
        { step: 'move_layouts', share: 75 },
        { step: 'create_htaccess_and_config', share: 90 },
        { step: 'check', share: 100 }
    ];

    var backupRunning = false;

    function createBackup() {

        // Two at once would write into the same folder from two directions.
        if ((!insideBackups()) || ((state.backupPath || '') !== '') || (backupRunning)) { return; }

        var name = '';
        var at = 0;

        backupRunning = true;
        setProgress(L.backing_up, 0, 100);

        function step() {

            if (at >= BACKUP_STEPS.length) {

                backupRunning = false;
                clearProgress();
                toast(L.backup_created);

                // Straight into renaming it.  The name the server gives a
                // backup says when it was taken and nothing about why, and the
                // moment somebody knows why is this one -- a week later,
                // looking at eight folders named after eight timestamps, nobody
                // does.
                reload(function () { beginRenameByName(name); });

                return;
            }

            var current = BACKUP_STEPS[at];

            sendPanelRequest({ action: 'software_backup', step: current.step, backup_name: name }, function (response) {

                response = response || {};

                if (response.status !== 'success') {
                    backupRunning = false;
                    clearProgress();
                    toast(response.message || L.request_failed, false);
                    return;
                }

                // The first step is the one that decides the name; the rest
                // repeat it back, and every step has to be told it.
                name = response.backup_name || name;

                setProgress(L.backing_up, current.share, 100);

                at++;
                step();
            }, function () {
                backupRunning = false;
                clearProgress();
                toast(L.request_failed, false);
            });
        }

        step();
    }

    // The freshly written folder, found by the name the server settled on --
    // there is no id to hold on to across a reload here, because a backup is a
    // folder on disk and its name is its identity.
    function beginRenameByName(name) {

        if (!name) { return; }

        var target = null;

        (state.ordered || []).forEach(function (candidate) {

            if ((!target) && (String(candidate.name) === String(name))) { target = candidate; }
        });

        if (!target) { return; }

        setSelection([target], target);
        beginRename(target);
    }

    // ── Short links ─────────────────────────────────────────────────────
    //
    // A short link belongs to no folder, so the folder verbs do not apply to
    // it: there is nowhere to move one into and nothing to move it out of.
    // Copy and paste therefore mean here what duplicate means -- a second link
    // to the same place, under a free name -- and that is one action on the
    // server rather than two that would have to agree with each other.

    var importZipModal = null;
    var shortLinkModal = null;
    var shortLinkOptions = null;
    var shortLinkSaving = false;

    // The lists the open window draws from: shortLinkOptions, or for a link
    // whose product or group is in the Recycle Bin, lists that keep that one.
    var shortLinkLists = null;

    // The row the window is open on, when it was opened to change one rather
    // than to make one. Null means it is making a new link.
    var shortLinkEditing = null;

    // The window is showing the address of the one-time link just made.
    var shortLinkResult = false;

    // The address of a one-time link is shown once, when it is made: the
    // server keeps only its hash. Copied from here, or lost. qr is the same
    // address as SVG markup drawn by the server (pg_qr_svg()); nothing else
    // goes into that string, so it is inserted as it is.
    function showShortLinkAddress(address, qr) {

        var body = document.getElementById('short_link_modal_body');

        body.innerHTML =
            '<p class="mb-3">' + esc(L.link_once_note) + '</p>' +
            (qr ? '<div class="text-center mb-5"><div data-pg-secret class="d-inline-block border rounded-4 p-3 bg-white" style="width:200px">' + qr + '</div></div>' : '') +
            '<div class="input-group">' +
                '<input data-pg-secret type="text" class="form-control font-monospace" id="sl_address" aria-label="' + esc(L.link_once_title) + '" readonly value="' + esc(address) + '" />' +
                '<button type="button" class="btn btn-outline theme-primary" id="sl_address_copy"><span class="bi bi-clipboard me-1"></span>' + esc(L.link_copy) + '</button>' +
            '</div>';

        document.getElementById('short_link_modal_label').innerHTML =
            '<span class="bi bi-link-45deg me-3"></span>' + esc(L.link_once_title);

        document.getElementById('short_link_create_button').innerHTML =
            '<span class="bi bi-check-lg me-1"></span>' + esc(L.link_done);

        shortLinkResult = true;

        var field = document.getElementById('sl_address');

        field.addEventListener('focus', function () { field.select(); });

        document.getElementById('sl_address_copy').addEventListener('click', function () {

            var button = this;
            var done = function () {
                button.innerHTML = '<span class="bi bi-check2 me-1"></span>' + esc(L.link_copied);
            };

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(address).then(done, function () { field.select(); });
            } else {
                field.select();
            }
        });

        // Back on the list once the window closes, with the new link in it.
        pgUI.dialog.on('#short_link_modal', 'hidden', function () {
            shortLinkResult = false;

            if (insideShortLinks()) { reload(); } else { enterShortLinks(); }
        }, { once: true });
    }

    function shortLinkIds(items) {
        return (items || [])
            .filter(function (entry) { return (entry && entry.short_link); })
            .map(function (entry) { return { id: entry.id }; });
    }

    function copyShortLinks(items) {

        var payload = shortLinkIds(items);

        if (payload.length === 0) { return; }

        state.clipboard = { mode: 'copy', area: 'short_links', items: payload };
        renderStatusbar();
        toast(fmt(L.clipboard_copy, [payload.length]));
    }

    function pasteShortLinks() {

        if ((!state.clipboard) || (state.clipboard.area !== 'short_links')) { return; }

        runShortLinkDuplicate(state.clipboard.items);
    }

    function duplicateShortLinks(items) {

        var payload = shortLinkIds(items);

        if (payload.length === 0) { return; }

        runShortLinkDuplicate(payload);
    }

    function runShortLinkDuplicate(payload) {

        api({ type: 'explorer_short_link_duplicate', items: payload }, function (response) {

            toast(response.message || L.request_failed, response.status !== 'error');

            if (response.status === 'error') { return; }

            // Into renaming the first copy, the same way a new one is named:
            // "name[1]" says which link it came from and nothing about what it
            // is for.
            reload(function () {

                var made = (response.names || [])[0];

                if (!made) { return; }

                var target = null;

                (state.ordered || []).forEach(function (candidate) {
                    if ((!target) && (String(candidate.name) === String(made))) { target = candidate; }
                });

                if (target) {
                    setSelection([target], target);
                    beginRename(target);
                }
            });
        });
    }

    function deleteShortLinks(items) {

        var payload = shortLinkIds(items);

        if (payload.length === 0) { return; }

        // Once there is a bin to catch them this is an ordinary delete and asks
        // an ordinary question. Before the upgrade it is still the end of the
        // link, so it keeps the window that makes you type the word.
        openDeleteSelectionModal(items, state.recycle.available ? 'bin' : 'hard', function (confirmed, done) {

            api({ type: 'explorer_short_link_delete', items: payload }, function (response) {

                if (done) { done(); }

                toast(response.message || L.request_failed, response.status !== 'error');

                if (response.status !== 'error') { reload(); }
            });
        });
    }

    function beginShortLinkRename(item) {

        if (item.token) { toast(L.link_no_rename, false); return; }

        var element = drawnNameElement(item);

        if (!element) { return; }

        startInlineRename(element, item.name, false, function (value, restore) {

            api({ type: 'explorer_short_link_rename', item_id: item.id, name: value }, function (response) {

                toast(response.message || L.request_failed, response.status !== 'error');

                if (response.status === 'error') { restore(); return; }

                reload();
            });
        });
    }

    // ── The wizard ──────────────────────────────────────────────────────
    //
    // It settles where the link goes. Nothing is written while it is open, so
    // closing it at any point leaves nothing behind -- there is no half-made
    // row to clean up because there is no row until Create is pressed.
    //
    // The name is settled after, in place, the way a new folder is named. The
    // server hands back a free placeholder and the screen walks straight into
    // renaming it: the moment somebody knows what to call a link is the moment
    // they have just said where it points.

    // source: the address the choices are searched at while typing; the list
    // then holds only the link's own.
    function shortLinkSelectHtml(id, label, list, note, source) {

        var html = '<div class="mb-5">' +
            '<label class="form-label" for="' + id + '">' + esc(label) + '</label>' +
            '<select class="form-control" id="' + id + '"' +
                (source ? ' data-pg-combobox data-pg-min-length="1" data-pg-source="' + esc(source) + '"' : '') + '>' +
            '<option value="">- ' + esc(L.select_one) + ' -</option>';

        (list || []).forEach(function (option) {
            html += '<option value="' + esc(option.v) + '">' + esc(option.t) + '</option>';
        });

        html += '</select>';

        if (note) { html += '<div class="form-text">' + esc(note) + '</div>'; }

        return html + '</div>';
    }

    // A page field the server drew (explorer_short_link_options) with the
    // page the link holds, under its label.
    function shortLinkPageHtml(slot, label) {

        return '<div class="mb-5">' +
            '<label class="form-label" for="sl_' + slot + '">' + esc(label) + '</label>' +
            (((shortLinkLists || {}).page_fields || {})[slot] || '') +
            '</div>';
    }

    // What a picker field of the window holds, by its posted name.
    function shortLinkPicked(name) {

        var field = document.querySelector('#sl_fields input[name="' + name + '"][data-pg-picker-value]');

        return field ? field.value : '';
    }

    function renderShortLinkFields() {

        var type = document.getElementById('sl_type').value;
        var fields = document.getElementById('sl_fields');
        var options = shortLinkLists || {};
        var html = '';

        switch (type) {

            case 'page':
                html = shortLinkPageHtml('page', L.page);
                break;

            case 'product_group':
                // One of the two, never both: the group is shown either on a
                // catalog page or on a catalog detail page.
                html = shortLinkPageHtml('catalog_page', L.catalog_page) +
                    shortLinkPageHtml('catalog_detail_page', L.catalog_detail_page) +
                    shortLinkSelectHtml('sl_product_group', L.product_group_word, options.product_group);
                break;

            case 'product':
                html = shortLinkPageHtml('catalog_detail_page', L.catalog_detail_page) +
                    shortLinkSelectHtml('sl_product', L.product, options.product, '', options.product_source);
                break;

            case 'url':
                // As long as the column takes (2048 since 11.0.12, 255 before).
                html = '<div class="mb-5">' +
                    '<label class="form-label" for="sl_url">' + esc(L.url_word) + '</label>' +
                    '<input type="text" class="form-control" id="sl_url" maxlength="' + esc(String(options.url_max || 255)) + '" placeholder="' + esc(L.short_link_url_note) + '" />' +
                    '<div class="form-text">' + esc(L.short_link_url_stars) + '</div>' +
                    // The line says what the stored address asks, so it goes
                    // once the address is changed.
                    (options.url_note || '') +
                    '</div>';
                break;

            case 'file':
                // The server draws the picker field with the link's own file.
                html = '<div class="mb-5">' +
                    '<label class="form-label" for="sl_file">' + esc(L.file) + '</label>' +
                    (options.file_field || '') +
                    '</div>';
                break;
        }

        fields.innerHTML = html;

        var urlNote = fields.querySelector('[data-short-link-url-note]');

        if (urlNote) {
            document.getElementById('sl_url').addEventListener('input', function () { urlNote.hidden = true; });
        }

        if (window.pgFields) { window.pgFields.init(fields); }

        // A product group is shown either on a catalog page or on a catalog
        // detail page, never on both, so picking in one field empties the
        // other. The classic add screen does the same thing; doing it here
        // means the error about picking both can no longer be reached.
        var catalogPick = fields.querySelector('input[name="catalog_page_id"][data-pg-picker-value]');
        var detailPick = fields.querySelector('input[name="catalog_detail_page_id"][data-pg-picker-value]');

        if (catalogPick && detailPick && window.pgPicker) {

            catalogPick.addEventListener('change', function () {
                if (catalogPick.value !== '') { window.pgPicker.clear(detailPick); }
            });

            detailPick.addEventListener('change', function () {
                if (detailPick.value !== '') { window.pgPicker.clear(catalogPick); }
            });
        }

        // The tracking code rides in the address as ?t=, which only means
        // something where the visitor lands on a page of ours.
        var tracked = ((type === 'page') || (type === 'product_group') || (type === 'product'));

        document.getElementById('sl_tracking_wrap').classList.toggle('d-none', !tracked);
        document.getElementById('short_link_create_button').disabled = (type === '');
    }

    function fillShortLinkWizard(item) {

        var typeSelect = document.getElementById('sl_type');

        typeSelect.value = item.destination_type;
        renderShortLinkFields();

        function set(id, value) {
            var element = document.getElementById(id);
            if (!element) { return; }
            // A drawn combobox shows the choice only once it is redrawn.
            if (element.pgFieldKind && window.pgCombobox) { window.pgCombobox.set(element, value); } else { element.value = value; }
        }

        switch (item.destination_type) {

            // The page fields come drawn with the link's page
            // (explorer_short_link_options).
            case 'product_group':
                set('sl_product_group', item.product_group_id);
                break;

            case 'product':
                set('sl_product', item.product_id);
                break;

            case 'url': set('sl_url', item.link_url); break;

            // A file link's field comes drawn with its file
            // (explorer_short_link_options).
        }

        set('sl_tracking', item.tracking_code || '');
    }

    // Called with a row it changes that row; called with nothing it makes a
    // new one. Same window, same fields, same reading of them on the server --
    // a second screen for editing would be a second place for the rules to
    // drift.
    function openShortLinkWizard(item, seedPage) {

        shortLinkEditing = (item && item.short_link) ? item : null;
        seedPage = parseInt(seedPage, 10) || 0;

        function draw() {

            var body = document.getElementById('short_link_modal_body');

            // Only when there is a row. A new link has no name yet -- the
            // server gives it a free placeholder and the screen walks straight
            // into renaming it in the list, which is where somebody who has
            // just said where a link points wants to be. An existing one is
            // the other way round: its name is the first thing about it, and
            // an operator looking for "rename" opens this window before
            // reaching for the right button.
            //
            // The field takes a whole old address, which the server cuts down
            // to its path, so it is as long as an address may be; the rule
            // under it is the classic screens'.
            var nameHtml = (shortLinkEditing && !shortLinkEditing.token)
                ? ('<div class="mb-5">' +
                        '<label class="form-label" for="sl_name">' + esc(L.name) + '</label>' +
                        '<input type="text" class="form-control" id="sl_name" maxlength="' + esc(String(shortLinkLists.name_max || 255)) + '" value="' + esc(shortLinkEditing.name || '') + '" />' +
                        '<div class="form-text">' + esc(L.short_link_name_note) + '</div>' +
                        '<div class="form-text">' + esc(L.short_link_name_rule) + '</div>' +
                        '<div class="form-text">' + esc(L.short_link_name_paste) + '</div>' +
                    '</div>')
                : '';

            // How it may be opened (2026.4.5, 5.112): chosen when it is
            // made; a timed one can be given a new time later.
            var modesHtml = '';
            var durationOptions = (shortLinkLists.durations || []).map(function (option) {
                return '<option value="' + esc(option.v) + '">' + esc(option.t) + '</option>';
            }).join('');

            if (!shortLinkEditing && shortLinkLists.modes) {
                modesHtml =
                    '<div class="mb-5">' +
                        '<label class="form-label" for="sl_mode">' + esc(L.link_mode) + '</label>' +
                        '<select class="form-control" id="sl_mode">' +
                            '<option value="permanent">' + esc(L.link_mode_permanent) + '</option>' +
                            '<option value="once">' + esc(L.link_mode_once) + '</option>' +
                            '<option value="timed">' + esc(L.link_mode_timed) + '</option>' +
                        '</select>' +
                    '</div>' +
                    '<div class="mb-5 d-none" id="sl_duration_wrap">' +
                        '<label class="form-label" for="sl_duration">' + esc(L.link_duration) + '</label>' +
                        '<select class="form-control" id="sl_duration">' + durationOptions + '</select>' +
                    '</div>';
            } else if (shortLinkEditing && (shortLinkEditing.link_mode && shortLinkEditing.link_mode !== 'permanent')) {
                modesHtml =
                    '<div class="alert theme-secondary border small py-3 mb-5">' +
                        '<span class="bi ' + ((shortLinkEditing.link_state === 'open') ? 'bi-hourglass-split' : 'bi-slash-circle') + ' me-1"></span>' +
                        esc(shortLinkEditing.link_note || '') +
                    '</div>' +
                    ((shortLinkEditing.link_mode === 'timed')
                        ? ('<div class="mb-5">' +
                                '<label class="form-label" for="sl_renew">' + esc(L.link_renew) + '</label>' +
                                '<select class="form-control" id="sl_renew"><option value="">' + esc(L.link_renew_keep) + '</option>' + durationOptions + '</select>' +
                            '</div>')
                        : '');
            }

            // How it answers (2026.11.0, 11.0.12), for a new link and for one
            // being changed, as on the classic screens: shown at the short
            // address, or a 301 or 302 to the destination's own address.
            // Before the upgrade the server offers none, the field is not
            // drawn and nothing is sent, so the stored answer stays.
            var answerHtml = '';
            var answerOptions = shortLinkLists.answers || [];

            if (answerOptions.length > 0) {

                var answerNow = shortLinkEditing ? String(shortLinkEditing.redirect_code || 0) : '0';

                answerHtml =
                    '<div class="mb-5">' +
                        '<label class="form-label" for="sl_answer">' + esc(L.link_answer) + '</label>' +
                        '<select class="form-control" id="sl_answer">' +
                            answerOptions.map(function (option) {
                                return '<option value="' + esc(option.v) + '"' + ((String(option.v) === answerNow) ? ' selected' : '') + '>' + esc(option.t) + '</option>';
                            }).join('') +
                        '</select>' +
                        '<div class="form-text">' + esc(L.link_answer_note) + '</div>' +
                    '</div>';
            }

            var typeOptions = shortLinkTypes[shortLinkEditing ? shortLinkEditing.destination_type : ''] || shortLinkTypes[''];

            body.innerHTML =
                '<p class="form-text mt-0">' + esc(L.short_links_note) + '</p>' +
                nameHtml +
                modesHtml +
                answerHtml +
                '<div class="mb-5">' +
                    '<label class="form-label" for="sl_type">' + esc(L.destination_type) + '</label>' +
                    '<select class="form-control" id="sl_type">' +
                        '<option value="">- ' + esc(L.select_one) + ' -</option>' +
                        typeOptions.map(function (option) {
                            return '<option value="' + esc(option.v) + '">' + esc(option.t) + '</option>';
                        }).join('') +
                    '</select>' +
                '</div>' +
                '<div id="sl_fields"></div>' +
                '<div class="mb-1 d-none" id="sl_tracking_wrap">' +
                    '<label class="form-label" for="sl_tracking">' + esc(L.tracking_code) + '</label>' +
                    '<input type="text" class="form-control" id="sl_tracking" maxlength="100" />' +
                    '<div class="form-text">' + esc(L.tracking_code_note) + '</div>' +
                '</div>' +
                '<div class="alert theme-danger mt-5 mb-0 d-none" id="sl_error"></div>';

            document.getElementById('sl_type').addEventListener('change', renderShortLinkFields);

            var modePick = document.getElementById('sl_mode');

            if (modePick) {
                modePick.addEventListener('change', function () {
                    document.getElementById('sl_duration_wrap').classList.toggle('d-none', modePick.value !== 'timed');
                });
            }

            document.getElementById('short_link_modal_label').innerHTML =
                '<span class="bi bi-link-45deg me-3"></span>' +
                esc(shortLinkEditing ? (L.edit + ' — ' + shortLinkEditing.name) : L.short_link);

            shortLinkResult = false;

            document.getElementById('short_link_create_button').innerHTML =
                shortLinkEditing
                    ? ('<span class="bi bi-check-lg me-1"></span>' + esc(L.save))
                    : ('<span class="bi bi-plus-lg me-1"></span>' + esc(L.create));

            if (shortLinkEditing) {

                fillShortLinkWizard(shortLinkEditing);

            } else {

                renderShortLinkFields();

                // Opened from a page's panel, which already knows where the
                // link should point: the server drew the Page field with it
                // (page_id), shown once the destination is a page.
                if (seedPage) {

                    document.getElementById('sl_type').value = 'page';
                    renderShortLinkFields();
                }
            }

            if (!shortLinkModal) {
                shortLinkModal = pgUI.dialog.get(document.getElementById('short_link_modal'));
            }

            shortLinkModal.show();
        }

        // The lists come from the server once and are kept for the session:
        // they are the same lists the classic add screen draws. They leave
        // out what is in the Recycle Bin, so a link that points at a binned
        // product, group, page or file is opened with lists asked for that
        // link, which keep it, marked; those are not kept for the next window.
        if (shortLinkOptions && !seedPage && !shortLinkTargetMissing(shortLinkEditing)) {
            shortLinkLists = shortLinkOptions;
            draw();
            return;
        }

        api({ type: 'explorer_short_link_options', item_id: shortLinkEditing ? shortLinkEditing.id : 0, page_id: shortLinkEditing ? 0 : seedPage }, function (response) {

            if (response.status !== 'success') { toast(response.message || L.request_failed, false); return; }

            var lists = response.options || {};

            // Once or until a time (2026.4.5, 5.112), when the site has them.
            lists.modes = !!response.modes;
            lists.durations = response.durations || [];

            // How it answers and how long a name and an address may be
            // (2026.11.0, 11.0.12).
            lists.answers = response.answers || [];
            lists.name_max = parseInt(response.name_max, 10) || 255;
            lists.url_max = parseInt(response.url_max, 10) || 255;
            lists.file_field = response.file_field || '';
            lists.url_note = response.url_note || '';
            lists.page_fields = response.page_fields || {};
            lists.product_source = response.product_source || '';

            if (!response.kept) { shortLinkOptions = lists; }

            shortLinkLists = lists;
            draw();
        });
    }

    // Whether the kept lists lack the product, the group, the page or the
    // file a link points at: it went to the Recycle Bin, or it is newer than
    // the lists. The kept page fields are empty, so a link with a page asks
    // for its own.
    function shortLinkTargetMissing(item) {

        if (!item) { return false; }

        function listed(list, id) {
            return (list || []).some(function (option) { return String(option.v) === String(id); });
        }

        switch (item.destination_type) {

            case 'page':
            case 'product_group':
            case 'product':
                return true;

            // The kept lists never hold a link's file (only the search
            // brings files), so its window asks for that one file.
            case 'file':
                return true;

            // Whether its address is open to everyone is asked for the link.
            case 'url':
                return true;
        }

        return false;
    }

    function submitShortLinkWizard() {

        // The window is showing the address of a new one-time link: the
        // button closes it.
        if (shortLinkResult) {
            hideModal(shortLinkModal, 'short_link_modal');
            return;
        }

        if (shortLinkSaving) { return; }

        var value = function (id) {
            var element = document.getElementById(id);
            return element ? element.value : '';
        };

        var destinationType = value('sl_type');

        if (destinationType === '') { return; }

        var payload = {
            type: shortLinkEditing ? 'explorer_short_link_update' : 'explorer_short_link_create',
            item_id: shortLinkEditing ? shortLinkEditing.id : 0,
            destination_type: destinationType,
            tracking_code: value('sl_tracking'),
            name: shortLinkEditing ? value('sl_name') : ''
        };

        if (shortLinkEditing && shortLinkEditing.token) { delete payload.name; }

        if (!shortLinkEditing && document.getElementById('sl_mode')) {
            payload.link_mode = value('sl_mode');
            payload.duration = value('sl_duration');
        }

        if (shortLinkEditing && document.getElementById('sl_renew')) {
            payload.renew = value('sl_renew');
        }

        // Sent only when the field is drawn: without it the server keeps the
        // stored answer.
        if (document.getElementById('sl_answer')) {
            payload.redirect_code = value('sl_answer');
        }

        // Only what this type actually uses. Sending every field on every save
        // meant a value left in a list the chosen type does not read could
        // still reach the server -- which is how "pick one of the two, not
        // both" came back at somebody who had picked one.
        switch (destinationType) {

            case 'page':
                payload.page_id = shortLinkPicked('page_id');
                break;

            case 'product_group':
                payload.catalog_page_id = shortLinkPicked('catalog_page_id');
                payload.catalog_detail_page_id = shortLinkPicked('catalog_detail_page_id');
                payload.product_group_id = value('sl_product_group');
                break;

            case 'product':
                payload.catalog_detail_page_id = shortLinkPicked('catalog_detail_page_id');
                payload.product_id = value('sl_product');
                break;

            case 'url':
                payload.url = value('sl_url');
                break;

            case 'file':
                payload.file_id = shortLinkPicked('file_id');
                break;
        }

        var error = document.getElementById('sl_error');
        var button = document.getElementById('short_link_create_button');

        shortLinkSaving = true;
        button.disabled = true;

        api(payload, function (response) {

            shortLinkSaving = false;
            button.disabled = false;

            if (response.status !== 'success') {

                error.textContent = response.message || L.request_failed;
                error.classList.remove('d-none');

                // The field the server objected to, so the eye goes there
                // rather than hunting down the form.
                var fieldMap = {
                    name: 'sl_name',
                    page_id: 'sl_page',
                    catalog_page_id: 'sl_catalog_page',
                    catalog_detail_page_id: 'sl_catalog_detail_page',
                    product_group_id: 'sl_product_group',
                    product_id: 'sl_product',
                    url: 'sl_url',
                    file_id: 'sl_file',
                    duration: 'sl_duration',
                    destination_type: 'sl_type'
                };

                var focus = document.getElementById(fieldMap[response.field] || '');

                // A drawn combobox is reached at its toggle.
                if (focus) { (focus.pgComboboxToggle || focus).focus(); }

                return;
            }

            error.classList.add('d-none');

            // A one-time link: its address, this once, in the same window.
            if (response.token_url) {
                showShortLinkAddress(response.token_url, response.token_qr || '');
                return;
            }

            hideModal(shortLinkModal, 'short_link_modal');

            // A link that already had a name keeps it; only a new one is
            // walked into renaming, because a new one is sent without a name
            // and the server gives it the default (new_short_link).
            if (shortLinkEditing) {

                shortLinkEditing = null;
                toast(response.message || L.request_failed);
                reload();

                return;
            }

            state.pendingShortLinkRename = response.id;

            toast(L.short_link_named);

            // Made from the pages view, the new link is not on this screen at
            // all -- and it is about to be renamed, which has to happen where
            // it can be seen. So the screen goes to where it now lives.
            if (insideShortLinks()) { reload(); } else { enterShortLinks(); }
        });
    }

    function beginBackupRename(item) {
        var element = drawnNameElement(item);

        if (!element) { return; }

        startInlineRename(element, item.name, item.kind === 'file', function (value, restore) {
            backupAction('explorer_backup_rename', item, { name: value }, function (response) {
                if (response.status === 'error') { restore(); }
            });
        });
    }

    // ── Rename (content area) ───────────────────────────────────────────

    // ── Renaming a selection by a rule ──────────────────────────────────
    //
    // Forty photographs called DSC_0041.JPG is the job this screen kept sending
    // people back to the keyboard for. Three rules cover nearly all of it, and
    // every one of them is drawn against the real names before anything is
    // written: a rename is the one bulk operation whose mistake is invisible
    // afterwards -- the files are all still there, just called the wrong thing.

    var bulkRenameOffcanvas = null;
    var bulkRenameItems = [];
    // Kind and typed name ("file:Ürün 1.jpg") -> the name the server stores
    // it under, from the preview of explorer_rename; names on their way are
    // in the second map.
    var bulkRenameStored = {};
    var bulkRenameAsking = {};
    var bulkRenameAskTimer = null;

    function bulkRenameTargets() {
        return selectedItems().filter(function (item) {
            return (!item.backup) && (!item.short_link) && itemRenamable(item);
        });
    }

    // The extension is not part of the name anybody means to change, so it is
    // held back while the rule runs and put back afterwards. Only files carry
    // one -- a page or a product group called "2026.Plan" is called that.
    function bulkRenameSplit(item, keepExtension) {

        var name = String(item.name || '');

        if ((!keepExtension) || (item.kind !== 'file')) { return { base: name, ext: '' }; }

        var dot = name.lastIndexOf('.');

        if (dot <= 0) { return { base: name, ext: '' }; }

        return { base: name.slice(0, dot), ext: name.slice(dot) };
    }

    // Literal, not a regular expression: an operator typing a dot means a dot,
    // and a find box that quietly accepts patterns is a find box that one day
    // matches everything.
    function bulkRenameReplace(text, find, replace, caseSensitive) {

        if (find === '') { return text; }

        if (caseSensitive) { return text.split(find).join(replace); }

        var haystack = foldText(text);
        var needle = foldText(find);
        var out = '';
        var at = 0;

        while (true) {

            var found = haystack.indexOf(needle, at);

            if (found === -1) { out += text.slice(at); break; }

            out += text.slice(at, found) + replace;
            at = found + needle.length;
        }

        return out;
    }

    function bulkRenameField(id) {
        var element = document.getElementById(id);
        return element ? element.value : '';
    }

    function bulkRenameChecked(id) {
        var element = document.getElementById(id);
        return element ? element.checked : false;
    }

    // A file outside the catalog is stored under the name prepare_file_name()
    // makes of it: plain letters, '_' for spaces and signs, no trailing dot,
    // at most 100 characters. A page is stored under the address the page
    // screens make of it: '_' for spaces and signs, no leading slash. Folders,
    // groups and products keep what was typed. Undefined while the server's
    // answer is still on its way.
    function bulkRenameStoredName(item, typed) {

        if ((typed === '') || ((item.kind !== 'file') && (item.kind !== 'page')) || insideCatalog()) { return typed; }

        var asked = item.kind + ':' + typed;

        return Object.prototype.hasOwnProperty.call(bulkRenameStored, asked) ? bulkRenameStored[asked] : undefined;
    }

    // Asks the server's own rule for the names of the rows not known yet, one
    // request for each kind; the answer redraws the preview. A failed answer
    // does not redraw, so it is not asked again in a loop: the next change
    // asks again.
    function bulkRenameAskStored(rows) {

        ['file', 'page'].forEach(function (kind) {

            var missing = rows.filter(function (row) {
                return (row.item.kind === kind) && (!bulkRenameAsking[kind + ':' + row.typed]);
            }).map(function (row) { return row.typed; }).slice(0, 500);

            if (missing.length === 0) { return; }

            missing.forEach(function (name) { bulkRenameAsking[kind + ':' + name] = true; });

            api({ type: 'explorer_rename', preview: 1, item_kind: kind, names: missing }, function (response) {

                var names = ((response.status === 'success') && Array.isArray(response.names)) ? response.names : null;

                missing.forEach(function (name, index) {
                    delete bulkRenameAsking[kind + ':' + name];
                    if (names && (typeof names[index] === 'string')) { bulkRenameStored[kind + ':' + name] = names[index]; }
                });

                if (!names) { toast(response.message || L.request_failed, false); return; }

                bulkRenameRefresh();

            }, function () {
                missing.forEach(function (name) { delete bulkRenameAsking[kind + ':' + name]; });
                toast(L.request_failed, false);
            });
        });
    }

    // One key for the names the server takes as the same name: its columns
    // compare without case or accents, and "I", "i" and "İ" are one letter to
    // them while "ı" is its own. In front stands where the name has to be
    // free: pages and files share the web root, a folder is compared with the
    // folders beside it, a group and a product each with their own kind.
    function bulkRenameKey(item, name) {

        var place = insideCatalog() ? item.kind : ((item.kind === 'folder') ? ('folder ' + (item.parent_id || 0)) : 'root');

        return place + '/' + String(name).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/ß/g, 'ss');
    }

    // The rows that can be applied, in the order they are sent: a row goes
    // once no other row still to go, and none that keeps its name, holds the
    // name it takes ("photo-2" moves to "photo-3" before "photo-1" becomes
    // "photo-2"). Rows left out would be refused in any order.
    function bulkRenameOrder(plan) {

        var holders = {};
        var order = [];

        plan.forEach(function (row) { holders[bulkRenameKey(row.item, row.item.name)] = row; });

        var left = plan.filter(function (row) { return (!row.unchanged) && (!row.clash) && (!row.pending); });
        var moved = true;

        while (moved && (left.length > 0)) {

            moved = false;

            left = left.filter(function (row) {

                var holder = holders[bulkRenameKey(row.item, row.name)];

                if (holder && (holder !== row)) { return true; }

                delete holders[bulkRenameKey(row.item, row.item.name)];
                order.push(row);
                moved = true;

                return false;
            });
        }

        return order;
    }

    function bulkRenamePlan() {

        var mode = bulkRenameField('rename_mode');
        var keepExtension = bulkRenameChecked('rename_keep_extension');
        var caseSensitive = bulkRenameChecked('rename_case');
        var start = parseInt(bulkRenameField('rename_start'), 10);
        var pattern = bulkRenameField('rename_pattern');
        var plan = [];
        var taken = {};

        if (isNaN(start)) { start = 1; }
        // Numbers count up from 0: a minus sign in the middle of a name is no
        // number in its sequence ("photo-0-3").
        if (start < 0) { start = 0; }

        bulkRenameItems.forEach(function (item, index) {

            var parts = bulkRenameSplit(item, keepExtension);
            var base = parts.base;

            if (mode === 'replace') {
                base = bulkRenameReplace(base, bulkRenameField('rename_find'), bulkRenameField('rename_replace'), caseSensitive);

            } else if (mode === 'affix') {
                base = bulkRenameField('rename_prefix') + base + bulkRenameField('rename_suffix');

            } else {

                var number = start + index;

                base = String(pattern)
                    .replace(/#+/g, function (hashes) {
                        var digits = String(number);
                        while (digits.length < hashes.length) { digits = '0' + digits; }
                        return digits;
                    })
                    .split('{name}').join(parts.base);
            }

            var typed = (base + parts.ext).trim();
            var stored = bulkRenameStoredName(item, typed);
            var pending = (stored === undefined);
            var name = pending ? typed : stored;

            // Two rows asking for one name is the mistake this preview exists
            // to catch: the server would take the first and refuse the second,
            // and the operator would be left working out which. Compared as
            // stored, so "Ürün 1.jpg" and "Urun_1.jpg" are one name. A product
            // code another product outside the selection holds is refused by
            // the server, and its message names the code and the holder.
            var key = bulkRenameKey(item, name);
            var unchanged = ((name === '') || ((!pending) && (name === item.name)));
            var clash = (!pending) && (!unchanged) && (taken[key] === true);

            if ((!pending) && (name !== '')) { taken[key] = true; }

            plan.push({
                item: item,
                typed: typed,
                name: name,
                pending: pending,
                unchanged: unchanged,
                clash: clash,
                held: false
            });
        });

        // Not known while a name is still on its way.
        if (plan.every(function (row) { return !row.pending; })) {

            var order = bulkRenameOrder(plan);

            plan.forEach(function (row) {
                row.held = (!row.unchanged) && (!row.clash) && (order.indexOf(row) === -1);
            });
        }

        return plan;
    }

    // What was refused, each with the item it is about unless its message
    // already names it; the first three are written out, the rest counted.
    function bulkRenameRefusals(errors) {

        return errors.slice(0, 3).map(function (error) {
            return (error.message.indexOf(error.name) === -1) ? (error.name + ': ' + error.message) : error.message;
        }).join(' ') + ((errors.length > 3) ? (' +' + (errors.length - 3)) : '');
    }

    function bulkRenameRefresh() {

        var mode = bulkRenameField('rename_mode');
        var plan = bulkRenamePlan();
        var doable = plan.filter(function (row) { return (!row.unchanged) && (!row.clash) && (!row.held); });
        var asked = plan.filter(function (row) { return row.pending; });
        var waiting = (asked.length > 0);

        // Asked once the typing pauses, not on every key.
        clearTimeout(bulkRenameAskTimer);

        if (waiting) { bulkRenameAskTimer = setTimeout(function () { bulkRenameAskStored(asked); }, 250); }

        ['replace', 'affix', 'number'].forEach(function (name) {
            var block = document.getElementById('rename_block_' + name);
            if (block) { block.classList.toggle('d-none', mode !== name); }
        });

        var html = '';

        plan.forEach(function (row) {

            var note = row.unchanged ? L.rename_unchanged : (row.clash ? L.rename_clash : (row.held ? L.rename_held : ''));

            html += '<div class="d-flex align-items-baseline gap-3 py-1 border-bottom small' +
                '">' +
                '<span class="text-break' + (row.unchanged ? ' fg-2' : '') + '" style="flex:1 1 0;min-width:0;">' + esc(row.item.name) + '</span>' +
                '<i class="bi bi-arrow-right fg-secondary" aria-hidden="true"></i>' +
                '<span class="text-break' + ((row.clash || row.held) ? ' fg-danger' : '') + (row.unchanged ? ' fg-2' : '') + '" style="flex:1 1 0;min-width:0;">' +
                esc(row.unchanged ? row.item.name : row.name) + '</span>' +
                (note ? ('<span class="fg-secondary text-nowrap">' + esc(note) + '</span>') : '') +
                '</div>';
        });

        var list = document.getElementById('rename_preview_list');

        list.innerHTML = html;
        list.setAttribute('aria-busy', waiting ? 'true' : 'false');

        var apply = document.getElementById('rename_apply_button');

        // Until every stored name is known the count and the clash check
        // are not final, so nothing can be applied yet.
        apply.disabled = (doable.length === 0) || waiting;
        apply.innerHTML = '<i class="bi bi-input-cursor-text me-1"></i>' +
            esc((doable.length === 0) ? L.rename_nothing : fmt(L.rename_apply, [doable.length]));
    }

    function runBulkRename() {

        var queue = bulkRenameOrder(bulkRenamePlan());
        var total = queue.length;

        if (total === 0) { return; }

        var endpoint = insideCatalog() ? 'explorer_catalog_rename' : 'explorer_rename';
        var back = [];
        var errors = [];
        var warnings = [];
        var done = 0;

        hideModal(bulkRenameOffcanvas, 'bulk_rename_offcanvas', 'drawer');
        setProgress(L.renaming, 0, total);

        // One at a time: the rename endpoint takes one item, and a name that is
        // refused has to be reported as itself rather than as one of three.
        (function next() {

            var row = queue.shift();

            if (!row) {

                clearProgress();

                var entry = (back.length > 0)
                    ? pushUndo({ undo: { type: 'rename-many', endpoint: endpoint, items: back }, redo: null })
                    : null;

                // The ones that went through are counted beside the refused.
                if (errors.length > 0) {
                    toast(((done > 0) ? (fmt(L.rename_done, [done]) + '. ') : '') + bulkRenameRefusals(errors), false);
                } else {
                    undoToast(fmt(L.rename_done, [done]), entry);
                }

                if (warnings.length > 0) { toastRenameLinks({ warnings: warnings }); }

                reload();
                return;
            }

            // The typed name goes, so the server keeps its own refusals (a
            // blocked extension) and prepares it the same way again.
            api({ type: endpoint, item_kind: row.item.kind, item_id: row.item.id, name: row.typed }, function (response) {

                // A success that kept the old name changed nothing: it is
                // neither counted nor undone.
                if ((response.status === 'success') && (response.name !== row.item.name)) {
                    done++;
                    // Pushed in front, so undoing walks back the way it came.
                    back.unshift({ kind: row.item.kind, id: row.item.id, name: row.item.name });
                    (response.warnings || []).forEach(function (text) { if (warnings.indexOf(text) === -1) { warnings.push(text); } });
                } else if (response.status !== 'success') {
                    errors.push({ name: row.item.name, message: response.message || L.request_failed });
                }

                setProgress(L.renaming, total - queue.length, total);
                next();

            }, function () {
                errors.push({ name: row.item.name, message: L.request_failed });
                setProgress(L.renaming, total - queue.length, total);
                next();
            });
        })();
    }

    function openBulkRenamePanel() {

        bulkRenameItems = bulkRenameTargets();

        if (bulkRenameItems.length === 0) { return; }

        var anyFile = bulkRenameItems.some(function (item) { return item.kind === 'file'; });

        document.getElementById('bulk_rename_offcanvas_body').innerHTML =
            '<div class="mb-5">' +
            '<label class="form-label" for="rename_mode">' + esc(L.rename_mode) + '</label>' +
            '<select class="form-control form-control-sm" id="rename_mode">' +
            '<option value="replace">' + esc(L.rename_mode_replace) + '</option>' +
            '<option value="affix">' + esc(L.rename_mode_affix) + '</option>' +
            '<option value="number">' + esc(L.rename_mode_number) + '</option>' +
            '</select></div>' +

            '<div id="rename_block_replace">' +
            '<div class="mb-3"><label class="form-label" for="rename_find">' + esc(L.rename_find) + '</label>' +
            '<input type="text" class="form-control form-control-sm" id="rename_find" /></div>' +
            '<div class="mb-3"><label class="form-label" for="rename_replace">' + esc(L.rename_replace) + '</label>' +
            '<input type="text" class="form-control form-control-sm" id="rename_replace" /></div>' +
            '<div class="form-field mb-5">' +
            '<div class="switch"><input class="" type="checkbox" role="switch" id="rename_case" /></div>' +
            '<label class="" for="rename_case">' + esc(L.rename_case) + '</label></div>' +
            '</div>' +

            '<div id="rename_block_affix" class="d-none">' +
            '<div class="mb-3"><label class="form-label" for="rename_prefix">' + esc(L.rename_prefix) + '</label>' +
            '<input type="text" class="form-control form-control-sm" id="rename_prefix" /></div>' +
            '<div class="mb-5"><label class="form-label" for="rename_suffix">' + esc(L.rename_suffix) + '</label>' +
            '<input type="text" class="form-control form-control-sm" id="rename_suffix" /></div>' +
            '</div>' +

            '<div id="rename_block_number" class="d-none">' +
            '<div class="mb-3"><label class="form-label" for="rename_pattern">' + esc(L.rename_pattern) + '</label>' +
            '<input type="text" class="form-control form-control-sm" id="rename_pattern" value="' + esc(L.rename_pattern_default) + '" />' +
            '<div class="form-text">' + esc(L.rename_pattern_note) + '</div></div>' +
            '<div class="mb-5" style="max-width:9rem;"><label class="form-label" for="rename_start">' + esc(L.rename_start) + '</label>' +
            '<input type="number" class="form-control form-control-sm" id="rename_start" value="1" min="0" step="1" /></div>' +
            '</div>' +

            (anyFile
                ? ('<div class="form-field mb-5">' +
                    '<div class="switch"><input class="" type="checkbox" role="switch" id="rename_keep_extension" checked /></div>' +
                    '<label class="" for="rename_keep_extension">' + esc(L.rename_keep_extension) + '</label></div>')
                : '') +

            '<h6 id="rename_preview_heading" class="text-uppercase fg-secondary fw-bold" style="font-size:.72rem;letter-spacing:.05em;">' + esc(L.rename_preview) + '</h6>' +
            // A long list scrolls from the keyboard too, named by its heading.
            '<div id="rename_preview_list" class="mb-3" role="region" aria-labelledby="rename_preview_heading" tabindex="0" style="max-height:40vh;overflow-y:auto;"></div>' +
            ((anyFile && !insideCatalog()) ? ('<div class="form-text mb-5">' + esc(L.rename_server_note) + '</div>') : '<div class="mb-5"></div>') +

            '<div class="d-grid"><button type="button" class="btn btn-solid theme-primary btn-sm" id="rename_apply_button"></button></div>';

        var body = document.getElementById('bulk_rename_offcanvas_body');

        // Every control redraws the preview, so the operator is reading the
        // result rather than imagining it.
        body.addEventListener('input', bulkRenameRefresh);
        body.addEventListener('change', bulkRenameRefresh);
        document.getElementById('rename_apply_button').addEventListener('click', runBulkRename);

        bulkRenameRefresh();

        if (!bulkRenameOffcanvas) { bulkRenameOffcanvas = pgUI.drawer.get(document.getElementById('bulk_rename_offcanvas')); }

        bulkRenameOffcanvas.show();
    }

    // ── A new name for a file that is named somewhere ───────────────────
    //
    // A file's name is its address. One that "Where is it used?" finds is
    // renamed only after the operator saw where, and chose whether the old
    // address goes on leading to it; a file nobody names is renamed at once.
    // go(redirect) renames it, stop() leaves it as it was.
    var fileRenameModal = null;
    var fileRenameAsk = null;

    function askFileRename(id, name, value, go, stop) {
        var element = document.getElementById('file_rename_modal');

        if (!element || fileRenameAsk) { stop(); return; }

        var ask = { go: go, stop: stop, redirect: null };
        fileRenameAsk = ask;

        function straight() {
            fileRenameAsk = null;
            go(false);
        }

        // The name as it will be stored: one that comes out as the name the
        // file has, or differs in case alone, keeps its address.
        api({ type: 'explorer_rename', preview: 1, item_kind: 'file', names: [value] }, function (preview) {
            var stored = (preview.names && preview.names[0]) || value;

            if (stored.toLowerCase() === name.toLowerCase()) { straight(); return; }

            api({ type: 'explorer_file_usage', file_id: id }, function (response) {
                if ((response.status !== 'success') || !response.total) { straight(); return; }

                showFileRename(element, name, stored, response);
            }, straight);
        }, straight);
    }

    function showFileRename(element, name, stored, response) {
        var redirect = document.getElementById('file_rename_redirect');

        if (!fileRenameModal) {
            fileRenameModal = pgUI.dialog.get(element);

            pgUI.dialog.on(element, 'shown', function () { document.getElementById('file_rename_confirm').focus(); });

            document.getElementById('file_rename_confirm').addEventListener('click', function () {
                if (fileRenameAsk) { fileRenameAsk.redirect = !!(redirect && redirect.checked); }
                fileRenameModal.hide();
            });

            // Answered once the question has closed, the file window being
            // the dialog under it (ui/dialog-result-after-close.md).
            pgUI.dialog.on(element, 'hidden', function () {
                var ask = fileRenameAsk;
                fileRenameAsk = null;

                if (!ask) { return; }
                if (ask.redirect === null) { ask.stop(); } else { ask.go(ask.redirect); }
            });
        }

        document.getElementById('file_rename_title').textContent = fmt(L.rename_file_title, [name]);
        document.getElementById('file_rename_to').textContent = fmt(L.rename_file_to, [stored]);
        document.getElementById('file_rename_usage').innerHTML = fileUsageHtml(response, false);

        if (redirect) {
            redirect.checked = true;
            document.getElementById('file_rename_old').textContent = <?php echo json_encode(PATH, JSON_HEX_TAG); ?> + name;
        }

        fileRenameModal.show();
    }

    // What the rename did to the old address, said in its own toasts.
    function toastRenameLinks(response) {
        (response.notes || []).forEach(function (text) { toast(text); });
        (response.warnings || []).forEach(function (text) { toast(text, true, null, { tone: 'warning' }); });
    }

    function beginRename(item) {
        if (item && item.erp) { return; }
        if (item && insideBin() && !insideCatalog()) { toast(L.bin_restore_first, false); return; }
        if (item && item.short_link) { beginShortLinkRename(item); return; }
        if (item && item.backup) { if (canChangeBackups) { beginBackupRename(item); } return; }

        if (!itemRenamable(item)) { return; }

        var element = drawnNameElement(item);

        if (!element) { return; }

        startInlineRename(element, item.name, item.kind === 'file', function (value, done) {

            // Groups and products rename through their own endpoint: the folder
            // one writes to the folder tables, and the id would mean something
            // else there.
            var renameType = insideCatalog() ? 'explorer_catalog_rename' : 'explorer_rename';

            if (!insideCatalog() && (item.kind === 'file')) {
                askFileRename(item.id, item.name, value, renameItem, done);
            } else {
                renameItem(false);
            }

            function renameItem(redirect) {
                api({ type: renameType, item_kind: item.kind, item_id: item.id, name: value, name_redirect: redirect ? '1' : '0' }, function (response) {
                    if (response.status === 'success') {
                        var renameOp = insideCatalog() ? 'catalog_rename' : 'rename';

                        pushUndo({
                            undo: { type: renameOp, kind: item.kind, id: item.id, name: item.name },
                            redo: { type: renameOp, kind: item.kind, id: item.id, name: response.name || value, redirect: redirect }
                        });
                        // A file name that had to change (letters an address
                        // cannot carry, a taken name) is said with the name it got.
                        if ((item.kind === 'file') && response.name && (response.name !== value)) {
                            toast(fmt(L.renamed_as, [response.name]), true, null, { tone: 'warning' });
                        } else {
                            toast(L.renamed);
                        }
                        toastRenameLinks(response);
                        reload();
                    } else {
                        toast(response.message || L.request_failed, false);
                        done();
                    }
                });
            }
        });
    }

    // Shared inline rename widget: swaps the label for an input, selects the
    // base name, commits on Enter or blur, cancels on Escape.
    // ── Editing a figure where it is read ───────────────────────────────
    //
    // Price, stock and the name the storefront prints, changed in the list
    // without opening anything. The bulk panel is for a selection and the
    // product screen for everything else; neither is the right amount of
    // ceremony for "this one is two lira more than it says".
    //
    // Three fields and no more, and the same three the endpoint accepts. A
    // general "edit any column here" would have to carry every rule the
    // product screen carries -- addresses, variant attributes, tax, zones --
    // or quietly skip them, and quietly skipping them is how a catalog drifts.

    function quickEditable(item, field) {

        if ((!insideCatalog()) || insideCatalogBin()) { return false; }
        if ((!item) || (item.kind !== 'product')) { return false; }

        // A number written against a product that does not count its stock is
        // a number nobody will read; the cell says so instead.
        if (field === 'quantity') { return !!item.inventory; }

        return true;
    }

    function quickEditValue(item, field) {

        // Grouping off: the operator is editing the number, and a thousands
        // separator in the box is a character the parser would choke on.
        if (field === 'price') {
            return numberLabel(item.price / 100, moneyDecimals(item.price), false);
        }

        if (field === 'quantity') { return String(item.quantity || 0); }

        return String(item.short_description || '');
    }

    // The box's name is the column being edited, as the menu calls it.
    function quickEditLabel(field) {

        if (field === 'price') { return L.price; }
        if (field === 'quantity') { return L.quantity; }

        return L.product_name;
    }

    // The same three as the cell draws them.
    function quickEditShown(item, field) {

        if (field === 'price') { return moneyLabel(item.price); }
        if (field === 'quantity') { return String(item.quantity || 0); }

        var text = catalogSubName(item);

        return (text !== '') ? text : '—';
    }

    // Wraps a cell's text so a double click can find it. Not a button and not
    // an input: the cell is read far more often than it is written, so it
    // stays text and says what it can do on hover.
    function editableCellHtml(item, field, text, extraClass) {

        if (!quickEditable(item, field)) { return esc(text); }

        return '<span class="cell-editable' + (extraClass ? (' ' + extraClass) : '') + '" data-edit="' + esc(field) + '"' +
            ' title="' + esc(L.edit_here_hint) + '">' + esc(text) + '</span>';
    }

    // The storefront's name for the row, under its code.
    //
    // A product that has none still gets the line, as a dash: it is the one
    // place the gap is visible at a glance, and without it there would be
    // nothing to double-click on exactly the rows that need the edit most.
    // Only in the store's list -- the file manager's name cell has no second
    // line and nothing to put on one.
    // Written out rather than going through editableCellHtml(): the editable
    // element has to BE the line that truncates, not sit inside it, or the
    // input it turns into is clipped by its own wrapper.
    function catalogSubNameHtml(item) {

        if (item && item.erp) { return ''; }

        var text = catalogSubName(item);

        if (!quickEditable(item, 'short_description')) {
            return (text !== '') ? ('<span class="list-subname">' + esc(text) + '</span>') : '';
        }

        return '<span class="list-subname cell-editable' + ((text === '') ? ' subname-empty' : '') + '"' +
            ' data-edit="short_description" title="' + esc(L.edit_here_hint) + '">' +
            esc((text !== '') ? text : '—') + '</span>';
    }

    // Whether the cell this field lives in is actually on screen. The menu
    // asks before offering the entry: the grid has no cells at all, and the
    // stock column comes off below the large breakpoint.
    function quickEditReachable(item, field) {

        if ((!quickEditable(item, field)) || (state.viewType !== 'list')) { return false; }
        if (field === 'price') { return listBreakpointMet('md'); }
        if (field === 'quantity') { return listBreakpointMet('lg'); }

        return true;
    }

    // The rename editor next door is about a name: it refuses an empty value
    // and knows about file extensions. This one is about a value, where empty
    // is a legitimate answer for a short description, so the two stay apart
    // rather than meeting in one function with flags.
    // 'shown' is what the cell reads when nobody is editing it, which is not
    // the same string as the one that goes in the box: a price is displayed
    // grouped and localised and edited plain. Cancelling has to put back what
    // was there, not what was being typed over.
    function startCellEdit(element, original, shown, numeric, label, commit) {

        element.classList.add('is-editing');
        element.innerHTML = '<input type="text" class="form-control form-control-sm rename-input" aria-label="' + esc(label) + '"' +
            (numeric ? ' inputmode="decimal"' : '') + ' value="' + esc(original) + '" />';

        var input = element.querySelector('input');

        input.focus();
        input.select();

        var finished = false;

        function restore() {
            element.classList.remove('is-editing');
            element.textContent = shown;
        }

        function finish(ok) {

            if (finished) { return; }
            finished = true;

            var value = input.value.trim();

            if ((!ok) || (value === original)) { restore(); return; }

            commit(value, restore);
        }

        input.addEventListener('keydown', function (event) {
            event.stopPropagation();
            if (event.key === 'Enter') { event.preventDefault(); finish(true); }
            if (event.key === 'Escape') { event.preventDefault(); finish(false); }
        });

        input.addEventListener('blur', function () { finish(true); });
        input.addEventListener('click', function (event) { event.stopPropagation(); });
        input.addEventListener('dblclick', function (event) { event.stopPropagation(); });
    }

    function beginQuickEdit(item, field, element) {

        if ((!quickEditable(item, field)) || (!element) || element.querySelector('input')) { return; }

        var original = quickEditValue(item, field);

        startCellEdit(element, original, quickEditShown(item, field), (field !== 'short_description'), quickEditLabel(field), function (value, restore) {

            api({ type: 'explorer_catalog_quick_edit', item_id: item.id, field: field, value: value, was: original }, function (response) {

                if (response.status !== 'success') {
                    toast(response.message || L.request_failed, false);
                    restore();

                    // The row holds another value than the list shows.
                    if (response.moved) { reload(); }
                    return;
                }

                var entry = pushUndo({
                    undo: { type: 'catalog_field', id: item.id, field: field, value: original, was: value },
                    redo: { type: 'catalog_field', id: item.id, field: field, value: value, was: original }
                });

                // A new price that subscriptions follow: the server's own
                // markup with the links, kept until closed.
                if (response.message_html) {
                    toast(response.message_html, true, { label: L.undo, run: function () { undoEntry(entry); } }, { html: true, tone: 'warning', sticky: true, stacked: true });
                } else {
                    undoToast(response.message || L.updated, entry);
                }

                reload();
            });
        });
    }

    // The menu route to the same editor, for the operator who works from the
    // right button rather than by double-clicking.
    function quickEditFromMenu(item, field) {

        if (!quickEditable(item, field)) { return; }

        var row = document.querySelector('#explorer_content .explorer-item[data-kind="product"][data-id="' + item.id + '"]');
        var element = row ? row.querySelector('[data-edit="' + field + '"]') : null;

        if (element) { beginQuickEdit(item, field, element); }
    }

    function startInlineRename(element, original, selectBaseOnly, commit) {
        // The list truncates this span; while it holds an input it must not.
        element.classList.add('is-renaming');
        // Product and group names are varchar(100); the box stops there, so
        // a name typed for a new group is never refused and left behind as
        // the placeholder.
        element.innerHTML = '<input type="text" class="form-control form-control-sm rename-input" aria-label="' + esc(L.rename) + '" value="' + esc(original) + '"' + (insideCatalog() ? ' maxlength="100"' : '') + ' />';
        var input = element.querySelector('input');
        input.focus();

        var dot = original.lastIndexOf('.');
        if (selectBaseOnly && dot > 0) { input.setSelectionRange(0, dot); } else { input.select(); }

        var finished = false;

        function restore() {
            element.classList.remove('is-renaming');
            element.textContent = original;
        }

        function finish(ok) {
            if (finished) { return; }
            finished = true;

            var value = input.value.trim();

            if (!ok || value === '' || value === original) {
                restore();
                return;
            }

            commit(value, restore);
        }

        input.addEventListener('keydown', function (event) {
            event.stopPropagation();
            if (event.key === 'Enter') { event.preventDefault(); finish(true); }
            if (event.key === 'Escape') { event.preventDefault(); finish(false); }
        });
        input.addEventListener('blur', function () { finish(true); });
        input.addEventListener('click', function (event) { event.stopPropagation(); });
        input.addEventListener('dblclick', function (event) { event.stopPropagation(); });
    }

    // ── Create folder ───────────────────────────────────────────────────

    function createFolder() {

        // Same gesture, same result: a row appears, named in place, and the
        // rest of what a group carries is one click away on its edit screen.
        if (insideCatalog()) {

            if (!newActions().folder) { return; }

            api({ type: 'explorer_catalog_create_group', group_id: state.groupId, name: L.new_product_group }, function (response) {

                if (response.status !== 'success') { toast(response.message || L.request_failed, false); return; }

                state.pendingRename = { kind: 'group', id: response.group.id };
                reload();
            });

            return;
        }

        if (!canWriteCurrent()) { return; }

        api({ type: 'explorer_create_folder', folder_id: state.folderId, name: L.new_folder }, function (response) {
            if (response.status === 'success') {
                if (state.recycle.available) {
                    pushUndo({ undo: { type: 'bin', items: [{ kind: 'folder', id: response.folder.id }] }, redo: null });
                }
                state.pendingRename = { kind: 'folder', id: response.folder.id };
                reload();
            } else {
                toast(response.message || L.request_failed, false);
            }
        });
    }

    // "New File": the name window asks the name first, as for the rows
    // beside it (".txt" unless another ending is typed), then the empty
    // text file is made and opened in the file window for writing.
    function createFile() {

        var folderId = createFileFolderId();

        if ((!newActions().file) || (folderId <= 0)) { return; }

        askNewFileName('txt', folderId, function (name, notice) {
            api({ type: 'explorer_create_file', folder_id: folderId, name: name }, function (response) {
                if (response.status !== 'success') { toast(response.message || L.request_failed, false); return; }

                if (state.recycle.available) {
                    pushUndo({ undo: { type: 'bin', items: [{ kind: 'file', id: response.file.id }] }, redo: null });
                }

                openMadeFile(response.file, notice);
            });
        });
    }

    // The name a file was stored under, when it is not the one typed
    // ("Created as Toplanti_notlari.txt."): a file name is its address.
    function createdNotice(notice) {
        if (notice) { toast(notice, true, null, { tone: 'warning' }); }
    }

    // A file just made from the New menu, selected in the list and opened
    // in the file window. The notice is said once the window is open: on a
    // phone the window covers the page, and a toast under it is never seen.
    function openMadeFile(file, notice) {
        var made = { kind: 'file', id: file.id, name: file.name, can_edit: true };

        reload(function () {
            var item = findItem('file', made.id);

            if (item) { setSelection([item], item); }

            openFileEditor(item || made);

            if (notice) {
                pgUI.dialog.on(document.getElementById('file_edit_modal'), 'shown', function () { createdNotice(notice); }, { once: true });
            }
        });
    }

    // ── The New menu's name window ──────────────────────────────────────
    //
    // "New File", "New Document", "New Spreadsheet" and "New Image" make
    // nothing until a name is given. The window opens on the default name (made unique by
    // the server, as the create used to number it) with the extension
    // beside the field and the folder on its line; Create asks the server
    // whether the name is free and says a refusal under the field. Only a
    // free name reaches made(name), once the window has closed; Cancel,
    // Escape and the backdrop make nothing. "New Presentation" asks a title
    // instead: an empty one is "Untitled presentation", a taken file name
    // is no refusal, the canvas save numbers it.
    var newNameAsk = null;
    var newNameModal = null;
    var NEW_NAME_ICONS = { txt: 'bi-file-earmark-text', docx: 'bi-file-earmark-word', xlsx: 'bi-file-earmark-excel', png: 'bi-image', presentation: 'bi-file-earmark-slides' };
    // A presentation is saved as a .pptx, a slide per scene.
    var NEW_NAME_EXTENSIONS = { presentation: 'pptx' };

    function newNameError(message) {
        var error = document.getElementById('new_file_error');
        var input = document.getElementById('new_file_name');

        error.textContent = message || '';
        error.hidden = !message;

        if (message) { input.setAttribute('aria-invalid', 'true'); } else { input.removeAttribute('aria-invalid'); }
    }

    // "New File" shows ".txt" beside the field until an ending is typed
    // ("notes.md"), which is then kept (pg_explorer_new_typed_ending()).
    function newNameEnding() {
        var ending = document.getElementById('new_file_ext');
        var typed = newNameAsk && (newNameAsk.kind === 'txt') && /[^.\s]\.[A-Za-z][A-Za-z0-9]{0,9}$/.test(document.getElementById('new_file_name').value.trim());

        ending.hidden = !!typed;
    }

    function submitNewFileName() {
        var ask = newNameAsk;
        var input = document.getElementById('new_file_name');
        var button = document.getElementById('new_file_create');

        if ((!ask) || ask.busy) { return; }

        ask.busy = true;
        button.disabled = true;

        api({ type: 'explorer_new_name', folder_id: ask.folderId, kind: ask.kind, name: input.value }, function (response) {
            ask.busy = false;
            button.disabled = false;

            if (newNameAsk !== ask) { return; }

            if (response.status !== 'success') {
                newNameError(response.message || L.request_failed);
                input.focus();
                return;
            }

            newNameAsk = null;
            // A text file is made under its whole name, a typed ending kept;
            // the other kinds take the name without the ending they add.
            var name = (ask.kind === 'txt') ? response.file_name : response.name;

            pgUI.dialog.hide(document.getElementById('new_file_modal')).then(function () { ask.made(name, response.notice || ''); });
        }, function () {
            ask.busy = false;
            button.disabled = false;
            newNameError(L.request_failed);
        });
    }

    function askNewFileName(kind, folderId, made) {
        var element = document.getElementById('new_file_modal');

        // One window at a time: a second click while it loads or is open
        // asks nothing more.
        if ((!element) || newNameAsk) { return; }

        if (!newNameModal) {
            newNameModal = pgUI.dialog.get(element);

            document.getElementById('new_file_form').addEventListener('submit', function (event) {
                event.preventDefault();
                submitNewFileName();
            });

            document.getElementById('new_file_name').addEventListener('input', function () {
                newNameError('');
                newNameEnding();
            });

            pgUI.dialog.on(element, 'shown', function () {
                var input = document.getElementById('new_file_name');

                input.focus();
                input.select();
            });

            // Closed without a free name (Cancel, Escape, the backdrop).
            pgUI.dialog.on(element, 'hidden', function () {
                if (newNameAsk && newNameAsk.shown) { newNameAsk = null; }
            });
        }

        var ask = { kind: kind, folderId: folderId, made: made, busy: false, shown: false };

        newNameAsk = ask;

        api({ type: 'explorer_new_name', folder_id: folderId, kind: kind }, function (response) {
            if (newNameAsk !== ask) { return; }

            if (response.status !== 'success') {
                newNameAsk = null;
                toast(response.message || L.request_failed, false);
                return;
            }

            document.getElementById('new_file_title').textContent = L.new_name_titles[kind] || '';
            document.getElementById('new_file_icon').className = 'bi ' + (NEW_NAME_ICONS[kind] || 'bi-file-earmark-plus');
            document.getElementById('new_file_folder').textContent = fmt(L.new_name_folder, [response.folder || '']);
            document.getElementById('new_file_ext').textContent = '.' + (NEW_NAME_EXTENSIONS[kind] || kind);
            document.getElementById('new_file_label').textContent = L.new_name_labels[kind] || L.new_name_labels.file;
            document.getElementById('new_file_name').value = response.name || '';
            document.getElementById('new_file_create').disabled = false;
            newNameError('');
            newNameEnding();

            ask.shown = true;
            newNameModal.show();
        }, function () {
            if (newNameAsk === ask) { newNameAsk = null; }
            toast(L.request_failed, false);
        });
    }

    // ── A workbook or document made from nothing ────────────────────────
    //
    // "New spreadsheet" and "New document" write an empty .xlsx or .docx
    // (pg_office_new_write()) under the name the window was given, where a
    // new file goes, and open it in the file window for editing at once.
    function officeNewItems() {
        return [document.getElementById('new_spreadsheet_item'), document.getElementById('new_document_item')];
    }

    function createOfficeFile(kind) {

        var folderId = createFileFolderId();

        if ((!newActions().file) || (folderId <= 0)) { return; }

        askNewFileName(kind, folderId, function (name, notice) {
            api({ type: 'explorer_create_office', folder_id: folderId, kind: kind, name: name }, function (response) {
                if (response.status !== 'success') { toast(response.message || L.request_failed, false); return; }

                if (state.recycle.available) {
                    pushUndo({ undo: { type: 'bin', items: [{ kind: 'file', id: response.file.id }] }, redo: null });
                }

                openMadeFile(response.file, notice);
            });
        });
    }

    // ── A picture drawn from nothing ────────────────────────────────────
    //
    // "New image" asks the name, then opens the picture editor on a blank
    // canvas instead of on a file, so a banner, a placeholder or a quick
    // mock-up can be made here rather than somewhere else and uploaded. The
    // editor's square preset (1080) is a working surface rather than a guess
    // at a final size: every one of its tools resizes and crops, and
    // starting square means neither dimension is the one that has to be
    // undone.
    //
    // There is nothing to replace: the editor opens an empty white canvas
    // and its save makes a new PNG in the folder under the name given.
    //
    // "New presentation" is the same canvas opened as a presentation: the
    // name window asks its title (kind "presentation"), then the dialog
    // opens under its own title with the 16:9 size chosen, the scene strip
    // open. The save derives the file name from the title, numbered when
    // taken. What it saves is a canvas like any other.
    var BLANK_IMAGE_SIZE = 1080;
    var BLANK_PRESENTATION_SIZE = [1920, 1080];

    function createBlankImage(presentation) {

        var folderId = createFileFolderId();

        if ((!newActions().image) || (folderId <= 0)) { return; }

        askNewFileName(presentation ? 'presentation' : 'png', folderId, function (name, notice) {
            window.pgImageEditor.open({
                blank: presentation
                    ? { width: BLANK_PRESENTATION_SIZE[0], height: BLANK_PRESENTATION_SIZE[1], background: '#ffffff' }
                    : { width: BLANK_IMAGE_SIZE, height: BLANK_IMAGE_SIZE, background: '#ffffff' },
                presentation: !!presentation,
                fileName: presentation ? name : name + '.png',
                save: { mode: 'new', folderId: folderId, name: name },
                send: canvasSend(),
                // The New image dialog's "Open a design file" writes a canvas a
                // page before the editor closes: the folder shows them now.
                onCreated: function () { showCanvasFile(folderId); },
                onSave: function (result) {

                    var response = result.file || {};
                    // The name typed with the extension of what was saved: a
                    // presentation, or a canvas that gained scenes, is a .pptx.
                    var made = name + '.' + ((response.kind === 'pptx') ? 'pptx' : 'png');

                    // Stored under another name than the one typed (letters
                    // an address cannot carry, or numbered as taken): said.
                    if (response.name && (notice || (response.name !== made))) {
                        createdNotice(fmt(L.created_as, [response.name]));
                    } else {
                        toast(fmt(L.new_image_saved, [response.name || '']), true);
                    }

                    // Somewhere other than where the operator is standing --
                    // the flat views create into the top folder -- so the
                    // screen goes to where the picture actually landed.
                    showCanvasFile(folderId);
                }
            }).catch(function () { toast(L.image_editor_missing, false); });
        });
    }

    // ── Delete (selection in the content area) ──────────────────────────

    // Asks which live flows send a page of the selection as an e-mail, before
    // the delete is confirmed, and hands on the server's sentence ('' when
    // none does). A selection without a page or a folder holding something is
    // not asked about. Without an answer nothing goes on, since the person
    // would not be told.
    var mailFlowsAsked = false;

    function askMailFlows(selected, then) {
        var items = selected.filter(function (item) {
            return (item.kind === 'page') || ((item.kind === 'folder') && !item.empty);
        }).map(function (item) { return { kind: item.kind, id: item.id }; });

        if (items.length === 0) { then(''); return; }

        askMailFlowsOf({ items: items }, then);
    }

    // The same of what the request names: items, or all of the Recycle Bin.
    function askMailFlowsOf(what, then) {
        // A second press while the answer is on its way.
        if (mailFlowsAsked) { return; }

        mailFlowsAsked = true;

        api(Object.assign({ type: 'explorer_delete_check' }, what), function (response) {
            mailFlowsAsked = false;

            if (response.status !== 'success') { toast(response.message || L.request_failed, false); return; }

            then(response.mail_flows || '');
        }, function (xhr) {
            mailFlowsAsked = false;
            toast(failedText(xhr), false);
        });
    }

    // A warning inside the delete window.
    function deleteWarning(text) {
        return '<div class="alert theme-warning mb-5"><p class="mb-0"><span class="bi bi-exclamation-triangle me-3" aria-hidden="true"></span>' + esc(text) + '</p></div>';
    }

    function deleteSelection() {
        var selected = selectedItems();

        if (selected.length === 0) { return; }

        // The Delete key means the same thing here as the menu item does, and
        // must not fall through to the folder tables.
        if (insideCatalog()) {
            // Inside the bin the delete key means delete for good, the same as
            // it does among the folders.
            if (insideCatalogBin()) { catalogPurge(selected); } else { catalogRecycle(selected); }
            return;
        }

        // Short links have no bin behind them either, and the same warning is
        // the right one whichever way the delete was asked for.
        if (insideShortLinks()) { deleteShortLinks(selected); return; }

        // An issued document keeps its number; the ERP folders delete nothing.
        if (insideErp()) { return; }

        // Backup entries are files on disk with no bin behind them, so the
        // keyboard follows the same path the menu does.
        if (insideBackups()) { runMenuAction('backup_delete'); return; }

        if (!itemsDeletable(selected)) { return; }

        // Inside the bin the delete key means delete for good.
        if (insideBin()) {
            permanentDeleteSelection();
            return;
        }

        var payload = selected.map(function (item) { return { kind: item.kind, id: item.id }; });

        // With the bin installed, deleting just moves things there — any mix
        // of kinds, fully reversible. A folder that still has content asks
        // once before the whole subtree moves.
        if (state.recycle.available) {
            var fullFolders = selected.filter(function (item) { return item.kind === 'folder' && !item.empty; });

            // A lone non-empty folder asks for its own name to be typed.
            if (fullFolders.length === 1 && selected.length === 1) {
                openDeleteFolderModal(fullFolders[0].id, 'bin');
                return;
            }

            var moveToBin = function (items, done) {

                api({ type: 'explorer_recycle_delete', items: items }, function (response) {

                    done();

                    if (response.status === 'error') { refusalToast(response); if (response.gone) { reload(); } return; }

                    var moved = binnedItems(response, items);

                    binToast(response, items.length,
                        pushUndo({ undo: { type: 'restore', items: moved }, redo: { type: 'bin', items: moved } }));

                    reload();
                });
            };

            // Anything else -- several items, or a folder among them -- goes
            // through the same modal with one word typed instead of a name.
            // This is the delete most worth stopping for, and it used to be the
            // one that got the plain browser box. A lone page opens it only
            // when a live flow sends that page as an e-mail.
            askMailFlows(selected, function (flows) {
                if ((selected.length > 1) || (fullFolders.length > 0) || flows) {
                    openDeleteSelectionModal(selected, 'bin', moveToBin, '', flows);
                } else {
                    moveToBin(payload, function () {});
                }
            });
            return;
        }

        // No bin schema yet: permanent deletion with the old guard rails.
        var files = selected.filter(function (item) { return item.kind === 'file'; });
        var pages = selected.filter(function (item) { return item.kind === 'page'; });
        var folders = selected.filter(function (item) { return item.kind === 'folder'; });

        // Without the bin this is permanent, and a folder is deleted one at a
        // time so each one can be named. Files and pages have no such rule.
        if (folders.length > 0 && (files.length > 0 || pages.length > 0)) { toast(L.mixed_delete, false); return; }
        if (folders.length > 1) { toast(L.delete_one_folder, false); return; }

        if (folders.length === 1) {
            openDeleteFolderModal(folders[0].id);
            return;
        }

        askMailFlows(selected, function (flows) {
            openDeleteSelectionModal(selected, 'hard', function (items, done) {

                api({ type: 'explorer_hard_delete', items: items }, function (response) {
                    done();
                    binDeleteToast(response);
                    reload();
                });
            }, '', flows);
        });
    }

    function permanentDeleteSelection() {
        var selected = selectedItems();

        if (selected.length === 0) { return; }

        var folders = selected.filter(function (item) { return item.kind === 'folder'; });

        if (folders.length > 0 && selected.length > 1) { toast(L.delete_one_folder, false); return; }

        if (folders.length === 1) {
            openDeleteFolderModal(folders[0].id);
            return;
        }

        askMailFlows(selected, function (flows) {
            openDeleteSelectionModal(selected, 'purge', function (items, done) {

                api({ type: 'explorer_hard_delete', items: items }, function (response) {
                    done();
                    binDeleteToast(response);
                    reload();
                });
            }, '', flows);
        });
    }

    function restoreSelection() {
        var selected = selectedItems();

        if (selected.length === 0) { return; }

        var payload = selected.map(function (item) { return { kind: binKindOf(item), id: item.id }; });

        api({ type: 'explorer_recycle_restore', items: payload }, function (response) {
            restoreToast(response);

            // An item somebody else restored meanwhile is not put back in the bin.
            var back = response.restored_items || [];
            var moved = payload.filter(function (item) {
                return back.some(function (done) { return done.kind === item.kind && Number(done.id) === Number(item.id); });
            });

            if (moved.length) {
                pushUndo({ undo: { type: 'bin', items: moved }, redo: { type: 'restore', items: moved } });
            }

            reload();
        });
    }

    // The answer of a restore. A page that was the home page comes back as
    // an ordinary page: the notice offers the flag back and nothing moves
    // until it is pressed. Otherwise a folder renamed because its name was
    // taken offers the folder holding the name, when this screen shows it.
    function restoreToast(response) {
        var ok = response.status !== 'error';
        var offer = response.home_offer;
        var holder = (response.name_holders || []).filter(function (h) { return h.visible; })[0];
        var action = null;

        if (offer && offer.id) {
            action = {
                label: L.make_home_again,
                run: function () {
                    api({ type: 'explorer_make_home', page_id: offer.id }, function (answer) {
                        toast(answer.message || L.request_failed, answer.status !== 'error');
                        reload();
                    });
                }
            };
        } else if (holder) {
            action = {
                label: L.open_name_holder,
                run: function () { window.location.href = 'view_folders.php?folder=' + encodeURIComponent(String(holder.id)); }
            };
        }

        toast(response.message || L.request_failed, ok, action, { sticky: !!(offer && offer.id), stacked: true });
    }

    // The answer of a permanent delete. A page refused for its submitted
    // forms offers the Forms screen on those submissions, where they are
    // deleted before the page can go.
    function binDeleteToast(response, fallback) {
        var action = liveThemeAction(response);

        if (response.forms_url) {
            action = {
                label: L.open_forms,
                run: function () {
                    window.location.href = response.forms_url;
                }
            };
        }

        // Part deleted and part refused reads as a warning that stays until
        // closed: the refusal names what is left and why.
        toast(response.message || fallback || L.request_failed, response.status !== 'error', action,
            (response.status === 'partial') ? { tone: 'warning', sticky: true, stacked: !!response.live_theme_url } : { stacked: !!response.live_theme_url });
    }

    function emptyRecycleBin() {
        if (state.recycle.count === 0) { return; }

        askMailFlowsOf({ all: true }, function (flows) {
            if (!window.confirm(fmt(L.bin_confirm_empty, [state.recycle.count]) + (flows ? '\n\n' + flows : ''))) { return; }

            api({ type: 'explorer_hard_delete', all: true }, function (response) {
                binDeleteToast(response);
                reload();
            });
        });
    }

    // ── Recursive folder delete (pre-flight + typed confirmation) ───────

    var deleteModal = null;
    var deletePlan = null;

    // mode 'hard' deletes for good, mode 'bin' moves the subtree to the
    // Recycle Bin. Both ask for the folder name — a subtree is too much to
    // lose (or misplace) over a slipped click.
    function openDeleteFolderModal(folderId, mode) {
        mode = mode || 'hard';

        api({ type: 'explorer_delete_check', item_folder_id: folderId }, function (response) {
            if (response.status !== 'success') {
                toast(response.message || L.request_failed, false);
                return;
            }

            deletePlan = response;
            deletePlan.mode = mode;

            var body = document.getElementById('folder_delete_body');
            var confirmButton = document.getElementById('folder_delete_confirm_button');
            var counts = response.counts;

            // The pre-flight blockers describe permanent deletion. Moving to
            // the bin keeps every record, so they do not apply there (the
            // server still re-checks the move itself).
            var blocked = (mode === 'hard') && (response.blockers && response.blockers.length > 0);

            document.getElementById('folder_delete_title_text').textContent = (mode === 'bin') ? L.move_to_bin : L.delete_folder_title;
            document.getElementById('folder_delete_button_text').textContent = (mode === 'bin') ? L.move_to_bin : L.delete;

            var summary = (mode === 'bin') ? L.bin_folder_confirm : L.delete_folder_summary;
            var html = '<p class="mb-3">' + fmt(esc(summary), ['<strong>' + esc(response.folder.name) + '</strong>']) + '</p>';

            if ((counts.folders + counts.pages + counts.files) === 0) {
                html += '<p class="empty-note">' + esc(L.delete_folder_empty) + '</p>';
            } else {
                html += '<div class="d-flex gap-5 mb-5">' +
                    '<span class="badge theme-secondary"><span class="bi bi-folder me-1"></span>' + esc(fmt(L.count_folders, [String(counts.folders)])) + '</span>' +
                    '<span class="badge theme-secondary"><span class="bi bi-window me-1"></span>' + esc(fmt(L.count_pages, [String(counts.pages)])) + '</span>' +
                    '<span class="badge theme-secondary"><span class="bi bi-file-earmark me-1"></span>' + esc(fmt(L.count_files, [String(counts.files)])) + '</span>' +
                    '</div>';
            }

            // Form fields that upload into the folder keep pointing at it.
            if (response.upload_fields > 0) {
                html += deleteWarning(fmt(L.delete_folder_upload_fields, [String(response.upload_fields)]));
            }

            // The live flows that send a page of the folder as an e-mail.
            if (response.mail_flows) { html += deleteWarning(response.mail_flows); }

            if (blocked) {
                html += '<div class="alert theme-warning mb-0">';
                response.blockers.forEach(function (blocker) {
                    html += '<p class="mb-1"><span class="bi bi-exclamation-triangle me-3"></span>' + esc(blocker) + '</p>';
                });
                html += '</div>';
                confirmButton.disabled = true;
            } else {
                html += '<label class="form-label" for="folder_delete_name_input">' + esc(L.type_name_to_confirm) + '</label>' +
                    '<input type="text" id="folder_delete_name_input" class="form-control" autocomplete="off" placeholder="' + esc(response.folder.name) + '" />' +
                    '<div class="form-text fg-danger d-none" id="folder_delete_name_error">' + esc(L.name_does_not_match) + '</div>';
                confirmButton.disabled = true;
            }

            html += '<div id="folder_delete_progress" class="d-none mt-5"><div class="progress" style="height:6px;"><div class="progress-bar progress-bar-striped progress-bar-animated bg-danger" style="width:100%"></div></div><p class="mt-3 mb-0 empty-note">' + esc((mode === 'bin') ? L.moving_to_bin : L.deleting) + '...</p></div>';

            body.innerHTML = html;

            var nameInput = document.getElementById('folder_delete_name_input');

            if (nameInput) {
                nameInput.addEventListener('input', function () {
                    confirmButton.disabled = (nameInput.value.trim() !== response.folder.name);
                });
                nameInput.addEventListener('keydown', function (event) {
                    if ((event.key === 'Enter') && !confirmButton.disabled) { confirmButton.click(); }
                });
            }

            if (!deleteModal) {
                deleteModal = pgUI.dialog.get(document.getElementById('folder_delete_modal'));
            }

            deleteModal.show();
        });
    }

    // Whether the selection window asks for the typed word. Emptying the
    // Recycle Bin never does: everything in it was deleted once already. A
    // move of plain files to the bin is confirmed by the button alone, since
    // the notice's "Undo" and the bin both give them back. A folder, a page,
    // a short link, a store row, and any delete that skips the bin still ask.
    function needsWord(selected, mode) {

        if (mode === 'purge') { return false; }

        if (mode !== 'bin') { return true; }

        return (selected.length === 0) || selected.some(function (item) {
            return (item.kind !== 'file') || (!!item.short_link);
        });
    }

    // The confirmation for a selection.
    //
    // A single folder is confirmed by typing its name; several items have no
    // one name to type, and that is exactly the delete worth stopping for --
    // it used to be the plain browser confirm box while the careful one was
    // reserved for the smaller case. Same modal, same shape, one agreed word
    // instead of a name. warning: the live flows that mail a page of it
    // (askMailFlows()).
    function openDeleteSelectionModal(selected, mode, run, note, warning) {

        // One badge per kind that is actually in the selection, store rows
        // included -- the same modal serves the folders and the catalog, so
        // neither area gets the plain browser box the other was spared.
        // A short link arrives dressed as a file, so it has to be counted
        // before files are, or the badge would call it one.
        var kinds = [
            { icon: 'bi-link-45deg', label: L.count_short_links, match: function (item) { return !!item.short_link; } },
            { icon: 'bi-folder', label: L.count_folders, match: function (item) { return item.kind === 'folder'; } },
            { icon: 'bi-window', label: L.count_pages, match: function (item) { return item.kind === 'page'; } },
            { icon: 'bi-file-earmark', label: L.count_files, match: function (item) { return (item.kind === 'file') && (!item.short_link); } },
            { icon: 'bi-boxes', label: L.count_product_groups, match: function (item) { return item.kind === 'group'; } },
            { icon: 'bi-box2-heart', label: L.count_products, match: function (item) { return item.kind === 'product'; } }
        ];

        var folderCount = selected.filter(function (item) { return item.kind === 'folder'; }).length;

        deletePlan = { mode: mode, run: run, items: selected, selection: selected.map(function (item) { return { kind: binKindOf(item), id: item.id }; }) };

        var body = document.getElementById('folder_delete_body');
        var confirmButton = document.getElementById('folder_delete_confirm_button');

        document.getElementById('folder_delete_title_text').textContent = (mode === 'bin') ? L.move_to_bin : L.delete_many_title;
        document.getElementById('folder_delete_button_text').textContent = (mode === 'bin') ? L.move_to_bin : L.delete;

        var html = '<p class="mb-3">' + esc((mode === 'bin') ? L.delete_many_bin : L.delete_many_hard) + '</p>';

        html += '<div class="d-flex gap-5 mb-5 flex-wrap">';

        kinds.forEach(function (entry) {

            var count = selected.filter(entry.match).length;

            if (count > 0) {
                // The count is written into the sentence, so a language that
                // keeps the noun singular after a number reads right.
                html += '<span class="badge theme-secondary"><span class="bi ' + entry.icon + ' me-1"></span>' + esc(fmt(entry.label, [String(count)])) + '</span>';
            }
        });

        html += '</div>';

        // Said out loud, because the badge above counts the folders the
        // operator picked and not what is standing inside them.
        if (folderCount > 0) {
            html += '<p class="empty-note mb-5">' + esc(L.delete_many_folder_note) + '</p>';
        }

        // What else the delete touches, said by the caller.
        if (note) {
            html += '<p class="empty-note mb-5">' + esc(note) + '</p>';
        }

        if (warning) { html += deleteWarning(warning); }

        // Typing the word is for a deletion that takes something away without
        // warning; needsWord() says which ones those are.
        var askWord = needsWord(selected, mode);

        if (askWord) {

            html += '<label class="form-label" for="folder_delete_name_input">' + esc(fmt(L.type_word_to_confirm, [L.confirm_word])) + '</label>' +
                '<input type="text" id="folder_delete_name_input" class="form-control" autocomplete="off" placeholder="' + esc(L.confirm_word) + '" />' +
                '<div class="form-text fg-danger d-none" id="folder_delete_name_error">' + esc(L.word_does_not_match) + '</div>';
        }

        html += '<div id="folder_delete_progress" class="d-none mt-5"><div class="progress" style="height:6px;"><div class="progress-bar progress-bar-striped progress-bar-animated bg-danger" style="width:100%"></div></div><p class="mt-3 mb-0 empty-note">' + esc((mode === 'bin') ? L.moving_to_bin : L.deleting) + '...</p></div>';

        body.innerHTML = html;
        confirmButton.disabled = askWord;

        var wordInput = document.getElementById('folder_delete_name_input');

        if (wordInput) {

            wordInput.addEventListener('input', function () {
                confirmButton.disabled = (wordInput.value.trim().toLocaleUpperCase() !== L.confirm_word.toLocaleUpperCase());
            });

            wordInput.addEventListener('keydown', function (event) {
                if ((event.key === 'Enter') && !confirmButton.disabled) { confirmButton.click(); }
            });
        }

        if (!deleteModal) {
            deleteModal = pgUI.dialog.get(document.getElementById('folder_delete_modal'));
        }

        // The word's box takes the focus when there is one; without it the
        // button does, so Return confirms and Esc cancels.
        pgUI.dialog.on(document.getElementById('folder_delete_modal'), 'shown', function () {
            (wordInput || confirmButton).focus();
        }, { once: true });

        deleteModal.show();
    }

    // What the modal's own button does with a selection.
    function runSelectionDelete(plan) {

        var confirmButton = document.getElementById('folder_delete_confirm_button');
        var wordInput = document.getElementById('folder_delete_name_input');

        // needsWord() decides whether the answer is checked; a selection that
        // needs the word and has no box with it in is refused.
        if (needsWord(plan.items, plan.mode) && ((!wordInput) || wordInput.value.trim().toLocaleUpperCase() !== L.confirm_word.toLocaleUpperCase())) {
            var wordError = document.getElementById('folder_delete_name_error');
            if (wordError) { wordError.classList.remove('d-none'); }
            return;
        }

        confirmButton.disabled = true;

        if (wordInput) { wordInput.disabled = true; }

        document.getElementById('folder_delete_progress').classList.remove('d-none');

        // The modal only collects the confirmation. What a delete means differs
        // by area -- bin or for good, folder tables or catalog tables -- so the
        // caller that opened it is the one that carries it out.
        plan.run(plan.selection, function () {
            hideModal(deleteModal, 'folder_delete_modal');
            deletePlan = null;
        });
    }

    function runFolderDelete() {
        if (!deletePlan) { return; }

        var plan = deletePlan;

        // One modal, two jobs: a whole selection has no single folder to name.
        if (plan.selection) { runSelectionDelete(plan); return; }
        var confirmButton = document.getElementById('folder_delete_confirm_button');
        var nameInput = document.getElementById('folder_delete_name_input');

        if (!nameInput || nameInput.value.trim() !== plan.folder.name) {
            var errorNote = document.getElementById('folder_delete_name_error');
            if (errorNote) { errorNote.classList.remove('d-none'); }
            return;
        }

        confirmButton.disabled = true;
        nameInput.disabled = true;
        document.getElementById('folder_delete_progress').classList.remove('d-none');

        var request = (plan.mode === 'bin')
            ? { type: 'explorer_recycle_delete', items: [{ kind: 'folder', id: plan.folder.id }] }
            : { type: 'explorer_hard_delete', items: [{ kind: 'folder', id: plan.folder.id }] };

        api(request, function (response) {
            hideModal(deleteModal, 'folder_delete_modal');
            deletePlan = null;

            var deletedSetHasCurrent = plan.folders_bottom_up.some(function (entry) {
                return String(entry.id) === String(state.folderId);
            });

            if (plan.mode === 'bin') {
                toast(response.message || L.request_failed, response.status !== 'error', liveThemeAction(response), { stacked: true });

                if (response.status !== 'error') {
                    pushUndo({
                        undo: { type: 'restore', items: [{ kind: 'folder', id: plan.folder.id }] },
                        redo: { type: 'bin', items: [{ kind: 'folder', id: plan.folder.id }] }
                    });
                }
            } else if (response.status === 'success') {
                toast(L.delete_folder_done);
            } else {
                binDeleteToast(response, L.delete_folder_partial);
            }

            // When the folder the user is looking at (or one of its parents)
            // just went away, land on the deleted folder's parent.
            if (deletedSetHasCurrent) {
                load(plan.folder.parent_id, highlightTree);
            } else {
                reload();
            }
        });
    }

    document.getElementById('folder_delete_confirm_button').addEventListener('click', runFolderDelete);

    // ── Drag & drop (internal move/copy + uploads from the computer) ────

    function dragHasType(event, type) {
        return !!(event.dataTransfer && event.dataTransfer.types && (Array.prototype.indexOf.call(event.dataTransfer.types, type) !== -1));
    }

    // What is being dragged is read off the data store, not off dragState. A
    // drag that starts here always carries its own marker; dragState is only
    // the fallback for a drag with no readable type list at all. When the tile
    // a drag started on is re-rendered before dragend can bubble up from it,
    // dragState is left behind -- and with it in charge, every file dragged in
    // from the computer after that was taken for a move and quietly dropped.
    function isInternalDrag(event) {
        if (dragHasType(event, 'application/x-pinegrap-items')) { return true; }
        if (dragHasType(event, 'Files')) { return false; }
        return !!dragState;
    }

    function isFileDrag(event) {
        return dragHasType(event, 'Files') && !isInternalDrag(event);
    }

    // Where files dragged in from the computer can land from here.
    //
    //   'folder'  -- the folder on the screen, written straight away
    //   'backups' -- the backup directory, likewise
    //   'window'  -- a flat view (Files, Pictures): there is no folder in front
    //                of you, so the upload window opens with the drop already
    //                in it and asks which folder, as the Upload button does
    //   'denied'  -- a folder you may look at but not write to
    //   null      -- nowhere: the bin, the shared list, the store, the short
    //                links, the pages list
    function fileDropTarget() {
        if (insideBackups()) { return canChangeBackups ? 'backups' : null; }
        if (insideErp()) { return null; }
        if (insideCatalog() || insideShortLinks() || insideShared() || insideBin()) { return null; }
        if (state.mode === 'all') { return newActions().upload ? 'window' : null; }
        return canWriteCurrent() ? 'folder' : 'denied';
    }

    function attachDragHandlers() {
        var content = document.getElementById('explorer_content');

        // The items picked, for a drag into a writing box
        // (workspace_ref_drag.js).
        content.pgRefPicked = function (element) {
            return assistantPicked(findItem(element.getAttribute('data-kind'), element.getAttribute('data-id')));
        };

        content.addEventListener('dragstart', function (event) {
            var element = event.target.closest('.explorer-item');
            if (!element) { return; }

            // Backup entries are files on disk with no record to move.
            if (insideBackups()) { event.preventDefault(); return; }

            // ERP documents stay where the module keeps them.
            if (insideErp()) { event.preventDefault(); return; }

            // The bin is a place things are taken out of, not moved around in.
            if (insideCatalogBin()) { event.preventDefault(); return; }

            var item = findItem(element.getAttribute('data-kind'), element.getAttribute('data-id'));
            if (!item) { return; }

            // While the browser is capturing the drag image and entering the
            // native drag loop, the page must hold still: restyling the
            // dragged tile or loading a preview here has frozen the tab on
            // Windows. The preview pane stays untouched until the drag ends.
            dragPreviewHold = true;

            // One of the picked takes them all along; any other goes alone
            // and leaves the picking as it was.
            var items = state.selection[itemKey(item)] ? selectedItems() : [item];

            items = items.filter(function (selectedItem) {
                if (selectedItem.kind === 'file') { return selectedItem.can_edit; }
                if (selectedItem.kind === 'folder') { return selectedItem.can_edit && !selectedItem.is_root; }
                return true;
            });

            if (items.length === 0) { dragPreviewHold = false; event.preventDefault(); return; }

            dragState = items.map(function (dragItem) { return { kind: dragItem.kind, id: dragItem.id, source_folder_id: sourceFolderOf(dragItem), from_bin: insideBin() }; });
            event.dataTransfer.effectAllowed = 'copyMove';
            // Drop whatever payload the browser put in on its own (a drag
            // started on a thumbnail carries the image URL, and dropping
            // that outside a target would navigate the whole tab to it).
            try { event.dataTransfer.clearData(); } catch (e) { }
            try { event.dataTransfer.setData('application/x-pinegrap-items', JSON.stringify(dragState)); } catch (e) { }
            try { event.dataTransfer.setData('text/plain', items.map(function (dragItem) { return dragItem.name; }).join(', ')); } catch (e) { }

            // A small static badge as the drag image, so the browser never
            // has to rasterize the live tile (mid-hover, mid-transition).
            try {
                var badge = document.createElement('div');
                badge.id = 'explorer_drag_badge';
                badge.textContent = (items.length > 1) ? (items.length + ' ' + L.items) : item.name;
                document.body.appendChild(badge);
                event.dataTransfer.setDragImage(badge, 14, 14);
                window.setTimeout(function () { if (badge.parentNode) { badge.parentNode.removeChild(badge); } }, 0);
            } catch (e) { }
        });

        content.addEventListener('dragend', function () {
            dragState = null;
            dragPreviewHold = false;
            clearDropTargets();
            hideUploadOverlay();

            var selected = selectedItems();
            renderPreview(selected.length === 1 ? selected[0] : null);
        });

        function overContent(event) {
            return !!(event.target && event.target.closest && event.target.closest('#explorer_content'));
        }

        // dragenter is cancelled as well as dragover: the specification lets
        // a browser hand the whole drag to the body when the first dragenter
        // is not, and then the drop never reaches the element it fell on.
        ['dragenter', 'dragover'].forEach(function (name) {
            document.addEventListener(name, function (event) {
                if (!isFileDrag(event)) { return; }

                event.preventDefault();

                if (name !== 'dragover') { return; }

                var target = overContent(event) ? fileDropTarget() : null;

                // The cursor says what letting go will do: a copy where the
                // drop can land, the no-drop sign where nothing could take it.
                // A folder that cannot be written keeps the copy cursor and
                // explains itself on the drop instead.
                try { event.dataTransfer.dropEffect = (target === null) ? 'none' : 'copy'; } catch (e) { }

                if (target && (target !== 'denied')) { showUploadOverlay(); } else { hideUploadOverlay(); }
            });
        });

        document.addEventListener('drop', function (event) {
            if (!isFileDrag(event)) { return; }

            event.preventDefault();
            hideUploadOverlay();

            // Whatever a move left behind is over now: the browser is holding
            // files from the computer, not tiles from this screen.
            dragState = null;

            if (!overContent(event)) { return; }

            var target = fileDropTarget();

            if (target === 'backups') {
                // A backup directory takes whole folders, so the drop is
                // walked rather than read as a flat file list.
                collectDroppedEntries(event.dataTransfer).then(uploadToBackups);
                return;
            }

            if (target === 'window') {
                // The window is opened before the walk finishes so it is on
                // the screen the moment the files are let go; they arrive in
                // it as the browser hands them over.
                openUploadModal();
                collectDroppedEntries(event.dataTransfer).then(addUploadEntries);
                return;
            }

            if (target === 'denied') { toast(L.cannot_paste_here, false); return; }

            if (target === null) { return; }

            // A dropped folder is not in dataTransfer.files -- it arrives
            // there as a single zero-length entry with the folder's name,
            // which FileReader then fails on ("assets: request failed"). The
            // entry API is what actually walks it, and it is what the backup
            // browser has always used.
            collectDroppedEntries(event.dataTransfer).then(uploadEntries);
        });

        document.addEventListener('dragleave', function (event) {
            if (event.target === document.documentElement || !event.relatedTarget) { hideUploadOverlay(); }
        });

        // Internal move targets: folder items, breadcrumb links, tree rows.
        // The dragover is always cancelled — dropEffect "none" outside a
        // target keeps the no-drop cursor while making sure the browser
        // never applies its default drop action (navigation) anywhere.
        document.addEventListener('dragover', function (event) {
            if (!isInternalDrag(event)) { return; }

            // The Assistant column's field takes a dragged file's or page's
            // tag (workspace_ref_drag.js): its drop effect stays.
            if (event.target.closest && event.target.closest('#assistant_panel')) { clearDropTargets(); return; }

            var target = dropTargetFolder(event);
            clearDropTargets();

            event.preventDefault();

            if (target) {
                event.dataTransfer.dropEffect = (event.ctrlKey || event.altKey) ? 'copy' : 'move';
                target.element.classList.add('drop-target');
            } else {
                event.dataTransfer.dropEffect = 'none';
            }
        });

        document.addEventListener('drop', function (event) {
            if (!isInternalDrag(event)) { return; }

            event.preventDefault();

            var target = dropTargetFolder(event);
            clearDropTargets();

            if (!target || !dragState) { dragState = null; return; }

            var items = dragState;
            dragState = null;

            transferItemsTo(target.id, items, (event.ctrlKey || event.altKey));
        });

        // Safety net: whatever is dragged over the admin (an image out of the
        // preview panel, a link from another window), releasing it must never
        // make the browser navigate this tab. Inputs are left alone so text
        // can still be dropped into the search box.
        function editableDropTarget(event) {
            return event.target && event.target.closest && !!event.target.closest('input, textarea, [contenteditable="true"]');
        }

        document.addEventListener('dragover', function (event) {
            if (!editableDropTarget(event)) { event.preventDefault(); }
        });

        document.addEventListener('drop', function (event) {
            if (!editableDropTarget(event)) { event.preventDefault(); }
        });
    }

    function dropTargetFolder(event) {
        var selector = insideCatalog()
            ? '.explorer-item[data-kind="group"], #explorer_breadcrumb a[data-catalog-id], #explorer_tree_pane .tree-row[data-folder-id]'
            : '.explorer-item[data-kind="folder"], #explorer_breadcrumb a[data-folder-id], #explorer_tree_pane .tree-row[data-folder-id]';

        var element = event.target.closest && event.target.closest(selector);

        if (!element) { return null; }

        var id;

        if (element.hasAttribute('data-folder-id')) {
            id = parseInt(element.getAttribute('data-folder-id'), 10);
        } else if (element.hasAttribute('data-catalog-id')) {
            id = parseInt(element.getAttribute('data-catalog-id'), 10);
        } else {
            id = parseInt(element.getAttribute('data-id'), 10);
        }

        if (!id || id <= 0) { return null; }

        // Never offer a dragged folder or group itself as its own target.
        if (dragState && dragState.some(function (dragItem) {
            return ((dragItem.kind === 'folder') || (dragItem.kind === 'group')) && (String(dragItem.id) === String(id));
        })) {
            return null;
        }

        return { id: id, element: element };
    }

    function clearDropTargets() {
        document.querySelectorAll('.drop-target').forEach(function (element) { element.classList.remove('drop-target'); });
    }

    function showUploadOverlay() {
        var overlay = document.getElementById('explorer_upload_overlay');
        var target = fileDropTarget();
        if (overlay && target && (target !== 'denied')) { overlay.style.display = 'flex'; }
    }

    function hideUploadOverlay() {
        var overlay = document.getElementById('explorer_upload_overlay');
        if (overlay) { overlay.style.display = 'none'; }
    }

    // ── Uploads ─────────────────────────────────────────────────────────

    // Walk a drop that may contain folders.
    //
    // dataTransfer.files flattens a dropped folder to nothing useful - the
    // directory arrives as a zero-length entry with no children - so the
    // entry API is used when the browser offers it, and the plain file list
    // is the fallback. Returns [{ relative, file }].
    function collectDroppedEntries(dataTransfer) {
        var items = dataTransfer.items;

        // The plain list is copied out now, while the drop event is still
        // being dispatched. The data store closes once the handler returns,
        // and after that dataTransfer.files reads as empty -- so a fallback
        // that went back to it from inside a callback found nothing there,
        // and a drop the entry API could not read ended in silence.
        var plain = Array.prototype.slice.call(dataTransfer.files || []).map(function (file) {
            return { relative: file.name, file: file };
        });

        if (!items || !items.length || !items[0].webkitGetAsEntry) {
            return Promise.resolve(plain);
        }

        var roots = [];

        for (var index = 0; index < items.length; index++) {
            var entry = items[index].webkitGetAsEntry();
            if (entry) { roots.push(entry); }
        }

        function readEntry(entry, prefix) {
            if (entry.isFile) {
                return new Promise(function (resolve) {
                    entry.file(function (file) {
                        resolve([{ relative: prefix + entry.name, file: file }]);
                    }, function () {
                        // The entry would not open, but the same file may
                        // still be in the plain list under its own name.
                        resolve(plain.filter(function (candidate) { return (prefix === '') && (candidate.file.name === entry.name); }));
                    });
                });
            }

            if (!entry.isDirectory) { return Promise.resolve([]); }

            var reader = entry.createReader();

            // readEntries() hands back at most a hundred children per call,
            // so it is called until it returns nothing.
            function readBatch(collected) {
                return new Promise(function (resolve) {
                    reader.readEntries(function (batch) {
                        if (!batch.length) { resolve(collected); return; }
                        resolve(readBatch(collected.concat(Array.prototype.slice.call(batch))));
                    }, function () { resolve(collected); });
                });
            }

            return readBatch([]).then(function (children) {
                return Promise.all(children.map(function (child) {
                    return readEntry(child, prefix + entry.name + '/');
                })).then(function (lists) {
                    return [].concat.apply([], lists);
                });
            });
        }

        return Promise.all(roots.map(function (entry) { return readEntry(entry, ''); })).then(function (lists) {

            var walked = [].concat.apply([], lists);

            // The entry API is there but gave nothing back, while the plain
            // list has files in it: take the plain list rather than dropping
            // the operator's files on the floor.
            if ((walked.length === 0) && (plain.length > 0)) { return plain; }

            return walked;
        });
    }

    // Whether FileReader gave a data URL that can be sent. A file whose data
    // URL would be longer than the browser's longest string (about 383 MB of
    // file in Chrome) is read as an empty result with no error; sent anyway,
    // its request carries no data and the server can only answer "Invalid
    // request.", naming no file. The window's limit already stops such a
    // file (pg_explorer_upload_max_bytes()); this is the net under it.
    function uploadReadUsable(result) {
        return (typeof result === 'string') && (result.indexOf('base64,') !== -1);
    }

    // Upload a walked drop into the backup directory, one file at a time so
    // a large folder does not have to be held in memory all at once.
    function uploadToBackups(entries) {
        if (!canChangeBackups || !entries || entries.length === 0) { return; }

        var maxBytes = state.caps.upload_max_bytes || 0;
        var uploaded = 0;
        var failed = 0;
        var lostNames = [];
        var queue = entries.slice();

        setProgress(L.uploading, 0, entries.length);

        function next() {
            var entry = queue.shift();

            if (!entry) {
                clearProgress();
                if (uploaded > 0) { toast(fmt(L.upload_done, [uploaded])); }
                lostUploadsToast(lostNames);
                reload();
                return;
            }

            setProgress(L.uploading, uploaded + failed, entries.length);

            if (maxBytes > 0 && entry.file.size > maxBytes) {
                toast(entry.file.name + ': ' + fmt(L.upload_too_large, [state.caps.upload_max_label || '']), false);
                failed++;
                next();
                return;
            }

            var reader = new FileReader();

            reader.onload = function () {
                if (!uploadReadUsable(reader.result)) {
                    failed++;
                    toast(entry.file.name + ': ' + L.upload_read_failed, false);
                    next();
                    return;
                }

                api({
                    type: 'explorer_backup_upload',
                    path: state.backupPath || '',
                    relative: entry.relative,
                    data: reader.result
                }, function (response) {
                    if (response.status === 'success') { uploaded++; }
                    else if (response.status) { failed++; toast(response.message || L.request_failed, false); }
                    else { failed++; lostNames.push(entry.file.name); }
                    next();
                }, function (xhr) {
                    // A request that never came back still has to move the
                    // queue on, or the bar sits at the same number for good.
                    failed++;
                    if (uploadAnswerLost(xhr)) { lostNames.push(entry.file.name); } else { toast(entry.file.name + ': ' + failedText(xhr), false); }
                    next();
                });
            };

            reader.onerror = function () { failed++; toast(entry.file.name + ': ' + L.upload_read_failed, false); next(); };
            reader.readAsDataURL(entry.file);
        }

        next();
    }

    // A plain file list is a walk with no folders in it.
    function uploadFiles(fileList) {

        uploadEntries(Array.prototype.slice.call(fileList || []).map(function (file) {
            return { relative: file.name, file: file };
        }));
    }

    // Whether an upload may have arrived although no usable answer came back:
    // the connection broke, a gateway gave up waiting, or something other than
    // the endpoint's JSON was answered. A 4xx was refused before the endpoint.
    function uploadAnswerLost(xhr) {
        var status = Number(xhr && xhr.status) || 0;

        return (status < 400) || (status >= 500);
    }

    // The lost uploads' names, by what was sent (workspace_send_key.js).
    var uploadKeys = null;

    // Sends one file to explorer_upload under a key of its own. Without an
    // answer it is sent once more by itself, and the same file sent by hand
    // within ten minutes goes under the same key: the server answers what it
    // answered the first time and stores no second file. sign is what makes
    // two uploads the same one.
    function sendUpload(sign, payload, done, fail) {
        uploadKeys = uploadKeys || window.PGWsSendKey.keeper();

        uploadKeys.send(JSON.stringify(sign), function (key) {
            return new Promise(function (resolve, reject) {
                api(Object.assign({ type: 'explorer_upload', send_key: key }, payload), function (response) {
                    // Not the endpoint's JSON, or the first request is still
                    // being carried out.
                    if (!response.status || (response.code === 'still_running')) { reject({ lost: true, xhr: null }); return; }
                    resolve(response);
                }, function (xhr) {
                    var answer = uploadAnswerUnder503(xhr);

                    if (answer) { resolve(answer); return; }
                    reject({ lost: uploadAnswerLost(xhr), xhr: xhr });
                });
            });
        }).then(done, function (error) { fail(error.xhr); });
    }

    // The upload's own answer when it came as a 503: the database connection
    // was lost at its end, yet it says whether the file was stored. Null for
    // the server's general "busy" answer, which knows nothing of the file.
    function uploadAnswerUnder503(xhr) {
        var answer = null;

        if ((Number(xhr && xhr.status) || 0) !== 503) { return null; }

        try { answer = JSON.parse(xhr.responseText); } catch (e) { return null; }

        return (answer && answer.status && !answer.error) ? answer : null;
    }

    // One notice for everything a queue sent and got no answer for. It stays
    // until it is closed.
    function lostUploadsToast(names) {
        if (names.length === 0) { return; }

        toast(
            fmt(L.upload_unanswered, [names.slice(0, 3).join(', ') + (names.length > 3 ? ' +' + (names.length - 3) : '')]),
            false,
            { label: L.refresh, run: function () { reload(); } },
            { tone: 'warning', sticky: true, stacked: true }
        );
    }

    // What the closing notice adds when the site's upload limit made pictures
    // smaller: how many, to which edge and where the limit is; '' when none
    // was. files is what each upload's answer says of its file.
    function uploadShrunkText(files) {
        var shrunk = files.filter(function (file) { return file && file.shrunk; });

        return (shrunk.length > 0) ? ' ' + fmt(L.uploaded_shrunk, [shrunk.length, shrunk[0].shrunk_to]) : '';
    }

    // Upload a walked drop into the current folder, keeping the shape it was
    // dropped in: every directory in a path becomes a folder here before the
    // file inside it is sent. One file at a time, so a large folder is never
    // held in memory all at once.
    //
    // A folder is created rather than merged into one of the same name -- that
    // is what explorer_create_folder does with a name already in use, and it is
    // the choice that cannot quietly overwrite what is already on the site.
    function uploadEntries(entries, options) {

        // A drag onto the screen has no window open and therefore no answers:
        // it lands where you are standing, with nothing written on it and
        // nothing done to it. The window fills these in.
        options = options || {};

        var intoFolderId = (options.folderId !== undefined) ? options.folderId : state.folderId;

        if ((options.folderId === undefined) && (!canWriteCurrent())) { toast(L.cannot_paste_here, false); return; }

        entries = (entries || []).filter(function (entry) { return (entry && entry.file); });

        // A name the server would run or read as its own settings is not
        // sent at all. Said here, by name, because a drop has no list on the
        // screen to mark the file in -- the server refuses it too, but only
        // after the bytes have travelled.
        var blockedNames = [];

        entries = entries.filter(function (entry) {
            if (uploadNameBlocked(entry.relative || entry.file.name)) { blockedNames.push(entry.file.name); return false; }
            return true;
        });

        if (blockedNames.length > 0) {
            toast(fmt(L.upload_blocked_named, [blockedNames.slice(0, 3).join(', ') + (blockedNames.length > 3 ? ' +' + (blockedNames.length - 3) : '')]), false);
        }

        if (entries.length === 0) { return; }

        var maxBytes = state.caps.upload_max_bytes || 0;
        var uploaded = 0;
        var uploadedIds = [];
        var renamedUploads = [];
        var uploadedFiles = [];
        var codecWarnings = [];
        var lostNames = [];
        var rootFolderIds = [];
        var folderIds = { '': intoFolderId };
        var queue = entries.slice();

        // The folder a relative path lives in, created on the way down and
        // remembered, so a hundred files in one directory make one folder.
        function folderFor(path, done) {

            if (folderIds[path] !== undefined) { done(folderIds[path]); return; }

            var cut = path.lastIndexOf('/');
            var parentPath = (cut === -1) ? '' : path.slice(0, cut);
            var name = (cut === -1) ? path : path.slice(cut + 1);

            folderFor(parentPath, function (parentId) {

                if (parentId === null) { folderIds[path] = null; done(null); return; }

                api({ type: 'explorer_create_folder', folder_id: parentId, name: name }, function (response) {

                    if ((response.status !== 'success') || (!response.folder)) {
                        if (response.status) { toast(response.message || L.request_failed, false); } else { lostNames.push(name); }
                        folderIds[path] = null;
                        done(null);
                        return;
                    }

                    folderIds[path] = response.folder.id;

                    if (parentPath === '') { rootFolderIds.push(response.folder.id); }

                    done(response.folder.id);
                }, function (xhr) {
                    if (uploadAnswerLost(xhr)) { lostNames.push(name); } else { toast(name + ': ' + failedText(xhr), false); }
                    folderIds[path] = null;
                    done(null);
                });
            });
        }

        function next() {

            var entry = queue.shift();

            if (!entry) {
                clearProgress();

                // A folder made for files that were then all refused is still
                // a change: it is shown and can be taken back. What got no
                // answer may be there too, so the folder is read again.
                if ((uploaded > 0) || (rootFolderIds.length > 0) || (lostNames.length > 0)) {

                    // Undo takes back the folders that were made and the files
                    // that landed loose beside them; a file inside a new folder
                    // goes with the folder.
                    var undoItems = rootFolderIds.map(function (id) { return { kind: 'folder', id: id }; })
                        .concat(uploadedIds.map(function (id) { return { kind: 'file', id: id }; }));

                    if (undoItems.length > 0 && state.recycle.available) {
                        pushUndo({ undo: { type: 'bin', items: undoItems }, redo: null });
                    }

                    // A file name is its address, so a name the server had
                    // to change (taken, or letters an address cannot carry)
                    // is said, and the toast stays until it is closed.
                    // So does one that says pictures were made smaller.
                    var shrunkText = uploadShrunkText(uploadedFiles);
                    var doneText = fmt(L.upload_done, [uploaded]) + shrunkText + ((renamedUploads.length > 0) ? ' ' + fmt(L.uploaded_renamed, [renamedUploads.join(', ')]) : '');

                    // A video most browsers cannot play was kept; its
                    // warning stands on the file's own line under the count.
                    if (codecWarnings.length > 0) {
                        // Files with the same warning share its line.
                        toast(esc(doneText) + '<ul class="list-unstyled mb-0 mt-2">' + uploadWarningsGrouped(codecWarnings).map(function (warned) {
                            return '<li class="d-flex gap-2 mt-1"><i class="bi bi-exclamation-triangle flex-shrink-0" aria-hidden="true"></i>' +
                                '<span class="min-w-0"><span class="fw-semibold">' + esc(warned.name) + '</span>: ' + esc(warned.text) + '</span></li>';
                        }).join('') + '</ul>', true, null, { html: true, tone: 'warning', sticky: true });
                    } else if ((renamedUploads.length > 0) || (shrunkText !== '')) {
                        toast(doneText, true, null, { tone: 'warning', sticky: true });
                    } else if (uploaded > 0) {
                        toast(fmt(L.upload_done, [uploaded]));
                    }

                    lostUploadsToast(lostNames);

                    // Uploaded somewhere other than where you are standing:
                    // the screen goes there, because a file you cannot see is
                    // indistinguishable from one that did not arrive.
                    if (intoFolderId !== state.folderId) { exitAllFiles(intoFolderId); } else { reload(); }
                }
                return;
            }

            setProgress(L.uploading, uploaded, entries.length);

            var file = entry.file;

            if (maxBytes > 0 && file.size > maxBytes) {
                toast(file.name + ': ' + fmt(L.upload_too_large, [state.caps.upload_max_label || '']), false);
                next();
                return;
            }

            var relative = String(entry.relative || file.name);
            var cut = relative.lastIndexOf('/');
            var directory = (cut === -1) ? '' : relative.slice(0, cut);

            folderFor(directory, function (folderId) {

                if (folderId === null) { next(); return; }

                var reader = new FileReader();

                reader.onload = function () {
                    if (!uploadReadUsable(reader.result)) {
                        toast(file.name + ': ' + L.upload_read_failed, false);
                        next();
                        return;
                    }

                    sendUpload([folderId, file.name, file.size, file.lastModified, options.description || '', !!options.design, !!options.toWebp, !!options.optimize], {
                        target_folder_id: folderId,
                        name: file.name,
                        description: options.description || '',
                        design: !!options.design,
                        to_webp: !!options.toWebp,
                        optimize: !!options.optimize,
                        data: reader.result
                    }, function (response) {

                        if (response.status === 'success') {
                            uploaded++;
                            uploadedFiles.push(response.file);
                            // Only a file dropped straight into this folder is
                            // listed for undo on its own; the rest are inside a
                            // folder that is already on the list.
                            if ((directory === '') && response.file && response.file.id) { uploadedIds.push(response.file.id); }
                            if (response.file && response.file.name && (response.file.name !== file.name)) { renamedUploads.push(file.name + ' → ' + response.file.name); }
                            if (response.warning) { codecWarnings.push({ name: (response.file && response.file.name) || file.name, text: String(response.warning) }); }
                        } else {
                            toast(response.message || L.request_failed, false);
                        }

                        next();
                    }, function (xhr) {
                        // A request that never came back still has to move
                        // the queue on, or the bar sits at the same number
                        // for good.
                        if (uploadAnswerLost(xhr)) { lostNames.push(file.name); } else { toast(file.name + ': ' + failedText(xhr), false); }
                        next();
                    });
                };

                reader.onerror = function () { toast(file.name + ': ' + L.upload_read_failed, false); next(); };
                reader.readAsDataURL(file);
            });
        }

        setProgress(L.uploading, 0, entries.length);
        next();
    }

    // An upload's warnings with the same sentence written once, the names of
    // its files before it: five names, then how many more.
    function uploadWarningsGrouped(warnings) {

        var groups = [];

        warnings.forEach(function (warned) {
            var group = groups.filter(function (each) { return each.text === warned.text; })[0];

            if (!group) { group = { names: [], text: warned.text }; groups.push(group); }

            group.names.push(warned.name);
        });

        return groups.map(function (group) {
            var more = group.names.length - 5;

            return { name: group.names.slice(0, 5).join(', ') + ((more > 0) ? (' +' + more) : ''), text: group.text };
        });
    }

    // ── The upload window ───────────────────────────────────────────────
    //
    // It collects a selection and some answers, then hands both to
    // uploadEntries() above -- the same walk, the same one-file-per-request
    // send, the same undo. Nothing is uploaded while the window is open, so
    // closing it leaves nothing behind.

    var uploadModal = null;
    var uploadPicked = [];
    var uploadFolderReady = false;

    // Sizes in the list. Not convert_bytes_to_string(): that one is on the
    // server, and this list is built before anything is sent.
    function uploadSizeLabel(bytes) {

        if (bytes >= (1024 * 1024 * 1024)) { return numberLabel(bytes / (1024 * 1024 * 1024), 1) + ' GB'; }
        if (bytes >= (1024 * 1024)) { return numberLabel(bytes / (1024 * 1024), 1) + ' MB'; }
        if (bytes >= 1024) { return Math.round(bytes / 1024) + ' KB'; }

        return bytes + ' B';
    }

    // What goes at the front of a row: the picture itself when it is one, and
    // the glyph for its kind when it is not.
    //
    // A picture is shown from a blob URL rather than read into a data URL. The
    // file is already on the machine; reading a hundred of them into memory to
    // draw a twenty-eight pixel square is work nobody asked for, and the whole
    // point of this uploader is not holding the selection in memory at once.
    // Each URL is released when the row it belongs to goes.
    function uploadMarkHtml(entry) {

        if (String(entry.file.type || '').indexOf('image/') === 0) {

            if (!entry.preview) { entry.preview = URL.createObjectURL(entry.file); }

            return '<img class="upload-thumb" src="' + esc(entry.preview) + '" alt="" loading="lazy" />';
        }

        var extension = String(entry.file.name || '').split('.').pop().toLowerCase();

        return '<span class="upload-mark bi ' + (FILETYPE_ICONS[extension] || 'bi-file-earmark') + '"></span>';
    }

    // A blob URL stays alive until it is let go, and the browser keeps the file
    // behind it. Cleared whenever the selection is.
    function releaseUploadPreviews(entries) {

        (entries || []).forEach(function (entry) {

            if (entry.preview) {
                URL.revokeObjectURL(entry.preview);
                entry.preview = null;
            }
        });
    }

    // What makes two picks the same file: the path, the size and the time of
    // the last change. The path alone is not enough, as a loose file comes
    // without its folder: photo.jpg picked from two folders is two pictures.
    // The backup folder numbers no names, so there one path is one file.
    function uploadEntryKey(entry) {
        if (insideBackups()) { return entry.relative; }

        return JSON.stringify([entry.relative, entry.file.size, entry.file.lastModified]);
    }

    // Adds to what is already picked rather than replacing it, so a folder and
    // a few loose files can be sent together. Picking a folder again after
    // changing your mind about it does not send everything in it twice.
    function addUploadEntries(entries) {

        var seen = {};

        uploadPicked.forEach(function (entry) { seen[uploadEntryKey(entry)] = true; });

        (entries || []).forEach(function (entry) {

            if ((!entry) || (!entry.file) || (seen[uploadEntryKey(entry)])) { return; }

            seen[uploadEntryKey(entry)] = true;
            uploadPicked.push(entry);
        });

        renderUploadPicked();
    }

    // Whether the server will refuse this file for its name.
    //
    // The lists come from the server with the listing rather than being
    // written out again here: one rule, two places that read it, no chance of
    // the window promising something the upload then refuses. Asked early so a
    // refusal is visible while the file can still be taken out of the list.
    //
    // The same rule everywhere, with the backup folder's one exception: the
    // .htaccess that keeps that folder off the web may be put back by hand.
    function uploadNameBlocked(relative) {

        var base = String(relative || '').split('/').pop().toLowerCase();
        var backupArea = insideBackups();
        var allowed = backupArea ? (state.caps.backup_allowed_names || []) : [];
        var names = backupArea ? (state.caps.backup_blocked_names || []) : (state.caps.blocked_names || []);
        var blocked = backupArea ? (state.caps.backup_blocked_extensions || []) : (state.caps.blocked_extensions || []);

        if (allowed.indexOf(base) !== -1) { return false; }
        if (base === '') { return true; }

        // A dotfile has no name in front of its extension, which is the shape
        // the server refuses outright -- .htaccess above is the one exception.
        if (base.charAt(0) === '.') { return true; }
        if (names.indexOf(base) !== -1) { return true; }

        // Every extension in the name, not only the last: "shell.php.jpg" is
        // served as PHP by a misconfigured Apache.
        var parts = base.split('.');

        parts.shift();

        for (var i = 0; i < parts.length; i++) {
            if (blocked.indexOf(parts[i]) !== -1) { return true; }
        }

        return false;
    }

    function renderUploadPicked() {

        var box = document.getElementById('upload_picked');
        var button = document.getElementById('upload_start_button');
        var maxBytes = state.caps.upload_max_bytes || 0;

        if (uploadPicked.length === 0) {
            box.classList.add('d-none');
            box.innerHTML = '';
            button.disabled = true;
            return;
        }

        if (!uploadFolderReady) { button.disabled = true; }

        var backupArea = insideBackups();
        var total = 0;
        var oversize = 0;
        var refused = 0;
        var html = '';
        var addressNotes = [];

        uploadPicked.forEach(function (entry) {

            var tooBig = ((maxBytes > 0) && (entry.file.size > maxBytes));
            var blocked = uploadNameBlocked(entry.relative);

            if (blocked) { refused++; }
            if (tooBig) { oversize++; }
            if ((!tooBig) && (!blocked)) {
                total += entry.file.size;

                // Accepted, but not to be opened at its own address. A backup
                // has no address to speak of.
                var addressNote = backupArea ? '' : addressRefusedText(entry.relative);

                if ((addressNote !== '') && (addressNotes.indexOf(addressNote) === -1)) { addressNotes.push(addressNote); }
            }

            html += '<div class="upload-row' + (tooBig ? ' is-too-big' : '') + (blocked ? ' is-blocked' : '') + '">' +
                uploadMarkHtml(entry) +
                '<span class="upload-path" title="' + esc(entry.relative) + '">' + esc(entry.relative) + '</span>' +
                '<span class="upload-size">' + esc(blocked ? L.upload_not_allowed_here : uploadSizeLabel(entry.file.size)) + '</span>' +
                '</div>';
        });

        var heading = fmt(L.upload_picked_count, [uploadPicked.length, uploadSizeLabel(total)]);

        // Said before the upload rather than after: a file the server will
        // refuse is worth knowing about while it can still be taken out.
        if (oversize > 0) {
            heading += ' — ' + fmt(L.upload_over_limit, [oversize]);
        }

        if (refused > 0) {
            heading += ' — ' + fmt(backupArea ? L.upload_refused_count : L.upload_blocked_count, [refused]);
        }

        box.innerHTML = '<div class="d-flex align-items-baseline gap-3 mb-1">' +
            '<span class="fw-semibold flex-grow-1">' + esc(heading) + '</span>' +
            '<button type="button" class="btn btn-sm btn-link p-0" id="upload_clear">' + esc(L.clear) + '</button>' +
            '</div>' + addressNotes.map(function (text) {
                return '<div class="d-flex gap-2 mb-2" data-role="address-refused"><i class="bi bi-exclamation-triangle flex-shrink-0" aria-hidden="true"></i><span class="min-w-0">' + esc(text) + '</span></div>';
            }).join('') + html;

        box.classList.remove('d-none');

        document.getElementById('upload_clear').addEventListener('click', function () {
            releaseUploadPreviews(uploadPicked);
            uploadPicked = [];
            renderUploadPicked();
        });

        // Nothing left to send once the oversized and the refused are taken
        // out -- and they cannot both count the same file, so the sum is a
        // ceiling rather than an exact figure. Comparing against the count
        // rather than the sum keeps a file that is both from disabling nothing.
        var sendable = uploadPicked.filter(function (entry) {
            if ((maxBytes > 0) && (entry.file.size > maxBytes)) { return false; }
            if (uploadNameBlocked(entry.relative)) { return false; }
            return true;
        }).length;

        button.disabled = ((sendable === 0) || (!uploadFolderReady));
    }

    // The folder list, fresh every time the window opens.
    //
    // Rendered into the page once at load, it went stale the moment anybody
    // made a folder: the new folder was not among the options, so setting the
    // select to it did nothing and the browser left the first option showing.
    // Standing in a folder you had just made, the window offered to upload
    // into the top of the site.
    // Fills a <select> with the folders this operator may write into, fresh
    // from the server, and picks one. Shared by the upload window and the
    // file window: the list is the same list, and the reason it is fetched
    // each time is the same too -- rendered into the page once at load it
    // went stale the moment anybody made a folder.
    function loadFolderOptionsInto(select, preselectId, done) {

        select.innerHTML = '<option value="">' + esc(L.loading) + '</option>';
        select.disabled = true;

        api({ type: 'explorer_folder_options' }, function (response) {

            select.disabled = false;

            if ((response.status !== 'success') || (!response.folders)) {
                select.innerHTML = '';
                toast(response.message || L.request_failed, false);
                done(false);
                return;
            }

            var html = '';

            response.folders.forEach(function (folder) {

                var indent = '';

                for (var level = 0; level < folder.depth; level++) { indent += '&nbsp;&nbsp;'; }

                html += '<option value="' + folder.id + '">' + indent +
                    esc(folder.name + (folder.archived ? (' [' + L.archived + ']') : '')) + '</option>';
            });

            select.innerHTML = html;
            select.value = String(preselectId);

            // The folder you are in is not always one you may write into --
            // a read-only folder is browsable and not writable -- so a target
            // that is not on the list falls back to the first one that is.
            if (select.selectedIndex === -1) { select.selectedIndex = 0; }

            done(true);
        });
    }

    function loadUploadFolders(preselectId, done) {

        uploadFolderReady = false;

        loadFolderOptionsInto(document.getElementById('upload_folder'), preselectId, function (ok) {

            if (ok) {
                uploadFolderReady = true;
                renderUploadPicked();
            }

            if (done) { done(); }
        });
    }

    // Which of the three pickers this screen has any use for.
    //
    // The two flat views list what is in every folder at once, so there is no
    // folder in front of you to build a tree into -- a folder picked here would
    // be made somewhere the view does not show. And the picture view lists only
    // pictures: a file chosen there would upload correctly and then not appear,
    // which reads as the upload having failed.
    //
    // Dropping is left alone. A drop is explicit about what it carries, and
    // narrowing what somebody has already dragged in would be second-guessing
    // them.
    function updateUploadPickers() {

        var backupArea = insideBackups();
        var flatView = (state.mode === 'all');
        var listingImages = ((!backupArea) && flatView && (state.allFilter === 'images'));

        document.getElementById('upload_pick_files').classList.toggle('d-none', listingImages);
        document.getElementById('upload_pick_folder').classList.toggle('d-none', (!backupArea) && flatView);

        // A picture picker in the backup folder offers the one thing that is
        // never brought back to it; an archive picker is what belongs there.
        document.getElementById('upload_pick_images').classList.toggle('d-none', backupArea);
        document.getElementById('upload_pick_zip').classList.toggle('d-none', !backupArea);

        // A cloud file lands in one of the site's folders, never in the
        // backup folder, and neither does a picture.
        document.querySelectorAll('#upload_dropzone [data-pg-cloud-pick], #upload_dropzone [form^="pg_cloud_connect_"], #pg_cloud_status, #upload_dropzone .pg-easy-to-miss').forEach(function (node) {
            node.classList.toggle('d-none', backupArea);
        });

        document.getElementById('upload_dropzone_title').textContent = listingImages
            ? L.drop_pictures_here
            : ((flatView && !backupArea) ? L.drop_files_here : L.drop_files_or_folders_here);
    }

    function openUploadModal() {

        releaseUploadPreviews(uploadPicked);
        uploadPicked = [];

        updateUploadPickers();

        // The backup folder is not one of the site's folders and has no record
        // behind what lands in it: there is nothing to choose, nothing to
        // describe, and no picture to convert or shrink. The destination is
        // shown instead of picked, and everything that does not apply is taken
        // out rather than left there doing nothing.
        var backupArea = insideBackups();
        var backupPath = (state.backupPath || '');

        document.getElementById('upload_folder').classList.toggle('d-none', backupArea);
        document.getElementById('upload_backup_path').classList.toggle('d-none', !backupArea);
        // The Folder label names whichever box is shown.
        document.getElementById('upload_folder_label').htmlFor = backupArea ? 'upload_backup_path' : 'upload_folder';
        document.getElementById('upload_description_col').classList.toggle('d-none', backupArea);
        document.getElementById('upload_switches').classList.toggle('d-none', backupArea);
        document.getElementById('upload_folder_note').textContent = backupArea
            ? L.backup_upload_note
            : L.upload_folder_note;

        if (backupArea) {

            uploadFolderReady = true;
            document.getElementById('upload_backup_path').value = L.backups + (backupPath ? (' / ' + backupPath) : '');

        } else {

            // Where you are standing, and in a view across folders the top one --
            // the rule the old upload screen used, kept because an upload from a
            // view that spans everything has no folder of its own to land in.
            loadUploadFolders(createFileFolderId());
        }

        document.getElementById('upload_description').value = '';
        document.getElementById('upload_error').classList.add('d-none');

        // The three switches are remembered per browser: somebody who converts
        // to webp does it every time, and somebody who does not never wants to
        // find it switched on.
        ['design', 'webp', 'optimize'].forEach(function (key) {
            document.getElementById('upload_' + key).checked = (storageGet('pg_upload_' + key) === '1');
        });

        document.getElementById('upload_limit_note').textContent = (state.caps.upload_max_label)
            ? fmt(L.upload_limit_note, [state.caps.upload_max_label])
            : '';

        renderUploadPicked();

        // Only the two buttons close it. A click that lands beside the window
        // is nearly always a miss, and it was throwing away a selection that
        // had just been dragged in.
        if (!uploadModal) {
            uploadModal = pgUI.dialog.get(document.getElementById('upload_modal'), {
                backdrop: 'static',
                keyboard: false
            });
        }

        uploadModal.show();
    }

    function startUpload() {

        if (uploadPicked.length === 0) { return; }

        // The backup folder has its own sender: real files on disk, addressed
        // by path, with no folder record to write and no picture work to do.
        if (insideBackups()) {

            var backupEntries = uploadPicked.filter(function (entry) { return !uploadNameBlocked(entry.relative); });

            releaseUploadPreviews(uploadPicked);
            uploadPicked = [];
            renderUploadPicked();
            hideModal(uploadModal, 'upload_modal');

            uploadToBackups(backupEntries);
            return;
        }

        var options = {
            folderId: parseInt(document.getElementById('upload_folder').value, 10) || 0,
            description: document.getElementById('upload_description').value,
            design: document.getElementById('upload_design').checked,
            toWebp: document.getElementById('upload_webp').checked,
            optimize: document.getElementById('upload_optimize').checked
        };

        storageSet('pg_upload_design', options.design ? '1' : '0');
        storageSet('pg_upload_webp', options.toWebp ? '1' : '0');
        storageSet('pg_upload_optimize', options.optimize ? '1' : '0');

        // What the list already marked as refused stays behind; the server
        // would say no to it anyway, and said so in the list first.
        var entries = uploadPicked.filter(function (entry) { return !uploadNameBlocked(entry.relative); });

        releaseUploadPreviews(uploadPicked);
        uploadPicked = [];

        // Emptied as well as released: a revoked blob address left sitting in
        // the markup is a broken picture waiting for the next time the window
        // is opened.
        renderUploadPicked();

        // Closed before the sending starts: the progress bar is on the screen
        // behind it, which is also where the files are about to appear.
        hideModal(uploadModal, 'upload_modal');

        uploadEntries(entries, options);
    }

    // ── Folder tree sidebar ─────────────────────────────────────────────

    var treeRootList = document.getElementById('explorer_tree_root');
    var treeExpanded = {};

    // Per area: folder ids and group ids come from different tables, and
    // the menu draws both trees on one page (explorer_side.js reads the same
    // keys). A files tree kept under the old shared key is read once.
    var TREE_KEY = 'pg_explorer_tree_' + state.area;
    try { treeExpanded = JSON.parse(storageGet(TREE_KEY) || ((state.area === 'files') ? storageGet('pg_explorer_tree') : '') || '{}') || {}; } catch (e) { treeExpanded = {}; }

    function saveTreeExpanded() { storageSet(TREE_KEY, JSON.stringify(treeExpanded)); }

    // A branch arrow is a toggle a keyboard can reach and a screen reader
    // hears as Expand or Collapse; a row without children keeps an empty
    // spacer so the labels line up.
    function treeToggleMarkup(hasChildren, open) {
        if (!hasChildren) { return '<span class="tree-toggle bi"></span>'; }

        return '<span class="tree-toggle bi bi-chevron-right' + (open ? ' open' : '') + '" role="button" tabindex="0"' +
            ' aria-expanded="' + (open ? 'true' : 'false') + '" aria-label="' + esc(open ? L.collapse : L.expand) + '"></span>';
    }

    // Every place that opens or closes a branch goes through here, including
    // the create-in-tree paths that turn a childless row into a branch.
    function syncTreeToggle(toggle, open) {
        if (!toggle) { return; }

        toggle.classList.add('bi', 'bi-chevron-right');
        toggle.classList.toggle('open', open);
        toggle.setAttribute('role', 'button');
        toggle.setAttribute('tabindex', '0');
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.setAttribute('aria-label', open ? L.collapse : L.expand);
    }

    // The row showing in the listing: its fill and aria-current move together.
    function markTreeRow(row, on) {
        if (!row) { return; }

        row.classList.toggle('active', on);

        if (on) { row.setAttribute('aria-current', 'page'); } else { row.removeAttribute('aria-current'); }
    }

    // A row's title shows as a popover while the pointer is on it. Rows
    // redrawn under the pointer (a reload after a save or a new file) take
    // their trigger away and the popover stays at the top of the page for
    // good, taking the first Escape too; it is hidden before the redraw.
    function hideRowTips(scope) {
        if (!scope || !window.pgUI) { return; }

        scope.querySelectorAll('[title], [data-bs-original-title]').forEach(function (el) {
            var tip = pgUI.popover.find(el) || pgUI.tooltip.find(el);

            if (tip) { tip.hide(); }
        });
    }

    function loadTreeChildren(listElement, nodeId, done) {

        if (insideCatalog()) { loadCatalogTreeChildren(listElement, nodeId, done); return; }

        api({ type: 'explorer_tree', node_id: nodeId }, function (response) {
            if (response.status !== 'success') { if (done) { done(); } return; }

            hideRowTips(listElement);
            listElement.innerHTML = '';

            response.children.forEach(function (node) {
                var li = document.createElement('li');
                var expanded = !!treeExpanded[node.id];

                li.innerHTML =
                    '<div class="tree-row' + ((state.mode !== 'all' && node.id === state.folderId) ? ' active" aria-current="page' : '') + '" role="link" tabindex="0" data-folder-id="' + node.id + '" aria-label="' + esc(node.name) + '"' +
                    ' data-name="' + esc(node.name) + '" data-parent-id="' + node.parent_id + '" data-can-edit="' + (node.can_edit ? '1' : '0') + '" data-is-root="' + (node.is_root ? '1' : '0') + '" data-empty="' + (node.empty ? '1' : '0') + '">' +
                    treeToggleMarkup(node.has_children, expanded) +
                    '<span class="bi bi-folder-fill ' + node.access_control_type + '"></span>' +
                    '<span class="tree-label' + (node.archived ? ' archived' : '') + '" data-role="tree-name" title="' + esc(node.name) + '">' + esc(node.name) + '</span>' +
                    '</div><ul style="display:' + (expanded ? 'block' : 'none') + '"></ul>';

                listElement.appendChild(li);

                if (expanded && node.has_children) {
                    loadTreeChildren(li.querySelector('ul'), node.id);
                }
            });

            if (done) { done(); }
        });
    }

    // Same shape as loadTreeChildren, against the catalog. The row keeps the
    // data-folder-id attribute the rest of the tree code reads, so highlighting,
    // expansion and the tree context menu need no second implementation.
    function loadCatalogTreeChildren(listElement, nodeId, done) {

        api({ type: 'explorer_catalog_tree', node_id: nodeId }, function (response) {

            if (response.status !== 'success') { if (done) { done(); } return; }

            hideRowTips(listElement);
            listElement.innerHTML = '';

            response.children.forEach(function (node) {

                var li = document.createElement('li');
                var expanded = !!treeExpanded[node.id];
                var icon = (node.catalog_role === 'variant_set') ? 'bi-collection-fill' : 'bi-boxes';

                li.innerHTML =
                    '<div class="tree-row' + (node.enabled ? '' : ' catalog-off') + ((node.id === state.groupId) ? ' active" aria-current="page' : '') + '" role="link" tabindex="0" data-folder-id="' + node.id + '" aria-label="' + esc(node.name) + '"' +
                    ' data-name="' + esc(node.name) + '" data-parent-id="' + node.parent_id + '" data-can-edit="0" data-is-root="' + (node.is_root ? '1' : '0') + '" data-empty="' + (node.empty ? '1' : '0') + '" data-has-children="' + (node.has_children ? '1' : '0') + '" data-enabled="' + (node.enabled ? '1' : '0') + '">' +
                    treeToggleMarkup(node.has_children, expanded) +
                    '<span class="bi ' + icon + ' fg-primary"></span>' +
                    '<span class="tree-label' + (node.enabled ? '' : ' archived') + '" data-role="tree-name" title="' + esc(node.name) + '">' + esc(node.name) + '</span>' +
                    ((node.count > 0) ? ('<span class="tree-count">' + node.count + '</span>') : '') +
                    '</div><ul style="display:' + (expanded ? 'block' : 'none') + '"></ul>';

                listElement.appendChild(li);

                if (expanded && node.has_children) {
                    loadCatalogTreeChildren(li.querySelector('ul'), node.id);
                }
            });

            if (done) { done(); }
        });
    }

    // ── Shortcuts above the tree ────────────────────────────────────────
    //
    // The tree remembers which branches were left open, which gets an operator
    // most of the way back. What it does not give is one click to a folder from
    // wherever they happen to be standing, and on a real site that walk is
    // three or four levels every time.
    //
    // Both lists live in this browser and nowhere else: whether the folders one
    // person works in should follow them to another machine is a question worth
    // a column in the user table, and the answer here was no.

    var RECENT_LIMIT = 5;

    function shortcutKey(name) {
        return 'pg_explorer_' + name + '_' + state.area;
    }

    function shortcutRead(name) {

        try {
            var list = JSON.parse(storageGet(shortcutKey(name)) || '[]');
            return Array.isArray(list) ? list : [];
        } catch (e) {
            return [];
        }
    }

    function shortcutWrite(name, list) {
        storageSet(shortcutKey(name), JSON.stringify(list));
    }

    // Where the screen is standing, if that is a place worth remembering. The
    // flat lists, the bin, the backup browser and the shared report are views
    // rather than folders -- they are one click away in the sidebar already.
    function shortcutHere() {

        if (insideCatalog()) {

            if ((state.allFilter !== '') || !(state.groupId > 0)) { return null; }

            return { id: state.groupId, name: (state.catalogCurrent && state.catalogCurrent.name) ? state.catalogCurrent.name : '' };
        }

        if ((state.mode !== 'browse') || !(state.folderId > 0)) { return null; }

        return { id: state.folderId, name: (state.current && state.current.name) ? state.current.name : '' };
    }

    function recordRecent() {

        var here = shortcutHere();

        if ((!here) || (here.name === '')) { return; }

        // A pinned folder never enters this list. It is visited often by
        // definition, so it would sit at the front for good and hold one of
        // five places against every other folder -- while already being one
        // row further up the sidebar.
        if (isPinned(here.id)) { return; }

        var list = shortcutRead('recent').filter(function (entry) { return String(entry.id) !== String(here.id); });

        list.unshift(here);
        shortcutWrite('recent', list.slice(0, RECENT_LIMIT));

        // Standing in it is proof enough that this person sees it.
        shortcutNames[here.id] = here.name;

        renderShortcuts();
    }

    function isPinned(id) {
        return shortcutRead('pinned').some(function (entry) { return String(entry.id) === String(id); });
    }

    function togglePin(id, name) {

        var list = shortcutRead('pinned');
        var without = list.filter(function (entry) { return String(entry.id) !== String(id); });

        var pinning = (without.length === list.length);

        if (pinning) {
            without.push({ id: id, name: name });

            // Pinned from the tree or the listing, both drawn for this person.
            shortcutNames[id] = name;
        }

        shortcutWrite('pinned', without);

        // Pinning takes the folder out of the recent list, where it would
        // otherwise be repeating the row above it.
        if (pinning) {
            shortcutWrite('recent', shortcutRead('recent').filter(function (entry) { return String(entry.id) !== String(id); }));
        }

        renderShortcuts();
    }

    // Both lists live in this browser, which may have kept them for someone
    // else or before a right was taken away: they are drawn only once the
    // explorer_side action has answered, and only the entries it confirms for
    // this person, under the names it gives. A place this page has itself
    // shown them (visited, pinned) counts as confirmed, even before then.
    var shortcutNames = {};
    var shortcutsChecked = false;

    function verifyShortcuts() {

        var ids = [];

        shortcutRead('pinned').concat(shortcutRead('recent').slice(0, RECENT_LIMIT)).forEach(function (entry) {
            var id = parseInt(entry && entry.id, 10);

            if ((id > 0) && (ids.indexOf(id) === -1)) { ids.push(id); }
        });

        if (!ids.length) {
            shortcutsChecked = true;
            renderShortcuts();
            return;
        }

        // Sent again once when the page's token had gone stale.
        window.pgPanelToken.ask(function () {
            return fetch('api.php', {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'explorer_side', token: (typeof window.software_token !== 'undefined') ? window.software_token : '', area: state.area, node_ids: [], shortcut_ids: ids.slice(0, 50) })
            }).then(function (response) {
                return response.json();
            });
        }).then(function (json) {
            if (json && (json.status === 'success') && Array.isArray(json.shortcuts)) {
                json.shortcuts.forEach(function (entry) { shortcutNames[entry.id] = String(entry.name); });
            }

            shortcutsChecked = true;
            renderShortcuts();
        }).catch(function () {
            shortcutsChecked = true;
            renderShortcuts();
        });
    }

    function renderShortcuts() {

        var here = insideCatalog() ? state.groupId : state.folderId;
        var live = insideCatalog() ? (state.allFilter === '') : (state.mode === 'browse');
        var icon = insideCatalog() ? 'bi-boxes' : 'bi-folder-fill';

        [['pinned', 'explorer_pinned'], ['recent', 'explorer_recent']].forEach(function (pair) {

            // Trimmed on the way out as well as on the way in, so a list
            // written by an older build is drawn at today's length rather
            // than waiting for the next visit to shorten it.
            var list = shortcutRead(pair[0]);

            if (pair[0] === 'recent') { list = list.slice(0, RECENT_LIMIT); }
            var container = document.getElementById(pair[1]);
            var wrap = document.getElementById(pair[1] + '_wrap');
            var html = '';
            var drawn = 0;

            list.forEach(function (entry) {

                var id = parseInt(entry && entry.id, 10);

                if (!shortcutsChecked || !(id > 0) || !shortcutNames[id]) { return; }

                html += '<div class="tree-row' + ((live && (String(id) === String(here))) ? ' active" aria-current="page' : '') +
                    '" role="link" tabindex="0" data-shortcut-id="' + id + '" title="' + esc(shortcutNames[id]) + '">' +
                    '<span class="tree-toggle"></span><span class="bi ' + icon + ' fg-primary"></span>' +
                    '<span class="tree-label">' + esc(shortcutNames[id]) + '</span></div>';
                drawn++;
            });

            container.innerHTML = html;
            wrap.classList.toggle('d-none', drawn === 0);
        });
    }

    function highlightTree() {
        var activeId = insideCatalog() ? state.groupId : state.folderId;
        // The flat lists and the bin are views across the whole catalog, so no
        // node in the tree is the place they are showing.
        var treeLive = insideCatalog() ? (state.allFilter === '') : ((state.mode !== 'all') && (state.mode !== 'erp'));

        document.querySelectorAll('#explorer_tree_pane .tree-row[data-folder-id]').forEach(function (element) {
            markTreeRow(element, treeLive && String(element.getAttribute('data-folder-id')) === String(activeId));
        });

        var productsRow = document.getElementById('all_products_quick');
        if (productsRow) { markTreeRow(productsRow, insideCatalog() && (state.allFilter === 'products')); }

        var variantsRow = document.getElementById('all_variant_sets_quick');
        if (variantsRow) { markTreeRow(variantsRow, insideCatalog() && (state.allFilter === 'variants')); }

        markTreeRow(document.getElementById('all_files_quick'), (state.mode === 'all') && (state.allFilter === ''));
        markTreeRow(document.getElementById('all_images_quick'), (state.mode === 'all') && (state.allFilter === 'images'));
        markTreeRow(document.getElementById('all_artifacts_quick'), insideArtifacts());
        markTreeRow(document.getElementById('all_pages_quick'), (state.mode === 'all') && (state.allFilter === 'pages'));
        var shortLinksRow = document.getElementById('short_links_quick');
        if (shortLinksRow) { markTreeRow(shortLinksRow, state.mode === 'short_links'); }

        var sharedRow = document.getElementById('shared_quick');
        if (sharedRow) { markTreeRow(sharedRow, state.mode === 'shared'); }

        var backupsRow = document.getElementById('backups_quick');
        if (backupsRow) { markTreeRow(backupsRow, state.mode === 'backups'); }

        highlightErpTree();

        // Every way of arriving somewhere ends here, which makes this the
        // one place the two lists can be kept true without threading a call
        // through six loaders.
        recordRecent();
        renderShortcuts();
    }

    // The views across everything belong to one area each.
    //
    // Switching mode is not the same as changing screens: the sidebar, the
    // tree and the address bar are drawn for the area this page was opened in
    // and do not follow. Crossing over is a link to the other screen, so these
    // refuse rather than leave a half-changed page behind.
    function enterAllFiles(filter, scope) {
        if (state.area === 'catalog') { return; }
        state.mode = 'all';
        state.allFilter = ((filter === 'images') || (filter === 'artifacts') || (filter === 'pages')) ? filter : '';
        // The row and the menu entry ask for every kind.
        state.artifactKind = '';
        // A narrowing belongs to the Files view alone, and picking the view
        // again from the menu is a way of asking for all of it.
        state.fileScope = ((state.allFilter === '') && scope) ? scope : '';
        load(0, highlightTree);
    }

    // The label a narrowing wears: on the button, in the breadcrumb, in the
    // window title.
    function fileScopeLabel(scope) {
        if (!scope) { return L.all_files; }
        return L['scope_' + scope] || L[scope] || scope;
    }

    // The narrowing button is a fact about the Files view and nothing else,
    // so it is drawn from state on every load rather than left where the last
    // view put it.
    function syncFileScope() {

        var wrap = document.getElementById('file_scope_wrap');

        if (!wrap) { return; }

        var showing = ((state.mode === 'all') && (state.allFilter === ''));

        wrap.classList.toggle('d-none', !showing);

        if (!showing) { return; }

        document.getElementById('file_scope_label').textContent = fileScopeLabel(state.fileScope);

        wrap.querySelectorAll('[data-scope]').forEach(function (button) {
            var current = (button.getAttribute('data-scope') === (state.fileScope || ''));
            button.classList.toggle('active', current);
            if (current) { button.setAttribute('aria-current', 'true'); } else { button.removeAttribute('aria-current'); }
        });
    }

    function enterShared() {
        if (state.area === 'catalog') { return; }
        state.mode = 'shared';
        state.allFilter = '';
        load(0, highlightTree);
    }

    function enterShortLinks() {
        if (state.area === 'catalog') { return; }
        state.mode = 'short_links';
        state.allFilter = '';
        load(0, highlightTree);
    }

    function exitAllFiles(folderId) {
        state.mode = 'browse';
        state.allFilter = '';
        state.fileScope = '';
        load(folderId, highlightTree);
    }

    function insideShared() { return state.mode === 'shared'; }

    function beginTreeRename(node) {
        var label = node.row.querySelector('[data-role="tree-name"]');
        if (!label) { return; }

        // The tree row is a product group in the store and a folder among the
        // files. Same box, same keys, two different tables behind it.
        var renameType = insideCatalog() ? 'explorer_catalog_rename' : 'explorer_rename';
        var renameKind = insideCatalog() ? 'group' : 'folder';
        var undoType = insideCatalog() ? 'catalog_rename' : 'rename';

        startInlineRename(label, node.name, false, function (value, restore) {
            api({ type: renameType, item_kind: renameKind, item_id: node.id, name: value }, function (response) {
                if (response.status === 'success') {
                    pushUndo({
                        undo: { type: undoType, kind: renameKind, id: node.id, name: node.name },
                        redo: { type: undoType, kind: renameKind, id: node.id, name: response.name || value }
                    });
                    toast(L.renamed);
                    reload();
                } else {
                    toast(response.message || L.request_failed, false);
                    restore();
                }
            });
        });
    }

    // The tree's own "New Product Group", so a group can be added anywhere in
    // the catalog without first walking the grid into its parent.
    function createGroupInTree(node) {

        api({ type: 'explorer_catalog_create_group', group_id: node.id, name: L.new_product_group }, function (response) {

            if (response.status !== 'success') { toast(response.message || L.request_failed, false); return; }

            treeExpanded[node.id] = true;
            saveTreeExpanded();

            var childList = node.row.parentElement.querySelector('ul');

            syncTreeToggle(node.row.querySelector('.tree-toggle'), true);
            childList.style.display = 'block';

            loadCatalogTreeChildren(childList, node.id, function () {

                var newRow = childList.querySelector('.tree-row[data-folder-id="' + response.group.id + '"]');

                if (newRow) {
                    beginTreeRename({ id: response.group.id, name: response.group.name, row: newRow });
                }
            });
        });
    }

    function createFolderInTree(node) {
        api({ type: 'explorer_create_folder', folder_id: node.id, name: L.new_folder }, function (response) {
            if (response.status !== 'success') {
                toast(response.message || L.request_failed, false);
                return;
            }

            // Expand the parent, refresh its children and rename in place.
            treeExpanded[node.id] = true;
            saveTreeExpanded();

            var childList = node.row.parentElement.querySelector('ul');
            syncTreeToggle(node.row.querySelector('.tree-toggle'), true);
            childList.style.display = 'block';

            loadTreeChildren(childList, node.id, function () {
                var newRow = childList.querySelector('.tree-row[data-folder-id="' + response.folder.id + '"]');
                if (newRow) {
                    beginTreeRename({
                        id: response.folder.id,
                        name: response.folder.name,
                        row: newRow
                    });
                }
            });
        });
    }

    document.getElementById('explorer_tree_pane').addEventListener('click', function (event) {
        var toggle = event.target.closest('.tree-toggle');
        var row = event.target.closest('.tree-row');

        // Only real folder rows: the quick entries above the tree share the
        // row styling but handle their own clicks.
        if (!row || !row.hasAttribute('data-folder-id') || event.target.closest('input')) { return; }

        var nodeId = parseInt(row.getAttribute('data-folder-id'), 10);
        var childList = row.parentElement.querySelector('ul');

        if (toggle && toggle.classList.contains('bi-chevron-right') && !toggle.classList.contains('open')) {
            syncTreeToggle(toggle, true);
            childList.style.display = 'block';
            treeExpanded[nodeId] = true;
            saveTreeExpanded();
            loadTreeChildren(childList, nodeId);
            return;
        }

        if (toggle && toggle.classList.contains('open')) {
            syncTreeToggle(toggle, false);
            childList.style.display = 'none';
            delete treeExpanded[nodeId];
            saveTreeExpanded();
            return;
        }

        // In the store the tree carries groups, not folders, and clicking one
        // must stay in the store: exitAllFiles() would drop the mode back to
        // the folder browser and load a folder with the group's id.
        if (insideCatalog()) {
            state.allFilter = '';
            load(nodeId, highlightTree);
            return;
        }

        exitAllFiles(nodeId);
    });

    // Rows and arrows are focusable; Enter and Space press the focused one
    // through the same click handlers a pointer uses. An inline rename's
    // input keeps its own keys.
    document.getElementById('explorer_tree_pane').addEventListener('keydown', function (event) {
        if ((event.key !== 'Enter') && (event.key !== ' ')) { return; }
        if (event.target.closest('input, textarea')) { return; }

        var target = event.target.closest('.tree-row[tabindex], .tree-toggle[role="button"]');

        if (!target || (target !== event.target)) { return; }

        event.preventDefault();
        target.click();
    });

    // In the main menu a click on a row changes the listing in place: the
    // phone's drawer and a widened rail make way for it, as for a link that
    // leaves the menu (pgMenu.dismiss()). An arrow only opens its branch.
    document.getElementById('explorer_tree_pane').addEventListener('click', function (event) {
        if (!event.target.closest('.tree-row') || event.target.closest('.tree-toggle.bi-chevron-right, [data-role="erp-toggle"], input')) { return; }

        treeMakeWay();
    });

    // The two shortcut lists navigate the same way the tree does, and carry
    // their own attribute rather than data-folder-id: the handler above and
    // highlightTree() both reach for that one, and a shortcut is not a node of
    // the tree -- it has no children to expand and no place in it.
    document.getElementById('explorer_tree_pane').addEventListener('click', function (event) {

        var row = event.target.closest('[data-shortcut-id]');

        if (!row) { return; }

        var shortcutId = parseInt(row.getAttribute('data-shortcut-id'), 10);

        if (insideCatalog()) {
            state.allFilter = '';
            load(shortcutId, highlightTree);
            return;
        }

        exitAllFiles(shortcutId);
    });

    // The bridge rows are plain navigation on purpose. Each area keeps its own
    // address so the left menu highlights the right entry and the back button
    // does what it looks like it should; the shell is the same either way, so
    // crossing over does not feel like leaving the screen.
    var variantsQuick = document.getElementById('all_variant_sets_quick');
    if (variantsQuick) { variantsQuick.addEventListener('click', function () { enterAllVariantSets(); }); }

    // The same two, from the toolbar menu -- that menu is the only way to
    // reach them on a screen too narrow for the sidebar.
    var productsMenuItem = document.getElementById('all_products_menu_item');
    if (productsMenuItem) { productsMenuItem.addEventListener('click', function () { enterAllProducts(); }); }

    var variantsMenuItem = document.getElementById('all_variant_sets_menu_item');
    if (variantsMenuItem) { variantsMenuItem.addEventListener('click', function () { enterAllVariantSets(); }); }

    var commerceAccessItem = document.getElementById('commerce_access_menu_item');
    if (commerceAccessItem) { commerceAccessItem.addEventListener('click', function () { openCommerceAccessPanel(); }); }

    var productsQuick = document.getElementById('all_products_quick');
    if (productsQuick) { productsQuick.addEventListener('click', function () { enterAllProducts(); }); }


    var foldersRootItem = document.getElementById('folders_root_menu_item');
    if (foldersRootItem) { foldersRootItem.addEventListener('click', function () { exitAllFiles(0); }); }

    var catalogRootItem = document.getElementById('catalog_root_menu_item');
    if (catalogRootItem) { catalogRootItem.addEventListener('click', function () { enterCatalogRoot(); }); }

    document.getElementById('file_scope_menu').addEventListener('click', function (event) {

        var button = event.target.closest('[data-scope]');

        if (!button) { return; }

        enterAllFiles('', button.getAttribute('data-scope'));
    });

    document.getElementById('all_files_quick').addEventListener('click', function () { enterAllFiles(); });
    document.getElementById('all_files_menu_item').addEventListener('click', function () { enterAllFiles(); });
    document.getElementById('all_images_quick').addEventListener('click', function () { enterAllFiles('images'); });
    document.getElementById('all_images_menu_item').addEventListener('click', function () { enterAllFiles('images'); });
    // Not drawn while the site's upgrade has not run.
    if (document.getElementById('all_artifacts_quick')) {
        document.getElementById('all_artifacts_quick').addEventListener('click', function () { enterAllFiles('artifacts'); });
        document.getElementById('all_artifacts_menu_item').addEventListener('click', function () { enterAllFiles('artifacts'); });
    }
    document.getElementById('explorer_artifact_kinds').addEventListener('click', function (event) {
        var chip = event.target.closest('[data-artifact-kind]');
        if (chip) { chooseArtifactKind(chip.getAttribute('data-artifact-kind')); }
    });
    document.getElementById('explorer_content').addEventListener('click', function (event) {
        var door = event.target.closest('[data-role^="artifact-new"]');
        if (door) { createBlankImage(door.getAttribute('data-role') === 'artifact-new-presentation'); }
    });
    document.getElementById('all_pages_quick').addEventListener('click', function () { enterAllFiles('pages'); });
    document.getElementById('all_pages_menu_item').addEventListener('click', function () { enterAllFiles('pages'); });
    // Drawn for managers and above only, like the shared and backup rows below.
    if (document.getElementById('short_links_quick')) {
        document.getElementById('short_links_quick').addEventListener('click', function () { enterShortLinks(); });
        document.getElementById('short_links_menu_item').addEventListener('click', function () { enterShortLinks(); });
    }
    document.getElementById('new_short_link_button').addEventListener('click', function () { openShortLinkWizard(); });

    document.getElementById('create_backup_button').addEventListener('click', function () { createBackup(); });

    document.getElementById('import_zip_button').addEventListener('click', function () {

        if (!importZipModal) { importZipModal = pgUI.dialog.get(document.getElementById('import_zip_modal')); }

        importZipModal.show();
    });

    var importDesignZipModal = null;
    document.getElementById('import_design_zip_button').addEventListener('click', function () {

        if (!importDesignZipModal) { importDesignZipModal = pgUI.dialog.get(document.getElementById('import_design_zip_modal')); }

        importDesignZipModal.show();
    });

    // ── The upload window's own handlers ────────────────────────────────

    (function () {

        var zone = document.getElementById('upload_dropzone');
        var pickFiles = document.getElementById('upload_input_files');
        var pickImages = document.getElementById('upload_input_images');
        var pickZip = document.getElementById('upload_input_zip');
        var pickFolder = document.getElementById('upload_input_folder');

        document.getElementById('upload_pick_files').addEventListener('click', function () { pickFiles.click(); });
        document.getElementById('upload_pick_images').addEventListener('click', function () { pickImages.click(); });
        document.getElementById('upload_pick_zip').addEventListener('click', function () { pickZip.click(); });

        // The whole area answers a double click, which is what the old upload
        // screen did and what a box with a dashed border looks like it should.
        zone.addEventListener('dblclick', function (event) {

            if (event.target.closest('button, a')) { return; }

            // Whichever of them is on offer here.
            var filesButton = document.getElementById('upload_pick_files');

            if (!filesButton.classList.contains('d-none')) { pickFiles.click(); }
            else if (!document.getElementById('upload_pick_images').classList.contains('d-none')) { pickImages.click(); }
            else { pickZip.click(); }
        });
        document.getElementById('upload_pick_folder').addEventListener('click', function () { pickFolder.click(); });

        // The three flat pickers differ only in what the dialog offers, so they
        // are read the same way.
        [pickFiles, pickImages, pickZip].forEach(function (input) {

            input.addEventListener('change', function () {

                addUploadEntries(Array.prototype.slice.call(this.files || []).map(function (file) {
                    return { relative: file.name, file: file };
                }));

                // Cleared so picking the same file again still counts as a change.
                this.value = '';
            });
        });

        // A directory picker reports each file's path inside the chosen folder,
        // which is the same shape collectDroppedEntries() returns -- so the
        // folder is rebuilt on the site either way.
        pickFolder.addEventListener('change', function () {

            addUploadEntries(Array.prototype.slice.call(this.files || []).map(function (file) {
                return { relative: file.webkitRelativePath || file.name, file: file };
            }));

            this.value = '';
        });

        ['dragenter', 'dragover'].forEach(function (name) {
            zone.addEventListener(name, function (event) {
                if (!isFileDrag(event)) { return; }
                event.preventDefault();
                event.stopPropagation();
                zone.classList.add('is-over');
            });
        });

        ['dragleave', 'dragend'].forEach(function (name) {
            zone.addEventListener(name, function () { zone.classList.remove('is-over'); });
        });

        zone.addEventListener('drop', function (event) {

            if (!isFileDrag(event)) { return; }

            event.preventDefault();
            event.stopPropagation();
            zone.classList.remove('is-over');

            collectDroppedEntries(event.dataTransfer).then(addUploadEntries);
        });

        document.getElementById('upload_start_button').addEventListener('click', startUpload);

        // A file picked in the person's cloud storage is already stored
        // (assets/js/cloud_file_picker.js): the window closes and the screen
        // shows the file where it landed, as after an upload.
        document.addEventListener('pg-cloud-file-added', function (event) {
            var detail = event.detail || {};
            var files = (detail.answer && detail.answer.files) || [];

            hideModal(uploadModal, 'upload_modal');

            var shrunkText = uploadShrunkText(files);

            toast(fmt(L.upload_done, [files.length]) + shrunkText, true, null, (shrunkText !== '') ? { tone: 'warning', sticky: true } : null);

            uploadWarningsGrouped(files.filter(function (file) { return file && (addressRefusedText(file.name) !== ''); }).map(function (file) {
                return { name: file.name, text: addressRefusedText(file.name) };
            })).forEach(function (warned) { toast(warned.name + ': ' + warned.text, true, null, { tone: 'warning', sticky: true }); });

            if (state.recycle.available) {
                var undoItems = files.filter(function (file) { return file && file.id; }).map(function (file) { return { kind: 'file', id: file.id }; });

                if (undoItems.length > 0) { pushUndo({ undo: { type: 'bin', items: undoItems }, redo: null }); }
            }

            if (detail.folder && (detail.folder !== state.folderId)) { exitAllFiles(detail.folder); } else { reload(); }
        });
        document.getElementById('upload_file_button').addEventListener('click', openUploadModal);
    })();

    // Both toolbar entries ask for the whole catalog: the toolbar is not where
    // a selection lives. Picking rows out is the right button's job.
    ['export_products_csv_item', 'export_products_xlsx_item'].forEach(function (id) {

        document.getElementById(id).querySelector('button').addEventListener('click', function () {
            submitProductExport(this.getAttribute('data-export-format'), [], []);
        });
    });
    document.getElementById('short_link_create_button').addEventListener('click', function () { submitShortLinkWizard(); });

    // Only drawn for managers and above; the server refuses the request for
    // anybody else anyway.
    if (document.getElementById('shared_quick')) {
        document.getElementById('shared_quick').addEventListener('click', enterShared);
        document.getElementById('shared_menu_item').addEventListener('click', enterShared);
    }

    // Only drawn for the roles the backup rule allows; the backup handlers
    // refuse the request for anybody else anyway.
    if (document.getElementById('backups_quick')) {
        document.getElementById('backups_quick').addEventListener('click', function () { enterBackups(''); });
        document.getElementById('backups_menu_item').addEventListener('click', function () { enterBackups(''); });
    }

    // The ERP branch: the chevron folds it, the row opens the top of it, and
    // each row under it opens its folder.
    var erpQuick = document.getElementById('erp_quick');

    if (erpQuick) {

        erpQuick.addEventListener('click', function (event) {
            if (event.target.closest('[data-role="erp-toggle"]')) { setErpTreeOpen(!erpTreeOpen()); return; }
            setErpTreeOpen(true);
            enterErp('');
        });

        document.getElementById('erp_tree').addEventListener('click', function (event) {
            var row = event.target.closest('[data-erp-folder]');
            if (row) { enterErp(row.getAttribute('data-erp-folder')); }
        });
    }

    var erpMenuItem = document.getElementById('erp_menu_item');
    if (erpMenuItem) { erpMenuItem.addEventListener('click', function () { enterErp(''); }); }

    document.getElementById('explorer_tree_pane').addEventListener('contextmenu', function (event) {
        var row = event.target.closest('.tree-row');
        if (!row || !row.hasAttribute('data-folder-id') || event.target.closest('input')) { return; }

        event.preventDefault();

        if ((Date.now() - lastLongPressAt) < 700) { return; }

        showTreeMenu(event, treeNodeFromRow(row));
    });

    // ── Access permissions panel ────────────────────────────────────────

    var accessOffcanvas = null;
    var settingsOffcanvas = null;
    var bulkPagesOffcanvas = null;
    var bulkFilesOffcanvas = null;
    var bulkProductsOffcanvas = null;
    var permOffcanvas = null;

    // Who may run the store.
    //
    // The store's answer to the folder access panel, with one difference that
    // decides its whole shape: a folder's rights belong to that folder, while
    // commerce rights belong to the user and cover everything. So this is one
    // panel for the area rather than one per product group -- a per-group
    // switch would promise a separation the storefront does not enforce.
    var commerceOfflinePayment = false;

    function openCommerceAccessPanel() {

        api({ type: 'explorer_catalog_access_get' }, function (response) {

            if (response.status !== 'success') { toast(response.message || L.request_failed, false); return; }

            var body = document.getElementById('access_offcanvas_body');

            commerceOfflinePayment = !!response.offline_payment;

            document.getElementById('access_offcanvas_label').innerHTML =
                '<span class="bi bi-shield-lock me-3"></span>' + esc(L.commerce_access);

            var html = '<p class="form-text mt-0">' + esc(L.commerce_access_note) + '</p>';

            if (!response.can_manage_users) {

                html += '<p class="empty-note">' + esc(L.no_basic_users) + '</p>';
                body.innerHTML = html;

            } else {

                // Only the users who hold a commerce right are listed; the
                // others are added from the search box.
                html += '<div id="commerce_access_list">' + response.users.map(commerceUserRowHtml).join('') + '</div>' +
                    '<p class="empty-note" id="commerce_access_empty"' + (response.users.length > 0 ? ' hidden' : '') + '>' + esc(L.access_no_users_yet) + '</p>' +
                    accessUserSearchHtml();

                html += '<div class="d-grid mt-5"><button type="button" class="btn btn-solid theme-primary" id="commerce_access_save_button">' + esc(L.save) + '</button></div>';

                body.innerHTML = html;

                bindAccessUserSearch(body, function (found) {
                    if (body.querySelector('#commerce_access_list [data-user-id="' + found.id + '"]')) { return; }
                    var holder = document.createElement('div');
                    holder.innerHTML = commerceUserRowHtml({ id: found.id, username: found.username, manage: false, reports: false, offline_payment: false });
                    document.getElementById('commerce_access_list').appendChild(holder.firstElementChild);
                    document.getElementById('commerce_access_empty').hidden = true;
                });

                document.getElementById('commerce_access_save_button').addEventListener('click', function () {

                    var payload = [];

                    // Only the rows whose switches changed are sent.
                    body.querySelectorAll('#commerce_access_list [data-user-id]').forEach(function (row) {

                        var entry = {
                            id: parseInt(row.getAttribute('data-user-id'), 10),
                            manage: row.querySelector('[data-right="manage"]').checked,
                            reports: row.querySelector('[data-right="reports"]').checked,
                            offline_payment: (row.querySelector('[data-right="offline_payment"]') || { checked: false }).checked
                        };

                        if ([entry.manage, entry.reports, entry.offline_payment].map(Number).join('') !== row.getAttribute('data-initial')) {
                            payload.push(entry);
                        }
                    });

                    if (payload.length === 0) { accessOffcanvas.hide(); return; }

                    api({ type: 'explorer_catalog_access_set', users: payload }, function (saveResponse) {
                        toast(saveResponse.message || L.request_failed, saveResponse.status !== 'error');
                        if (saveResponse.status !== 'error') { accessOffcanvas.hide(); }
                    });
                });
            }

            if (!accessOffcanvas) {
                accessOffcanvas = pgUI.drawer.get(document.getElementById('access_offcanvas'));
            }

            accessOffcanvas.show();
        });
    }

    // One user of the commerce access panel; data-initial keeps the three
    // switches it came with, so a save sends only what changed.
    function commerceUserRowHtml(userRow) {
        var offline = commerceOfflinePayment;

        return '<div class="border-bottom pb-3 mb-3" data-user-id="' + userRow.id + '" data-initial="' +
            [userRow.manage, userRow.reports, offline && userRow.offline_payment].map(Number).join('') +
            '" role="group" aria-labelledby="commerce_user_' + userRow.id + '">' +
            '<div class="fw-semibold text-break mb-1" id="commerce_user_' + userRow.id + '">' + esc(userRow.username) + '</div>' +
            switchRow('manage', userRow.id, L.commerce_manage, userRow.manage) +
            switchRow('reports', userRow.id, L.commerce_reports, userRow.reports) +
            (offline ? switchRow('offline_payment', userRow.id, L.commerce_offline_payment, userRow.offline_payment) : '') +
            '</div>';
    }

    function switchRow(right, userId, label, checked) {

        var id = 'commerce_' + right + '_' + userId;

        return '<div class="form-field">' +
            '<div class="switch"><input class="" type="checkbox" role="switch" id="' + id + '" data-right="' + right + '"' + (checked ? ' checked' : '') + ' /></div>' +
            '<label class="small" for="' + id + '">' + esc(label) + '</label></div>';
    }

    // One user of the folder access panel: name and inherited right, the
    // right, and under it, for view access, the day it ends (empty: no end).
    // The rights and date it came with are kept, so a save sends only the
    // rows that changed. A user added from the search box came with none.
    function accessUserRowHtml(userRow, initialRights) {

        var initial = (initialRights === undefined) ? userRow.rights : initialRights;
        var dateId = 'access_expiration_' + userRow.id;
        var inherited = '';

        if (userRow.inherited_rights > 0) {
            inherited = '<span class="badge theme-secondary ms-3" title="' + esc(L.inherited_from_parent) + '">' +
                esc(userRow.inherited_rights === 2 ? L.edit_access : L.view_access) + ' • ' + esc(L.inherited_style) + '</span>';
        }

        return '<div class="access-user border-bottom py-3" data-user-id="' + userRow.id + '" data-initial-rights="' + initial + '" data-initial-expiration="' + esc(initialRights === undefined ? (userRow.expiration_date || '') : '') + '">' +
            '<div class="fw-semibold text-break mb-1">' + esc(userRow.username) + inherited + '</div>' +
            '<select class="form-control form-control-sm access-rights-select" aria-label="' + esc(fmt(L.rights_for_user, [userRow.username])) + '">' +
            '<option value="0"' + (userRow.rights === 0 ? ' selected' : '') + '>' + esc(L.no_access) + '</option>' +
            '<option value="1"' + (userRow.rights === 1 ? ' selected' : '') + '>' + esc(L.view_access) + '</option>' +
            '<option value="2"' + (userRow.rights === 2 ? ' selected' : '') + '>' + esc(L.edit_access) + '</option>' +
            '</select>' +
            '<div class="access-expiration-wrap mt-3"' + (userRow.rights === 1 ? '' : ' hidden') + '>' +
            '<label class="form-label small mb-1" for="' + dateId + '">' + esc(L.expiration_date) + '</label>' +
            '<input type="date" data-pg-date id="' + dateId + '" class="form-control form-control-sm access-expiration" value="' + esc(userRow.expiration_date || '') + '" />' +
            '<div class="form-text mt-1">' + esc(L.access_end_hint) + '</div>' +
            '</div></div>';
    }

    function bindAccessUserRows(scope) {
        scope.querySelectorAll('.access-rights-select').forEach(function (select) {
            select.addEventListener('change', function () {
                select.closest('.access-user').querySelector('.access-expiration-wrap').hidden = (select.value !== '1');
            });
        });
    }

    // The rows whose right or end date differ from what they came with.
    function accessChangedRows(scope) {
        var changed = [];

        scope.querySelectorAll('.access-user[data-user-id]').forEach(function (row) {
            var rights = parseInt(row.querySelector('.access-rights-select').value, 10);
            var expiration = (rights === 1) ? (row.querySelector('.access-expiration').value || '') : '';

            if ((rights !== parseInt(row.getAttribute('data-initial-rights'), 10)) || (expiration !== (row.getAttribute('data-initial-expiration') || ''))) {
                changed.push({ user_id: parseInt(row.getAttribute('data-user-id'), 10), rights: rights, expiration_date: expiration });
            }
        });

        return changed;
    }

    // The Add a user box both access panels share: a search over the basic
    // users, the picked one handed to onPick.
    function accessUserSearchHtml() {
        return '<div class="mt-5 mb-3">' +
            '<label class="form-label" for="access_user_search">' + esc(L.access_add_user) + '</label>' +
            '<input type="search" id="access_user_search" class="form-control form-control-sm" autocomplete="off" placeholder="' + esc(L.access_add_user_placeholder) + '" />' +
            '<div id="access_user_results" class="list-group mt-1" role="listbox" aria-label="' + esc(L.access_add_user) + '"></div>' +
            '</div>';
    }

    function bindAccessUserSearch(scope, onPick) {
        var input = scope.querySelector('#access_user_search');
        var results = scope.querySelector('#access_user_results');
        var timer = null;
        var asked = 0;

        if (!input) { return; }

        input.addEventListener('input', function () {
            clearTimeout(timer);
            var term = input.value.trim();

            if (term === '') { results.innerHTML = ''; return; }

            timer = setTimeout(function () {
                var ticket = ++asked;

                api({ type: 'explorer_access_user_search', term: term }, function (response) {
                    // An answer to an older term is dropped.
                    if (ticket !== asked) { return; }

                    var found = (response.status === 'success') ? (response.users || []) : [];

                    results.innerHTML = (found.length === 0)
                        ? '<div class="small fg-secondary py-1">' + esc(L.access_no_user_found) + '</div>'
                        : found.map(function (entry, index) {
                            return '<button type="button" class="list-group-item list-group-item-action small text-break" role="option" data-index="' + index + '">' +
                                esc(entry.username) + ((entry.name && entry.name !== entry.username) ? ' <span class="fg-secondary">· ' + esc(entry.name) + '</span>' : '') + '</button>';
                        }).join('');

                    results.querySelectorAll('[data-index]').forEach(function (button) {
                        button.addEventListener('click', function () {
                            onPick(found[parseInt(button.getAttribute('data-index'), 10)]);
                            input.value = '';
                            results.innerHTML = '';
                        });
                    });
                });
            }, 250);
        });
    }

    function openAccessPanel(item) {
        api({ type: 'explorer_folder_access_get', item_folder_id: item.id }, function (response) {
            if (response.status !== 'success') { toast(response.message || L.request_failed, false); return; }

            var body = document.getElementById('access_offcanvas_body');

            // The two panels share one offcanvas, so each sets its own title.
            document.getElementById('access_offcanvas_label').innerHTML =
                '<span class="bi bi-shield-lock me-3"></span>' + esc(L.access_permissions);
            var folder = response.folder;

            var options = '';
            var types = ['', 'public', 'guest', 'registration', 'membership', 'private'];

            types.forEach(function (type) {
                var label = type === '' ? L.default_from_parent : accessLabel(type);
                options += '<option value="' + type + '" class="' + type + '"' + (folder.own_access_control_type === type ? ' selected' : '') + '>' + esc(label) + '</option>';
            });

            var inheritNote = '';

            // What Default takes from the parent folders: drawn always, shown
            // only while Default is selected.
            if (folder.inherited_type) {
                inheritNote = '<div class="form-text"><span class="' + folder.inherited_type + '">' + esc(accessLabel(folder.inherited_type)) + '</span> — ' +
                    esc(folder.inherited_from ? fmt(L.inherited_from, [folder.inherited_from]) : L.inherited_from_parent) + '</div>';
            }

            var usersHtml = '';

            if (response.can_manage_users) {
                usersHtml = '<div id="access_user_list">' + response.users.map(function (userRow) { return accessUserRowHtml(userRow); }).join('') + '</div>' +
                    '<p class="empty-note" id="access_user_empty"' + (response.users.length > 0 ? ' hidden' : '') + '>' + esc(L.access_no_users_yet) + '</p>' +
                    accessUserSearchHtml() +
                    '<div class="form-text">' + esc(L.rights_note) + '</div>';
            }

            body.innerHTML =
                '<h6 class="text-break mb-5"><span class="bi bi-folder-fill me-3 ' + folder.access_control_type + '"></span>' + esc(folder.name) + '</h6>' +
                '<div class="mb-5">' +
                '<label class="form-label" for="access_type_select">' + esc(L.access_control) + '</label>' +
                '<select id="access_type_select" class="form-control">' + options + '</select>' +
                '<div id="access_inherit_note"' + (folder.own_access_control_type === '' ? '' : ' hidden') + '>' + inheritNote + '</div>' +
                '<div class="form-text">' + esc(L.access_note) + '</div>' +
                '</div>' +
                (usersHtml ? '<h6 class="mt-5 mb-3">' + esc(L.access_user_rights) + '</h6>' + usersHtml : '') +
                '<div class="mt-5 text-end"><button type="button" id="access_save_button" class="btn btn-solid theme-success"><span class="bi bi-save me-3"></span>' + esc(L.save) + '</button></div>';

            // The expiry dates go on the date-and-time control once the rows are in the document.
            if (window.pgFields) {
                window.pgFields.init(body);
            }

            bindAccessUserRows(body);

            document.getElementById('access_type_select').addEventListener('change', function () {
                document.getElementById('access_inherit_note').hidden = (this.value !== '');
            });

            if (response.can_manage_users) {
                bindAccessUserSearch(body, function (found) {
                    if (body.querySelector('#access_user_list [data-user-id="' + found.id + '"]')) { return; }
                    var holder = document.createElement('div');
                    holder.innerHTML = accessUserRowHtml({ id: found.id, username: found.username, rights: 1, expiration_date: '', inherited_rights: 0 }, 0);
                    var added = holder.firstElementChild;
                    document.getElementById('access_user_list').appendChild(added);
                    document.getElementById('access_user_empty').hidden = true;
                    if (window.pgFields) { window.pgFields.init(added); }
                    bindAccessUserRows(added);
                    added.querySelector('.access-rights-select').focus();
                });
            }

            document.getElementById('access_save_button').addEventListener('click', function () {
                var payload = {
                    type: 'explorer_folder_access_set',
                    item_folder_id: folder.id,
                    access_control_type: document.getElementById('access_type_select').value
                };

                if (response.can_manage_users) {
                    var changed = accessChangedRows(body);
                    if (changed.length > 0) { payload.user_rights = changed; }
                }

                api(payload, function (saveResponse) {
                    toast(saveResponse.message || L.request_failed, saveResponse.status === 'success');
                    if (saveResponse.status === 'success') {
                        accessOffcanvas.hide();
                        reload();
                    }
                });
            });

            if (!accessOffcanvas) {
                accessOffcanvas = pgUI.drawer.get(document.getElementById('access_offcanvas'));
            }

            accessOffcanvas.show();
        });
    }

    // ── Folder settings panel (order, archive, page styles) ─────────────

    function openFolderSettings(folderId) {
        api({ type: 'explorer_folder_settings_get', item_folder_id: folderId }, function (response) {
            if (response.status !== 'success') { toast(response.message || L.request_failed, false); return; }

            var body = document.getElementById('settings_offcanvas_body');
            var folder = response.folder;

            // The style dropdowns arrive as ready-made option lists
            // (select_style(), get_mobile_style_options()), inherited-style
            // labels and all. Only managers and above get them. The root
            // folder has nothing else: its styles are the site's default
            // page styles, and its order and archive stay as they are.
            var stylesHtml = '';
            var isRoot = !!folder.is_root;

            if (response.styles) {
                stylesHtml =
                    (isRoot ? '' : '<hr />') +
                    '<div class="mb-5">' +
                    '<label class="form-label" for="settings_style_select">' + esc(L.desktop_style) + '</label>' +
                    '<select id="settings_style_select" class="form-control">' + response.styles.desktop + '</select>' +
                    '</div>' +
                    '<div class="mb-5">' +
                    '<label class="form-label" for="settings_mobile_style_select">' + esc(L.mobile_style) + '</label>' +
                    '<select id="settings_mobile_style_select" class="form-control">' + response.styles.mobile + '</select>' +
                    '<div class="form-text">' + esc(L.styles_note) + '</div>' +
                    '</div>';
            }

            var orderArchiveHtml = isRoot ? '' :
                '<div class="mb-5">' +
                '<label class="form-label" for="settings_order_input">' + esc(L.sorting) + '</label>' +
                '<input type="number" id="settings_order_input" class="form-control" inputmode="numeric" step="1" min="-9999" max="9999" value="' + esc(String(folder.order)) + '" />' +
                '<div class="form-text">' + esc(L.sorting_note) + '</div>' +
                '</div>' +
                '<div class="form-field mb-5">' +
                '<div class="switch"><input class="" type="checkbox" role="switch" id="settings_archived_input"' + (folder.archived ? ' checked' : '') + ' /></div>' +
                '<label class="" for="settings_archived_input">' + esc(L.archive) + '</label>' +
                '<div class="form-text">' + esc(L.archive_note) + '</div>' +
                '</div>';

            body.innerHTML =
                '<h6 class="text-break mb-5"><span class="bi bi-folder-fill me-3 ' + folder.access_control_type + '"></span>' + esc(folder.name) + '</h6>' +
                orderArchiveHtml +
                stylesHtml +
                '<div class="mt-5 text-end"><button type="button" id="settings_save_button" class="btn btn-solid theme-success"><span class="bi bi-save me-3"></span>' + esc(L.save) + '</button></div>';

            document.getElementById('settings_save_button').addEventListener('click', function () {
                // A sorting value that is no whole number in the range is
                // refused here: the browser sends "12,50" as '' and the
                // server would store 0.
                var orderInput = isRoot ? null : document.getElementById('settings_order_input');

                if (orderInput && ((orderInput.value === '') || !orderInput.checkValidity())) {
                    toast(L.sorting_whole_number, false);
                    orderInput.focus();
                    return;
                }

                // The root's order and archive are not on the drawer; the
                // server keeps the stored ones whatever is sent.
                var payload = {
                    type: 'explorer_folder_settings_set',
                    item_folder_id: folder.id,
                    order: isRoot ? String(folder.order) : document.getElementById('settings_order_input').value,
                    archived: (isRoot ? folder.archived : document.getElementById('settings_archived_input').checked) ? '1' : ''
                };

                if (response.styles) {
                    payload.style = document.getElementById('settings_style_select').value;
                    payload.mobile_style_id = document.getElementById('settings_mobile_style_select').value;
                }

                api(payload, function (saveResponse) {
                    toast(saveResponse.message || L.request_failed, saveResponse.status === 'success');
                    if (saveResponse.status === 'success') {
                        settingsOffcanvas.hide();
                        reload();
                    }
                });
            });

            if (!settingsOffcanvas) {
                settingsOffcanvas = pgUI.drawer.get(document.getElementById('settings_offcanvas'));
            }

            settingsOffcanvas.show();
        });
    }

    // ── WebP conversion ─────────────────────────────────────────────────
    //
    // The name is the address, so the .webp extension means a new address:
    // the confirm says so, and there is deliberately no undo entry — the
    // original encoding cannot be brought back from the converted file.

    // ── Bulk page edit ──────────────────────────────────────────────────
    //
    // The shared page switches and the two style fields, applied to a whole
    // selection. Every control starts on "do not change" so an untouched
    // field is never written; the panel sends only what was actually set.

    function openBulkPagesPanel(pages) {
        if (pages.length === 0) { return; }

        api({ type: 'explorer_bulk_page_options' }, function (response) {
            if (response.status !== 'success') { toast(response.message || L.request_failed, false); return; }

            var body = document.getElementById('bulk_pages_offcanvas_body');

            function tristate(id, label, note) {
                return '<div class="mb-5">' +
                    '<label class="form-label" for="' + id + '">' + esc(label) + '</label>' +
                    '<select id="' + id + '" class="form-control bulk-field" data-field="' + id.replace('bulk_', '') + '">' +
                    '<option value="">' + esc(L.do_not_change) + '</option>' +
                    '<option value="1">' + esc(L.yes) + '</option>' +
                    '<option value="0">' + esc(L.no) + '</option>' +
                    '</select>' +
                    (note ? '<div class="form-text">' + esc(note) + '</div>' : '') +
                    '</div>';
            }

            var html =
                '<p class="mb-5">' + esc(fmt(L.bulk_edit_pages_count, [pages.length])) + '</p>' +
                tristate('bulk_sitemap', L.sitemap_label, L.bulk_sitemap_note) +
                tristate('bulk_search', L.searchable_label, L.bulk_search_note) +
                tristate('bulk_comments', L.comments_label, L.bulk_comments_note);

            if (response.noindex_ready) {
                html +=
                    '<hr />' +
                    tristate('bulk_noindex', L.noindex_label, L.bulk_noindex_note) +
                    tristate('bulk_nofollow', L.nofollow_label, L.bulk_nofollow_note);
            }

            if (response.styles) {
                html +=
                    '<hr />' +
                    '<div class="mb-5">' +
                    '<label class="form-label" for="bulk_style">' + esc(L.desktop_style) + '</label>' +
                    '<select id="bulk_style" class="form-control bulk-field" data-field="style">' +
                    '<option value="">' + esc(L.do_not_change) + '</option>' + response.styles.desktop +
                    '</select></div>' +
                    '<div class="mb-5">' +
                    '<label class="form-label" for="bulk_mobile_style_id">' + esc(L.mobile_style) + '</label>' +
                    '<select id="bulk_mobile_style_id" class="form-control bulk-field" data-field="mobile_style_id">' +
                    '<option value="">' + esc(L.do_not_change) + '</option>' + response.styles.mobile +
                    '</select>' +
                    // Said before the save, not after: a page the visual
                    // editor opens carries its own layout tree, and the style
                    // it points at owns the assets that tree was built
                    // against, so the two are not exchangeable underneath it.
                    '<div class="form-text">' + esc(L.bulk_style_note) + '</div>' +
                    '</div>';
            }

            html += '<div class="mt-5 text-end"><button type="button" id="bulk_pages_save_button" class="btn btn-solid theme-success" disabled><span class="bi bi-save me-3"></span>' + esc(L.save) + '</button></div>';

            body.innerHTML = html;

            var saveButton = document.getElementById('bulk_pages_save_button');

            // Nothing chosen yet means nothing to write; the button stays
            // out of reach until at least one field says something.
            function collect() {
                var set = {};

                body.querySelectorAll('.bulk-field').forEach(function (field) {
                    if (field.value !== '') { set[field.getAttribute('data-field')] = field.value; }
                });

                return set;
            }

            body.querySelectorAll('.bulk-field').forEach(function (field) {
                field.addEventListener('change', function () {
                    saveButton.disabled = (Object.keys(collect()).length === 0);
                });
            });

            saveButton.addEventListener('click', function () {
                var set = collect();

                if (Object.keys(set).length === 0) { return; }

                saveButton.disabled = true;

                api({
                    type: 'explorer_pages_bulk_edit',
                    items: pages.map(function (page) { return { id: page.id }; }),
                    set: set
                }, function (saveResponse) {
                    toast(saveResponse.message || L.request_failed, saveResponse.status !== 'error');

                    if (saveResponse.status !== 'error') {
                        bulkPagesOffcanvas.hide();
                        reload();
                    } else {
                        saveButton.disabled = false;
                    }
                });
            });

            if (!bulkPagesOffcanvas) {
                bulkPagesOffcanvas = pgUI.drawer.get(document.getElementById('bulk_pages_offcanvas'));
            }

            bulkPagesOffcanvas.show();
        });
    }

    // ── The three-state field the bulk panels are built from ────────────
    //
    // Every control starts on "do not change" so an untouched field is never
    // written, and the panel sends only what was actually set. The three
    // panels share the shape rather than each writing their own selects.

    function bulkSelect(id, label, options, note) {

        var html = '<div class="mb-5">' +
            '<label class="form-label" for="' + id + '">' + esc(label) + '</label>' +
            '<select id="' + id + '" class="form-control bulk-field" data-field="' + esc(id.replace('bulk_', '')) + '">' +
            '<option value="">' + esc(L.do_not_change) + '</option>';

        options.forEach(function (option) {
            html += '<option value="' + esc(option[0]) + '">' + esc(option[1]) + '</option>';
        });

        return html + '</select>' + (note ? '<div class="form-text">' + esc(note) + '</div>' : '') + '</div>';
    }

    function bulkYesNo(id, label, note) {
        return bulkSelect(id, label, [['1', L.yes], ['0', L.no]], note);
    }

    // A value that only means something once its own select says so: the
    // amount beside "increase by", the text beside "replace with". Hidden
    // until then, because a box with nothing to attach itself to is a
    // question the operator cannot answer.
    function bulkCompanion(id, inner) {
        return '<div class="mb-5 d-none" id="' + id + '">' + inner + '</div>';
    }

    // Reads the panel: every field that says something, by name. The
    // companions above are read by their own ids rather than as fields,
    // because they qualify a choice instead of being one.
    function bulkCollect(body) {

        var set = {};

        body.querySelectorAll('.bulk-field').forEach(function (field) {

            if (field.type === 'checkbox') {
                if (field.checked) { set[field.getAttribute('data-field')] = '1'; }
                return;
            }

            if (field.value !== '') { set[field.getAttribute('data-field')] = field.value; }
        });

        return set;
    }

    // ── Bulk file edit ──────────────────────────────────────────────────
    //
    // What edit_files.php did to a checked list: move to a folder, the design
    // flag, and -- new here, because the file window has it and a selection
    // had no way to reach it -- the description. Optimizing runs afterwards
    // through the same endpoint the menu uses, so the progress bar and the
    // per-file report are the ones the operator already knows.

    function openBulkFilesPanel(files) {
        if (files.length === 0) { return; }

        api({ type: 'explorer_bulk_file_options' }, function (response) {
            if (response.status !== 'success') { toast(response.message || L.request_failed, false); return; }

            var body = document.getElementById('bulk_files_offcanvas_body');

            // Only the pictures among them can be optimized, and only the ones
            // that have not been already -- the same rule the menu applies, so
            // the two entries never disagree about the count.
            var optimizable = files.filter(function (each) {
                return each.can_edit && !each.optimized && (OPTIMIZABLE_TYPES.indexOf(each.type) !== -1);
            });

            var resizable = files.filter(function (each) {
                return each.can_edit && itemResizable(each);
            });

            var html =
                '<p class="mb-5">' + esc(fmt(L.bulk_edit_files_count, [files.length])) + '</p>' +
                '<div class="mb-5">' +
                '<label class="form-label" for="bulk_folder_id">' + esc(L.bulk_move_to_folder) + '</label>' +
                '<select id="bulk_folder_id" class="form-control bulk-field" data-field="folder_id"></select>' +
                '</div>';

            if (response.is_designer) {
                html += bulkYesNo('bulk_design', L.design_file, L.bulk_design_note);
            }

            html +=
                bulkSelect('bulk_description_mode', L.bulk_description_mode, [
                    ['set', L.bulk_description_set],
                    ['clear', L.bulk_description_clear]
                ]) +
                bulkCompanion('bulk_description_wrap',
                    '<label class="form-label" for="bulk_description">' + esc(L.bulk_description_text) + '</label>' +
                    '<textarea id="bulk_description" class="form-control" rows="3"></textarea>');

            // Optimizing is an action rather than a field: it is not written
            // with the rest and it is not undone by setting it back.
            if ((optimizable.length > 0) || (resizable.length > 0)) {
                html += '<hr />' +
                    '<div class="mb-5">' +
                    '<label class="form-label" for="bulk_optimize_mode">' + esc(L.bulk_optimize_label) + '</label>' +
                    '<select id="bulk_optimize_mode" class="form-control">' +
                    '<option value="">' + esc(L.bulk_optimize_none) + '</option>' +
                    (optimizable.length > 0 ? '<option value="optimize">' + esc(L.bulk_optimize_only) + '</option>' : '') +
                    (resizable.length > 0 ? '<option value="resize">' + esc(fmt(L.resize_optimize, [state.caps.resize_target])) + '</option>' : '') +
                    '</select>' +
                    '<div class="form-text">' + esc(fmt(L.bulk_optimize_files, [optimizable.length])) + '</div>' +
                    '</div>';
            }

            html += '<div class="mt-5 text-end"><button type="button" id="bulk_files_save_button" class="btn btn-solid theme-success" disabled><span class="bi bi-save me-3"></span>' + esc(L.save) + '</button></div>';

            body.innerHTML = html;

            var saveButton = document.getElementById('bulk_files_save_button');
            var folderSelect = document.getElementById('bulk_folder_id');
            var optimizeSelect = document.getElementById('bulk_optimize_mode');

            function refreshSaveState() {
                var set = bulkCollect(body);
                var wantsOptimize = (optimizeSelect && (optimizeSelect.value !== ''));

                // "Replace with the text below" on its own writes nothing
                // until there is text; clearing is a complete instruction.
                document.getElementById('bulk_description_wrap').classList.toggle('d-none', document.getElementById('bulk_description_mode').value !== 'set');

                saveButton.disabled = ((Object.keys(set).length === 0) && !wantsOptimize);
            }

            body.addEventListener('change', refreshSaveState);

            // The folder list arrives with no blank at the top -- it is built
            // for pickers that must choose one -- so the "leave them where
            // they are" option is put in front of it here.
            loadFolderOptionsInto(folderSelect, 0, function () {
                folderSelect.insertAdjacentHTML('afterbegin', '<option value="">' + esc(L.do_not_change) + '</option>');
                folderSelect.value = '';
            });

            saveButton.addEventListener('click', function () {

                var set = bulkCollect(body);
                var mode = optimizeSelect ? optimizeSelect.value : '';

                if (set.description_mode === 'set') { set.description = document.getElementById('bulk_description').value; }

                saveButton.disabled = true;

                // Optimizing after the write rather than before it: a file
                // that has just moved is optimized where it landed, and a run
                // that fails half way has not also lost the folder change.
                function runOptimize() {

                    if (bulkFilesOffcanvas) { bulkFilesOffcanvas.hide(); }

                    if (mode === '') { reload(); return; }

                    var targets = ((mode === 'resize') ? resizable : optimizable).map(function (each) { return { id: each.id }; });

                    if (targets.length === 0) { reload(); return; }

                    runBulkOptimize(targets, mode);
                }

                if (Object.keys(set).length === 0) { runOptimize(); return; }

                api({
                    type: 'explorer_files_bulk_edit',
                    items: files.map(function (file) { return { id: file.id }; }),
                    set: set
                }, function (saveResponse) {

                    if (saveResponse.status === 'error') {
                        toast(saveResponse.message || L.request_failed, false);
                        saveButton.disabled = false;
                        return;
                    }

                    toast(saveResponse.message, true);
                    runOptimize();
                });
            });

            if (!bulkFilesOffcanvas) {
                bulkFilesOffcanvas = pgUI.drawer.get(document.getElementById('bulk_files_offcanvas'));
            }

            bulkFilesOffcanvas.show();
        });
    }

    // ── Bulk product edit ───────────────────────────────────────────────
    //
    // What edit_products.php did to a checked list -- status, price, stock,
    // tax, shipping zones and barcodes -- plus group membership, which that
    // screen had no reason to offer and this one does: standing in a group is
    // how a product is found here.
    //
    // Which fields appear depends on the installation: no shipping means no
    // zones, no barcode feature means no barcode line. The server answers
    // that, so the panel never offers a control that writes nowhere.

    function openBulkProductsPanel(products) {
        if (products.length === 0) { return; }

        api({ type: 'explorer_bulk_product_options', items: products.map(function (product) { return product.id; }) }, function (response) {
            if (response.status !== 'success') { toast(response.message || L.request_failed, false); return; }

            var body = document.getElementById('bulk_products_offcanvas_body');

            function groupOptions() {

                var html = '';

                (response.groups || []).forEach(function (group) {

                    var indent = '';

                    for (var level = 0; level < group.depth; level++) { indent += '&nbsp;&nbsp;'; }

                    html += '<option value="' + group.id + '">' + indent + esc(group.name) + '</option>';
                });

                return html;
            }

            // The location a quantity change goes to, on a site that keeps
            // stock per location; the default is first and preselected.
            function stockLocationSelect() {

                var locations = response.stock_locations || [];

                if (locations.length === 0) { return ''; }

                var html = '<label class="form-label mt-3" for="bulk_quantity_location">' + esc(L.stock_location) + '</label>' +
                    '<select id="bulk_quantity_location" class="form-control">';

                locations.forEach(function (location) {
                    html += '<option value="' + location.id + '">' + esc(location.name) + '</option>';
                });

                return html + '</select>';
            }

            function zoneChecks(name, label) {

                // The caption names the list as a group, so each zone is read with
                // the list it belongs to.
                var html = '<div class="mb-5" role="group" aria-labelledby="' + name + '_label">' +
                    '<div class="form-label" id="' + name + '_label">' + esc(label) + '</div>';

                (response.zones || []).forEach(function (zone) {
                    html += '<div class="form-field">' +
                        '<input class="check bulk-zone" type="checkbox" value="' + zone.id + '" id="' + name + '_' + zone.id + '" data-zone-list="' + name + '" />' +
                        '<label class="" for="' + name + '_' + zone.id + '">' + esc(zone.name) + '</label>' +
                        '</div>';
                });

                return html + '</div>';
            }

            var currency = response.currency_symbol || '';

            var html =
                '<p class="mb-5">' + esc(fmt(L.bulk_edit_products_count, [products.length])) + '</p>' +
                bulkSelect('bulk_enabled', L.bulk_status_label, [['1', L.bulk_publish], ['0', L.bulk_unpublish]]) +
                '<hr />' +
                bulkSelect('bulk_price_method', L.bulk_price_label, [
                    ['increase', L.bulk_price_increase + ' (' + currency + ')'],
                    ['decrease', L.bulk_price_decrease + ' (' + currency + ')'],
                    ['increase_percent', L.bulk_price_increase_percent + ' (%)'],
                    ['decrease_percent', L.bulk_price_decrease_percent + ' (%)']
                ], L.bulk_price_note) +
                bulkCompanion('bulk_price_wrap',
                    '<label class="form-label" for="bulk_price_value">' + esc(L.amount) + '</label>' +
                    '<input type="text" inputmode="decimal" id="bulk_price_value" class="form-control" aria-describedby="bulk_price_value_hint' + (response.price_subscriptions_html ? ' bulk_price_subscriptions' : '') + '" />' +
                    '<div class="form-text" id="bulk_price_value_hint">' + L.bulk_price_hint_html + '</div>' +
                    (response.price_subscriptions_html ? '<div class="form-text mt-3" id="bulk_price_subscriptions">' + response.price_subscriptions_html + '</div>' : '')) +
                '<hr />' +
                bulkSelect('bulk_inventory', L.bulk_inventory_label, [['1', L.yes], ['0', L.no]]) +
                bulkSelect('bulk_quantity_mode', L.bulk_quantity_label, [
                    ['value', L.bulk_quantity_value],
                    ['increase', L.bulk_quantity_increase],
                    ['decrease', L.bulk_quantity_decrease]
                ]) +
                bulkCompanion('bulk_quantity_wrap',
                    '<label class="form-label" for="bulk_quantity_value">' + esc(L.quantity) + '</label>' +
                    '<input type="number" step="1" min="0" id="bulk_quantity_value" class="form-control" />' +
                    stockLocationSelect()) +
                '<hr />' +
                bulkSelect('bulk_tax_method', L.bulk_tax_label, [
                    ['set', L.bulk_tax_set],
                    ['zone', L.bulk_tax_zone]
                ]) +
                bulkCompanion('bulk_tax_wrap',
                    '<label class="form-label" for="bulk_tax_value">' + esc(L.bulk_tax_label) + ' (%)</label>' +
                    '<input type="text" inputmode="decimal" id="bulk_tax_value" class="form-control" />');

            if (response.shipping && response.zones && response.zones.length > 0) {
                html += '<hr />' + zoneChecks('allow_zones', L.bulk_zones_allow) + zoneChecks('disallow_zones', L.bulk_zones_disallow);
            }

            if (response.groups && response.groups.length > 0) {
                html += '<hr />' +
                    '<div class="mb-5">' +
                    '<label class="form-label" for="bulk_add_group">' + esc(L.bulk_group_add) + '</label>' +
                    '<select id="bulk_add_group" class="form-control bulk-field" data-field="add_group">' +
                    '<option value="">' + esc(L.do_not_change) + '</option>' + groupOptions() +
                    '</select></div>' +
                    '<div class="mb-5">' +
                    '<label class="form-label" for="bulk_remove_group">' + esc(L.bulk_group_remove) + '</label>' +
                    '<select id="bulk_remove_group" class="form-control bulk-field" data-field="remove_group">' +
                    '<option value="">' + esc(L.do_not_change) + '</option>' + groupOptions() +
                    '</select>' +
                    '<div class="form-text">' + esc(L.bulk_group_note) + '</div>' +
                    '</div>';
            }

            if (response.barcode_ready) {
                html += '<hr /><div class="form-field mb-5">' +
                    '<div class="switch"><input class="bulk-field" type="checkbox" id="bulk_assign_barcodes" data-field="assign_barcodes" /></div>' +
                    '<label class="" for="bulk_assign_barcodes">' + esc(L.bulk_barcodes) + '</label>' +
                    '</div>';
            }

            html += '<div class="mt-5 text-end"><button type="button" id="bulk_products_save_button" class="btn btn-solid theme-success" disabled><span class="bi bi-save me-3"></span>' + esc(L.save) + '</button></div>';

            body.innerHTML = html;

            var saveButton = document.getElementById('bulk_products_save_button');

            function zoneValues(name) {

                var values = [];

                body.querySelectorAll('[data-zone-list="' + name + '"]').forEach(function (box) {
                    if (box.checked) { values.push(box.value); }
                });

                return values;
            }

            function collect() {

                var set = bulkCollect(body);

                if (set.price_method) { set.price_value = document.getElementById('bulk_price_value').value; }
                if (set.quantity_mode) { set.quantity_value = document.getElementById('bulk_quantity_value').value; }
                if (set.quantity_mode && document.getElementById('bulk_quantity_location')) { set.quantity_location = document.getElementById('bulk_quantity_location').value; }
                if (set.tax_method === 'set') { set.tax_value = document.getElementById('bulk_tax_value').value; }

                var allow = zoneValues('allow_zones');
                var disallow = zoneValues('disallow_zones');

                if (allow.length > 0) { set.allow_zones = allow; }
                if (disallow.length > 0) { set.disallow_zones = disallow; }

                return set;
            }

            body.addEventListener('change', function () {

                document.getElementById('bulk_price_wrap').classList.toggle('d-none', document.getElementById('bulk_price_method').value === '');
                document.getElementById('bulk_quantity_wrap').classList.toggle('d-none', document.getElementById('bulk_quantity_mode').value === '');
                document.getElementById('bulk_tax_wrap').classList.toggle('d-none', document.getElementById('bulk_tax_method').value !== 'set');

                saveButton.disabled = (Object.keys(collect()).length === 0);
            });

            saveButton.addEventListener('click', function () {

                var set = collect();

                if (Object.keys(set).length === 0) { return; }

                saveButton.disabled = true;

                api({
                    type: 'explorer_products_bulk_edit',
                    items: products.map(function (product) { return { id: product.id }; }),
                    set: set
                }, function (saveResponse) {

                    // A product switched off that is still sold elsewhere, or
                    // a new price that subscriptions follow: the server's own
                    // markup with the links, kept until closed.
                    if (saveResponse.message_html) {
                        toast(saveResponse.message_html, saveResponse.status !== 'error', null, { html: true, tone: 'warning', sticky: true });
                    } else {
                        toast(saveResponse.message || L.request_failed, saveResponse.status !== 'error');
                    }

                    if (saveResponse.status === 'error') { saveButton.disabled = false; return; }

                    if (bulkProductsOffcanvas) { bulkProductsOffcanvas.hide(); }
                    reload();
                });
            });

            if (!bulkProductsOffcanvas) {
                bulkProductsOffcanvas = pgUI.drawer.get(document.getElementById('bulk_products_offcanvas'));
            }

            bulkProductsOffcanvas.show();
        });
    }

    // Optimize or resize a set of files through the same endpoint.
    // The images are handled a few at a time instead of all in one request.  The screen can then
    // show how far along the work is, and a long list does not sit in a single request that a busy
    // server might cut off half way.
    function runInBatches(payload, items, countField, label, doneText) {
        var queue = items.slice();
        var total = items.length;
        var handled = 0;
        var errors = [];
        var failures = 0;
        var report = '';

        setProgress(label, 0, total);

        function next() {
            if (queue.length === 0) {
                clearProgress();
                // A run over one file gets that file's own account of itself
                // when the server gave one -- the sizes before and after --
                // rather than a count of one.
                var done = ((total === 1) && report) ? report : fmt(doneText, [handled]);
                toast(errors.length > 0 ? errors.join(' ') : done, errors.length === 0);
                reload();
                return;
            }

            var batch = queue.splice(0, 3);

            api(Object.assign({}, payload, { items: batch }), function (response) {
                handled += (response[countField] || 0);

                if ((response.status === 'success') && response.message) { report = response.message; }

                if (response.errors && response.errors.length > 0) {
                    errors = errors.concat(response.errors);
                } else if ((response.status === 'error') && (response.message)) {
                    errors.push(response.message);
                    failures++;
                } else {
                    failures = 0;
                }

                setProgress(label, total - queue.length, total);
                next();
            }, function (xhr) {
                errors.push(L.request_failed + (xhr && xhr.status ? ' (' + xhr.status + ')' : ''));
                failures++;

                // Three refusals in a row means the server is not going to manage the rest either.
                if (failures >= 3) { queue = []; }

                setProgress(label, total - queue.length, total);
                next();
            });
        }

        next();
    }

    function runBulkOptimize(items, mode) {
        if (items.length === 0) { return; }

        runInBatches({ type: 'explorer_optimize', mode: mode }, items, 'optimized', L.optimizing, L.optimized_done);
    }

    // Makes the WebP copies in the derivative cache; the files, their names
    // and their addresses stay as they are, so nothing needs confirming.
    function runWebpConvert(items) {
        if (items.length === 0) { return; }

        runInBatches({ type: 'explorer_webp' }, items, 'converted', L.converting, L.converted_done);
    }

    // The picture editor, in a window on this screen (pg_image_editor_includes()
    // at the end of the page), addressed by id: two folders can hold the
    // same name. A file it may not write over is saved as a copy. profile
    // 'optimise' opens it on its export settings alone.
    function openImageEditorFor(item, onSaved, profile) {

        window.pgImageEditor.open({
            fileId: item.id,
            fileName: item.name,
            profile: profile || 'photo',
            send: canvasSend(),
            onSave: function (result) {

                var response = result.file || {};

                // Saved over itself: the address is unchanged, the pixels
                // are not, and the browser is holding the old ones.
                if (response.mode !== 'copy') { imageVersions[item.id] = Date.now(); }

                toast(fmt(L.saved_named, [response.name || item.name]), true);

                if (onSaved) { onSaved(response); } else { reload(); }
            }
        }).catch(function () { toast(L.image_editor_missing, false); });
    }

    // "Send to a channel as a canvas..." in the canvas's menu beside Save,
    // for the people of the Workspace (wsSend): the channels they may write
    // in, each taking the canvas as their own message. The canvas stays
    // open; Save still saves it here. null leaves the choice out.
    function canvasSend() {

        if (!wsSend) { return null; }

        return {
            channels: function () {
                return new Promise(function (resolve, reject) {
                    wsAction('ws_library_channels', {}, function (data) {
                        if (data) { resolve(data.channels || []); } else { reject(new Error('channels')); }
                    });
                });
            },
            url: function (id) {
                return WS_CANVAS_SEND_URL + '?channel=' + encodeURIComponent(id);
            }
        };
    }

    var WS_CANVAS_SEND_URL = <?php echo encode_json(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace_file_save.php'); ?>;

    // A video in the Artifact Canvas from the context menu: the file window's
    // answer says whether it is on the disk and whether the canvas saved it.
    function openVideoCanvasFor(item) {

        api({ type: 'explorer_file_get', id: item.id }, function (response) {

            if (response.status !== 'success') { toast(response.message || L.request_failed, false); return; }

            if (!response.file.on_disk) { toast(L.file_not_on_disk, false); return; }

            openVideoCanvas(response.file);
        });
    }

    // A video the canvas saved opens as its project (its document is kept
    // with the file's newest version); any other opens a new canvas of its
    // own size in its folder, holding it as the one clip. That canvas saves
    // new files beside the video, never over it.
    function openVideoCanvas(file, onSaved) {

        if (file.editor_project) { openImageEditorFor(file, onSaved); return; }

        window.pgImageEditor.open({
            blank: { width: VIDEO_CANVAS_SIZE[0], height: VIDEO_CANVAS_SIZE[1], background: '#000000' },
            clip: { id: file.id, name: file.name, url: file.url },
            save: { mode: 'new', folderId: file.folder_id, name: file.name },
            onSave: function (result) {

                var response = result.file || {};

                toast(fmt(L.saved_named, [response.name || file.name]), true);

                if (onSaved) { onSaved(response); } else { reload(); }
            }
        }).catch(function () { toast(L.image_editor_missing, false); });
    }

    // A presentation opened in the Artifact Canvas: a new canvas in its
    // folder that reads the file through the design_file action, its pages
    // chosen in the canvas's window and made canvases or scenes beside it.
    function openDesignCanvas(source) {

        // A presentation the canvas saved opens as its scenes, Save writing
        // over it.
        if (source.document && source.id) {
            openImageEditorFor({ id: source.id, name: source.name });
            return;
        }

        window.pgImageEditor.open({
            blank: { width: BLANK_IMAGE_SIZE, height: BLANK_IMAGE_SIZE, background: '#ffffff' },
            save: { mode: 'new', folderId: source.folder_id, name: source.name },
            designFile: { url: source.url, name: source.name },
            send: canvasSend(),
            onCreated: function () { showCanvasFile(source.folder_id); },
            onSave: function (result) {

                var response = result.file || {};

                toast(fmt(L.saved_named, [response.name || source.name]), true);

                showCanvasFile(source.folder_id);
            }
        }).catch(function () { toast(L.image_editor_missing, false); });
    }

    // The right-click menu's door for a presentation: the same door as its
    // file window's, asked of the server without reading the file.
    function openDesignCanvasFor(item) {
        if (!window.pgImageEditor) { toast(L.image_editor_missing, false); return; }

        api({ type: 'explorer_office_preview', id: item.id, canvas_door: 1 }, function (response) {
            if (response && response.status === 'success' && response.canvas) {
                openDesignCanvas(response.canvas);
            } else {
                toast((response && response.message) || L.request_failed, false);
            }
        }, function () { toast(L.request_failed, false); });
    }

    // The canvas a video opens on until the video says its own size.
    var VIDEO_CANVAS_SIZE = [1280, 720];

    // -- Heavy tools, fetched the first time somebody reaches for them ----
    //
    // The Word and Excel view is large, and most visits to this screen never
    // open one. The tags are the ones the other screens put in their head,
    // from the same PHP function, so the list of files lives in one place;
    // here they are read out of that markup and appended one at a time, each
    // script waiting for the one before it -- the order the head would have
    // loaded them in. The code editor is fetched by window.pgCodeEditorUse()
    // (backend.src.js) and the image editor by window.pgImageEditor (its
    // loader at the end of the page) instead.
    var assetBundles = {
        office_view: <?php echo encode_json(pg_office_view_includes()); ?>
    };

    // A Word or Excel file, or an OpenDocument spreadsheet, Excel 97-2003
    // workbook or PowerPoint presentation (.ods, .xls, .pptx, only looked at),
    // is read on the server (includes/fn/office.php) and drawn here by
    // assets/js/pg_office_view.js, fetched on first use.
    var OFFICE_TYPES = ['docx', 'docm', 'dotx', 'dotm', 'xlsx', 'xlsm', 'xltx', 'xltm', 'ods', 'xls', 'pptx', 'pptm', 'ppsx', 'potx'];
    // A .csv or .tsv is drawn as a sheet in Quick Look, only looked at; the
    // file window keeps opening it in the text editor, where it is changed.
    var OFFICE_SHEET_TYPES = ['csv', 'tsv'];
    var OFFICE_STRINGS = <?php echo encode_json(pg_office_view_strings() + pg_office_format_view_strings()); ?>;

    function isOfficeType(type) {
        return OFFICE_TYPES.indexOf(String(type || '').toLowerCase()) !== -1;
    }

    function isOfficePreviewType(type) {
        return isOfficeType(type) || (OFFICE_SHEET_TYPES.indexOf(String(type || '').toLowerCase()) !== -1);
    }

    // The preview of one file drawn into a box: a spinner while the server
    // reads it, the sheets or the document when it answers, the reason when
    // it cannot.
    //
    // The file window asks for a workbook's cells or a document's paragraphs
    // to be offered for editing (editing given); the server answers with what
    // may be changed, and the view drawn is kept on the window so its Save
    // sends the changes (saveFileEditor()).
    //
    // After a save the window reads the file again (again given): the view
    // stays on screen until the new one is drawn in its place, on the sheet
    // and at the scroll it was left at.
    function loadOfficePreview(box, fileId, editing, again) {

        if (!box) { return; }

        if (!again) {
            box.innerHTML = '<div class="text-center empty-note"><span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> ' + esc(L.loading) + '</div>';
        }

        function refused(message) {
            box.removeAttribute('aria-busy');
            box.innerHTML = '<div class="text-center empty-note"><span class="bi bi-file-earmark-x file-edit-glyph d-block"></span>' + esc(message) + '</div>';
        }

        api({ type: 'explorer_office_preview', id: fileId, edit: editing ? 1 : 0 }, function (response) {

            if (!box.isConnected) { return; }

            if (!response || response.status !== 'success') {
                refused((response && response.message) ? response.message : L.no_preview);
                return;
            }

            loadAssets('office_view', function () {

                if (!box.isConnected) { return; }

                if (!window.pgOfficeView) {
                    box.innerHTML = '<div class="text-center empty-note">' + esc(L.no_preview) + '</div>';
                    return;
                }

                var options = null;

                if (editing) {
                    options = {
                        editable: true,
                        onSave: function () { saveFileEditor(); },
                        // A document's Picture button picks from the
                        // folders with the panel's picker; the view reads
                        // the picked file's bytes.
                        pickPicture: !window.pgPicker ? null : function () {
                            return window.pgPicker.open({ kind: 'office_picture', title: OFFICE_STRINGS.doc_picture }).then(function (item) {
                                return item ? { url: item.url, name: item.text } : null;
                            });
                        },
                        // The head's state and Save follow the changes.
                        onChange: function () { refreshFileEditState(); },
                        // Undo and Redo stand in the window's head: drawn
                        // there once the view has a list of changes.
                        history: function (canUndo, canRedo) {
                            if (!fileEdit || !fileEdit.file || (fileEdit.file.id !== fileId)) { return; }
                            if (!fileEdit.headUndo) { fileEdit.headUndo = true; drawFileEditHead(true); }
                            if (fileEditHead) { fileEditHead.setUndo(canUndo, canRedo); }
                        },
                        sheet: again ? again.sheet : -1
                    };
                }

                // A .csv is read again with the separator and character set
                // chosen above its sheet; not in the side panel, whose small
                // box the choice would fill, leaving no row in sight
                // (Quick Look offers it).
                if (response.office && (response.office.kind === 'csv') && !box.classList.contains('preview-office')) {
                    options = {
                        reread: function (choice, done) {
                            api({ type: 'explorer_office_preview', id: fileId, delimiter: choice.delimiter, encoding: choice.encoding }, function (again) {
                                if (again.status === 'success') { done(again.office); return; }
                                done(null, again.message || L.request_failed);
                            }, function () { done(null, L.request_failed); });
                        }
                    };
                }

                // An .xls is saved beside itself as a copy in .xlsx, for
                // whoever may add a file to its folder; the copy shows up in
                // the list.
                if (response.office && (response.office.kind === 'xls')) {
                    options = !response.can_copy ? null : {
                        saveCopy: function (done) {
                            api({ type: 'explorer_office_copy', id: fileId }, function (copied) {
                                if (copied.status === 'success') {
                                    reload();
                                    done(true, copied.message);
                                    return;
                                }
                                done(false, copied.message || L.request_failed);
                            }, function () { done(false, L.request_failed); });
                        }
                    };
                }

                // A presentation's Slides tab asks for one slide's pictures
                // at a time through this door, with the same view rights.
                if (response.office && (response.office.kind === 'pptx')) {
                    options = {
                        slidePictures: function (n, done, stamp) {
                            api({ type: 'explorer_office_preview', id: fileId, slide: n, stamp: stamp || '' }, function (answer) {
                                done((answer && answer.status === 'success') ? answer : null);
                            }, function () { done(null); });
                        },
                        // A presentation the canvas saved plays as the
                        // canvas says; any other has no play options.
                        present: response.canvas_present || null,
                        // Edit in Artifact Canvas, for whoever may add a
                        // file to the presentation's folder.
                        editCanvas: (response.canvas && window.pgImageEditor) ? function () {
                            openDesignCanvas(response.canvas);
                        } : null
                    };
                }

                var view = window.pgOfficeView.render(box, response.office, OFFICE_STRINGS, options);

                if (editing && fileEdit && fileEdit.file && (fileEdit.file.id === fileId)) {
                    fileEdit.office = view;
                }

                if (again) {
                    again.scroll.forEach(function (place) {
                        var node = box.querySelector(place.selector);
                        if (node) { node.scrollTop = place.top; node.scrollLeft = place.left; }
                    });
                }
            });
        }, function () {
            // A failed request says so in the box instead of loading on.
            if (box.isConnected) { refused(L.request_failed); }
        });
    }

    // A canvas of two scenes or more drawn in host as the Slides view
    // (pgOfficeView.renderCanvas()) from the document its door answered, in
    // place of its picture while still() holds; the picture comes back when
    // the scenes cannot be drawn. edit, for whoever may edit the file, opens
    // it in the Artifact Canvas through the editor's own open.
    function loadCanvasSlides(host, doc, edit, still) {

        loadAssets('office_view', function () {

            if (!host || !host.isConnected || !still() || !window.pgOfficeView || !window.pgOfficeView.renderCanvas) { return; }

            var picture = host.innerHTML;
            var box = document.createElement('div');

            box.className = 'office-view';
            host.innerHTML = '';
            host.appendChild(box);

            window.pgOfficeView.renderCanvas(box, doc, OFFICE_STRINGS, { editCanvas: edit }).then(function (drawn) {
                if (!drawn && box.isConnected && still()) { host.innerHTML = picture; }
            });
        });
    }

    // Where a workbook or a document stands in its box (the open sheet, how
    // far its grid or page is scrolled), for loadOfficePreview() to draw the
    // file read again after a save at the same place.
    function officePlace(box, view) {

        return {
            sheet: (view && (typeof view.sheet === 'function')) ? view.sheet() : -1,
            scroll: ['.office-pane', '.office-doc'].map(function (selector) {
                var node = box.querySelector(selector);
                return { selector: selector, top: node ? node.scrollTop : 0, left: node ? node.scrollLeft : 0 };
            })
        };
    }

    // false: not asked for yet; an array: being fetched, these are waiting;
    // true: on the page.
    var assetsLoaded = {};

    function loadAssets(bundle, done) {

        if (assetsLoaded[bundle] === true) { done(); return; }

        if (Array.isArray(assetsLoaded[bundle])) { assetsLoaded[bundle].push(done); return; }

        assetsLoaded[bundle] = [done];

        var holder = document.createElement('div');
        holder.innerHTML = assetBundles[bundle] || '';

        var nodes = Array.prototype.slice.call(holder.querySelectorAll('link, script'));

        (function step() {

            var node = nodes.shift();

            if (!node) {
                var waiting = assetsLoaded[bundle];
                assetsLoaded[bundle] = true;
                waiting.forEach(function (callback) { callback(); });
                return;
            }

            if (node.tagName === 'LINK') {
                var link = document.createElement('link');
                link.rel = 'stylesheet';
                link.href = node.getAttribute('href');
                document.head.appendChild(link);
                step();
                return;
            }

            var script = document.createElement('script');

            if (node.getAttribute('src')) {
                script.src = node.getAttribute('src');
                script.onload = step;
                // A file that fails to arrive must not hold the rest hostage:
                // the tool's own availability check says what is missing.
                script.onerror = step;
                document.head.appendChild(script);
            } else {
                script.textContent = node.textContent;
                document.head.appendChild(script);
                step();
            }
        })();
    }

    // ── The file window ─────────────────────────────────────────────────
    //
    // What the old Edit File screen was, without leaving the screen. The server hands
    // over the file's details and, for a text format, its text; the window
    // shows the media or opens the code editor, lets the four fields be
    // changed, and sends everything back in one request. The tools along the
    // bottom are the actions the file's kind allows.

    var PREVIEW_VIDEO_TYPES = ['mp4', 'webm', 'mov', 'ogg', 'ogv', 'm4v'];
    var CANVAS_VIDEO_TYPES = <?php echo encode_json(pg_image_editor_clip_types()); ?>;
    var PREVIEW_AUDIO_TYPES = ['mp3', 'wav', 'wma', 'aac', 'oga', 'm4a', 'flac', 'opus'];

    // What the server's image engine can turn: the same list explorer_rotate
    // checks, so the button is never offered for a file the request refuses.
    var ROTATABLE_TYPES = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'tif', 'webp'];

    var fileEditModal = null;
    var fileEdit = null;

    // Bootstrap drops a show() that arrives while the window is still fading
    // out, so a file opened within a blink of closing the last one would be
    // rendered and never shown -- and then wiped by the fade's own clean-up.
    // The fade is tracked, and a show that lands inside it waits for its end.
    var fileEditHiding = false;
    var fileEditPending = false;
    var fileEditHead = null;

    function fileEditKind(file) {
        if (file.is_image) { return 'image'; }
        if (file.type === 'pdf') { return 'pdf'; }
        if (PREVIEW_VIDEO_TYPES.indexOf(file.type) !== -1) { return 'video'; }
        if (PREVIEW_AUDIO_TYPES.indexOf(file.type) !== -1) { return 'audio'; }
        if (isOfficeType(file.type)) { return 'office'; }
        if (file.viewable) { return 'text'; }
        return 'other';
    }

    function openFileEditor(item) {

        if ((!item) || (item.kind !== 'file') || item.backup || item.short_link) { return; }

        // Nothing to change on a file you may only look at; the file itself
        // is still one click away.
        if (!item.can_edit) { if (!sayAddressRefused(item)) { window.open(item.url, '_blank'); } return; }

        fetchFileEditor(item.id, item);
    }

    // Reads the file and opens the window on it. item: the listing's row,
    // or null for a file the listing does not hold (the window then stands
    // on the file's own row). A file this person may not edit is refused by
    // the server, and its sentence is the toast.
    function fetchFileEditor(id, item) {

        api({ type: 'explorer_file_get', id: id }, function (response) {

            if (response.status !== 'success') { toast(response.message || L.request_failed, false); return; }

            var file = response.file;
            var kind = fileEditKind(file);

            item = item || file;

            // The code editor is fetched only for a text file, and the window
            // waits for it: an empty box that fills in a moment later reads
            // as the file having nothing in it. A facade or an engine that
            // does not arrive leaves the plain text box.
            if ((kind === 'text') && (file.content !== null) && (typeof window.pgCodeEditorUse === 'function')) {
                window.pgCodeEditorUse(function () {
                    var show = function () { showFileEditor(item, file, kind); };
                    if (typeof PgCodeEditor === 'undefined') { show(); return; }
                    PgCodeEditor.load().then(show, show);
                });
            } else {
                showFileEditor(item, file, kind);
            }
        });
    }

    function filePreviewHtml(file, kind) {

        if (!file.on_disk) {
            return '<div class="text-center empty-note"><span class="bi bi-file-earmark-x file-edit-glyph d-block"></span>' + esc(L.file_not_on_disk) + '</div>';
        }

        switch (kind) {
            case 'image':
                return '<img src="' + esc(imageUrl(file)) + '" alt="" draggable="false" />';
            case 'video':
                return '<video controls preload="metadata" src="' + esc(file.url) + '"></video>';
            case 'audio':
                return '<audio controls preload="metadata" src="' + esc(file.url) + '"></audio>';
            case 'pdf':
                return '<iframe loading="lazy" src="' + esc(file.url) + '" title="' + esc(file.name) + '"></iframe>';
            case 'office':
                // Filled by loadOfficePreview() once the window stands.
                return '<div class="office-view" id="file_edit_office"></div>';
            case 'text':
                // The editor is the preview.
                return '';
        }

        return '<span class="bi ' + (FILETYPE_ICONS[file.type] || 'bi-file-earmark') + ' file-edit-glyph"></span>';
    }

    // The kind's own controls in the head's slot: Edit in Artifact Canvas
    // and a quarter turn. Null when the kind has none.
    function fileEditSlot(file, kind) {

        var html = '';

        // A video or PDF the image editor saved opens again as its project;
        // any other MP4 or WebM as a new canvas holding it.
        if (((kind === 'image') && file.on_disk && (file.type !== 'svg')) || ((kind === 'pdf') && file.on_disk && !!file.editor_project) ||
            ((kind === 'video') && file.on_disk && (CANVAS_VIDEO_TYPES.indexOf(file.type) !== -1))) {
            html += '<button type="button" class="pg-button pg-button-ghost pg-button-sm" data-file-tool="image_editor">' +
                menuIcon(L.image_editor_icon, '') + '<span class="pg-btn-label">' + esc(L.image_editor) + '</span></button>';
        }

        // A quarter turn to the right, with no editor to open: a photo that
        // came off a phone lying on its side is the whole reason. The glyph
        // alone -- the word is in the tooltip and for screen readers.
        if ((kind === 'image') && file.on_disk && (ROTATABLE_TYPES.indexOf(file.type) !== -1)) {
            html += '<button type="button" class="pg-icon-button" data-file-tool="rotate" title="' + esc(L.rotate_right) + '" aria-label="' + esc(L.rotate_right) + '">' +
                '<span class="bi bi-arrow-clockwise" aria-hidden="true"></span></button>';
        }

        // A design file's own editor, as Edit Design File offered it: Edit
        // Theme or Edit CSS, Edit JavaScript, Edit JSON and the like. It
        // leaves the page, and send_to brings the person back here.
        if (file.design_tools && file.design_tools.editor) {
            html += '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-file-tool="design_editor">' +
                '<span class="bi bi-pencil" aria-hidden="true"></span><span class="pg-btn-label">' + esc(file.design_tools.editor.label) + '</span></button>';
        }

        if (!html) { return null; }

        var slot = document.createElement('span');

        slot.className = 'pg-doc-head-slot-items';
        slot.innerHTML = html;

        // The slot moves into the head's menu on a phone; its listener
        // goes with it.
        slot.addEventListener('click', function (event) {
            var button = event.target.closest('[data-file-tool]');
            if (button) { runFileTool(button.getAttribute('data-file-tool'), button); }
        });

        return slot;
    }

    // The tile's tone by what the file is: a Word file blue, a workbook
    // teal, a presentation amber, a picture or a video the canvas's rose.
    function fileEditTone(file, kind) {

        if (['doc', 'docx', 'odt', 'rtf'].indexOf(file.type) !== -1) { return 'blue'; }
        if (['xls', 'xlsx', 'ods', 'csv', 'tsv'].indexOf(file.type) !== -1) { return 'teal'; }
        if (['ppt', 'pptx', 'odp'].indexOf(file.type) !== -1) { return 'amber'; }
        if ((kind === 'image') || (kind === 'video') || (kind === 'pdf')) { return 'rose'; }
        if (kind === 'audio') { return 'violet'; }

        return 'gray';
    }

    // The window's head (pgDocHead): the kind's tile, the name renamed in
    // place (sent with Save, never saved by itself), the size, the state,
    // Undo and Redo of a workbook or a document typed in the window, the
    // slot, Save, the menu and Close. Drawn again with Undo and Redo once
    // the Office view says it has a list of changes.
    function drawFileEditHead(withUndo) {

        if (fileEditHead) { fileEditHead.destroy(); fileEditHead = null; }

        var host = document.getElementById('file_edit_head');

        if (!fileEdit || !window.pgDocHead || !host) { return; }

        var file = fileEdit.file;
        var own = [];

        // A drawing becomes a picture here: the file is drawn onto a canvas
        // at its own size and saved beside itself.
        if ((file.type === 'svg') && file.on_disk) {
            ['png', 'jpg', 'webp'].forEach(function (type) {
                own.push({ icon: 'bi-file-earmark-image', label: fmt(L.save_copy_as, [type.toUpperCase()]), onClick: function () { rasterizeSvg(file, type); } });
            });
        }

        function office(step) {
            if (fileEdit && fileEdit.office && (typeof fileEdit.office[step] === 'function')) { fileEdit.office[step](); }
        }

        fileEditHead = window.pgDocHead.build({
            kind: { icon: FILETYPE_ICONS[file.type] || 'bi-file-earmark', tone: fileEditTone(file, fileEdit.kind), label: itemTypeLabel(file) },
            name: document.getElementById('file_edit_name').value,
            rename: function (name) {
                document.getElementById('file_edit_name').value = name;
                refreshFileEditState();
            },
            meta: file.size_label || '',
            undo: withUndo ? { onUndo: function () { office('undo'); }, onRedo: function () { office('redo'); }, canUndo: false, canRedo: false } : null,
            slot: fileEditSlot(file, fileEdit.kind),
            main: { icon: 'bi-check2', gate: true, onClick: function () { saveFileEditor(); } },
            menu: {
                open: { label: L.open_in_new_tab, onClick: function () { runFileTool('open'); } },
                download: { label: L.download, onClick: function () { runFileTool('download'); } },
                own: own
            },
            close: { onClick: function () { requestCloseFileEditor(); } }
        });

        host.appendChild(fileEditHead.root);
        refreshFileEditState();
    }

    // The head's state and Save after anything that may have changed what
    // a save would send: "Unsaved changes" and Save at full strength while
    // it differs from what was opened. A failed save keeps its words until
    // the next change.
    function refreshFileEditState() {

        if (!fileEditHead || !fileEdit) { return; }

        var dirty = fileEditDirty();

        fileEditHead.setMain({ dirty: dirty });

        if (fileEdit.saving) { return; }

        if (fileEdit.failed && dirty) {
            var snapshot = fileEditSnapshot();
            if (snapshot === fileEdit.failed) { return; }
        }

        fileEdit.failed = null;
        fileEditHead.setState(dirty ? 'unsaved' : null);
    }

    // The line under the fields: kind, size, pixels, when and by whom. Drawn
    // again after anything that changes the file behind the window.
    function renderFileEditFacts(file) {

        var facts = [];

        facts.push('<span>' + esc(itemTypeLabel(file)) + '</span>');
        facts.push('<span>' + esc(file.size_label || '') + '</span>');

        if (file.is_image && (file.image_width > 0)) {
            facts.push('<span>' + file.image_width + ' × ' + file.image_height + ' px</span>');
        }

        // The WebP copy sent at the same address to a browser that asks.
        if (file.webp_copy) {
            facts.push('<span>' + esc(fmt(L.webp_copy_fact, [file.webp_copy.size_label, file.webp_copy.saving])) + '</span>');
        }

        if (file.modified) {
            facts.push('<span>' + file.modified + modifiedByHtml(file) + '</span>');
        }

        var refused = itemAddressRefused(file);

        document.getElementById('file_edit_facts').innerHTML = facts.join('') +
            (refused ? '<div class="mt-2" data-role="address-refused">' + esc(refused) + '</div>' : '');
    }

    // A quarter turn to the right, done on the server and shown back here.
    //
    // The window stays open with the fields as they were: a turn is not an
    // edit of the name or the description, so nothing typed so far is lost
    // and nothing is saved on the operator's behalf. Only what the turn
    // changed -- the pixels, the size, the edges -- is refreshed.
    function rotateFileRight(button) {

        if (!fileEdit || !fileEdit.file || fileEdit.rotating) { return; }

        var file = fileEdit.file;

        fileEdit.rotating = true;

        if (button) {
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>';
        }

        function settle() {

            if (fileEdit) { fileEdit.rotating = false; }

            if (button) {
                button.disabled = false;
                button.innerHTML = '<span class="bi bi-arrow-clockwise"></span>';
            }
        }

        api({ type: 'explorer_rotate', id: file.id }, function (response) {

            settle();

            if (response.status !== 'success') { toast(response.message || L.request_failed, false); return; }

            // Still the same window on the same file, unless it was closed
            // or swapped while the server was turning the picture.
            if (!fileEdit || !fileEdit.file || (fileEdit.file.id !== file.id)) { reload(); return; }

            // The fresh row over the old one, keeping what the listing does
            // not carry (whether it is on disk, the editor's fields).
            // The turned picture has new bytes: its WebP copy is made again
            // on the next visit, so the old one's size no longer holds.
            file.webp_copy = null;

            if (response.file) {
                Object.keys(response.file).forEach(function (key) { file[key] = response.file[key]; });
            }

            // A new stamp, or every <img> with this address keeps showing
            // the picture the way it was.
            imageVersions[file.id] = Date.now();

            var preview = document.getElementById('file_edit_preview');
            if (preview) { preview.innerHTML = filePreviewHtml(file, 'image'); }

            renderFileEditFacts(file);

            if (response.message) { toast(response.message, true); }
            reload();
        }, function () {
            settle();
            toast(L.request_failed, false);
        });
    }

    function disposeFileEditor() {

        if (fileEditHead) { fileEditHead.destroy(); fileEditHead = null; }

        if (fileEdit && fileEdit.editor) {
            try { fileEdit.editor.destroy(); } catch (e) { }
            if (fileEdit.host && fileEdit.host.parentNode) { fileEdit.host.parentNode.removeChild(fileEdit.host); }
            if (window.pgCodeEditors) { delete window.pgCodeEditors.file_edit_code; }
        }

        var preview = document.getElementById('file_edit_preview');

        // Media left in a hidden window keeps playing, or keeps a decoder
        // open; the next open builds its own.
        preview.innerHTML = '';

        fileEdit = null;
    }

    function showFileEditor(item, file, kind) {

        disposeFileEditor();

        fileEdit = { item: item, file: file, kind: kind, editor: null, host: null, baseline: null, office: null, headUndo: false, saving: false, failed: null };

        document.getElementById('file_edit_preview').innerHTML = filePreviewHtml(file, kind);

        // A canvas of two scenes or more: its scenes as Slides in place of
        // the picture, which stays while they are drawn or if they cannot be.
        if ((kind === 'image') && file.canvas_doc && window.pgImageEditor) {
            loadCanvasSlides(document.getElementById('file_edit_preview'), file.canvas_doc, function () {
                var editing = fileEdit && fileEdit.item;
                if (editing) { openImageEditorFor(editing); }
            }, function () {
                return !!(fileEdit && (fileEdit.file === file));
            });
        }

        // A workbook's grid or a document's page takes the room: the file's
        // fields wait folded under "File details".
        document.getElementById('file_edit_details').open = !document.getElementById('file_edit_office');

        // A workbook's cells and a document's paragraphs may be changed in
        // the window; the server decides which, and for whom.
        if ((kind === 'office') && file.on_disk) {
            loadOfficePreview(document.getElementById('file_edit_office'), file.id, true);
        }

        var editorWrap = document.getElementById('file_edit_editor_wrap');
        var note = document.getElementById('file_edit_editor_note');
        var textarea = document.getElementById('file_edit_code');

        editorWrap.classList.toggle('d-none', kind !== 'text');
        note.textContent = '';
        textarea.value = '';

        if (kind === 'text') {

            if (!file.on_disk) {
                note.textContent = L.file_not_on_disk;
            } else if (file.content_too_large) {
                note.textContent = fmt(L.file_too_large_to_edit, [file.editor_max_label]);
            } else if (file.content_not_utf8) {
                note.textContent = L.file_not_utf8;
            } else if ((typeof PgCodeEditor === 'undefined') || !PgCodeEditor.isLoaded()) {
                // The editor did not arrive; the text is still there to read
                // and change in the plain box.
                textarea.classList.remove('d-none');
                textarea.rows = 18;
                textarea.className = 'form-control font-monospace';
                textarea.value = file.content || '';
                textarea.readOnly = !file.editable;
                textarea.setAttribute('aria-label', L.file_content);
            } else {
                // The editor is built in place, in the window's own box;
                // the text goes back through getValue() when the file is
                // saved, so the textarea stays empty.
                var language = file.editor_language || 'text';
                fileEdit.host = document.createElement('div');
                fileEdit.host.className = 'pg-code-editor';
                textarea.parentNode.insertBefore(fileEdit.host, textarea.nextSibling);
                fileEdit.editor = PgCodeEditor.create(fileEdit.host, {
                    language: (language === 'text') ? 'html' : language,
                    value: file.content || '',
                    readOnly: !file.editable,
                    lint: file.editable && (language !== 'text'),
                    theme: (document.documentElement.getAttribute('data-bs-theme') === 'dark') ? 'dark' : 'light',
                    labels: { syntaxError: L.syntax_error },
                    keys: [{ key: 'Mod-s', run: function () { saveFileEditor(); return true; } }],
                    onChange: function () { refreshFileEditState(); },
                    // The editor's content is what a screen reader lands on;
                    // the note under it says how Tab leaves the code, or that
                    // the file is read-only.
                    extensions: window.PgCM.view.EditorView.contentAttributes.of({ 'aria-label': L.file_content, 'aria-describedby': 'file_edit_editor_note' })
                });

                // The panel's colour scheme switch reaches the editors it
                // finds here (backend.src.js).
                window.pgCodeEditors = window.pgCodeEditors || {};
                window.pgCodeEditors.file_edit_code = fileEdit.editor;

                if (!file.editable) {
                    note.textContent = L.file_read_only;
                } else {
                    // Tab indents here and focus starts in the code, so the
                    // way out (Ctrl+M, bound in the facade) is spelled out.
                    var platform = (navigator.userAgentData && navigator.userAgentData.platform) || navigator.platform || navigator.userAgent || '';
                    note.textContent = L.tab_hint.replace('{var}', /mac|iphone|ipad|ipod/i.test(platform) ? 'Shift+Alt+M' : 'Ctrl+M');
                }
            }
        }

        document.getElementById('file_edit_name').value = file.name;
        document.getElementById('file_edit_description').value = file.description || '';
        document.getElementById('file_edit_design').checked = !!file.design;
        document.getElementById('file_edit_error').classList.add('d-none');

        // The Theme switch of a design CSS file; a system theme's is on and
        // cannot be turned off.
        var themeTool = fileEditTheme(file);
        var themeBox = document.getElementById('file_edit_theme');

        document.getElementById('file_edit_theme_wrap').classList.toggle('d-none', !themeTool);
        themeBox.checked = !!(themeTool && themeTool.checked);
        themeBox.disabled = !!(themeTool && themeTool.locked);

        // "Convert this SVG…" for an SVG on the disk, off each time the
        // window opens: PNG, a copy beside the SVG.
        document.getElementById('file_edit_svg_convert_wrap').classList.toggle('d-none', !((file.type === 'svg') && file.on_disk));
        document.getElementById('file_edit_svg_convert').checked = false;
        document.getElementById('file_edit_svg_convert_options').classList.add('d-none');
        document.getElementById('file_edit_svg_convert_format').value = 'png';
        document.getElementById('file_edit_svg_convert_copy').checked = true;

        drawFileEditHead(false);
        renderFileEditFacts(file);

        loadFolderOptionsInto(document.getElementById('file_edit_folder'), file.folder_id, function () {
            // The baseline is taken once the folder list is in, so the select
            // settling on its value does not read as a change.
            if (fileEdit) { fileEdit.baseline = fileEditSnapshot(); }
            refreshFileEditState();
        });

        var modalElement = document.getElementById('file_edit_modal');

        if (!fileEditModal) {

            // Only the buttons close it: a click beside the window while
            // halfway through an edit must not throw the edit away.
            fileEditModal = pgUI.dialog.get(modalElement, { backdrop: 'static', keyboard: false });

            pgUI.dialog.on(modalElement, 'shown', function () {
                if (fileEdit && fileEdit.editor && fileEdit.file.editable) { fileEdit.editor.focus(); return; }

                // A workbook or a document takes focus itself: left to the
                // dialog, it went to the bar's first field (the find box, the
                // Size select), and the first key typed changed the size.
                var office = (fileEdit && (fileEdit.kind === 'office')) ? document.getElementById('file_edit_office') : null;

                if (office) {
                    office.tabIndex = -1;
                    office.focus({ preventScroll: true });
                }
            });

            pgUI.dialog.on(modalElement, 'hide', function () { fileEditHiding = true; });

            pgUI.dialog.on(modalElement, 'hidden', function () {

                fileEditHiding = false;

                // A file was opened while this one was fading out: it is
                // rendered and waiting, so this is its cue rather than the
                // moment to clear the window.
                if (fileEditPending) {
                    fileEditPending = false;
                    fileEditModal.show();
                    return;
                }

                disposeFileEditor();
            });
        }

        if (pgUI.dialog.isOpen(modalElement)) { return; }

        if (fileEditHiding) { fileEditPending = true; return; }

        fileEditModal.show();
    }

    // What the window would send, as one string: comparing two of these is
    // how "has anything changed" is answered.
    function fileEditSnapshot() {

        if (!fileEdit) { return ''; }

        return JSON.stringify({
            name: document.getElementById('file_edit_name').value,
            folder: document.getElementById('file_edit_folder').value,
            description: document.getElementById('file_edit_description').value,
            design: document.getElementById('file_edit_design').checked,
            theme: document.getElementById('file_edit_theme').checked,
            content: fileEdit.editor ? fileEdit.editor.getValue() : document.getElementById('file_edit_code').value,
            office: (fileEdit.office && fileEdit.office.count()) ? fileEdit.office.edits() : [],
            svg_convert: svgConvertChoice(fileEdit.file)
        });
    }

    // The Theme switch the window draws for this file, or null.
    function fileEditTheme(file) {
        return (file && file.design_tools && file.design_tools.theme) ? file.design_tools.theme : null;
    }

    // What "Convert this SVG…" asks of the next save: the format (png, jpeg
    // or webp) and whether the picture is a copy, or null while it is off.
    function svgConvertChoice(file) {

        if (!file || (file.type !== 'svg') || !file.on_disk || !document.getElementById('file_edit_svg_convert').checked) { return null; }

        return {
            format: document.getElementById('file_edit_svg_convert_format').value,
            copy: document.getElementById('file_edit_svg_convert_copy').checked
        };
    }

    // The switch opens its two controls.
    document.getElementById('file_edit_svg_convert').addEventListener('change', function () {
        document.getElementById('file_edit_svg_convert_options').classList.toggle('d-none', !this.checked);
    });

    // The SVG drawn onto a canvas for Save, at its own size (the size the
    // row remembers, or a square), at most 4096 px on its longest side; a
    // JPEG gets white behind it, having no transparency to keep. done gets
    // the picture as a data URL; fail is called when the drawing does not
    // load or the canvas cannot export.
    function drawSvgForSave(file, format, done, fail) {

        var picture = new Image();

        picture.onload = function () {

            var width = picture.naturalWidth || file.image_width || 1024;
            var height = picture.naturalHeight || file.image_height || width;
            var longest = Math.max(width, height);

            if (longest > 4096) { width = Math.round(width * 4096 / longest); height = Math.round(height * 4096 / longest); }

            var canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = height;

            var context = canvas.getContext('2d');

            if (format === 'jpeg') { context.fillStyle = '#ffffff'; context.fillRect(0, 0, width, height); }

            context.drawImage(picture, 0, 0, width, height);

            var data;

            try { data = canvas.toDataURL({ png: 'image/png', jpeg: 'image/jpeg', webp: 'image/webp' }[format] || 'image/png', 0.92); } catch (e) { fail(); return; }

            done(data);
        };

        picture.onerror = function () { fail(); };
        picture.src = imageUrl(file);
    }

    function fileEditDirty() {
        return !!(fileEdit && (fileEdit.baseline !== null) && (fileEditSnapshot() !== fileEdit.baseline));
    }

    // Close asks this. With nothing changed the window simply closes; with
    // something changed the close question asks (file_close_modal): Save
    // and close, Close without saving, or Cancel to go back to the file.
    var fileCloseModal = null;

    function requestCloseFileEditor() {

        if (!fileEditDirty()) { hideModal(fileEditModal, 'file_edit_modal'); return; }

        var element = document.getElementById('file_close_modal');

        // A save still on its way answers first; asking now would offer a
        // second one.
        if (fileEdit.saving || !element) { return; }

        if (!fileCloseModal) {
            fileCloseModal = pgUI.dialog.get(element, { backdrop: 'static', keyboard: true });

            pgUI.dialog.on(element, 'shown', function () { document.getElementById('file_close_save').focus(); });

            // Each answer acts once the question has closed, the file window
            // being the dialog under it (ui/dialog-result-after-close.md).
            document.getElementById('file_close_discard').addEventListener('click', function () {
                pgUI.dialog.hide(element).then(function () { hideModal(fileEditModal, 'file_edit_modal'); });
            });

            document.getElementById('file_close_save').addEventListener('click', function () {
                pgUI.dialog.hide(element).then(function () {
                    if (!fileEdit || fileEdit.saving) { return; }

                    // Closed only once the save answered; a refused save
                    // keeps the window and says why in it.
                    saveFileEditor(function () { hideModal(fileEditModal, 'file_edit_modal'); });
                });
            });
        }

        // A tip left shown takes the first Escape (Bootstrap's capture
        // handler hides it and stops the key), so Escape would not answer
        // Cancel. An item's popover is left so when the list is redrawn
        // under the pointer (a save reloads it): its row is gone and it
        // never hides. A tip no longer in the page lets the key through.
        document.querySelectorAll('.popover.show, .tooltip.show').forEach(function (tip) { tip.remove(); });

        document.getElementById('file_close_title').textContent = fmt(L.changes_not_saved, [document.getElementById('file_edit_name').value || fileEdit.file.name]);
        fileCloseModal.show();
    }

    // closed: given by the close question's Save and close, called once
    // the save succeeded instead of keeping the window open.
    // redirect: the answer of the question a new name asks, left out until
    // it was asked.
    function saveFileEditor(closed, redirect) {

        if (!fileEdit) { return; }

        var file = fileEdit.file;
        var typed = document.getElementById('file_edit_name').value.trim();

        if ((redirect === undefined) && (typed !== '') && (typed !== file.name)) {
            var asking = fileEdit;

            askFileRename(file.id, file.name, typed, function (answer) {
                if ((fileEdit === asking) && !fileEdit.saving) { saveFileEditor(closed, answer); }
            }, function () {});
            return;
        }

        var error = document.getElementById('file_edit_error');
        var head = fileEditHead;

        var payload = {
            type: 'explorer_file_save',
            id: file.id,
            name: document.getElementById('file_edit_name').value,
            folder_id: parseInt(document.getElementById('file_edit_folder').value, 10) || file.folder_id,
            description: document.getElementById('file_edit_description').value,
            design: document.getElementById('file_edit_design').checked ? '1' : '0',
            name_redirect: redirect ? '1' : '0'
        };

        // The fields as the window was opened: one nobody moved keeps what
        // the file has now, so a colleague's rename or move stays.
        var opened = fileEdit.baseline ? JSON.parse(fileEdit.baseline) : null;

        if (opened) {
            payload.name_was = opened.name;
            payload.folder_id_was = parseInt(opened.folder, 10) || file.folder_id;
            payload.description_was = opened.description;
            payload.design_was = opened.design ? '1' : '0';
        }

        // What goes out: anything typed until the answer is not saved yet.
        var sent = JSON.parse(fileEditSnapshot());

        // The Theme switch goes only where it can be changed: a system
        // theme's stays as the theme designer keeps it.
        var themeTool = fileEditTheme(file);

        if (themeTool && !themeTool.locked) {
            payload.theme = document.getElementById('file_edit_theme').checked ? '1' : '0';
        }

        // Text goes back only when the editor was allowed to change it; a
        // window on a picture, on a file too large to show or on text that
        // is not UTF-8 (shown as nothing) sends none. An SVG is a text
        // format the window shows as a picture: its empty text box would
        // empty the file.
        if ((fileEdit.kind === 'text') && file.editable && file.on_disk && !file.content_too_large && !file.content_not_utf8) {
            payload.content = fileEdit.editor ? fileEdit.editor.getValue() : document.getElementById('file_edit_code').value;

            // What the text was read from: a file changed since then (the
            // code editor in another tab) is refused, not written over.
            if (file.content_digest) { payload.content_digest = file.content_digest; }
        }

        // The cells changed in a workbook, or the paragraphs in a document,
        // with the version that was opened: the server writes them only into
        // that version.
        if (fileEdit.office && fileEdit.office.count()) {
            payload[(fileEdit.office.kind === 'docx') ? 'paragraphs' : 'cells'] = fileEdit.office.edits();
            payload.office_version = fileEdit.office.version;

            // No typing into a sheet or page the saved file is about to
            // take the place of.
            fileEdit.office.hold(true);
        }

        error.classList.add('d-none');
        fileEdit.saving = true;

        if (head) { head.setMain({ disabled: true }); head.setState('saving'); }

        // The head's state after a refusal: "Could not save", the reason
        // as its tooltip, until the next change.
        function failed(message) {
            if (fileEdit) {
                fileEdit.saving = false;
                fileEdit.failed = fileEditSnapshot();
                if (fileEdit.office) { fileEdit.office.hold(false); }
            }
            if (head) { head.setMain({ disabled: false }); head.setState('failed', { reason: message }); }
            error.textContent = message;
            error.classList.remove('d-none');
        }

        // "Convert this SVG…" switched on: the drawing is drawn first, and
        // the picture goes with the save.
        var convert = svgConvertChoice(file);

        if (convert) {
            drawSvgForSave(file, convert.format, function (data) {
                payload.svg_convert_data = data;
                payload.svg_convert_create_copy = convert.copy ? '1' : '';
                send();
            }, function () {
                failed(L.svg_convert_failed);
            });
        } else {
            send();
        }

        function send() {
            api(payload, function (response) {

                // The file as it now is: after a refusal for a change made
                // elsewhere a second Save writes over it knowingly, and after
                // a save the next one is checked against the text written.
                if (response && response.content_digest) { file.content_digest = response.content_digest; }

                if (response.status !== 'success') {
                    failed(response.message || L.request_failed);

                    // Under a sheet or the code editor the message sits below the
                    // fold of the window's body; it is brought up where it is read.
                    if (error.scrollIntoView) { error.scrollIntoView({ block: 'nearest' }); }
                    return;
                }

                // A drawing converted with this save: the window turns to the
                // picture, the copy or the SVG made into it, as Edit File did.
                if (payload.svg_convert_data !== undefined) {
                    toast(response.message, true);
                    toastRenameLinks(response);
                    reload();

                    if (!fileEdit || (fileEdit.file !== file)) { return; }

                    // Off at once, so a second Save before the window turns
                    // does not convert again.
                    document.getElementById('file_edit_svg_convert').checked = false;
                    document.getElementById('file_edit_svg_convert_options').classList.add('d-none');

                    fileEdit.saving = false;
                    fileEdit.baseline = fileEditSnapshot();

                    if (typeof closed === 'function') { closed(); return; }

                    if (head) { head.setMain({ disabled: false, dirty: false }); head.setState('saved', { time: Date.now() }); }

                    var next = response.created || response.file;
                    if (next) { fetchFileEditor(next.id, next); }
                    return;
                }

                // A drawing edited as text is a different picture now, under the
                // same address.
                if ((file.type === 'svg') && (payload.content !== undefined)) { imageVersions[file.id] = Date.now(); }

                // A file name is its address, so a name the server had to change
                // (letters an address cannot carry) is said, as a rename says it.
                if (response.file && response.file.name && (response.file.name !== payload.name.trim())) {
                    toast(fmt(L.renamed_as, [response.file.name]), true, null, { tone: 'warning' });
                } else {
                    toast(response.message || fmt(L.saved_named, [payload.name]), true);
                }
                toastRenameLinks(response);

                // The list behind shows the saved name, size and time.
                reload();

                // Save only saves: the window stays open on the saved file, Close
                // closes it. A window closed or swapped while the server wrote
                // is left alone.
                if (!fileEdit || (fileEdit.file !== file)) { return; }

                keepFileEditorOpen(file, response.file, sent, (payload.cells || payload.paragraphs) ? officePlace(document.getElementById('file_edit_office'), fileEdit.office) : null);
                fileEdit.saving = false;

                // Typed while the server wrote: not in the file, so the
                // window stays and says it is unsaved.
                if (fileEditDirty()) {
                    if (head) { head.setMain({ disabled: false }); }
                    refreshFileEditState();
                    return;
                }

                if (typeof closed === 'function') { closed(); return; }

                if (head) { head.setMain({ disabled: false, dirty: false }); head.setState('saved', { time: Date.now() }); }
            }, function () {
                failed(L.request_failed);
            });
        }
    }

    // The window after a save, still open on the file: the saved row over
    // the old one (name, folder, size, time), keeping what the listing does
    // not carry (the text, whether it is on disk), as a turn keeps it. A
    // workbook or a document is read again, at the place it was left: the
    // changes are in the file now, and the next save is checked against the
    // version just written. sent: the fields as they went out
    // (fileEditSnapshot()); one changed since keeps what was typed and stays
    // unsaved, any other shows what the file has now.
    function keepFileEditorOpen(file, saved, sent, place) {

        if (saved) {
            Object.keys(saved).forEach(function (key) { file[key] = saved[key]; });
        }

        var name = document.getElementById('file_edit_name');
        var folder = document.getElementById('file_edit_folder');
        var description = document.getElementById('file_edit_description');
        var design = document.getElementById('file_edit_design');

        if (name.value === sent.name) {
            name.value = sent.name = file.name;
            if (fileEditHead) { fileEditHead.setName(file.name); }
        }

        // A folder the list lacks was made since the window opened.
        if (folder.value === sent.folder) {
            if (!folder.querySelector('option[value="' + Number(file.folder_id) + '"]')) {
                folder.add(new Option(file.folder_name || '', file.folder_id));
            }

            folder.value = String(file.folder_id);
            sent.folder = folder.value;
        }

        if (description.value === sent.description) {
            description.value = file.description || '';
            sent.description = description.value;
        }

        if (design.checked === sent.design) {
            design.checked = sent.design = !!file.design;
        }

        if (fileEditHead) { fileEditHead.setMeta(file.size_label || ''); }
        renderFileEditFacts(file);

        if (place) {
            fileEdit.office = null;
            loadOfficePreview(document.getElementById('file_edit_office'), file.id, true, place);
        }

        // The file now holds what was sent.
        sent.office = [];
        fileEdit.baseline = JSON.stringify(sent);
    }

    // An SVG drawn onto a canvas and saved beside itself as a picture.
    //
    // The endpoint is the image editor's: it takes a data URL and a type and
    // writes a copy next to the source, which is exactly this. A drawing
    // with no size of its own gets the size the row remembers, or a sensible
    // square; a JPG gets white behind it, since it has no transparency to
    // keep.
    //
    // Every run writes a new file, and the head's menu rows are no form
    // buttons the window's double-submit guard sees: one conversion at a
    // time, a press while one runs does nothing.
    var rasterizing = false;

    function rasterizeSvg(file, type) {

        if (rasterizing) { return; }

        function setBusy(busy) {
            rasterizing = busy;
        }

        function settle() { setBusy(false); }

        setBusy(true);

        var picture = new Image();

        picture.onload = function () {

            var width = picture.naturalWidth || file.image_width || 1024;
            var height = picture.naturalHeight || file.image_height || 1024;
            var longest = Math.max(width, height);

            if (longest > 4096) { width = Math.round(width * 4096 / longest); height = Math.round(height * 4096 / longest); }

            var canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = height;

            var context = canvas.getContext('2d');

            if (type === 'jpg') { context.fillStyle = '#ffffff'; context.fillRect(0, 0, width, height); }

            context.drawImage(picture, 0, 0, width, height);

            var mime = { jpg: 'image/jpeg', png: 'image/png', webp: 'image/webp' }[type];
            var data;

            try { data = canvas.toDataURL(mime, 0.92); } catch (e) { settle(); toast(L.request_failed, false); return; }

            var pictureName = String(file.name).replace(/\.[^.]*$/, '') + '.' + type;

            // A new file beside the drawing, through the upload: its folder's
            // access rules, a free name and the row as for any upload.
            // The end of the data differs with the drawing's pixels.
            sendUpload([file.folder_id, pictureName, data.length, data.slice(-64)], {
                target_folder_id: file.folder_id,
                name: pictureName,
                data: data
            }, function (result) {

                settle();

                if (!result || (result.status !== 'success')) { toast((result && result.message) || L.request_failed, false); return; }

                toast(fmt(L.saved_named, [result.file.name]), true);
                reload();

            }, function (xhr) {
                settle();

                if (!uploadAnswerLost(xhr)) { toast(failedText(xhr), false); return; }

                lostUploadsToast([pictureName]);
                reload();
            });
        };

        picture.onerror = function () { settle(); toast(L.request_failed, false); };
        picture.src = imageUrl(file);
    }

    // The head changes with what was typed, chosen or undone.
    ['input', 'change'].forEach(function (name) {
        document.getElementById('file_edit_modal').addEventListener(name, function () {
            refreshFileEditState();
        });
    });

    // A tool of the head's slot or menu, by its name.
    function runFileTool(action, button) {

        if (!fileEdit) { return; }

        var file = fileEdit.file;

        switch (action) {

            case 'image_editor':
                (((fileEditKind(file) === 'video') && !file.editor_project) ? openVideoCanvas : openImageEditorFor)(file, function () {
                    // Back in this window with the new pixels, and the
                    // listing behind it brought up to date.
                    var preview = document.getElementById('file_edit_preview');
                    if (preview) { preview.innerHTML = filePreviewHtml(file, fileEditKind(file)); }
                    reload();
                });
                break;

            case 'rotate':
                rotateFileRight(button);
                break;

            case 'design_editor':
                // The editor is another screen: what is typed here would be
                // lost on the way.
                if (fileEditDirty()) { toast(L.design_editor_save_first, false); break; }
                if (file.design_tools && file.design_tools.editor) { window.location.href = file.design_tools.editor.url; }
                break;

            case 'open':
                if (sayAddressRefused(file)) { break; }
                window.open(file.url, '_blank');
                break;

            case 'download':
                if (sayAddressRefused(file)) { break; }
                var link = document.createElement('a');
                link.href = originalUrl(file.url);
                link.download = file.name;
                document.body.appendChild(link);
                link.click();
                link.remove();
                break;
        }
    }

    // ── Event wiring ────────────────────────────────────────────────────

    var content = document.getElementById('explorer_content');

    // The rest of a long listing is drawn as it is scrolled to.
    content.addEventListener('scroll', drawAround, { passive: true });
    window.addEventListener('resize', drawAround);

    // -- Rubber-band selection ------------------------------------------
    //
    // A drag that starts on empty content draws a band and selects whatever
    // it covers, the way a desktop file manager does. Three things keep it
    // cheap in a view holding a few thousand tiles:
    //
    //   - every item rectangle is measured once, when the drag begins, into
    //     one flat numeric array. A frame is then pure arithmetic: no
    //     getBoundingClientRect, no layout the browser has to recompute.
    //   - those rectangles are stored in the content pane's own scrolled
    //     coordinates, so scrolling mid-drag (including the auto-scroll at
    //     the edges) shifts one number instead of forcing a re-measure.
    //   - a frame reads the scroll offset once and writes afterwards. Reading
    //     anything after the band has moved would make the browser lay the
    //     pane out again, every frame, which is the whole cost of the drag.
    //
    // Classes are written only for the items whose state actually changed,
    // and the preview pane is left alone until the button comes up: loading
    // a preview per frame is what would stall the drag.

    var marqueeState = null;
    var marqueeEndedAt = 0;
    var marqueeSwallowClick = false;
    var MARQUEE_THRESHOLD = 4;   // px of travel before a click becomes a drag
    var MARQUEE_EDGE = 42;       // px of pane edge that auto-scrolls
    var MARQUEE_SPEED = 24;      // px per frame at the very edge

    // Client coordinates to the pane's scrolled coordinates, clamped so the
    // band can never reach outside the content and grow the scroll area.
    function marqueePoint(clientX, clientY, scrollLeft, scrollTop) {
        var box = marqueeState.box;
        return {
            x: Math.min(Math.max(clientX - box.left + scrollLeft, 0), box.scrollWidth),
            y: Math.min(Math.max(clientY - box.top + scrollTop, 0), box.scrollHeight)
        };
    }

    // Measured before the drag writes anything to the page: a class added
    // first would invalidate style for every tile and make this pay for the
    // recalculation as well.
    function marqueeMeasure() {
        var box = marqueeState.box;
        var elements = content.querySelectorAll('.explorer-item');
        var count = elements.length;
        var bounds = new Float64Array(count * 4);
        var indexes = new Int32Array(count);
        var keys = new Array(count);

        // Everything the frames need to know about the pane, read here so
        // they never have to ask for it again.
        box.scrollWidth = content.scrollWidth;
        box.scrollHeight = content.scrollHeight;
        box.maxScrollTop = Math.max(0, content.scrollHeight - content.clientHeight);

        var offsetX = content.scrollLeft - box.left;
        var offsetY = content.scrollTop - box.top;

        for (var i = 0; i < count; i++) {
            var element = elements[i];
            var rect = element.getBoundingClientRect();

            bounds[i * 4] = rect.left + offsetX;
            bounds[i * 4 + 1] = rect.top + offsetY;
            bounds[i * 4 + 2] = rect.right + offsetX;
            bounds[i * 4 + 3] = rect.bottom + offsetY;

            keys[i] = element.getAttribute('data-kind') + ':' + element.getAttribute('data-id');
            indexes[i] = parseInt(element.getAttribute('data-index'), 10) || 0;
        }

        marqueeState.elements = elements;
        marqueeState.bounds = bounds;
        marqueeState.keys = keys;
        marqueeState.indexes = indexes;
        marqueeState.hit = new Uint8Array(count);
    }

    // A portion of rows was drawn while the band is out (drawMore()): they are
    // measured with the rest, what the band holds stays held, and the band's
    // start moves with the content by the height that was added above it.
    function marqueeGrown(shift) {
        if (!marqueeState || !marqueeState.hit) { return; }

        var held = {};
        var keys = marqueeState.keys;

        for (var i = 0; i < keys.length; i++) {
            if (marqueeState.hit[i]) { held[keys[i]] = true; }
        }

        marqueeMeasure();

        for (var k = 0; k < marqueeState.keys.length; k++) {
            if (held[marqueeState.keys[k]]) { marqueeState.hit[k] = 1; }
        }

        marqueeState.originY += shift;
        marqueeState.lastTop = -1;
        marqueeState.lastBottom = -1;
    }

    function marqueeFrame() {
        if (!marqueeState) { return; }

        marqueeState.frame = window.requestAnimationFrame(marqueeFrame);

        // A listing that reloads mid-drag replaces the pane's contents, taking
        // the band and every tile this frame is holding on to with it.
        if (!marqueeState.band.isConnected) { marqueeStop(false); return; }

        var box = marqueeState.box;

        // The one read of the frame. Everything below only writes.
        var scrollLeft = content.scrollLeft;
        var scrollTop = content.scrollTop;

        // Holding the pointer in the edge strip scrolls the pane, so a band
        // can reach past what is on screen.
        var pastTop = marqueeState.clientY - (box.top + MARQUEE_EDGE);
        var pastBottom = marqueeState.clientY - (box.top + box.height - MARQUEE_EDGE);

        if (pastTop < 0) {
            scrollTop = Math.max(0, scrollTop - Math.min(MARQUEE_SPEED, Math.ceil(-pastTop / 2)));
            content.scrollTop = scrollTop;
        } else if (pastBottom > 0) {
            scrollTop = Math.min(box.maxScrollTop, scrollTop + Math.min(MARQUEE_SPEED, Math.ceil(pastBottom / 2)));
            content.scrollTop = scrollTop;
        }

        var current = marqueePoint(marqueeState.clientX, marqueeState.clientY, scrollLeft, scrollTop);
        var left = Math.min(marqueeState.originX, current.x);
        var top = Math.min(marqueeState.originY, current.y);
        var right = Math.max(marqueeState.originX, current.x);
        var bottom = Math.max(marqueeState.originY, current.y);

        var band = marqueeState.band;

        if ((left !== marqueeState.lastLeft) || (top !== marqueeState.lastTop) ||
            (right !== marqueeState.lastRight) || (bottom !== marqueeState.lastBottom)) {

            band.style.left = left + 'px';
            band.style.top = top + 'px';
            band.style.width = (right - left) + 'px';
            band.style.height = (bottom - top) + 'px';

            marqueeState.lastLeft = left;
            marqueeState.lastTop = top;
            marqueeState.lastRight = right;
            marqueeState.lastBottom = bottom;

        } else {
            // A pointer that has not moved covers the same tiles it did last
            // frame, so there is nothing left to do.
            return;
        }

        var bounds = marqueeState.bounds;
        var keys = marqueeState.keys;
        var hit = marqueeState.hit;
        var elements = marqueeState.elements;
        var base = marqueeState.base;
        var changed = false;
        var anchor = -1;

        for (var i = 0; i < keys.length; i++) {
            var offset = i * 4;
            var inside = ((bounds[offset] < right) && (bounds[offset + 2] > left) &&
                (bounds[offset + 1] < bottom) && (bounds[offset + 3] > top)) ? 1 : 0;

            if (inside && (anchor < 0)) { anchor = marqueeState.indexes[i]; }
            if (inside === hit[i]) { continue; }

            hit[i] = inside;
            changed = true;

            if (inside) {
                state.selection[keys[i]] = true;
                elements[i].classList.add('selected');
            } else if (!base[keys[i]]) {
                // What the band had picked up before it shrank back off the
                // item -- unless the operator started from a selection they
                // are adding to, which stays put.
                delete state.selection[keys[i]];
                elements[i].classList.remove('selected');
            }
        }

        if (changed) {
            if (anchor >= 0) { state.lastIndex = anchor; }
            renderStatusbar();
        }
    }

    function marqueeStop(cancel) {
        if (!marqueeState) { return; }

        window.cancelAnimationFrame(marqueeState.frame);

        if (marqueeState.band && marqueeState.band.parentNode) {
            marqueeState.band.parentNode.removeChild(marqueeState.band);
        }

        if (cancel) {
            state.selection = {};
            Object.keys(marqueeState.base).forEach(function (key) { state.selection[key] = true; });
            applySelectionClasses();
        }

        marqueeState = null;

        // The click the browser sends after the button comes up would land on
        // empty content and wipe what the band just selected. See the content
        // click handler below.
        marqueeEndedAt = Date.now();
        marqueeSwallowClick = true;

        renderStatusbar();

        var selected = selectedItems();
        renderPreview(selected.length === 1 ? selected[0] : null);
    }

    // The button was let go outside the window, or the window lost focus with
    // it still down: either way no mouseup is coming and the band has to be
    // taken down on the evidence available.
    function marqueeAbandon() {
        if (!marqueeState) { return; }
        if (marqueeState.armed) { marqueeStop(false); return; }
        marqueeState = null;
    }

    content.addEventListener('mousedown', function (event) {

        // Left button only, and only on empty space: a press on a tile is the
        // start of a drag, and the column grips stop the event themselves.
        if (event.button !== 0) { return; }
        if (event.target.closest('.explorer-item')) { return; }
        if (event.target.closest('input, textarea, select, button, a, label')) { return; }

        // Nothing to band-select in an empty folder or on the shared screen.
        if (!content.querySelector('.explorer-item')) { return; }

        if (marqueeState) { marqueeStop(true); }

        var rect = content.getBoundingClientRect();

        marqueeState = {
            box: {
                left: rect.left + content.clientLeft,
                top: rect.top + content.clientTop,
                height: content.clientHeight,
                scrollWidth: 0,
                scrollHeight: 0,
                maxScrollTop: 0
            },
            startX: event.clientX,
            startY: event.clientY,
            clientX: event.clientX,
            clientY: event.clientY,
            // Windows adds to the selection with either modifier held.
            additive: (event.ctrlKey || event.metaKey || event.shiftKey),
            armed: false,
            frame: 0,
            band: null,
            base: {},
            originX: 0,
            originY: 0,
            lastLeft: -1, lastTop: -1, lastRight: -1, lastBottom: -1
        };
    });

    document.addEventListener('mousemove', function (event) {
        if (!marqueeState) { return; }

        if (event.buttons === 0) { marqueeAbandon(); return; }

        marqueeState.clientX = event.clientX;
        marqueeState.clientY = event.clientY;

        if (marqueeState.armed) { return; }

        var dx = event.clientX - marqueeState.startX;
        var dy = event.clientY - marqueeState.startY;

        // Under the threshold the press is still a click on empty space, which
        // clears the selection -- so nothing is drawn and nothing is selected.
        if ((dx * dx + dy * dy) < (MARQUEE_THRESHOLD * MARQUEE_THRESHOLD)) { return; }

        marqueeState.armed = true;

        // Read the page before writing to it.
        marqueeMeasure();

        var origin = marqueePoint(marqueeState.startX, marqueeState.startY, content.scrollLeft, content.scrollTop);
        marqueeState.originX = origin.x;
        marqueeState.originY = origin.y;

        if (marqueeState.additive) {
            Object.keys(state.selection).forEach(function (key) { marqueeState.base[key] = true; });
        } else {
            state.selection = {};
            // Only the tiles that are actually lit, rather than every tile in
            // the pane.
            content.querySelectorAll('.explorer-item.selected').forEach(function (element) {
                element.classList.remove('selected');
            });
        }

        // A band started next to a label would otherwise drag a text selection
        // along with it. selectstart is cancelled for as long as the button is
        // down; this drops whatever the first few pixels already took.
        try { window.getSelection().removeAllRanges(); } catch (e) { }

        var band = document.createElement('div');
        band.id = 'explorer_marquee';
        content.appendChild(band);
        marqueeState.band = band;

        marqueeState.frame = window.requestAnimationFrame(marqueeFrame);
    });

    document.addEventListener('mouseup', function () {
        if (!marqueeState) { return; }

        // A press that never crossed the threshold leaves the click alone.
        if (!marqueeState.armed) { marqueeState = null; return; }

        marqueeStop(false);
    });

    document.addEventListener('selectstart', function (event) {
        if (marqueeState) { event.preventDefault(); }
    });

    document.addEventListener('keydown', function (event) {
        if (marqueeState && (event.key === 'Escape')) { marqueeStop(true); }
    });

    window.addEventListener('blur', marqueeAbandon);

    content.addEventListener('click', function (event) {

        // The click that closes a band drag, and only that one: the next
        // click is the operator's own and must still clear the selection.
        // The time limit covers the release that lands outside the pane,
        // which sends no click here at all.
        if (marqueeSwallowClick) {
            marqueeSwallowClick = false;
            if ((Date.now() - marqueeEndedAt) < 600) { return; }
        }

        var element = event.target.closest('.explorer-item');

        if (!element) {
            // Mobile browsers can replay the tap that picked a menu item at
            // the same spot once the menu is gone; that ghost click lands on
            // empty content and must not wipe what the action just selected.
            if ((Date.now() - menuActionAt) < 600) { return; }
            setSelection([]);
            return;
        }

        var item = findItem(element.getAttribute('data-kind'), element.getAttribute('data-id'));
        if (!item) { return; }

        // The hover check bubble toggles without needing the keyboard.
        if (event.target.closest('[data-role="sel"]')) {
            toggleItemSelection(item);
            return;
        }

        handleItemClick(item, event);
    });

    // The rest of a long ERP folder, under what is already drawn.
    content.addEventListener('click', function (event) {
        if (event.target.closest('[data-role="erp-more"]')) { erpLoadMore(); }
    });

    content.addEventListener('dblclick', function (event) {
        var element = event.target.closest('.explorer-item');
        if (!element) { return; }

        // Two quick taps on the circle pick and unpick.
        if (event.target.closest('[data-role="sel"]')) { return; }

        var item = findItem(element.getAttribute('data-kind'), element.getAttribute('data-id'));
        if (!item) { return; }

        // A cell that can be edited takes the double click; the row keeps
        // it everywhere else, which is where it has always opened things.
        var cell = event.target.closest('[data-edit]');

        if (cell) {
            event.stopPropagation();
            beginQuickEdit(item, cell.getAttribute('data-edit'), cell);
            return;
        }

        activateItem(item);
    });

    content.addEventListener('contextmenu', function (event) {
        event.preventDefault();

        if ((Date.now() - lastLongPressAt) < 700) { return; }

        // Right-clicking the headings is asking about the headings. The rest
        // of this menu is about rows, and there are none up there.
        if (event.target.closest('#explorer_list_table thead')) {

            var headerMenu = columnMenu();

            if (headerMenu !== '') {
                menuElement.innerHTML = headerMenu;
                menuElement.setAttribute('data-target-source', 'content');
                menuElement.setAttribute('data-target-kind', '');
                menuElement.setAttribute('data-target-id', '');
                positionMenu(event);
            }

            return;
        }

        var element = event.target.closest('.explorer-item');
        var item = element ? findItem(element.getAttribute('data-kind'), element.getAttribute('data-id')) : null;

        if (item && !state.selection[itemKey(item)]) { setSelection([item], item); }

        // Focus on the menu itself rather than an entry, so the arrow keys
        // work after a right click without an entry looking picked.
        if (!menuElement.contains(document.activeElement)) { menuReturnFocus = document.activeElement; }
        showMenu(event, item);
        menuElement.focus({ preventScroll: true });
    });

    menuElement.addEventListener('click', function (event) {
        var submenuParent = event.target.closest('[data-submenu]');

        if (submenuParent) {
            var li = submenuParent.parentElement;

            menuElement.querySelectorAll('li.has-submenu.open').forEach(function (other) {
                if (other !== li) { other.classList.remove('open'); }
            });

            li.classList.toggle('open');
            if (li.classList.contains('open')) { placeSubmenu(li); }
            return;
        }

        var button = event.target.closest('[data-menu-action]');
        if (button && !button.classList.contains('disabled')) { runMenuAction(button.getAttribute('data-menu-action')); }
    });

    menuElement.addEventListener('mouseover', function (event) {
        var li = event.target.closest('li.has-submenu');

        menuElement.querySelectorAll('li.has-submenu.open').forEach(function (other) {
            if (other !== li) { other.classList.remove('open'); }
        });

        if (li) { openSubmenu(li); }
    });

    document.addEventListener('click', function (event) {
        if (!event.target.closest('#explorer_menu')) { hideMenu(); }
    });

    // A scroll closes the menu, but not one in the first moments after it
    // opened: the keyboard brings its item into view first, and a page still
    // gliding from the wheel would close a menu the moment it opened.
    document.addEventListener('scroll', function () {
        if ((Date.now() - menuOpenedAt) > 300) { hideMenu(); }
    }, true);

    // The ContextMenu key also raises the browser's own menu, on its release
    // in some systems; the screen's menu already answered it.
    var keyboardMenuAt = 0;

    document.addEventListener('contextmenu', function (event) {
        if ((Date.now() - keyboardMenuAt) < 1000) { event.preventDefault(); }
    });

    // A wider or narrower bar keeps the open folder in view. Scroll does not
    // bubble and the list is redrawn, so the bar listens in the capture phase.
    // A width change folds the crumbs again; folding itself leaves the width
    // alone, so the observer does not call itself back.
    if (window.ResizeObserver) {
        new ResizeObserver(refitBreadcrumb).observe(document.getElementById('explorer_breadcrumb'));
    } else {
        window.addEventListener('resize', refitBreadcrumb);
    }

    document.getElementById('explorer_breadcrumb').addEventListener('scroll', function (event) {
        this.classList.toggle('is-scrolled', event.target.scrollLeft > 0);
    }, true);

    document.getElementById('explorer_breadcrumb').addEventListener('click', function (event) {
        // The crumbs carry href="#" only so the keyboard can reach them.
        if (event.target.closest('a[href="#"]')) { event.preventDefault(); }

        var link = event.target.closest('a[data-folder-id]');
        if (link) { exitAllFiles(parseInt(link.getAttribute('data-folder-id'), 10)); }
    });

    document.getElementById('up_button').addEventListener('click', function () {

        // The store climbs its own trail. All Products and the bin are views
        // across the whole catalog rather than a place inside it, so from
        // either of them "up" is the way back out to the top group.
        if (insideCatalog()) {

            if (state.allFilter !== '') { state.allFilter = ''; load(0, highlightTree); return; }

            var crumbs = state.catalogCrumbs || [];

            if (crumbs.length > 1) { load(crumbs[crumbs.length - 2].id, highlightTree); }
            else if (crumbs.length === 1) { load(0, highlightTree); }

            return;
        }

        if (insideErp()) {
            if (state.erpFolder !== '') { enterErp(''); } else { exitAllFiles(0); }
            return;
        }

        if (state.mode === 'all') { exitAllFiles(0); return; }
        if (state.breadcrumb.length > 1) {
            load(state.breadcrumb[state.breadcrumb.length - 2].id, highlightTree);
        } else if (state.breadcrumb.length === 1 && state.caps.role === 3) {
            load(0, highlightTree);
        }
    });

    document.getElementById('refresh_button').addEventListener('click', function () { reload(); });
    document.getElementById('empty_bin_button').addEventListener('click', function () {
        if (insideCatalog()) { catalogPurge([], true); return; }
        emptyRecycleBin();
    });

    document.getElementById('recycle_bin_button').addEventListener('click', function () {

        if (insideCatalog()) {
            if (insideCatalogBin()) { state.allFilter = ''; load(state.groupId || 0, highlightTree); } else { enterCatalogBin(); }
            return;
        }

        if (state.recycle.folder_id > 0) {
            state.mode = 'browse';
            if (insideBin()) { load(0, highlightTree); } else { load(state.recycle.folder_id, highlightTree); }
        }
    });
    document.getElementById('new_folder_button').addEventListener('click', createFolder);
    document.getElementById('create_file_button').addEventListener('click', createFile);
    officeNewItems().forEach(function (item) {
        item.firstChild.addEventListener('click', function () { createOfficeFile(item.firstChild.getAttribute('data-office-new')); });
    });
    document.getElementById('new_image_button').addEventListener('click', function () { createBlankImage(false); });
    document.getElementById('new_presentation_button').addEventListener('click', function () { createBlankImage(true); });

    // New Page (the visual page): the design chooser, with the folder on screen as the
    // new page's folder and its design offered first.
    function openVisualPageChooser() {
        if (window.pgDesignTarget) { window.pgDesignTarget.open({ mode: 'add', folder: state.folderId || 0 }); }
    }

    document.getElementById('new_visual_page_button').addEventListener('click', openVisualPageChooser);
    document.getElementById('view_grid_button').addEventListener('click', function () { state.viewType = 'grid'; state.viewTypeExplicit = true; reload(); });
    document.getElementById('view_list_button').addEventListener('click', function () { state.viewType = 'list'; state.viewTypeExplicit = true; reload(); });

    document.getElementById('filter_input').addEventListener('input', function () {
        state.filter = this.value.trim();

        // The ERP folders are searched where the documents are, a moment
        // after the typing stops rather than on every key.
        if (insideErp()) {
            if (erpSearchTimer) { window.clearTimeout(erpSearchTimer); }
            erpSearchTimer = window.setTimeout(function () {
                erpSearchTimer = null;
                reload();
                erpSearchSeq = loadSeq;
            }, 300);
            return;
        }

        renderContent();
        applySelectionClasses();
        renderStatusbar();

        // An item the search hides leaves the selection strip; it leaves the
        // preview too, instead of standing there beside results it is not in.
        var searchSelected = selectedItems();
        renderPreview(searchSelected.length === 1 ? searchSelected[0] : null);
        announceSearchCount();
    });

    // The selection strip is redrawn on every selection change, so its buttons
    // are reached through the bar rather than bound to each one.
    document.getElementById('explorer_statusbar').addEventListener('click', function (event) {

        if (event.target.closest('[data-role="clear-selection"]')) {
            setSelection([]);
            return;
        }

        var actionButton = event.target.closest('[data-selection-action]');

        if ((!actionButton) || actionButton.disabled) { return; }

        runSelectionAction(actionButton.getAttribute('data-selection-action'));
    });

    // The filter menu and the chip strip are both rebuilt whenever the set
    // changes, so both are reached through their container.
    ['explorer_filter_menu', 'explorer_filters_bar'].forEach(function (id) {

        document.getElementById(id).addEventListener('click', function (event) {

            if (event.target.closest('[data-filter-clear]')) { clearFilters(); return; }

            var button = event.target.closest('[data-filter]');

            if (button) { toggleFilter(button.getAttribute('data-filter')); }
        });
    });

    // Toolbar menus are placed by the stylesheet rather than by Popper
    // (data-bs-display="static" on every one of them, so an open menu is not
    // torn out of a bar that scrolls), and nothing in that arrangement pulls a
    // menu back when it would open past the edge of the screen.
    //
    // Which of its neighbours are drawn decides where a button sits -- the
    // narrowing button moves a hundred and twenty pixels to the right the
    // moment the file-type button beside it is hidden, which is every view
    // except Files -- so neither edge is the right one to anchor to. The menu
    // is measured once it is up and pulled inside.
    function clampToolbarMenu(menu) {

        var wrap = menu.closest('.pg-menu-wrap');

        if (!wrap) { return; }

        // Cleared first so the measurement is of where the stylesheet puts it,
        // not of where this function put it the last time it opened.
        menu.style.left = '';
        menu.style.right = '';

        var margin = 8;
        var natural = menu.getBoundingClientRect().left;
        var room = window.innerWidth - menu.offsetWidth - margin;
        var clamped = Math.max(margin, Math.min(natural, room));

        if (Math.abs(clamped - natural) < 1) { return; }

        // Offset from the box the menu is placed in: its wrapper, or on a
        // phone's scrolling tools row the bar itself (the wrapper is static
        // there so the row does not cut the menu off).
        var anchor = menu.offsetParent || wrap;

        menu.style.right = 'auto';
        menu.style.left = (clamped - anchor.getBoundingClientRect().left - anchor.clientLeft) + 'px';
    }

    // On shown rather than on show: until Bootstrap has added its class the
    // menu is display:none, and a hidden element has no width to measure.
    pgUI.menu.on('#explorer_toolbar', 'shown', function (event) {

        var wrap = event.target.closest('.pg-menu-wrap');
        var menu = wrap ? wrap.querySelector('.menu') : null;

        if (menu) { clampToolbarMenu(menu); }
    });

    document.getElementById('explorer_details_close').addEventListener('click', closeDetailsSheet);
    document.getElementById('explorer_details_backdrop').addEventListener('click', closeDetailsSheet);

    // Escape closes the sheet before any of the screen's own Escape handling
    // (clearing the selection) sees the key.
    document.addEventListener('keydown', function (event) {
        if ((event.key === 'Escape') && detailsSheetIsOpen()) {
            event.preventDefault();
            event.stopImmediatePropagation();
            closeDetailsSheet();
        }
    }, true);

    // Escape closes Quick Look in one press, taken on the window before the
    // tooltip of the focused Close button, whose own capture handler on the
    // document would spend the first Escape hiding itself.
    window.addEventListener('keydown', function (event) {
        // A presentation shown full screen from the preview takes its own Escape.
        // The head's open menu closes first, by its own Escape.
        if ((event.key !== 'Escape') || !quickLookIsOpen() || document.querySelector('dialog[open], .drawer[open], .office-slides-present, #explorer_quicklook .pg-doc-head-menu:not([hidden])')) { return; }

        event.preventDefault();
        event.stopPropagation();
        closeQuickLook();
    }, true);
    document.getElementById('quicklook_prev').addEventListener('click', function () { stepQuickLook(-1); });
    document.getElementById('quicklook_next').addEventListener('click', function () { stepQuickLook(1); });

    // Tab inside a PDF or page frame is the frame's own, and leaving it moves
    // focus on in the page outside the overlay; it is brought back.
    document.addEventListener('focusin', function (event) {
        if (quickLookIsOpen() && !document.getElementById('explorer_quicklook').contains(event.target)) {
            focusQuickLookClose();
        }
    });

    // Clicking the empty space around the picture closes it, the way a
    // lightbox does. The picture itself and the buttons do not: a click that
    // lands on what somebody is looking at should not take it away.
    document.getElementById('quicklook_stage').addEventListener('click', function (event) {
        if (event.target === this) { closeQuickLook(); }
    });

    document.getElementById('transfer_filter').addEventListener('input', renderTransferTargets);

    document.getElementById('transfer_targets').addEventListener('click', function (event) {

        var row = event.target.closest('[data-target-id]');

        if ((!row) || (!transferState) || row.disabled) { return; }

        transferState.picked = parseInt(row.getAttribute('data-target-id'), 10);
        renderTransferTargets();
        focusPickerRow('transfer_targets', 'data-target-id', transferState.picked);
    });

    document.getElementById('transfer_confirm_button').addEventListener('click', function () {
        runTransferDialog(!!(transferState && transferState.confirmCopy));
    });

    document.getElementById('transfer_secondary_button').addEventListener('click', function () { runTransferDialog(true); });

    // Side panels: remembered per browser, restored explicitly in both
    // directions so markup defaults and the stored value can never disagree.
    function applyPaneState(id, storageKey, defaultOpen) {
        var stored = storageGet(storageKey);
        var open = (stored === null) ? defaultOpen : (stored === '1');
        document.getElementById(id).classList.toggle('pane-hidden', !open);
    }

    function togglePane(id, storageKey) {
        var pane = document.getElementById(id);
        pane.classList.toggle('pane-hidden');
        storageSet(storageKey, pane.classList.contains('pane-hidden') ? '0' : '1');
        syncPaneButtons();
    }

    // The tree has no switch: it is the main menu's panel, shown and narrowed
    // with the menu itself.
    function syncPaneButtons() {
        var previewOpen = !document.getElementById('explorer_preview_pane').classList.contains('pane-hidden');
        document.querySelector('#preview_toggle_button [data-role="check"]').classList.toggle('opacity-0', !previewOpen);
        document.getElementById('preview_toggle_button').setAttribute('aria-pressed', previewOpen ? 'true' : 'false');
    }

    document.getElementById('preview_toggle_button').addEventListener('click', function () { togglePane('explorer_preview_pane', 'pg_explorer_preview_open'); });

    // A key pressed on a focused button, link or open menu is that control's
    // own: Enter presses it, Space toggles it, the arrows walk its menu. The
    // listing's shortcuts only take keys that land on the page itself.
    function keyBelongsToControl(target) {

        if (!target || !target.closest) { return false; }

        return !!target.closest('button, a[href], [role="button"], [role="menuitem"], [tabindex], summary, video, audio, #pg-chat-root, #explorer_menu, .menu.show, #menu');
    }

    // A screen button pressed with the mouse keeps the focus, and Enter
    // afterwards would press it again rather than open the selected item, as
    // it did before the shortcuts left focused controls alone. A click raised
    // from the keyboard has no detail, so keyboard focus stays where it is.
    document.getElementById('explorer_app').addEventListener('click', function (event) {

        if (event.detail === 0) { return; }

        var control = event.target.closest('button, a[href]');

        if (control && !control.hasAttribute('data-bs-toggle') && (document.activeElement === control)) { control.blur(); }
    });

    // Keyboard shortcuts follow desktop file manager conventions.
    document.addEventListener('keydown', function (event) {
        // A key event raised on the document itself rather than on an element
        // -- which is what a programmatic dispatch produces -- has no closest()
        // to ask, and reading it would end the handler before any shortcut ran.
        if (event.target && event.target.closest && event.target.closest('input, textarea, select, [contenteditable]')) { return; }

        // Any window that is open owns the keyboard, whatever its class: the
        // Artifact Canvas is a <dialog> without Bootstrap's, and a rule that
        // named the classes let Delete through to the file behind it.
        if (document.querySelector('dialog[open], .drawer[open]')) { return; }

        var key = event.key;
        var selected = selectedItems();

        // While the overlay is up it owns the keyboard: the grid is still
        // behind it, and Delete reaching a listing nobody can see would be a
        // delete nobody meant.
        if (quickLookIsOpen()) {

            var overlay = document.getElementById('explorer_quicklook');
            var onControl = (event.target !== overlay) && overlay.contains(event.target) && keyBelongsToControl(event.target);

            if (key === 'Escape') { event.preventDefault(); closeQuickLook(); return; }
            if (key === 'Tab') { trapQuickLookTab(event); return; }

            // A video or a sound keeps its own keys: Space plays, the arrows seek.
            if (event.target.closest && event.target.closest('#explorer_quicklook video, #explorer_quicklook audio')) { return; }

            // A key the Office preview already used (a sheet tab's arrow) is
            // not a step to the next file as well.
            if (event.defaultPrevented) { return; }

            // Inside the Office preview the arrow, page, Home and End keys
            // scroll a sheet or a document instead of stepping or being eaten.
            if (event.target.closest && event.target.closest('#explorer_quicklook .office-view') &&
                (['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'PageUp', 'PageDown', 'Home', 'End'].indexOf(key) !== -1)) { return; }

            if ((key === 'Enter') && onControl) { return; }
            if (key === ' ') {
                if (onControl) { return; }
                event.preventDefault();
                closeQuickLook();
                return;
            }
            // The head's open menu keeps the arrows: stepping would throw
            // it away with the head it belongs to.
            if (((key === 'ArrowRight') || (key === 'ArrowLeft')) && document.querySelector('#explorer_quicklook .pg-doc-head-menu:not([hidden])')) { event.preventDefault(); return; }
            if (key === 'ArrowRight') { event.preventDefault(); stepQuickLook(1); return; }
            if (key === 'ArrowLeft') { event.preventDefault(); stepQuickLook(-1); return; }

            event.preventDefault();
            return;
        }

        if (keyBelongsToControl(event.target)) { return; }

        if ((key === 'ContextMenu') || ((key === 'F10') && event.shiftKey)) {
            event.preventDefault();
            keyboardMenuAt = Date.now();
            openMenuFromKeyboard();
            return;
        }

        if ((key === ' ') && (!event.ctrlKey) && (!event.metaKey) && (!event.shiftKey) && (selected.length === 1)) {
            event.preventDefault();
            openQuickLook(selected[0]);
            return;
        }

        if (key === 'F2' && selected.length === 1) { event.preventDefault(); beginRename(selected[0]); return; }
        if (key === 'Delete' && selected.length > 0) { event.preventDefault(); deleteSelection(); return; }
        if (key === 'Escape') { hideMenu(); setSelection([]); state.cursor = -1; return; }
        if (key === 'Backspace') { event.preventDefault(); document.getElementById('up_button').click(); return; }
        if (key === 'Enter' && selected.length === 1) { event.preventDefault(); activateItem(selected[0]); return; }

        // Walking the listing. The grid steps a whole row at a time up and
        // down; the table has one item per row, so there the sideways keys
        // have nothing to move along and are left alone.
        if (state.ordered.length > 0) {

            var columns = (state.viewType === 'grid') ? gridColumns() : 1;

            if (key === 'ArrowDown') { event.preventDefault(); moveCursorBy(columns, event.shiftKey); return; }
            if (key === 'ArrowUp') { event.preventDefault(); moveCursorBy(-columns, event.shiftKey); return; }

            if ((key === 'ArrowRight') && (columns > 1)) { event.preventDefault(); moveCursorBy(1, event.shiftKey); return; }
            if ((key === 'ArrowLeft') && (columns > 1)) { event.preventDefault(); moveCursorBy(-1, event.shiftKey); return; }

            if (key === 'Home') { event.preventDefault(); moveCursorTo(0, event.shiftKey); return; }
            if (key === 'End') { event.preventDefault(); moveCursorTo(state.ordered.length - 1, event.shiftKey); return; }

            // Adding one row to what is already picked without losing it.
            // Space on its own is the quick look, which is why this one
            // carries a modifier.
            if ((key === ' ') && (event.ctrlKey || event.metaKey) && (state.cursor >= 0)) {
                event.preventDefault();
                toggleItemSelection(state.ordered[state.cursor]);
                revealCursor();
                return;
            }
        }

        if ((event.ctrlKey || event.metaKey) && (key === 'z' || key === 'Z') && event.shiftKey) { event.preventDefault(); redoLast(); return; }
        if ((event.ctrlKey || event.metaKey) && (key === 'z' || key === 'Z')) { event.preventDefault(); undoLast(); return; }
        if ((event.ctrlKey || event.metaKey) && (key === 'y' || key === 'Y')) { event.preventDefault(); redoLast(); return; }
        if ((event.ctrlKey || event.metaKey) && (key === 'a' || key === 'A')) { event.preventDefault(); setSelection(state.ordered.slice()); return; }
        if ((event.ctrlKey || event.metaKey) && (key === 'c' || key === 'C') && selected.length > 0) { event.preventDefault(); clipboardSet('copy'); return; }
        if ((event.ctrlKey || event.metaKey) && (key === 'x' || key === 'X') && selected.length > 0) { event.preventDefault(); clipboardSet('cut'); return; }
        if ((event.ctrlKey || event.metaKey) && (key === 'v' || key === 'V')) { event.preventDefault(); if (canPasteHere()) { clipboardPaste(insideCatalog() ? state.groupId : state.folderId); } return; }

        // Tile size, the way every viewer does it. The browser's own zoom is
        // on the same keys, so these have to say they were handled.
        if ((event.ctrlKey || event.metaKey) && (state.viewType === 'grid')) {

            if ((key === '+') || (key === '=')) { event.preventDefault(); stepTileSize(1); return; }
            if ((key === '-') || (key === '_')) { event.preventDefault(); stepTileSize(-1); return; }
            if (key === '0') { event.preventDefault(); setTileSize('medium'); return; }
        }

        // Everything above has had its say; a plain printable character left
        // over is somebody spelling out the name of the row they want. Tested
        // last so that no shortcut can ever be swallowed by it.
        if ((key.length === 1) && (!event.ctrlKey) && (!event.metaKey) && (!event.altKey) && (key !== ' ')) {
            event.preventDefault();
            typeAheadJump(key);
        }
    });

    // Touch devices: a long press opens the same context menus. iOS never
    // fires contextmenu; Android fires it on its own — the timestamp guard
    // keeps the two paths from opening the menu twice.
    var lastLongPressAt = 0;

    function attachLongPress(container, resolve) {
        var timer = null;
        var startX = 0;
        var startY = 0;
        var startTarget = null;

        container.addEventListener('touchstart', function (event) {
            if (event.touches.length !== 1) { return; }

            startX = event.touches[0].clientX;
            startY = event.touches[0].clientY;
            startTarget = event.target;

            timer = window.setTimeout(function () {
                timer = null;
                lastLongPressAt = Date.now();
                resolve({
                    clientX: startX,
                    clientY: startY,
                    target: startTarget,
                    preventDefault: function () { }
                });
            }, 550);
        }, { passive: true });

        container.addEventListener('touchmove', function (event) {
            if (timer === null) { return; }
            var dx = event.touches[0].clientX - startX;
            var dy = event.touches[0].clientY - startY;
            if ((dx * dx + dy * dy) > 100) { window.clearTimeout(timer); timer = null; }
        }, { passive: true });

        ['touchend', 'touchcancel'].forEach(function (name) {
            container.addEventListener(name, function (event) {
                if (timer !== null) { window.clearTimeout(timer); timer = null; }

                // The tap that ends a long press must not click through to
                // the page (it would close the menu it just opened).
                if ((Date.now() - lastLongPressAt) < 700) { event.preventDefault(); }
            });
        });
    }

    attachLongPress(content, function (fakeEvent) {
        var element = fakeEvent.target.closest && fakeEvent.target.closest('.explorer-item');
        var item = element ? findItem(element.getAttribute('data-kind'), element.getAttribute('data-id')) : null;

        if (item && !state.selection[itemKey(item)]) { setSelection([item], item); }

        showMenu(fakeEvent, item);
    });

    attachLongPress(document.getElementById('explorer_tree_pane'), function (fakeEvent) {
        var row = fakeEvent.target.closest && fakeEvent.target.closest('.tree-row');
        if (!row || !row.hasAttribute('data-folder-id')) { return; }

        // The same node as a right click: a published group offers
        // Unpublish, which a node without 'enabled' never did.
        showTreeMenu(fakeEvent, treeNodeFromRow(row));
    });

    // ── Guided tour ─────────────────────────────────────────────────────
    //
    // pg_tour.js draws it and knows nothing about this screen; what follows is
    // the half that has to: which control each step belongs to, and the one
    // step that has to make something happen before it has anything to point
    // at.  A step whose control is not on the screen -- the tree on a phone,
    // the bin button on a site that has not had the recycle bin upgrade -- is
    // passed over by the engine rather than left ringing empty space.

    function tourAnchor(at) {

        switch (at) {

            case 'tree': return { target: 'explorer_tree_pane', placement: 'right', padding: 4, radius: 14 };
            case 'artifacts': return { target: 'all_artifacts_quick', placement: 'right', padding: 4, radius: 8 };
            case 'new': return { target: 'new_menu_button', placement: 'bottom' };
            case 'search': return { target: 'filter_input', placement: 'bottom' };
            case 'all_row': return { target: 'all_products_quick', placement: 'right', padding: 4, radius: 8 };
            case 'selection': return { target: 'explorer_statusbar', placement: 'top', padding: 4, radius: 10 };
            case 'bin': return { target: 'recycle_bin_button', placement: 'bottom' };
            case 'more': return { target: 'explorer_more_button', placement: 'bottom' };

            // The two menu steps get their targets from the opener instead of
            // from an id, because what they ring is a pair: the thing that was
            // right-clicked and the menu that came out of it.  A ring around
            // the menu alone leaves the reader holding the effect with the
            // cause dimmed out beside it, which is the one thing the step is
            // there to join up.
            case 'menu': return { placement: 'right', padding: 8 };
            case 'tree_menu': return { placement: 'right', padding: 8 };
        }

        return {};
    }

    // The two menu steps open the real menu themselves, because describing a
    // menu is a poor substitute for seeing the one you will actually get.  An
    // opened menu is only shown, never used: the tour's own layer sits over
    // everything and swallows the click.
    //
    // A menu that could not be opened leaves the step with no target, and the
    // engine moves past it rather than ringing an empty corner.

    // Where the item is a whole thing rather than a leaf -- a folder, a product
    // group -- the menu is at its longest and says the most, so that is the one
    // the step looks for first.
    // Put the thing where it will still be once the menu has been measured
    // against it.  Opening first and scrolling afterwards pulls the two apart:
    // the menu is placed at fixed coordinates and does not follow.  The scroll
    // is instant on purpose -- a smooth one is still moving when the menu is
    // placed.
    function tourBringIntoView(element) {

        try {
            element.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'auto' });
        } catch (error) {
            element.scrollIntoView();
        }
    }

    function tourGridSample() {

        var wanted = insideCatalog() ? 'group' : 'folder';

        return content.querySelector('.explorer-item[data-kind="' + wanted + '"]')
            || content.querySelector('.explorer-item');
    }

    // What the menu steps are currently ringing: the item, and its menu.
    var tourMenuTargets = [];

    // Whether the screen has anything on it yet.  The engine reads this before
    // opening this screen's tour by itself.
    var tourContentReady = false;

    function tourCloseMenu() {
        tourMenuTargets = [];
        hideMenu();
    }

    // The selection strip only exists while something is picked out, so the
    // step that rings it picks the same sample row the menu step uses, and
    // lets it go again afterwards rather than leaving the reader holding a
    // selection they did not make.
    function tourPickSample(done) {

        var element = tourGridSample();
        var item = element ? findItem(element.getAttribute('data-kind'), element.getAttribute('data-id')) : null;

        if (!item) { done(); return; }

        setSelection([item], item);
        tourBringIntoView(element);

        // One frame, so the strip is measured after it has been drawn.
        window.requestAnimationFrame(function () { done(); });
    }

    function tourDropSample() {
        setSelection([]);
    }

    function tourOpenSampleMenu(done) {

        tourMenuTargets = [];

        var element = tourGridSample();
        var item = element ? findItem(element.getAttribute('data-kind'), element.getAttribute('data-id')) : null;

        if (!item) { done(); return; }

        setSelection([item], item);
        tourBringIntoView(element);

        window.requestAnimationFrame(function () {

            var rect = element.getBoundingClientRect();

            showMenu({
                clientX: Math.round(rect.left + Math.min(48, rect.width / 2)),
                clientY: Math.round(rect.top + Math.min(28, rect.height / 2))
            }, item);

            tourMenuTargets = [element, menuElement];

            // One more frame, so the menu is measured where it has just been
            // put rather than where it was before.
            window.requestAnimationFrame(function () { done(); });
        });
    }

    // The tree carries its own menu, and not a short version of the grid's:
    // access rules and folder settings are only here, and in the store so is
    // adding a product group inside this one.  It is opened on the first row
    // that is not the root, because almost everything is switched off on the
    // root and a menu of greyed-out words teaches nobody anything.
    function tourOpenTreeMenu(done) {

        tourMenuTargets = [];

        var pane = document.getElementById('explorer_tree_pane');
        var rows = pane ? pane.querySelectorAll('.tree-row[data-folder-id]') : [];
        var chosen = null;

        for (var i = 0; i < rows.length; i++) {

            if (rows[i].getAttribute('data-is-root') === '1') { continue; }
            if (!rows[i].getClientRects().length) { continue; }

            chosen = rows[i];
            break;
        }

        // Nothing but the root -- a brand new site.  Its menu is mostly shut,
        // but it is still this menu, and showing it beats skipping the step.
        if ((!chosen) && (rows.length) && (rows[0].getClientRects().length)) { chosen = rows[0]; }

        var node = treeNodeFromRow(chosen);

        if (!node) { done(); return; }

        tourBringIntoView(chosen);

        window.requestAnimationFrame(function () {

            var rect = chosen.getBoundingClientRect();

            showTreeMenu({
                clientX: Math.round(rect.left + Math.min(90, rect.width * 0.6)),
                clientY: Math.round(rect.bottom - 4)
            }, node);

            tourMenuTargets = [chosen, menuElement];

            window.requestAnimationFrame(function () { done(); });
        });
    }

    function tourSetup() {

        if ((!window.PgTour) || (!window.PG_TOUR)) { return; }

        var copy = <?php echo encode_json($explorer_tour); ?>;

        // The tree is in the main menu's panel: off the screen in a shut phone
        // drawer (still laid out, so it has a size) and not drawn on the rail.
        function treeOnScreen() {

            var pane = document.getElementById('explorer_tree_pane');
            var box = pane ? pane.getBoundingClientRect() : null;

            return !!box && (pane.getClientRects().length > 0) && (box.right > 0) && (box.left < window.innerWidth);
        }

        var steps = copy.map(function (entry) {

            var step = tourAnchor(entry.at);

            // A step that names an id is looked up when the step runs rather
            // than now: a control may be switched on between the tour being
            // set up and the tour being watched.  The two menu steps name no
            // id at all and take their targets from their opener instead.
            if (step.target) {

                var id = step.target;
                step.target = function () { return document.getElementById(id); };
            }

            step.title = entry.title;
            step.text = entry.text;

            if ((entry.at === 'tree') || (entry.at === 'all_row') || (entry.at === 'artifacts')) {
                step.skipIf = function () { return !treeOnScreen(); };
            }

            if (entry.at === 'menu') {
                step.before = tourOpenSampleMenu;
                step.after = tourCloseMenu;
                step.target = function () { return tourMenuTargets; };
            }

            if (entry.at === 'selection') {

                step.before = tourPickSample;
                step.after = tourDropSample;

                // An empty folder has nothing to pick, so the bar has nothing
                // to say and the step would ring a row of counts.
                step.skipIf = function () { return state.ordered.length === 0; };
            }

            if (entry.at === 'tree_menu') {
                step.before = tourOpenTreeMenu;
                step.after = tourCloseMenu;
                step.target = function () { return tourMenuTargets; };

                // No tree on the screen, so no tree menu to show either.
                // Asked before anything is opened, which saves opening a menu
                // only to close it again.
                step.skipIf = function () { return !treeOnScreen(); };
            }

            return step;
        });

        PgTour.register({
            key: PG_TOUR.key,
            seen: PG_TOUR.seen,
            saveToken: PG_TOUR.token,
            labels: PG_TOUR.labels,
            steps: steps,

            // The grid and the tree arrive over the network.  The header asks
            // the engine to start as soon as the page is parsed, which is
            // sooner than that, so the engine is told to hold this one back
            // until there is something on the screen to ring.
            ready: function () { return tourContentReady; },
        });

        var item = document.getElementById('tour_menu_item');

        // By key: more than one tour is registered on this page.  The frame of
        // the software has its own, played from the menu at the top right, and
        // a bare start() would run that one from here instead of this screen's.
        if (item) { item.addEventListener('click', function () { PgTour.start(PG_TOUR.key); }); }
    }

    // ── Boot ────────────────────────────────────────────────────────────

    applyPaneState('explorer_preview_pane', 'pg_explorer_preview_open', true);
    syncPaneButtons();
    verifyShortcuts();

    // Tile size, as this browser last left it. Read through the same list the
    // menu uses, so a value from an older build that no longer names a size
    // falls back rather than writing nonsense into the custom properties.
    (function () {

        var stored = storageGet('pg_explorer_tile');

        if (stored && TILE_SIZES.some(function (size) { return size.key === stored; })) { state.tileSize = stored; }

        applyTileSize();
    })();

    // Ctrl and the wheel, the way a viewer resizes anything. Not passive: the
    // point is to take the gesture off the browser's own page zoom, and a
    // passive listener is not allowed to.
    document.getElementById('explorer_content').addEventListener('wheel', function (event) {

        if ((!event.ctrlKey) && (!event.metaKey)) { return; }
        if (state.viewType !== 'grid') { return; }

        event.preventDefault();
        stepTileSize((event.deltaY < 0) ? 1 : -1);

    }, { passive: false });

    // Live chat draws its bubble over the bottom right corner, and that is
    // where the status bar now keeps its buttons.
    //
    // The question waits for the document: this script is inline, so it runs
    // while the page is still being parsed and the launcher is printed further
    // down with the footer. Asking now always answers "no chat here".
    document.addEventListener('DOMContentLoaded', function () {
        if (document.getElementById('pg-chat-root')) {
            document.getElementById('explorer_app').classList.add('has-chat-launcher');
        }
    });

    tourSetup();

    attachDragHandlers();
    watchListBreakpoints();

    // Opened on the ERP folders: documents are read newest first, and the
    // branch is drawn open so it is plain where on the screen they are.
    if (insideErp()) {
        state.sortOutsideErp = state.sort;
        state.sort = { key: 'date', dir: 'desc' };
        setErpTreeOpen(true);
    } else if (state.erpAllowed && (storageGet('pg_explorer_erp_open') === '1')) {
        setErpTreeOpen(true);
    }

    // Shown once Bootstrap's script has run (a deferred module on Bootstrap 6),
    // so a message never stops the listing below from loading.
    pgUI.ready(function () {
        SERVER_MESSAGES.forEach(function (entry) {
            toast(entry.message, entry.type === 'success', null, { html: true, tone: entry.type === 'warning' ? 'warning' : '', sticky: entry.type !== 'success' });
        });
    });

    // The tour opens itself only once the grid and the tree have arrived. A
    // tour that starts against a loading screen rings empty boxes and its
    // right-click step has nothing to right-click. It starts the moment they
    // have, with no pause of its own, and the engine leaves it for a later
    // visit if a click or a key reached the screen first.
    load(insideCatalog() ? state.groupId : state.folderId, function () {

        loadTreeChildren(treeRootList, 0, function () {

            highlightTree();

            tourContentReady = true;

            if (window.PgTour) { PgTour.autoStart(0); }
        });

        // Asked for by the left menu, and done once: the address is rewritten
        // by the listing, so a refresh does not ask again.
        var initialAction = '<?php echo $initial_action; ?>';
        var initialShortLink = <?php echo (int) $initial_short_link; ?>;
        var initialFileId = <?php echo (int) $initial_file_id; ?>;

        // ?file=N&window=1: the file's window, once its folder is listed (the
        // listing has chosen it). The server reads the file again and decides
        // whether this person may edit it; a refusal is its toast.
        if ((initialAction === 'file_window') && (initialFileId > 0)) {
            fetchFileEditor(initialFileId, findItem('file', initialFileId));
        }

        // ?file=N&canvas=1 and ?file=N&send=1, from a picture's card under an
        // assistant's answer.
        if ((initialAction === 'canvas') && (initialFileId > 0) && findItem('file', initialFileId)) {
            openImageEditorFor(findItem('file', initialFileId));
        }

        if ((initialAction === 'ws_send') && (initialFileId > 0)) {
            openWsSend(findItem('file', initialFileId) || { kind: 'file', id: initialFileId, name: '' });
        }

        if ((initialAction === 'upload') && newActions().upload) { openUploadModal(); }
        if ((initialAction === 'create_file') && newActions().file) { createFile(); }

        // Sent here by a page's panel on the front end.
        if ((initialAction === 'create_short_link') && newActions().short_link) {
            openShortLinkWizard(null, initialShortLink);
        }

        // The listing has already run by this point, so the link is in hand
        // and the window can open on it rather than asking the server again.
        if (initialAction === 'edit_short_link') {

            var wanted = (state.items.files || []).filter(function (row) {
                return row.short_link && (parseInt(row.id, 10) === initialShortLink);
            })[0];

            if (wanted) { openShortLinkWizard(wanted); }
        }
    });
})();
</script>
</main>
<?php
// The design chooser behind New Page (the visual page).
if (($user['role'] < 2) && ($explorer_area != 'catalog')) {
    echo pg_designer_target_modal();
}

// window.pgImageEditor: an inline loader that fetches the image editor's
// files the first time a picture is opened in it.
echo pg_image_editor_includes();

echo output_footer();

// The messages above were rendered, so their session forms are cleared the
// same way the classic screens clear their own.
$liveform->remove_form('view_folder_and_files');
$liveform_pages->remove_form('view_pages');
$liveform_folders->remove_form('view_folders');

if ($liveform_groups) {
    $liveform_groups->remove_form('view_product_groups');
}
?>
