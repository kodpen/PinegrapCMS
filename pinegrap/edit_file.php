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
include_once('liveform.class.php');
$liveform = new liveform('edit_file');
validate_area_access($user, 'user');

require_once(PG_FUNCTIONS_DIR . '/includes/forms/design_file_form.php');

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile, an id sent as an array): a
// "not found" screen instead of PHP notices from the unchecked row below or
// an error page.
$id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM files WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

$from = '';
if(isset($_GET['from'])){
    $from = ($_GET['from'] ?? '');
}


// get file's folder in order to validate folder access
$result = db_q("SELECT design, folder FROM files WHERE id = ?", array((string) $_REQUEST['id'])) or output_error('Query failed');
$row = mysqli_fetch_assoc($result);

// The id comes from the request and can point at a file that was deleted
// meanwhile. Stop before the access check: the GET branch would otherwise
// render an empty editor and the delete branch would unlink the bare file
// directory path.
if (!$row) {
    output_error(lang('Sorry, the item could not be found.'), 404);
}

// A document the ERP module keeps is read-only: this screen renames, replaces
// and deletes files, and an issued invoice keeps its PDF. It opens from the
// ERP screens instead.
if (pg_files_include_erp_document(array($_REQUEST['id'] ?? 0, $_POST['id'] ?? 0))) {
    output_error(lang('ERP documents are read-only in the file manager.'));
}

// if the user does not have edit rights to this file's folder,
// or this file is a design file and the user is not a designer or administrator,
// then log activity and output error
if (
    (check_edit_access($row['folder']) == false)
    ||
    (
        ($row['design'] == 1)
        && ($user['role'] > 1)
    )
) {
    log_activity(lang('access denied because user does not have access to file'), $_SESSION['sessionusername']);
    output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// What the built-in editor opens, and what it is allowed to write back.
//
// One list for both, because two lists is how a format ends up editable on
// screen and silently discarded on save -- which is exactly what .key and .pub
// did: the editor drew for them and the write below never ran. Those two are
// still shown, but read only; the DKIM signing key is not something to hand a
// text box for.
$editable_formats = array('json', 'txt', 'svg', 'xml', 'css', 'js', 'html', 'htm');

// Cancel and the breadcrumb go back where the operator came from, when the
// screen that opened this one said where that was.
$back_url = pg_send_to_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_folders.php?view=files');
$viewable_formats = array_merge($editable_formats, array('key', 'pub'));

if (!isset($_POST['name'])) {
    $query = 
        "SELECT 
            files.name,
            files.folder,
            files.description,
            files.type,
            files.size,
            files.design,
            files.optimized,
            files.timestamp,
            folder.folder_name,
            folder.folder_archived,
            user.user_username,
            contacts.first_name AS user_first_name,
            contacts.last_name AS user_last_name
        FROM files 
        LEFT JOIN folder ON files.folder = folder.folder_id
        LEFT JOIN user ON files.user = user.user_id
        LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE files.id = ?";
    $result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');
    $row = mysqli_fetch_array($result);
    
    $file_folder = $row['folder'];
    $file_name = $row['name'];
    $design = $row['design'];
    $optimized = $row['optimized'];
    $folder_archived = $row['folder_archived'];

    // A row whose file is gone from the disk (a site restored without
    // data/files, a file removed by hand) gets a note in place of the
    // preview, and no tool or link that needs the file.
    $on_disk = is_file(FILE_DIRECTORY_PATH . '/' . $file_name);

    // The signing key is listed without its content: it never leaves the
    // server (pg_file_withheld()).
    if (pg_file_withheld($file_name)) {
        $viewable_formats = $editable_formats;
    }
    // Get file content -- only for what the editor actually opens. Every other
    // type is a zip, an image or a font, and pulling one into memory to build a
    // page that never shows it is work nobody sees.
    $code = '';

    if ($on_disk && in_array(mb_strtolower(pathinfo($file_name, PATHINFO_EXTENSION)), $viewable_formats)) {
        $code = file_get_contents(FILE_DIRECTORY_PATH . '/' . $file_name);
    }

    $output_file_name = '';
    
    // if this files folder is archived, then output a notice next to the file name
    if ($folder_archived == '1') {
        $output_file_name = h($file_name . ' [' . lang('ARCHIVED') . ']');
    
    // else output the file name as normal
    } else {
        $output_file_name = h($file_name);
    }

    

    // The preview (or the missing-file note) heads the status column.
    $output_thumbnail = '';
    $output_image_info = '';
    // Get file path
    $file_path = FILE_DIRECTORY_PATH . '/' . $file_name;

    if (!$on_disk) {
        $output_thumbnail = '<div class="alert theme-warning my-7">' . lang('The file is recorded here but is not on the disk.') . '</div>';

    } elseif (mb_strtolower($row['type']) == 'pdf') {
        // PDF preview
        $output_thumbnail = '
                <div class="card my-7">
                    <div class="ratio ratio-16x9">
                        <embed 
                            src="' . OUTPUT_PATH . $file_name . '" 
                            type="application/pdf" 
                            title="' . h($file_name) . '" 
                            class="w-100 h-100" />
                    </div>
                </div>';
            
    } elseif (in_array(mb_strtolower($row['type']), ['mp4', 'webm'])) {
        // Video preview
        $accent_color = get_dominant_area_color(FILE_DIRECTORY_PATH . '/' . $file_name);
        $output_thumbnail = '
                <div class="card my-7 position-relative overflow-hidden" style="background-color:' . h($accent_color) . ';">
                    <div class="ratio ratio-16x9">
                        <video 
                            src="' . OUTPUT_PATH . $file_name . '" 
                            class="w-100 h-100" 
                            controls 
                            preload="metadata" 
                            playsinline>
                            Your browser does not support the video tag.
                        </video>
                    </div>
                </div>';
            
 
    } elseif (in_array(mb_strtolower($row['type']), ['mp3','wav','ogg'])) {
        // Audio preview
        $output_thumbnail = '
                <div class="card my-7 p-3">
                    <audio controls class="w-100">
                        <source src="' . OUTPUT_PATH . $file_name . '" type="audio/' . mb_strtolower($row['type']) . '">
                        Your browser does not support the audio element.
                    </audio>
                </div>';
            
    } elseif (mb_strtolower($row['type']) == 'ico') {
        // ICO preview
        $output_thumbnail = '
                <div class="card my-7 p-5 align-items-center">
                    <img 
                        src="' . OUTPUT_PATH . $file_name . '" 
                        class="img-fluid" 
                        alt="" 
                        style="max-width:128px; height:auto;" />
                </div>';
    }

    // If file type is an image.
    if ($on_disk && (
            (mb_strtolower($row['type']) == 'bmp') ||
            (mb_strtolower($row['type']) == 'gif') ||
            (mb_strtolower($row['type']) == 'jpg') ||
            (mb_strtolower($row['type']) == 'webp') ||
            (mb_strtolower($row['type']) == 'svg') ||
            (mb_strtolower($row['type']) == 'jpeg') ||
            (mb_strtolower($row['type']) == 'png') ||
            (mb_strtolower($row['type']) == 'tif')
    )) {

        $accent_color = get_dominant_area_color(FILE_DIRECTORY_PATH . '/' . $file_name);
        // Set default values
        $image_width = '';
        $image_height = '';
        $data_src = '';
        // If SVG, parse XML manually
        if (mb_strtolower($row['type']) == 'svg') {
            $svg_content = @file_get_contents($file_path);
            if ($svg_content !== false) {
                $svg = @simplexml_load_string($svg_content);
                if ($svg !== false) {
                    $attributes = $svg->attributes();
                    if (isset($attributes->width)) {
                        $image_width = preg_replace('/[^0-9.]/', '', (string)$attributes->width);
                    }
                    if (isset($attributes->height)) {
                        $image_height = preg_replace('/[^0-9.]/', '', (string)$attributes->height);
                    }
                }
            }
            // Output version check
            $data_src = OUTPUT_PATH . $file_name . '?v=' . @filemtime(FILE_DIRECTORY_PATH . '/' . $file_name);

        } else {
            // For raster formats, the size as shown: a phone portrait stored
            // on its side is taller than wide (pg_image_display_size()).
            list($shown_width, $shown_height) = pg_image_display_size($file_path);
            if ($shown_width > 0) {
                $image_width = $shown_width;
                $image_height = $shown_height;
            }
            
            
            // Output version check
            // The ?v= stamp shows a changed picture; the screen itself goes out
            // as every panel screen does (private, no-cache, pg_panel_cache_headers()).
            $data_src = OUTPUT_PATH . $file_name . '?v=' . @filemtime(FILE_DIRECTORY_PATH . '/' . $file_name);
        }
        // Set the maximum dimension size for the image.
        $max_dimension = 1920;
        // Call function to resize image if dimensions are valid
        if (is_numeric($image_width) && is_numeric($image_height)) {
            $thumbnail_dimensions = get_thumbnail_dimensions($image_width, $image_height, $max_dimension);
            $output_image_info = h(pg_image_dimensions_label($image_width, $image_height));
        }

       
        
        

        $output_thumbnail = '
            <div class="card my-7 position-relative overflow-hidden" style="background-color:' . h($accent_color) . ';">
                <a href="' . OUTPUT_PATH . h($file_name) . '" class="stretched-link" target="_blank" tabindex="-1" aria-hidden="true"></a>
                <img style="width: auto; height: auto; max-width: 100%; max-height: 300px; position: relative; z-index: 1;" class="card-img object-fit-contain lazy" alt="" src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/loading.gif" data-src="' . $data_src . '" />
            </div>';

    }

    // If this file has not been optimized yet, and it is an image type that we support, then
    // show optimize button in button bar and edit image link

    $optimize_button = '';
    $image_buttons = '';
    $output_rotate_form = '';
    $output_convert_rows = '';
    // Convert file size to a user friendly output.
    $output_file_size = convert_bytes_to_string ($row['size']);
    // get file extension
    $file_extension = mb_strtolower(mb_substr($file_name, mb_strrpos($file_name, '.') + 1));
    $file['type'] = mb_strtolower($row['type']);

    // Map extension to the editor's language (pg_code_editor_language())
    switch ($file_extension) {
        case 'css':
            $code_type = 'css';
            break;
        case 'js':
            $code_type = 'javascript';
            break;
        case 'json':
            $code_type = 'application/json';
            break;
        case 'svg':
        case 'xml':
            $code_type = 'xml';
            break;
        // The tags, plus the CSS inside <style> and the JavaScript inside
        // <script>.
        case 'html':
        case 'htm':
            $code_type = 'mixed';
            break;
        case 'txt':
        case 'key':
        case 'pub':
        default:
            $code_type = 'text/plain';
            break;
    }
    $output_file_content_row = '';


    if (in_array($file_extension, $viewable_formats)) {

        $read_only = (in_array($file_extension, $editable_formats) == false);
        $edit_file_button_value = 'Edit ' . strtoupper($file_extension);
        $output_file_content_row = '
            <div class="card my-7">
                <h2 class="card-header bg-reset border-0 pg-title-section">
                    ' . lang('File Content') . '
                </h2>
                <div class="card-body">
                    <div class="row">
                        <div class="col-12 my-3">
                            <label class="form-label" for="code">' . lang( array('string'=>'{var:1} file','vars'=>strtoupper($file_extension)) )
                                . ($read_only ? ' <span class="badge theme-secondary">' . lang('Read only') . '</span>' : '') . '</label>
                            <div id="edit_custom">
                                <textarea name="code" id="code" rows="25" cols="60" wrap="off"' . ($read_only ? ' readonly="readonly"' : '') . '>' . h($code) . '</textarea>
                                ' . pg_code_editor_attach(array('id' => 'code', 'code_type' => $code_type, 'readonly' => $read_only)) . '
                            </div>
                        </div>
                    </div>
                </div>
            </div>';
        
        $edit_file_button_label = lang( array('string'=>'Edit {var:1}','vars'=>strtoupper($file_extension)) );
    }


    // SVG → raster conversion UI
    if ($on_disk && $file['type'] === 'svg') {
        $svg_w = (is_numeric($image_width)  && $image_width  > 0) ? (int)$image_width  : 0;
        $svg_h = (is_numeric($image_height) && $image_height > 0) ? (int)$image_height : 0;
        $output_convert_rows = '
            <div class="card my-7">
                <h2 class="card-header bg-reset border-0 pg-title-section">
                    ' . lang('Convert') . '
                </h2>
                <div class="card-body">
                    <div class="col-12 my-3">
                        <div class="form-field">
                            <div class="switch"><input class="collapse-switcher" type="checkbox" id="convert_svg_raster" name="convert_svg_raster" value="1" data-bs-target="#convert_svg_raster_row"></div>
                            <label class="" for="convert_svg_raster">' . lang('Convert this SVG to PNG, JPEG or WebP') . '</label>
                        </div>
                        <div class="collapse popover fade bs-popover-bottom p-0 mb-3" id="convert_svg_raster_row">
                            <div class="popover-arrow" style="position:absolute;left:0;transform:translate(59px,0)"></div>
                            <div class="popover-body">
                                <div class="row g-3 align-items-end">
                                    <div class="col-auto">
                                        <label class="form-label mb-1">' . lang('Format') . '</label>
                                        <select class="form-control form-control-sm" name="svg_convert_format" id="svg_convert_format">
                                            <option value="png">PNG</option>
                                            <option value="jpeg">JPEG</option>
                                            <option value="webp">WebP</option>
                                        </select>
                                    </div>
                                    ' . ($svg_w > 0 ? '<div class="col-auto align-self-center mt-5"><small class="fg-secondary">' . $svg_w . ' &times; ' . $svg_h . ' px</small></div>' : '') . '
                                    <div class="col-12 mt-3">
                                        <div class="form-field">
                                            <div class="switch"><input class="" type="checkbox" id="svg_convert_create_copy" name="svg_convert_create_copy" value="1" checked></div>
                                            <label class="" for="svg_convert_create_copy">' . lang('Create a copy instead of replacing the original') . '</label>
                                        </div>
                                    </div>
                                </div>
                                <input type="hidden" name="svg_convert_data"   id="svg_convert_data">
                                <input type="hidden" name="svg_convert_width"  id="svg_convert_width"  value="' . $svg_w . '">
                                <input type="hidden" name="svg_convert_height" id="svg_convert_height" value="' . $svg_h . '">
                            </div>
                        </div>
                    </div>
                </div>
            </div>';
    }

    // The block above only measures the types it draws a preview for, and the
    // list below is not the same one — tiff is here and not there. Defaulted so
    // the resize check reads a number either way.
    if (!isset($image_width))  { $image_width = 0; }
    if (!isset($image_height)) { $image_height = 0; }

    $output_rotate_image_button ='';
    if ($on_disk && (
            ($file['type'] == 'jpg')
            or ($file['type'] == 'jpeg')
            or ($file['type'] == 'png')
            or ($file['type'] == 'gif')
            or ($file['type'] == 'bmp')
            or ($file['type'] == 'tiff')
            or ($file['type'] == 'webp')
        )){
            $image_library_available = (extension_loaded('imagick') || extension_loaded('gd'));

             if (!$optimized && $image_library_available) {
                $optimize_button ='<a class="btn btn-link pg-link-secondary py-0 mb-3" href="optimize.php?id=' . h($_GET['id']) . get_token_query_string_field() . '"><i class="bi bi-rocket bi-me-2"></i>' . lang('Optimize this image') . ' (' . h(lang(array('string' => '{var:1}%', 'vars' => calculate_optimizable_percent(FILE_DIRECTORY_PATH . '/' . $file_name)))) . ')</a>';
            }

            // The second half of the pair. Offered whatever the optimized flag
            // says, because compressing an image does not make it narrower and
            // a 6000 px photo is still a 6000 px photo afterwards. Only shown
            // above the trigger, so it never appears where it would do nothing.
            $resize_button = '';

            if ($image_library_available && pg_image_can_be_resized($image_width, $image_height)) {

                $image_settings = pg_image_settings();

                $resize_button =
                    '<a class="btn btn-link pg-link-warning py-0 mb-3" href="optimize.php?id='
                    . h($_GET['id']) . get_token_query_string_field() . '&amp;mode=resize"><i class="bi bi-arrows-angle-contract bi-me-2"></i>'
                    . lang(array(
                        'string' => 'Resize to {var:1} pixels and optimize',
                        'vars'   => array($image_settings['file_max_dimension']))) . '</a>';
            }

            // The rotate buttons sit in the edit form's button bar but submit
            // a form of their own. As submit buttons of the edit form they
            // would be its first ones, and Return in the name field submits
            // with the first submit button: the picture would turn to the
            // left and the name typed would be lost. This way Return reaches
            // Save & Return, as for every other file. The form carries the
            // stored name: this screen tells a submission from a page view
            // by the posted name, and checks it before it looks at which
            // button was pressed.
            $output_rotate_form = '
                <form action="edit_file.php" method="post" id="edit_file_rotate" class="disable_shortcut d-none">
                    ' . get_token_field() . '
                    <input type="hidden" name="id" value="' . h($_GET['id']) . '">
                    <input type="hidden" name="name" value="' . h($file_name) . '">
                    <input type="hidden" name="send_to" value="' . h(pg_send_to_url('')) . '">
                </form>';

            $image_buttons = $optimize_button . $resize_button . '<button type="submit" form="edit_file_rotate" class="btn btn-link pg-link-secondary py-0 mb-3" name="rotate_left" value="1"><i class="bi bi-arrow-counterclockwise bi-me-2"></i>' . lang('Rotate Left') . '</button> <button type="submit" form="edit_file_rotate" class="btn btn-link pg-link-secondary py-0 mb-3" name="rotate_right" value="1"><i class="bi bi-arrow-clockwise bi-me-2"></i>' . lang('Rotate Right') . '</button><button type="button" class="btn btn-link pg-link-secondary py-0 mb-3" data-pg-image-edit="' . h($file_name) . '">' . pg_design_canvas_icon_one_colour('me-2') . '' . lang('Edit in Artifact Canvas') . '</button>' . pg_image_editor_includes();
            if($file['type'] !== 'webp'){
                $output_convert_rows = '
                    <div class="card my-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">
                            ' . lang('Convert') . '
                        </h2>
                        <div class="card-body">
                            <div class="col-12 my-3">
                                <div class="form-field">
                                    <div class="switch"><input type="checkbox" id="convert_webp" name="convert_webp" value="1"></div>
                                    <label class="" for="convert_webp">' . lang('Create a .webp copy') . '</label>
                                </div>
                            </div>
                        </div>
                    </div>';

            }


    }

    // Both links would lead to the site's 404 page without the file.
    $output_file_links = '';

    if ($on_disk) {
        $output_file_links = '<a class="btn btn-link pg-link-secondary py-0 mb-3"  href="' . OUTPUT_PATH . h($file_name) . '" target="_blank"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>' . lang('Open in New Tab') . '</a>
            <a class="btn btn-link pg-link-secondary py-0 mb-3" download="' . h($file_name) . '" href="' . OUTPUT_PATH . h($file_name) . '" ><span class="bi bi-file-earmark-arrow-down bi-me-2"></span>' . lang('Download') . '</a>';
    }

    // Delete moves the file to the Recycle Bin when the site has one; a file
    // already in the bin, or a site without it, is deleted for good.
    require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
    $output_delete_confirmation = (pg_recycle_ready() && !pg_recycle_is_inside($row['folder']))
        ? lang('This file will be moved to the Recycle Bin.')
        : lang(array('string' => 'WARNING: This {var:1} will be permanently deleted.', 'vars' => array(lang('file'))));

    // Summary rows of the status column: what the File Manager's details say
    // about the file (size, an image's dimensions and whether it is
    // optimized, who may open it, the last change with its exact time and
    // who made it, and the address as text to copy).
    $summary_rows = array(lang('File Size') => h($output_file_size));

    if ($output_image_info !== '') {
        $summary_rows[lang('Dimensions')] = $output_image_info;
    }

    if ($image_buttons !== '') {
        $summary_rows[lang('Optimized')] = $optimized
            ? '<i class="bi bi-check2-circle fg-success me-1"></i>' . lang('Yes')
            : lang('Not optimised');
    }

    $summary_rows[lang('Access')] = '<span class="' . h(get_access_control_type($file_folder)) . '">' . h(get_access_control_type_name(get_access_control_type($file_folder))) . '</span>';

    if ((int) $row['timestamp'] > 0) {
        $editor_name = pg_user_display_name($row['user_first_name'], $row['user_last_name'], $row['user_username']);
        $summary_rows[lang('Last Modified')] = h(get_absolute_time(array('timestamp' => (int) $row['timestamp'], 'format' => 'plain_text', 'size' => 'short', 'year' => true)))
            . '<div class="fw-normal small">' . get_relative_time(array('timestamp' => (int) $row['timestamp']))
            . (($editor_name !== '') ? ' ' . h(lang(array('string' => 'by {var:1}', 'vars' => array($editor_name)))) : '') . '</div>';
    }

    if ($on_disk) {
        $file_url = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . $file_name;
        $summary_rows[lang('Address')] = '<code class="text-break user-select-all fw-normal" id="file_address">' . h($file_url) . '</code>'
            . '<button type="button" class="btn btn-sm btn-text theme-secondary py-0 no-popover" data-pg-copy-address="' . h($file_url) . '" data-pg-copied="' . h(lang('Copied')) . '" title="' . h(lang('Copy address')) . '" aria-label="' . h(lang('Copy address')) . '"><i class="bi bi-copy"></i></button>';
    }

    // "Where is it used?" asks the File Manager's own search (the
    // explorer_file_usage action) only when pressed: it reads every content
    // table, so nobody pays for it just by opening the file.
    $output_where_used = '
                            <div class="card my-7" id="file_where_used">
                                <div class="card-body">
                                    <button type="button" class="btn btn-sm btn-outline theme-secondary no-popover" data-pg-where-used="' . (int) $_GET['id'] . '"><i class="bi bi-diagram-3 me-1"></i>' . lang('Where is it used?') . '</button>
                                    <div class="mt-3 small" data-pg-where-used-result></div>
                                </div>
                            </div>
    <script>
    (function () {
        var texts = ' . json_encode(array(
            'looking' => lang('Looking through the site...'),
            'none' => lang('Nothing on the site refers to this file.'),
            'count' => lang('Referred to in {var:1} place(s)'),
            'more' => lang('Only the first of them are listed.'),
            'failed' => lang('The request failed. Please try again.'),
        ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ';

        function esc(value) {
            var node = document.createElement("span");
            node.textContent = (value === undefined || value === null) ? "" : String(value);
            return node.innerHTML;
        }

        document.addEventListener("click", function (event) {
            var copy = event.target.closest("[data-pg-copy-address]");

            if (copy && navigator.clipboard) {
                navigator.clipboard.writeText(copy.getAttribute("data-pg-copy-address")).then(function () {
                    copy.setAttribute("title", copy.getAttribute("data-pg-copied"));
                });
                return;
            }

            var button = event.target.closest("[data-pg-where-used]");

            if (!button) { return; }

            var box = button.parentNode.querySelector("[data-pg-where-used-result]");

            button.disabled = true;
            box.innerHTML = "<span class=\"spinner-border spinner-border-sm me-3\"></span>" + esc(texts.looking);

            $.ajax({
                url: "api.php",
                type: "POST",
                contentType: "application/json",
                data: JSON.stringify({ action: "file_explorer", token: software_token, type: "explorer_file_usage", file_id: button.getAttribute("data-pg-where-used") }),
                success: function (response) {
                    response = response || {};

                    if (response.status !== "success") {
                        box.innerHTML = "<span class=\"fg-danger\">" + esc(response.message || texts.failed) + "</span>";
                        return;
                    }

                    if (!response.total) {
                        box.innerHTML = "<span class=\"fg-secondary\"><i class=\"bi bi-check2 me-1\"></i>" + esc(texts.none) + "</span>";
                        return;
                    }

                    var html = "<div class=\"fw-bold mb-1\">" + esc(texts.count.replace("{var:1}", response.total)) + "</div>";

                    (response.groups || []).forEach(function (group) {
                        html += "<div class=\"pg-group-label mt-3\">" + esc(group.label) + "</div>";

                        (group.items || []).forEach(function (entry) {
                            var label = esc(entry.name) + (entry.note ? (" <span class=\"fg-secondary\">· " + esc(entry.note) + "</span>") : "");
                            html += "<div class=\"text-truncate\">" + (entry.url ? ("<a href=\"" + esc(entry.url) + "\">" + label + "</a>") : label) + "</div>";
                        });
                    });

                    if (response.truncated) {
                        html += "<div class=\"form-text mt-1\">" + esc(texts.more) + "</div>";
                    }

                    box.innerHTML = html;
                },
                error: function () {
                    box.innerHTML = "<span class=\"fg-danger\">" + esc(texts.failed) + "</span>";
                },
                complete: function () {
                    button.disabled = false;
                }
            });
        });
    })();
    </script>';

    $output =
    pg_page_shell(
        array(
            'title'=> lang('Edit File'),
            'extra classes'=>'file pg-measure-edit',
            'icon'=>'file', 
            'heading'=>lang('Edit File'),
            'heading_description' => lang('Rename file, move it to another folder, or change its description.'),
            'cancel'=>array(
                'enable'=>'true',
                'title'=>lang('Return to Files'),
                'url'=>$back_url
            ),
            // The file's folder sits between the two, so one click goes back
            // to where the file lives.
            'breadcrumb' => array_values(array_filter(array(
                array('label' => lang('File Manager'), 'url' => pg_send_to_list_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_folders.php')),
                ((string) $row['folder_name'] !== '') ? array('label' => (string) $row['folder_name'], 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_folders.php?folder=' . (int) $file_folder) : null,
                array('label' => $file_name),
            ))),
        )
    ) . '
<main id="content" class="container-fluid">
            <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->output_notices() . '
                ' . $output_rotate_form . '
                <form action="edit_file.php" method="post" submitshortcut="submit_save">
                    ' . get_token_field() . '
                    <input type="hidden" name="id" value="' . h($_GET['id']) . '"><input type="hidden" name="from" value="' . h($from) . '">
                    <input type="hidden" id="send_to" name="send_to" value="' . (isset($_REQUEST['send_to']) ? h($_REQUEST['send_to']) : '') . '" />

                    ' . pg_screen_toolbar(array(
                        'secondary' => array($image_buttons, $output_file_links),
                    )) . '
                    ' . pg_design_file_form_layout(
                        '
                            <div class="card my-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Main Informations') . '
                                </h2>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-12 my-3">
                                            <label for="name" class="form-label">' . lang('File Name') . '</label>
                                            <input value="' . h($file_name) . '" type="text" name="name" id="name" class="form-control"/>
                                        </div>
                                    </div>
                                </div>
                            </div>' . $output_file_content_row
                            . pg_design_file_form_description_card($row['description'])
                            . $output_convert_rows,
                        $output_thumbnail
                        . pg_design_file_form_summary_card('', $summary_rows)
                        . pg_design_file_form_access_card(select_folder($row['folder']), array('design' => ($user['role'] <= 1), 'design_checked' => ($design == 1)))
                        . $output_where_used,
                        '
                                        ' . pg_save_bar_return_button() . '
                                        <button type="submit" name="delete" value="Delete" class="btn my-1 btn-solid theme-danger" data-confirm-content="' . h($output_delete_confirmation) . '"><i class="bi bi-trash me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Delete') . '</span></button>
                                        <button type="submit" id="submit_duplicate" name="submit_duplicate" value="Duplicate" class="btn my-1 btn-solid theme-secondary"><i class="bi bi-copy me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Duplicate') . '</span></button>
                                        <button type="submit" id="submit_save_and_return" name="submit_save_and_return" value="Save & Return" class="btn my-1 btn-solid theme-primary"><i class="bi bi-box-arrow-left me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Save & Return') . '</span></button>
                                        <button type="submit" id="submit_save" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><i class="bi bi-floppy me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Save') . '</span></button>'
                    ) . '
                </form>
            </div>
        </div>
    ' . ($file['type'] === 'svg' ? '
    <script>
    (function () {
        var cb = document.getElementById("convert_svg_raster");
        if (!cb) return;
        var form = cb.closest("form");
        if (!form) return;

        // Set while the canvas draws; the converted data is then sent once
        // through requestSubmit(), which fires a real submit event (so the
        // window-level double-submit guard marks the form) and keeps the
        // pressed button\'s name in the request.
        var busy = false;

        form.addEventListener("submit", function (e) {
            var submitter = e.submitter || null;

            if (busy) {
                e.preventDefault();
                return;
            }

            // Only Save and Save & Return convert; Delete and Duplicate go
            // through untouched.
            if (!cb.checked || !submitter || ((submitter.name !== "submit_save") && (submitter.name !== "submit_save_and_return"))) return;

            // The second pass, sent by requestSubmit() below.
            if (document.getElementById("svg_convert_data").value) return;

            e.preventDefault();
            busy = true;

            var format = document.getElementById("svg_convert_format").value;
            var svgW   = parseInt(document.getElementById("svg_convert_width").value, 10);
            var svgH   = parseInt(document.getElementById("svg_convert_height").value, 10);
            var svgUrl = ' . json_encode($data_src) . ';

            var img = new Image();
            img.crossOrigin = "anonymous";
            img.onload = function () {
                var w = svgW > 0 ? svgW : (img.naturalWidth  || 1024);
                var h = svgH > 0 ? svgH : (img.naturalHeight || w);
                var canvas = document.createElement("canvas");
                canvas.width  = w;
                canvas.height = h;
                var ctx = canvas.getContext("2d");
                if (format === "jpeg") { ctx.fillStyle = "#ffffff"; ctx.fillRect(0, 0, w, h); }
                ctx.drawImage(img, 0, 0, w, h);
                var mime = format === "jpeg" ? "image/jpeg" : (format === "webp" ? "image/webp" : "image/png");
                document.getElementById("svg_convert_data").value = canvas.toDataURL(mime, 0.92);
                busy = false;

                if (typeof form.requestSubmit === "function") {
                    form.requestSubmit(submitter);
                } else {
                    var field = document.createElement("input");
                    field.type = "hidden";
                    field.name = submitter.name;
                    field.value = submitter.value;
                    form.appendChild(field);
                    form.submit();
                }
            };
            img.onerror = function () {
                busy = false;
                alert(' . json_encode(lang('SVG could not be rendered for conversion. Make sure the SVG file is valid.')) . ');
            };
            img.src = svgUrl;
        });
    }());
    </script>' : '') . '</main>' . output_footer();

print $output;
$liveform->remove_form('edit_file');
} else {
    validate_token_field();

    // The file form draws no list: a field posted as one (name[]=x) stopped
    // the save in trim() or escape() with an error page. The save is refused
    // before anything is written.
    $file_lists = pg_request_unexpected_lists($_POST);

    if ($file_lists) {
        output_error(lang(array('string' => 'Sorry, the value you entered for {var:1} is not valid.', 'vars' => h(implode(', ', $file_lists)))) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    $file_id = escape($_POST['id'] ?? '');
    $result = db_q("SELECT name, folder FROM files WHERE id = ?", array((string) ($_POST['id'] ?? ''))) or output_error('Query failed');
    $row = mysqli_fetch_array($result);

    $name = prepare_file_name($_POST['name']);
    // $file_path is the target of the final rename; the in-place image tools
    // below must read and write the file under its stored name, because the
    // posted name may differ and does not exist on disk until the rename.
    $file_path = FILE_DIRECTORY_PATH . '/' . $name;
    $file_extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $stored_file_path = FILE_DIRECTORY_PATH . '/' . $row['name'];
    $stored_file_extension = strtolower(pathinfo($row['name'], PATHINFO_EXTENSION));

    // The record as it was, for the audit trail of whichever branch below
    // changes it.
    $audit_before = pg_audit_fetch('files', $file_id);

    // A save that writes the posted code to disk also compares the content
    // digest, so an edit that keeps the size still writes a line. Read from
    // the stored name, before the rename and the write below.
    $audit_before_content = null;

    if (empty($_POST['delete']) && in_array($file_extension, $editable_formats) && isset($_POST['code'])) {
        $audit_before_content = pg_audit_fetch_file((int) $file_id, $stored_file_path);
    }

    // DELETE
    if (!empty($_POST['delete'])) {
        include_once('liveform.class.php');
        $location = pg_safe_redirect_path(pg_send_to_url(''), PATH . SOFTWARE_DIRECTORY . '/view_folders.php?view=files');
        // The notice goes to the screen the redirect opens, so it is not kept
        // for a File Manager opened later.
        $notice_form = pg_redirect_notice_form($location);

        // With the recycle bin installed the file goes there, the way the
        // File Manager deletes it, and keeps its versions and bytes until the
        // bin is emptied. A file already in the bin is deleted for good below.
        require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

        if (pg_recycle_ready()) {
            $recycled = pg_recycle_file((int) $file_id, $user);

            if ($recycled['status'] == 'error') {
                output_error(h($recycled['message']) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
            }

            if ($recycled['status'] == 'binned') {
                log_activity(lang(array('string' => 'file ({var:1}) was moved to the Recycle Bin', 'vars' => $row['name'])), $_SESSION['sessionusername']);

                if ($notice_form !== '') {
                    $liveform = new liveform($notice_form);
                    $liveform->add_notice(lang('The file was moved to the Recycle Bin.'));
                }

                header('Location: ' . URL_SCHEME . HOSTNAME . $location);
                exit();
            }
        }

        db_q("DELETE FROM files WHERE id = ?", array((string) ($_POST['id'] ?? ''))) or output_error('Query failed');
        pg_file_versions_delete_file((int) ($_POST['id'] ?? 0));
        db_q("DELETE FROM system_theme_css_rules WHERE file_id = ?", array((string) ($_POST['id'] ?? ''))) or output_error('Query failed');
        db("DELETE FROM preview_styles WHERE theme_id = '" . $file_id . "'");
        @unlink(FILE_DIRECTORY_PATH . '/' . $row['name']);

        // A file deleted for good from inside the bin leaves no restore record.
        if (function_exists('pg_recycle_forget')) {
            pg_recycle_forget('file', (int) $file_id);
        }

        pg_audit_record('delete', 'files', (int) $file_id, $audit_before);

        log_activity(lang(array('string'=>'file ({var:1}) was deleted','vars'=>$name)), $_SESSION['sessionusername']);

        if ($notice_form !== '') {
            $liveform = new liveform($notice_form);
            $liveform->add_notice(lang('The file was deleted successfully.'));
        }
        header('Location: ' . URL_SCHEME . HOSTNAME . $location);
        exit();
    }

    // INVALID NAME
    //
    // Renaming "photo.jpg" to "photo.php" is uploading a PHP file with an
    // extra step, so a new name keeps the upload rule. The file's current
    // name is let through as it is, so an old file can still be edited.
    // A blank name is refused here, after Delete: prepare_file_name() would
    // turn it into 'file' and break every link to the stored file.
    if (trim((string) $_POST['name']) === '') {
        output_error(lang('Please enter a name.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    if ($name === '.htaccess') {
        output_error(lang('File name is invalid') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    if ((trim((string) $_POST['name']) !== (string) $row['name']) && pg_upload_name_blocked($_POST['name'])) {
        output_error(h(pg_upload_blocked_message($_POST['name'])) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // DESTINATION FOLDER
    //
    // The check at the top of the file covers the folder the file is in now.
    // Every write below that stores $_POST['folder'] -- the WebP copy, the
    // raster copy and the save itself -- would otherwise land the file in a
    // folder the user has no edit rights to.
    if (
        isset($_POST['folder'])
        && ((int) $_POST['folder'] != (int) $row['folder'])
        && (check_edit_access($_POST['folder']) == false)
    ) {
        log_activity(lang('access denied because user does not have access to modify folder'), $_SESSION['sessionusername']);
        output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // DESIGN FIELD
    $sql_design = '';
    if ($user['role'] <= 1) {
        $sql_design = "design = '" . escape($_POST['design'] ?? '') . "',";
    }

    $sql_size = '';

    // The sentence for an image the engine could not process. Each reason
    // asks for something different of the operator, so each has its own
    // sentence; the same ones the file manager's buttons use.
    $image_report_message = function ($report, $file_name, $failed_message) {

        switch ($report['reason']) {

            case 'animated':
                return lang(array('string' => 'Sorry, {var:1} is an animated image. Optimizing it would leave only the first frame, so it was left alone.', 'vars' => $file_name));

            case 'orientation_unreadable':
                return lang(array('string' => 'Sorry, {var:1} has a rotation tag this server cannot read. Changing it here could leave the picture on its side, so it was left alone.', 'vars' => $file_name));

            case 'color_profile':
                return lang(array('string' => 'Sorry, {var:1} has a colour profile this server cannot carry over. Changing it here would wash out its colours, so it was left alone.', 'vars' => $file_name));

            case 'missing':
                return lang(array('string' => 'Sorry, {var:1} is recorded here but is not on the disk.', 'vars' => $file_name));

            case 'too_large_to_process':
                return lang(array('string' => 'Sorry, {var:1} needs more memory than this server allows. Please resize it on your computer and upload it again.', 'vars' => $file_name));

            case 'no_webp':
                return lang('This server cannot produce WebP images (neither Imagick nor GD supports it).');

            case 'no_library':
                return lang('No image library (Imagick or GD) is installed on this server, so images cannot be optimized or resized.');
        }

        return $failed_message;
    };

    // ROTATE IMAGE (left or right)
    //
    // Through the image engine, as the file manager's rotate button: it reads
    // the file by its detected type, turns a phone photo's EXIF orientation
    // into pixels before the quarter turn, writes the result back in the
    // file's own format (a BMP stays a BMP) through a temporary file, and
    // reports a file it could not turn instead of leaving it unchanged under
    // a success notice.
    if (!empty($_POST['rotate_left']) || !empty($_POST['rotate_right'])) {

        // The formats the engine can decode and encode; the buttons are only
        // drawn for these.
        if (in_array($stored_file_extension, array('jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'tif', 'webp'), true) == false) {
            output_error(lang('Sorry, that type of file cannot be rotated here.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        // A large photo takes a couple of seconds to re-encode.
        @set_time_limit(120);

        // The engine turns clockwise, so a quarter to the left is three
        // quarters to the right. Encoded at a high quality rather than the
        // optimize ladder: the operator asked for the picture the other way
        // up, not for a lighter file, and each turn would otherwise cost
        // another generation of compression. A JPEG saved lower keeps its
        // own quality, so the turn is not heavier than the original.
        $rotate_report = pg_process_image_file($stored_file_path, array(
            'rotate'  => !empty($_POST['rotate_left']) ? 270 : 90,
            'quality' => pg_image_jpeg_start_quality($stored_file_path)));

        // The form's errors are printed as markup, and the sentence carries
        // the file name.
        if ($rotate_report['status'] !== 'success') {
            $liveform->add_error(h($image_report_message(
                $rotate_report,
                $row['name'],
                lang(array('string' => 'Sorry, we could not rotate that image ({var:1}).', 'vars' => $row['name'])))));

            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_file.php?id=' . urlencode($_POST['id']) . '&send_to=' . urlencode(pg_send_to_url('')));
            exit();
        }

        @clearstatcache(true, $stored_file_path);

        // A quarter turn swaps width and height, and those two columns are a
        // cache that is only refilled when it is empty, so they are written
        // here from what the engine produced. The picture was re-encoded
        // outside the site's image profile, so the optimized mark no longer
        // holds and the optimize button is offered again.
        $query = "UPDATE files SET
            size = ?,
            image_width = ?,
            image_height = ?,
            optimized = '0',
            timestamp = UNIX_TIMESTAMP(),
            user = ?
            WHERE id = ?";
        db_q($query, array((string) (int) filesize($stored_file_path), (string) (int) $rotate_report['width'], (string) (int) $rotate_report['height'], (string) $user['id'], (string) ($_POST['id'] ?? ''))) or output_error('Query failed');

        pg_audit_record('update', 'files', (int) $file_id, $audit_before);

        log_activity(lang(array('string'=>'file ({var:1}) was rotated','vars'=>$row['name'])), $_SESSION['sessionusername']);

        $liveform->add_notice(lang('The file was rotated successfully.'));

        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_file.php?id=' . urlencode($_POST['id']) . '&send_to=' . urlencode(pg_send_to_url('')));
        exit();
    }

    // WEBP COPY
    //
    // A .webp file of its own beside the picture, encoded by the image
    // engine. The picture itself is never replaced: its name is its address,
    // which pages, CSS, sent mails and other sites keep asking for. A browser
    // that wants WebP gets it at that same address anyway (get_file.php).
    // GD's imagewebp() writes nothing for a palette image (every GIF, an
    // 8-bit PNG) and still returns true; the engine turns a palette into
    // truecolor first. Encoded before anything is written: a failure stops
    // the request with the file and its row as they were.
    $webp_copy = !empty($_POST['convert_webp']);

    // webp is not a source: the switch is not drawn for a WebP file, and
    // re-encoding one is the optimize button's job.
    if (in_array($stored_file_extension, array('jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'tif'), true) == false) {
        $webp_copy = false;
    }

    $webp_report = null;

    if ($webp_copy) {

        @set_time_limit(120);

        $webp_report = pg_process_image_file($stored_file_path, array('write' => false, 'format' => 'webp'));

        if (($webp_report['status'] !== 'success') || ($webp_report['data'] === null)) {
            output_error(
                h($image_report_message(
                    $webp_report,
                    $row['name'],
                    lang(array('string' => 'Sorry, we could not convert that image ({var:1}).', 'vars' => $row['name']))))
                . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }
    }

    // WEBP copy
    if ($webp_copy) {
        $webpname = prepare_file_name(pathinfo($name, PATHINFO_FILENAME) . '.webp');
        $webpname = get_unique_name(array('name' => $webpname, 'type' => 'file'));
        $webp_path = FILE_DIRECTORY_PATH . '/' . $webpname;
        $sql_design_1 = ($user['role'] <= 1) ? "design," : '';
        $sql_design_2 = ($user['role'] <= 1) ? "'" . escape($_POST['design'] ?? '') . "'," : '';

        $webp_temporary_path = $webp_path . '.pgwebp' . (function_exists('getmypid') ? getmypid() : uniqid());

        if ((@file_put_contents($webp_temporary_path, $webp_report['data']) === false) || (@rename($webp_temporary_path, $webp_path) == false)) {
            @unlink($webp_temporary_path);
            output_error(lang(array('string' => 'The WebP file could not be written to the file system ({var:1}).', 'vars' => h($row['name']))) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        db("INSERT INTO files (
            name, folder, description, type, size, image_width, image_height, optimized, optimization_percent, " . $sql_design_1 . " user, timestamp
        ) VALUES (
            '" . escape($webpname) . "',
            '" . escape($_POST['folder'] ?? '') . "',
            '" . escape($_POST['description'] ?? '') . "',
            'webp',
            '" . (int) strlen($webp_report['data']) . "',
            '" . (int) $webp_report['width'] . "',
            '" . (int) $webp_report['height'] . "',
            '1',
            '0',
            " . $sql_design_2 . "
            '" . USER_ID . "',
            UNIX_TIMESTAMP()
        )");

        pg_audit_record('create', 'files', (int) mysqli_insert_id(db::$con));

        log_activity(lang(array('string'=>'file ({var:1}) was created','vars'=>$webpname)), $_SESSION['sessionusername']);
    }

    // SVG → RASTER CONVERSION
    if (!empty($_POST['convert_svg_raster']) && !empty($_POST['svg_convert_data'])) {
        $data_url = $_POST['svg_convert_data'];

        // Validate data URL format — only accept PNG, JPEG or WebP
        if (!preg_match('/^data:image\/(png|jpeg|webp);base64,([A-Za-z0-9+\/=]+)$/', $data_url, $m)) {
            output_error(lang('Invalid image data. Please try again.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }
        $target_ext  = ($m[1] === 'jpeg') ? 'jpg' : $m[1]; // png → png, webp → webp
        $image_bytes = base64_decode($m[2], true);

        if ($image_bytes === false || strlen($image_bytes) < 8) {
            output_error(lang('Failed to decode image data.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        $base_name = pathinfo($name, PATHINFO_FILENAME);
        $new_name  = prepare_file_name($base_name . '.' . $target_ext);

        $sql_design_1 = ($user['role'] <= 1) ? 'design,' : '';
        $sql_design_2 = ($user['role'] <= 1) ? "'" . escape(isset($_POST['design']) ? $_POST['design'] : '0') . "'," : '';

        if (!empty($_POST['svg_convert_create_copy'])) {
            // Save as a new file (copy)
            $new_name  = get_unique_name(array('name' => $new_name, 'type' => 'file'));
            $new_path  = FILE_DIRECTORY_PATH . '/' . $new_name;

            // No record for a file that is not whole on the disk.
            if (!pg_file_write_whole($new_path, $image_bytes)) {
                output_error(lang(array('string' => '{var:1} could not be written to disk.', 'vars' => h($new_name))) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
            }

            $new_size  = filesize($new_path);

            db("INSERT INTO files (name, folder, description, type, size, " . $sql_design_1 . " user, timestamp)
                VALUES (
                    '" . escape($new_name) . "',
                    '" . escape($_POST['folder'] ?? '') . "',
                    '" . escape($_POST['description'] ?? '') . "',
                    '" . escape($target_ext) . "',
                    '" . escape($new_size) . "',
                    " . $sql_design_2 . "
                    '" . USER_ID . "',
                    UNIX_TIMESTAMP()
                )");
            $new_id = mysqli_insert_id(db::$con);
            pg_audit_record('create', 'files', (int) $new_id);
            log_activity(lang(array('string' => 'file ({var:1}) was created', 'vars' => $new_name)), $_SESSION['sessionusername']);

            $liveform_redirect = new liveform('edit_file');
            $liveform_redirect->add_notice(lang('SVG was converted and saved as a new file.'));
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_file.php?id=' . urlencode($new_id) . '&send_to=' . urlencode(pg_send_to_url('')));
            exit();

        } else {
            // Overwrite: replace SVG with raster
            if (!check_name_availability(array('name' => $new_name, 'ignore_item_id' => $_POST['id'], 'ignore_item_type' => 'file'))) {
                output_error(lang(array('string' => '{var:1} already exists. Please choose a different file name.', 'vars' => array(h($new_name)))) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
            }
            $new_path = FILE_DIRECTORY_PATH . '/' . $new_name;

            // The SVG is removed only once the raster file is whole: a full
            // disk or an unwritable folder used to lose both.
            if (!pg_file_write_whole($new_path, $image_bytes)) {
                output_error(lang(array('string' => '{var:1} could not be written to disk.', 'vars' => h($new_name))) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
            }

            @unlink(FILE_DIRECTORY_PATH . '/' . $row['name']);
            $new_size = filesize($new_path);

            db("UPDATE files SET
                name      = '" . escape($new_name) . "',
                type      = '" . escape($target_ext) . "',
                size      = '" . escape($new_size) . "',
                timestamp = UNIX_TIMESTAMP()
                WHERE id  = '" . $file_id . "'");

            pg_audit_record('update', 'files', (int) $file_id, $audit_before);

            log_activity(lang(array('string' => 'file ({var:1}) was converted to {var:2}', 'vars' => array($name, strtoupper($target_ext)))), $_SESSION['sessionusername']);

            $liveform_redirect = new liveform('edit_file');
            $liveform_redirect->add_notice(lang('SVG was converted successfully.'));
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_file.php?id=' . urlencode($_POST['id']) . '&send_to=' . urlencode(pg_send_to_url('')));
            exit();
        }
    }

    // SAVE / SAVE & RETURN
    if (!empty($_POST['submit_save']) || !empty($_POST['submit_save_and_return'])) {
        // Under another name the signing key would be served.
        if (($name !== $row['name']) && pg_file_withheld($row['name'])) {
            output_error(lang('Access denied'));
        }

        // NAME CONFLICT
        if (!check_name_availability(array('name' => $name, 'ignore_item_id' => $_POST['id'], 'ignore_item_type' => 'file'))) {
            output_error(lang(array('string'=>'{var:1} already exists. Please choose a different file name.','vars'=>array(h($name)))) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        // RENAME THE FILE ON DISK
        //
        // The record's name is the address: every reader resolves a file as
        // FILE_DIRECTORY_PATH . '/' . name, and the front end serves it by
        // matching the requested path against that column. Renaming the row
        // without renaming the file leaves the record pointing at nothing and
        // strands the real file under a name no record refers to. For an
        // editable format the code write below papered over it by creating a
        // second file under the new name; for every other type - a zip, an
        // image, a font - the download simply broke.
        //
        // Done before that write, so an editable file is moved and then updated
        // in place instead of being written twice.
        //
        // The database is only told about the new name if the file actually
        // moved. Updating it after a failed rename is what produces the broken
        // state this is here to prevent.
        if ($name !== $row['name']) {
            $old_file_path = FILE_DIRECTORY_PATH . '/' . $row['name'];

            if ((file_exists($old_file_path) == TRUE) && (@rename($old_file_path, $file_path) == FALSE)) {
                output_error(lang('The file could not be renamed on the file system. Check write permission for the file directory.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
            }
        }

        if (in_array($file_extension, $editable_formats) && isset($_POST['code'])) {
            // Written as a whole beside the stored file and renamed over it,
            // so a full disk keeps the old content instead of a cut-off or
            // empty file. A file renamed above goes back under its stored
            // name, which the record still holds.
            if (!pg_file_write_whole($file_path, $_POST['code'])) {
                if (($name !== $row['name']) && is_file($file_path)) {
                    @rename($file_path, $old_file_path);
                }

                output_error(lang(array('string' => '{var:1} could not be written to disk.', 'vars' => h($name))) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
            }

            clearstatcache(true, $file_path);
            $sql_size = "size = '" . escape(filesize($file_path)) . "',";
        }

        $query = "UPDATE files SET
            name = '" . escape($name) . "',
            folder = '" . escape($_POST['folder'] ?? '') . "',
            description = '" . escape($_POST['description'] ?? '') . "',
            type = '" . escape($file_extension) . "',
            " . $sql_design . "
            " . $sql_size . "
            timestamp = UNIX_TIMESTAMP(),
            user = '" . $user['id'] . "'
            WHERE id = '" . $file_id . "'";
        mysqli_query(db::$con, $query) or output_error('Query failed');

        if (is_array($audit_before_content)) {
            pg_audit_record_file((int) $file_id, $audit_before_content, $file_path);
        } else {
            pg_audit_record('update', 'files', (int) $file_id, $audit_before);
        }

        // A new name or the design flag may have made a stored file one that
        // has to be on the disk.
        pg_file_storage_bring_home(array((int) $file_id));

        // The site-wide pictures that name it keep naming it.
        pg_file_rename_follow_settings((string) $row['name'], $name);

        // A new folder takes its languages' pictures along.
        pg_picture_tr_follow(array((int) $file_id));

            log_activity(lang(array('string'=>'file ({var:1}) was modified','vars'=>$name)), $_SESSION['sessionusername']);
        include_once('liveform.class.php');

        if (!empty($_POST['submit_save']) && ($_POST['submit_save'] ?? '') === 'Save') {
            $liveform = new liveform('edit_file');
            $liveform->add_notice(lang('The file was edited successfully.'));
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_file.php?id=' . urlencode($_POST['id']) . '&send_to=' . urlencode(pg_send_to_url('')));
            exit();
        } elseif (!empty($_POST['submit_save_and_return']) && ($_POST['submit_save_and_return'] ?? '') === 'Save & Return') {
            $location = pg_safe_redirect_path(pg_send_to_url(''), PATH . SOFTWARE_DIRECTORY . '/view_folders.php?view=files');
            // The notice goes to the screen the redirect opens (the File
            // Manager, or the screen send_to names).
            $notice_form = pg_redirect_notice_form($location);
            if ($notice_form !== '') {
                $liveform = new liveform($notice_form);
                $liveform->add_notice(lang('The file was edited successfully.'));
            }
            header('Location: ' . URL_SCHEME . HOSTNAME . $location);
            exit();
        }
    }

    // DUPLICATE
    if (!empty($_POST['submit_duplicate']) && ($_POST['submit_duplicate'] ?? '') === 'Duplicate') {
        $original_name = $row['name']; // always use last saved file from DB

        // A copy of the signing key would carry another name, and
        // get_file.php serves it under that name.
        if (pg_file_withheld($original_name)) {
            output_error(lang('Access denied'));
        }

        $new_file_name = prepare_file_name($original_name);
        $new_file_name = get_unique_name(array('name' => $new_file_name, 'type' => 'file'));
        $new_file_path = FILE_DIRECTORY_PATH . '/' . $new_file_name;
        $file_extension = strtolower(pathinfo($new_file_name, PATHINFO_EXTENSION));

        // Always copy from filesystem, never from $_POST['code']
        copy(FILE_DIRECTORY_PATH . '/' . $original_name, $new_file_path);

        // Fetch folder, description and the picture's optimisation state from DB
        $query = "SELECT folder, description, design, optimized, image_width, image_height, optimization_percent FROM files WHERE id = ?";
        $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);

        // The copy keeps the source file's design flag instead of deriving it
        // from the current user's role.
        $sql_design = "'" . (int) $row['design'] . "',";

        // The copy is byte-identical, so it keeps the source's optimisation
        // flag and cached size; otherwise an optimised picture would be
        // offered for (and given) another lossy pass.
        $sql_optimization = "'" . (int) $row['optimized'] . "', ";

        foreach (array('image_width', 'image_height', 'optimization_percent') as $column) {
            $sql_optimization .= (($row[$column] !== null && $row[$column] !== '') ? "'" . escape($row[$column]) . "'" : 'NULL') . ', ';
        }

        // Insert new file record
        $query = "INSERT INTO files (
            name, folder, description, type, size, design, optimized, image_width, image_height, optimization_percent, user, timestamp
        ) VALUES (
            '" . escape($new_file_name) . "',
            '" . escape($row['folder']) . "',
            '" . escape($row['description']) . "',
            '" . escape($file_extension) . "',
            '" . escape(filesize($new_file_path)) . "',
            " . $sql_design . "
            " . $sql_optimization . "
            '" . $user['id'] . "',
            UNIX_TIMESTAMP()
        )";
        mysqli_query(db::$con, $query) or output_error('Query failed.');
        $new_file_id = mysqli_insert_id(db::$con);

        pg_audit_record('create', 'files', (int) $new_file_id);

        log_activity(
            lang(array('string' => 'a new copy of the file ({var:1}) was created', 'vars' => $original_name)),
            $_SESSION['sessionusername']
        );

        include_once('liveform.class.php');
        $liveform = new liveform('edit_file');
        $liveform->add_notice(lang('A new copy of the file has been created.'));

        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_file.php?id=' . $new_file_id . '&send_to=' . urlencode(pg_send_to_url('')));
        exit();
    }

}