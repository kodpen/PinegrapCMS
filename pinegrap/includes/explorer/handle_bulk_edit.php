<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The file manager's bulk page and bulk file edit sub-actions: the choices
 * each panel can offer and the apply. Each handler answers through
 * respond(), which ends the request.
 * Called by pg_explorer_handle() and loaded by view_folder_and_files_f.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_bulk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');

// A text that ends like a sentence: a full stop is added when it has none.
function pg_explorer_sentence_end($text)
{
    if (mb_substr($text, -1) !== '.') {
        $text .= '.';
    }

    return $text;
}

// A bulk page edit's answer: a page refused, or a value left alone
// (pg_page_bulk_left_alone(): a style on a page the visual editor opens, the
// sitemap switch on a noindex page or a type the site map does not list),
// makes it partial; error when nothing was let through and something was
// refused.
function pg_explorer_bulk_pages_status($updated, $errors, $left_alone)
{
    if (count($errors) == 0) {
        return ($left_alone > 0) ? 'partial' : 'success';
    }

    return ($updated > 0) ? 'partial' : 'error';
}

// The bulk page panel's choices: the styles a manager may pick, and whether
// the noindex/nofollow pair exists.
function pg_explorer_handle_bulk_page_options($type, $request, $user)
{
    $styles = null;

    if ($user['role'] < 3) {
        $styles = array(
            'desktop' => select_style(''),
            'mobile' => get_mobile_style_options(''));
    }

    respond(array(
        'status' => 'success',
        'request' => $type,
        'noindex_ready' => pg_page_noindex_ready(),
        'styles' => $styles));
}

// Every field is optional; only what the panel actually set gets
// written. Each page is let through only with edit access to its folder,
// and pg_page_bulk_decide() applies the page screen's rules to it: the
// style for staff only and never on a page the visual editor opens, the
// sitemap switch by page type and noindex, the SEO stale mark and the
// site-search keyword cloud.
function pg_explorer_handle_pages_bulk_edit($type, $request, $user)
{
    $items = isset($request['items']) ? $request['items'] : array();
    $set = (isset($request['set']) && is_array($request['set'])) ? $request['set'] : array();

    if ((is_array($items) == false) || (count($items) == 0) || (count($set) == 0)) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    $fields = array('sitemap', 'search', 'comments');

    if (pg_page_noindex_ready()) {
        $fields[] = 'noindex';
        $fields[] = 'nofollow';
    }

    $decide_set = array();

    foreach ($fields as $field) {
        if (isset($set[$field]) && in_array((string) $set[$field], array('0', '1'), true)) {
            $decide_set[$field] = (string) $set[$field];
        }
    }

    if ($user['role'] < 3) {
        if (isset($set['style']) && ((string) $set['style'] !== '')) {
            $decide_set['style'] = (string) (int) $set['style'];
        }

        if (isset($set['mobile_style_id']) && ((string) $set['mobile_style_id'] !== '')) {
            $decide_set['mobile_style'] = (string) (int) $set['mobile_style_id'];
        }
    }

    if (count($decide_set) == 0) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    $pages = array();
    $errors = array();
    $gone = 0;

    foreach ($items as $item) {

        $item_id = (int) (isset($item['id']) ? $item['id'] : 0);

        if ($item_id <= 0) {
            continue;
        }

        // With the page's own styles: the panel writes them to the page,
        // and a style the page already has is no change.
        $page = pg_page_bulk_fetch($item_id, 0);

        if (!$page) {
            $gone++;
            continue;
        }

        if (pg_page_edit_access($page['page_id'], $page['page_folder']) == false) {
            $errors[] = lang(array('string' => 'Access denied for {var:1}.', 'vars' => $page['page_name']));
            continue;
        }

        $pages[(int) $page['page_id']] = $page;
    }

    // Deleted since the window drew them.
    if ($gone > 0) {
        $errors[] = pg_bulk_result_gone_sentence($gone);
    }

    $allowed = array_keys($pages);

    $audit_before = (count($allowed) > 0) ? pg_audit_fetch_many('page', $allowed) : array();

    // A page the visual editor opens keeps its style out of this: it
    // carries its own layout tree, and the style it points at owns the
    // assets that tree was built against, so pointing it at another style
    // breaks it rather than restyling it.
    // Only a page that gets a value it did not have is written, counted and
    // audited; a page whose write failed is named, not counted.
    $tally = pg_page_bulk_tally_start();
    $written = 0;

    foreach ($pages as $page) {
        $decision = pg_page_bulk_decide($page, $decide_set, $user['role']);
        $tally = pg_page_bulk_tally($tally, $page, $decide_set, $decision);

        if ((count($decision['columns']) == 0) && (count($decision['styles']) == 0)) {
            unset($audit_before[(int) $page['page_id']]);
            continue;
        }

        if (!pg_page_bulk_apply($page, $decision, USER_ID)) {
            $errors[] = lang(array('string' => 'The page {var:1} could not be saved.', 'vars' => $page['page_name']));
            unset($audit_before[(int) $page['page_id']]);
            continue;
        }

        $written++;
    }

    pg_audit_record_many('update', 'page', $audit_before);

    if ($written > 0) {
        log_activity((($written == 1) ? lang(array('string' => '{var:1} page was updated', 'vars' => 1)) : lang(array('string' => '{var:1} pages were updated', 'vars' => $written))), $_SESSION['sessionusername']);
    }

    // Said rather than left to be noticed: an operator who picked a
    // style or the sitemap switch and saw nothing change on half the list
    // would go looking for a bug.
    $left_alone = pg_page_bulk_left_alone($tally);

    // The skip notes below are appended as their own sentences, so the
    // count has to end like one.
    if ($written > 0) {
        $bulk_pages_message = pg_explorer_sentence_end((($written == 1) ? lang(array('string' => '{var:1} page was updated', 'vars' => 1)) : lang(array('string' => '{var:1} pages were updated', 'vars' => $written))));
    } elseif ((count($left_alone) == 0) && (count($errors) == 0)) {
        $bulk_pages_message = lang('No change detected.');
    } else {
        $bulk_pages_message = '';
    }

    // The refusals come after what was done, so a partial answer still says
    // how many pages were updated.
    $message = implode(' ', array_filter(array_merge(array($bulk_pages_message), $left_alone, $errors), 'strlen'));

    respond(array(
        'status' => pg_explorer_bulk_pages_status($written, $errors, count($left_alone)),
        'request' => $type,
        'updated' => $written,
        'style_skipped' => $tally['style_skipped'],
        'errors' => $errors,
        'message' => $message));
}

// The folder list is not here: explorer_folder_options already builds
// it, filtered to what this operator may write to, and the upload
// window and the file window both read it. One list, three panels.
function pg_explorer_handle_bulk_file_options($type, $request, $user)
{
    $bulk_image_settings = pg_image_settings();

    respond(array(
        'status' => 'success',
        'request' => $type,
        // The design flag is a designer's decision, the rule
        // edit_files.php applies and the one the right-click menu
        // already follows.
        'is_designer' => ($user['role'] <= 1),
        'resize_trigger' => (int) $bulk_image_settings['file_resize_trigger'],
        'resize_target' => (int) $bulk_image_settings['file_max_dimension']));
}

// What edit_files.php did to a checked list, on the selection: move to
// a folder, set or clear the design flag, and write a description.
// Every field is optional and untouched fields are not written.
//
// Optimizing is deliberately not here. The screen already has it --
// one endpoint, the progress bar and the per-file report the operator
// knows -- so the panel runs that afterwards rather than growing a
// second copy of it on this side.
function pg_explorer_handle_files_bulk_edit($type, $request, $user)
{
    $items = isset($request['items']) ? $request['items'] : array();
    $set = (isset($request['set']) && is_array($request['set'])) ? $request['set'] : array();

    if ((is_array($items) == false) || (count($items) == 0) || (count($set) == 0)) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    $assignments = array();
    $target_folder_id = 0;

    if (isset($set['folder_id']) && ((string) $set['folder_id'] !== '')) {

        $target_folder_id = (int) $set['folder_id'];

        // Checked once for the whole run rather than per file: the
        // destination is the same for all of them, and a refusal is
        // about the folder, not about any one file.
        if (($target_folder_id <= 0) || (check_edit_access($target_folder_id) == false) || pg_recycle_is_inside($target_folder_id)) {
            respond(array('status' => 'error', 'message' => lang('You do not have access to move files to the folder that you selected')));
        }

        $assignments[] = "folder = '" . e($target_folder_id) . "'";
    }

    // Only a designer may change it, and the switch is not drawn for
    // anyone else -- so for anyone else it is simply not read.
    if (($user['role'] <= 1) && isset($set['design']) && in_array((string) $set['design'], array('0', '1'), true)) {
        $assignments[] = "design = '" . e($set['design']) . "'";
    }

    // Three states, not two: leave it alone, write this text, or empty
    // it. "Replace with nothing" and "do not touch" are different
    // instructions and a blank box cannot tell them apart on its own.
    if (isset($set['description_mode'])) {

        if ((string) $set['description_mode'] === 'clear') {
            $assignments[] = "description = ''";

        } elseif ((string) $set['description_mode'] === 'set') {
            $assignments[] = "description = '" . e(isset($set['description']) ? (string) $set['description'] : '') . "'";
        }
    }

    if (count($assignments) == 0) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    $allowed = array();
    $errors = array();
    $gone = 0;
    $held = ($target_folder_id > 0) ? pg_explorer_refused_files($items, $user, true) : array();

    foreach ($items as $item) {

        $item_id = (int) (isset($item['id']) ? $item['id'] : 0);

        if ($item_id <= 0) {
            continue;
        }

        $file = db_item("SELECT id, name, folder, design FROM files WHERE id = '" . e($item_id) . "'");

        if (!$file || pg_folder_hidden($file['folder'])) {
            $gone++;
            continue;
        }

        // The two rules every file action applies: edit rights on the
        // folder it sits in, and designer rank for a design file.
        if (
            (check_edit_access($file['folder']) == false)
            || (($file['design'] == 1) && ($user['role'] > 1))
        ) {
            $errors[] = lang(array('string' => 'Access denied for {var:1}.', 'vars' => $file['name']));
            continue;
        }

        // A file in the bin waits under a parked name: it leaves by a
        // restore, never by a folder written alone.
        if (($target_folder_id > 0) && pg_folder_holds_binned_row($file['folder'], pg_recycle_folder_id(false))) {
            $errors[] = pg_recycle_binned_message($file['name'], $file['id']);
            continue;
        }

        // Closed by the folder it lies in, it would open in another.
        if (in_array((int) $file['id'], $held, true)) {
            $errors[] = pg_file_held_message($file['name']);
            continue;
        }

        $allowed[] = (int) $file['id'];
    }

    if ($gone > 0) {
        $errors[] = pg_bulk_result_gone_sentence($gone);
    }

    $message = (count($allowed) == 1) ? lang(array('string' => '{var:1} file was updated', 'vars' => 1)) : lang(array('string' => '{var:1} files were updated', 'vars' => count($allowed)));

    if (count($allowed) > 0) {
        $audit_before = pg_audit_fetch_many('files', $allowed);

        pg_cloudflare_note_files($allowed);

        db(
            "UPDATE files
            SET
                " . implode(",\n                        ", $assignments) . ",
                timestamp = UNIX_TIMESTAMP(),
                user = '" . e($user['id']) . "'
            WHERE id IN (" . implode(',', $allowed) . ")");

        pg_audit_record_many('update', 'files', $audit_before);

        // Stored files just marked as design files have to be on the disk.
        if (isset($set['design']) && ((string) $set['design'] === '1') && ($user['role'] <= 1)) {
            pg_file_storage_bring_home($allowed);
        }

        log_activity($message, $_SESSION['sessionusername']);
    }

    respond(array(
        'status' => (count($errors) == 0) ? 'success' : ((count($allowed) > 0) ? 'partial' : 'error'),
        'request' => $type,
        'updated' => count($allowed),
        'errors' => $errors,
        'message' => (count($errors) > 0)
            ? trim(((count($allowed) > 0) ? pg_explorer_sentence_end($message) : '') . ' ' . implode(' ', $errors))
            : $message));
}
