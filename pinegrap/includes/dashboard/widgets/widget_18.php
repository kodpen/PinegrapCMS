<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Dashboard widget 18 - File Management: images that can be made lighter and the heaviest files.
 *
 * Loaded and called by includes/dashboard/widgets.php; see that file for the
 * contract every widget follows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_WIDGETS')) {
    exit;
}

function pg_dashboard_widget_18($request, $user)
{
    // ── File Management ─────────────────────────────────────
    //
    // Two lists, in the order an operator acts on them: images
    // that can still be made lighter without changing how they
    // look, then the heaviest files on the site whatever their
    // type.
    //
    // Keeps the id of the Admin Notes widget it replaced, so a
    // dashboard whose stored order already contains "18" picks
    // this up in the same slot with no reset and no migration.
    //
    // Scoped to what the user may actually edit, so the widget
    // never advertises a file that answers with access denied on
    // click:
    //
    //   0 administrator  everything
    //   1 designer       everything
    //   2 manager        design files excluded — optimize.php
    //                    refuses them above role 1, so listing
    //                    them would only produce a dead end
    //   3 contributor    design files excluded, and narrowed to
    //                    the folders granted with edit rights
    //
    // Archived folders are left out for everyone, matching the
    // File Manager's Files view, which shows them only under its
    // Archived files scope.

    // Above this an image is too heavy for a web page however
    // well it is compressed, so it is reported even when the row
    // is already flagged optimized. Optimizing strips metadata
    // and recompresses; it does not resize, and a 6000 px photo
    // stays a 6000 px photo. Those rows get a resize suggestion
    // instead of an optimize button, because that is the only
    // thing left that would help.
    $fm_large_image_bytes = pg_dashboard_files_large_image_bytes();

    // The optimize list is the one that gets worked through, so
    // it carries the longer allowance. The size list only has to
    // answer "what is taking up the room", which the top few do.
    $fm_optimize_limit = 10;
    $fm_largest_limit  = 5;

    // Exactly what optimize_image() accepts. 'tif' is absent on
    // purpose: optimize.php refuses that spelling, so offering the
    // button for one would hand the operator a guaranteed error.
    $fm_optimizable_types = pg_optimizable_image_types();

    // Without one of these there is nothing to run the image
    // through, so the button is withheld rather than offered and
    // then failing.
    $fm_optimizer_available = (extension_loaded('imagick') || extension_loaded('gd'));

    // Printed in the shrink button's tooltip.
    $fm_image_settings = pg_image_settings();
    $fm_resize_target  = $fm_image_settings['file_max_dimension'];

    $fm_where = pg_dashboard_files_where($user);
    $fm_no_access = ($fm_where === null);

    $fm_optimize_items = array();
    $fm_largest_items  = array();
    $fm_optimize_total = 0;

    pg_picture_load();

    if (!$fm_no_access) {

        $fm_needs = pg_dashboard_files_needs_optimizing($user, $fm_optimize_limit);
        $fm_optimize_items = $fm_needs['items'];
        $fm_optimize_total = $fm_needs['total'];

        // Every type, not just images: a 40 MB video or an
        // uncompressed PDF costs the same disk and the same
        // backup as a photo does.
        $fm_result = mysqli_query(
            db::$con,
            "SELECT
                files.id,
                files.name,
                files.type,
                files.size
             FROM files
             LEFT JOIN folder ON files.folder = folder.folder_id
             WHERE " . $fm_where . pg_picture_tr_hidden_sql('files.id') . "
             ORDER BY files.size DESC, files.id ASC
             LIMIT " . (int) $fm_largest_limit
        );

        $fm_largest_items = $fm_result ? mysqli_fetch_items($fm_result) : array();
    }

    // File names carry meaning at both ends — what it is at the
    // front, what it is at the back — so long ones lose the
    // middle rather than either edge.
    $fm_shorten = function ($fm_text, $fm_max = 30) {

        if (mb_strlen($fm_text) <= $fm_max) {
            return $fm_text;
        }

        $fm_head = (int) floor(($fm_max - 1) / 2);
        $fm_tail = $fm_max - 1 - $fm_head;

        return mb_substr($fm_text, 0, $fm_head) . '…' . mb_substr($fm_text, -$fm_tail);
    };

    $fm_optimize_rows = '';

    foreach ($fm_optimize_items as $fm_item) {

        $fm_size      = (int) $fm_item['size'];
        $fm_too_large = ($fm_size > $fm_large_image_bytes);
        $fm_can_run   = pg_dashboard_files_can_optimize($fm_item, $fm_optimizer_available);

        // Read from the cached column only. Filling it in means
        // decoding and recompressing the image; a dashboard that
        // every logged-in user loads is the wrong place to start
        // that work.
        $fm_percent = '';

        if ($fm_can_run
            && ($fm_item['optimization_percent'] !== null)
            && ($fm_item['optimization_percent'] !== '')
            && ((int) $fm_item['optimization_percent'] > 0)
        ) {
            $fm_percent = '<span class="ps-1" style="font-size:.625rem">' . h(lang(array('string' => '{var:1}%', 'vars' => (int) $fm_item['optimization_percent']))) . '</span>';
        }

        // Whether the row can be made narrower rather than only
        // lighter. Read from the cached dimension columns, never
        // measured here: this widget loads on every visit to the
        // dashboard, and opening ten image headers to draw a
        // button is exactly the kind of work that does not belong
        // on that path. An unmeasured row simply does not get the
        // button until some file screen has measured it.
        $fm_can_resize = ($fm_optimizer_available
            && in_array(mb_strtolower($fm_item['type']), $fm_optimizable_types)
            && ($fm_item['image_width'] !== null) && ($fm_item['image_width'] !== '')
            && pg_image_can_be_resized($fm_item['image_width'], $fm_item['image_height']));

        $fm_action = '';

        // send_to is a fixed keyword rather than a URL: optimize.php
        // turns it into a hard-coded address, so nothing a visitor
        // puts in the query string can become a redirect target.
        if ($fm_can_run) {

            $fm_action .= '
            <a class="btn btn-sm btn-outline theme-success border-0 py-0 px-1 flex-shrink-0 d-flex align-items-center"
               title="' . lang('Optimize this image') . '"
               href="optimize.php?id=' . h($fm_item['id']) . get_token_query_string_field() . '&amp;send_to=welcome"><i class="bi bi-fast-forward-circle"></i>' . $fm_percent . '</a>';
        }

        // Both buttons can appear on the same row, and that is the
        // point: compressing and shrinking are different jobs, and
        // an image can want one, the other or both. The shrink is
        // offered even when the row is already flagged optimized,
        // because compression never made anything narrower.
        if ($fm_can_resize) {

            $fm_action .= '
            <a class="btn btn-sm btn-outline theme-warning border-0 py-0 px-1 flex-shrink-0 d-flex align-items-center"
               title="' . lang(array('string' => 'Resize to {var:1} pixels and optimize', 'vars' => array($fm_resize_target))) . '"
               href="optimize.php?id=' . h($fm_item['id']) . get_token_query_string_field() . '&amp;mode=resize&amp;send_to=welcome"><i class="bi bi-arrows-angle-contract"></i></a>';

        } elseif (!$fm_can_run && $fm_too_large && (!$fm_item['design'])) {

            // Heavy, already compressed, and not wide enough for
            // the shrink to help — so the only thing left is a
            // person deciding what to do with it.
            //
            // Design files are left out: this list is about heavy
            // pictures on the site, and a design file belongs to the
            // designers. The row still carries the size warning, it
            // just has nothing to offer.
            $fm_action .= '
            <button type="button" class="btn btn-sm btn-outline theme-secondary border-0 py-0 px-1 flex-shrink-0 d-flex align-items-center"
               title="' . lang('Edit in Artifact Canvas') . '" aria-label="' . lang('Edit in Artifact Canvas') . '"
               data-pg-image-edit="' . h($fm_item['name']) . '">' . pg_design_canvas_icon_one_colour() . '</button>' . pg_image_editor_includes();
        }

        $fm_note = '';

        if ($fm_too_large) {
            $fm_note = '
            <div class="fg-warning" style="font-size:.625rem;line-height:1.3">' . lang('The file is very large, please make it smaller if possible.') . '</div>';
        }

        $fm_optimize_rows .= '
        <div class="mb-3">
            <div class="d-flex align-items-center" style="gap:6px">
                <span class="text-truncate flex-fill" style="font-size:.75rem" title="' . h($fm_item['name']) . '">' . h($fm_shorten($fm_item['name'])) . '</span>
                <span class="fg-secondary flex-shrink-0" style="font-size:.6875rem">' . h(convert_bytes_to_string($fm_size, 1)) . '</span>
                ' . $fm_action . '
            </div>
            ' . $fm_note . '
        </div>';
    }

    if ($fm_optimize_rows === '') {
        $fm_optimize_rows = '
        <div class="text-center py-5">
            <i class="bi bi-check2-circle d-block mb-1 fg-success" style="font-size:1.375rem;opacity:.8"></i>
            <p class="fg-secondary mb-0" style="font-size:.75rem">' . lang('Congratulations, there are no files that need optimizing.') . '</p>
        </div>';
    }

    // Bars are scaled against the biggest file on the list rather
    // than an absolute ceiling: with one 200 MB archive present,
    // every other bar would round away to nothing.
    $fm_peak = 0;

    foreach ($fm_largest_items as $fm_item) {
        if ((int) $fm_item['size'] > $fm_peak) {
            $fm_peak = (int) $fm_item['size'];
        }
    }

    $fm_largest_rows = '';

    foreach ($fm_largest_items as $fm_item) {

        $fm_size  = (int) $fm_item['size'];
        $fm_width = ($fm_peak > 0) ? (int) round(100 * $fm_size / $fm_peak) : 0;

        if ($fm_width < 3) {
            $fm_width = 3;
        }

        // One neutral colour for every bar. A large video or
        // archive is not a fault the way an unoptimized photo is,
        // and colouring it as one would train the operator to
        // ignore the warning that does mean something.
        $fm_largest_rows .= '
        <div class="mb-3">
            <div class="d-flex align-items-center justify-content-between" style="gap:6px">
                <a class="text-truncate text-decoration-none" style="font-size:.75rem"
                   title="' . h($fm_item['name']) . '"
                   href="view_folders.php?file=' . (int) $fm_item['id'] . '&amp;window=1">' . h($fm_shorten($fm_item['name'])) . '</a>
                <span class="fg-secondary flex-shrink-0" style="font-size:.6875rem">' . h(convert_bytes_to_string($fm_size, 1)) . '</span>
            </div>
            <div class="progress mt-1" style="height:4px;background:var(--pg-bg-2)">
                <div class="progress-bar bg-secondary" style="width:' . $fm_width . '%"></div>
            </div>
        </div>';
    }

    if ($fm_largest_rows === '') {
        $fm_largest_rows = '
        <div class="text-center py-5">
            <i class="bi bi-folder2-open d-block mb-1" style="font-size:1.375rem;opacity:.35"></i>
            <p class="fg-secondary mb-0" style="font-size:.75rem">' . lang('No files found.') . '</p>
        </div>';
    }

    // Said out loud only when it applies, so the absent buttons
    // read as a server limitation rather than a broken widget.
    $fm_optimizer_note = '';

    if ((!$fm_optimizer_available) && $fm_optimize_items) {
        $fm_optimizer_note = '
        <div class="px-5 pb-3">
            <div class="fg-secondary" style="font-size:.625rem">' . lang('Image optimization is not available on this server.') . '</div>
        </div>';
    }

    // The upload size cap keeps new heavy pictures from arriving at all
    // (pg_image_upload_cap_apply()); the widget says whether it is on and
    // points to the Images row of Features for whoever may open it.
    $fm_cap_note = '';

    if (($user['role'] <= 2) && pg_schema_has('config', 'image_upload_max_dimension')) {

        $fm_cap = (int) pg_image_settings()['upload_max_dimension'];

        $fm_cap_text = ($fm_cap > 0)
            ? lang(array('string' => 'Pictures larger than {var:1} px are shrunk on upload.', 'vars' => array(pg_format_number($fm_cap, 0))))
            : lang('Pictures are not shrunk on upload.');

        $fm_cap_note = '
        <div class="px-5 pb-3 fg-secondary" style="font-size:.625rem">' . h($fm_cap_text) . '
            <a href="settings_features.php#pgset-images" class="text-decoration-none">' . lang('Images') . '</a>
        </div>';
    }

    $output_data = '
    <div class="card-body p-0 d-flex flex-column" style="overflow-x:hidden;overflow-y:auto">
        <div class="d-flex align-items-center justify-content-between px-5 pt-3 pb-1">
            <span class="fg-secondary" style="font-size:.6875rem">' . lang('Needs optimizing') . '</span>
            <span class="fg-secondary" style="font-size:.625rem">' . pg_format_number($fm_optimize_total, 0) . '</span>
        </div>
        <div class="px-5 pb-1">' . $fm_optimize_rows . '</div>
        ' . $fm_optimizer_note . '
        <div class="d-flex align-items-center justify-content-between px-5 pt-3 pb-1 border-top">
            <span class="fg-secondary" style="font-size:.6875rem">' . lang('Largest files') . '</span>
            <span class="fg-secondary" style="font-size:.625rem">' . lang(array('string' => 'Top {var:1}', 'vars' => pg_format_number($fm_largest_limit, 0))) . '</span>
        </div>
        <div class="px-5 pb-3">' . $fm_largest_rows . '</div>
        ' . $fm_cap_note . '
    </div>
    <div class="card-footer border-0 bg-reset py-1 text-center">
        <a href="view_folders.php?view=files" class="text-decoration-none" style="font-size:.6875rem">'
        . lang('Files') . ' <i class="bi bi-arrow-right-short"></i></a>
    </div>';

    $response = array(
        'status' => 'success',
        'message' => 'Action Success',
        'data' => $output_data,
    );
    return $response;
}

/**
 * The files condition for what the person may edit: archived folders and
 * the Recycle Bin left out, design files only for designers and
 * administrators, a contributor narrowed to the folders granted. Shared
 * with the new dashboard's File management card.
 *
 * @param array $user
 * @return string|null SQL condition on files and folder; null when nothing
 *                     is granted
 */
function pg_dashboard_files_where($user)
{
    $fm_where = "(folder.folder_archived = '0')";

    // A folder in the Recycle Bin is not archived itself, so its files are
    // left out by the bin's folder ids.
    $fm_where .= pg_designer_not_binned_sql('files.folder');

    // Design files belong to designers and administrators.
    if ($user['role'] > 1) {
        $fm_where .= " AND (files.design = '0')";
    }

    // Contributors see only the folders they were granted edit
    // rights on, plus those folders' children. Resolved into the
    // WHERE clause rather than by filtering rows afterwards: on a
    // site with thousands of files, reading them all to discard
    // most would make this the most expensive card on a dashboard
    // that reloads on every visit.
    if ($user['role'] == 3) {

        $fm_folders = get_folders_that_user_has_access_to($user['id']);

        if ($fm_folders) {

            $fm_folder_ids = array();

            foreach ($fm_folders as $fm_folder_id) {
                $fm_folder_ids[] = "'" . e($fm_folder_id) . "'";
            }

            $fm_where .= " AND (files.folder IN (" . implode(',', $fm_folder_ids) . "))";

        } else {
            // Granted nothing: no query can return a row this user
            // is allowed to touch.
            return null;
        }
    }

    return $fm_where;
}

/**
 * Above this size an image is too heavy for a web page however well it is
 * compressed, so it is listed as needing work even when already optimized.
 *
 * @return int bytes
 */
function pg_dashboard_files_large_image_bytes()
{
    return 3 * 1024 * 1024;
}

/**
 * The condition for an image that needs optimizing, one pass for both
 * reasons a picture lands on the list: never optimized and of a type
 * optimize.php accepts (an unoptimized .tif is left out, since no action
 * can clear it), or over the size ceiling whatever the flag and the type.
 * Pure.
 *
 * @param array $optimizable pg_optimizable_image_types()
 * @param int   $large       bytes, pg_dashboard_files_large_image_bytes()
 * @return string SQL condition on files
 */
function pg_dashboard_files_optimize_condition($optimizable, $large)
{
    // Everything counted as an image, the wider set: the column stores the
    // extension as uploaded, and a .tif too heavy for a page is still too
    // heavy even though nothing here can recompress it.
    $images = array('jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'tif', 'webp');

    $quote = function ($types) {
        $out = array();

        foreach ($types as $type) {
            $out[] = "'" . preg_replace('/[^a-z0-9]/', '', strtolower((string) $type)) . "'";
        }

        return implode(',', $out);
    };

    return "(((LOWER(files.type) IN (" . $quote($optimizable) . ")) AND (files.optimized = '0'))
              OR ((LOWER(files.type) IN (" . $quote($images) . ")) AND (files.size > " . (int) $large . ")))";
}

/**
 * Whether a listed image gets the one-click "Optimize this image" link:
 * never optimized, of a type optimize.php accepts, and an optimizer
 * (Imagick or GD) on the server, so the link is never a sure error. Pure.
 *
 * @param array $file      a row of pg_dashboard_files_needs_optimizing()
 * @param bool  $available extension_loaded('imagick') || extension_loaded('gd')
 * @return bool
 */
function pg_dashboard_files_can_optimize($file, $available)
{
    return empty($file['optimized'])
        && $available
        && in_array(mb_strtolower((string) ($file['type'] ?? '')), pg_optimizable_image_types(), true);
}

/**
 * The images that need optimizing among the files the person may edit,
 * largest first, and how many there are in all. Shared by widget 18 and the
 * new dashboard's Needs optimizing part of File management.
 *
 * @param array $user
 * @param int   $limit rows read
 * @return array items (rows of files), total
 */
function pg_dashboard_files_needs_optimizing($user, $limit)
{
    $where = pg_dashboard_files_where($user);

    if ($where === null) {
        return array('items' => array(), 'total' => 0);
    }

    $condition = pg_dashboard_files_optimize_condition(pg_optimizable_image_types(), pg_dashboard_files_large_image_bytes());

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    // A language's picture of a translated Artifact Canvas picture is in no
    // file list: it is made again from its source, never optimized by hand.
    $where .= pg_picture_tr_hidden_sql('files.id');

    $result = mysqli_query(
        db::$con,
        "SELECT
            files.id,
            files.name,
            files.type,
            files.size,
            files.optimized,
            files.optimization_percent,
            files.image_width,
            files.image_height,
            files.design
         FROM files
         LEFT JOIN folder ON files.folder = folder.folder_id
         WHERE " . $where . "
           AND " . $condition . "
         ORDER BY files.size DESC, files.id ASC
         LIMIT " . max(1, (int) $limit)
    );

    // The list is capped, so the count tells whether it is the whole
    // backlog or the top of it.
    $total = (int) db_value(
        "SELECT COUNT(*)
         FROM files
         LEFT JOIN folder ON files.folder = folder.folder_id
         WHERE " . $where . "
           AND " . $condition
    );

    return array('items' => $result ? mysqli_fetch_items($result) : array(), 'total' => $total);
}
