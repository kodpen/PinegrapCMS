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

ini_set('max_execution_time', '9999');

include('init.php');

// A file over post_max_size empties the whole request; say so instead of
// drawing the form again as if nothing had been sent.
pg_upload_refuse_discarded_body();
require('url_to_absolute.php');
require_once('update_imported_items.php');

$user = validate_user();
validate_area_access($user, 'designer');

include_once('liveform.class.php');
$liveform = new liveform('import_zip');

// If the form has not been submitted, then output it.
if (!$_POST) {
    echo
    pg_page_shell([
        'title'=> lang('Import ZIP File'),
        'extra classes'=>'design pg-measure-edit',
        'icon'=>'design',
        'heading'=>lang('Import ZIP File'),
        'heading_description' => lang('Import web pages and files from a ZIP file.'),
    ]) . '
<main id="content" class="container-fluid">
            <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . '
                
                <form name="form" id="import_zip_form" action="import_zip.php" method="post" class="product_form" enctype="multipart/form-data">
                    ' . get_token_field() . '
                    <input type="hidden" name="send_to" value="' . h(pg_send_to_url()) . '" />
                    <div class="row">
                        <div class="col-12 lg:col-8 2xl:col-9 order-1">
                            <div class="card my-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Import ZIP')) . '</h2>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-12 pg-field-span-6 my-3">
                                            <div class="form-field">
                                                <label for="file" class="form-label">' . h(lang('Select .zip to Upload')) . '</label>
                                                ' . $liveform->output_field(array('type'=>'file', 'id'=>'file', 'name'=>'file', 'class'=>'form-control', 'accept'=>'.zip,application/zip', 'required'=>'required')) . '
                                                ' . pg_upload_limit_hint() . '
                                            </div>
                                        </div>
                                        <div class="col-12 my-3">
                                            <div class="form-field">
                                                <label for="name" class="form-label">' . h(lang('Tag')) . '</label>
                                                ' . $liveform->output_field(array('type'=>'text', 'id'=>'name', 'name'=>'import_name', 'class'=>'form-control', 'aria-describedby'=>'import_zip_tag_help')) . '
                                                <div class="form-text" id="import_zip_tag_help">' . h(lang('appended to imported items and filenames for easy reference, recommended, e.g. \'mysite\'')) . '</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 lg:col-4 2xl:col-3 order-2">
                            <div class="position-sticky my-7" style="top:3.3rem;">
                            <div class="card">
                                <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('What Is Imported')) . '</h2>
                                <div class="card-body">
                                    <ul class="small ps-5 mb-0">
                                        <li class="mb-2">' . h(lang('Each web page (.html, .htm, .xhtml) becomes a page with its own custom page style, in a new folder under Import ZIP File.')) . '</li>
                                        <li class="mb-2">' . h(lang('Every other file goes to Files; CSS, JavaScript, SVG, font and icon files are marked as design files.')) . '</li>
                                        <li class="mb-2">' . h(lang('Links between the imported items are rewritten to their new addresses.')) . '</li>
                                        <li class="mb-2">' . h(lang('With a tag, a file that already has the tagged name is kept as a -backup copy and the imported file takes its name.')) . '</li>
                                        <li>' . h(lang('Files of a type that cannot be uploaded here are left out.')) . '</li>
                                    </ul>
                                </div>
                            </div>
                            </div>
                        </div>
                        ' . pg_save_bar('
                                        <button type="submit" id="submit_import" name="submit_import" value="Import" class="btn my-1 btn-solid theme-success"><i class="bi bi-upload me-3" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Import')) . '</span></button>', array('after' => '
                                    <p class="small fg-secondary mt-2 mb-0" id="import_zip_status" role="status" aria-live="polite"></p>')) . '
                    </div>
                </form>
            </div>
        </div>
    
</main>
<script>
(function () {
    // The form is sent once: the first submit goes, any later one is
    // cancelled until the page leaves. Import uploads the archive, unzips it
    // and writes the folder, pages and files with nothing sent to the
    // browser, often longer than the window guard\'s 3 seconds; a second
    // press would import the whole archive again into a second folder. The
    // button is never disabled, so its value travels.
    var import_zip_sent = false;
    var form = document.getElementById("import_zip_form");
    var status = document.getElementById("import_zip_status");
    if (!form) { return; }
    window.addEventListener("submit", function (event) {
        if (event.target !== form) { return; }
        if (import_zip_sent) { event.preventDefault(); return; }
        if (event.defaultPrevented) { return; }
        import_zip_sent = true;
        form.setAttribute("aria-busy", "true");
        if (status) { status.textContent = "' . escape_javascript(lang('Importing…')) . '"; }
    });
    window.addEventListener("pageshow", function (event) {
        if (!event.persisted) { return; }
        import_zip_sent = false;
        form.removeAttribute("aria-busy");
        if (status) { status.textContent = ""; }
    });
})();
</script>' .
    output_footer();
    
    $liveform->remove_form();

// Otherwise the form has been submitted so process it.
} else {
    validate_token_field();
    
    $liveform->add_fields_to_session();

    $import_name = $liveform->get_field_value('import_name');

    $upload_limits = pg_upload_limits();
    $upload_refusal = pg_upload_file_refusal($_FILES['file'] ?? null, $upload_limits['file_max']);

    if ($upload_refusal !== '') {
        output_error(h($upload_refusal) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    $zip_file_name = $_FILES['file']['name'];

    // The archive is measured from its directory before anything in it is
    // inflated: a zip bomb declares its size there. Too many entries, too
    // many bytes, or not enough disk, and nothing is imported.
    $zip_error = '';
    $zip = pg_zip_import_open($_FILES['file']['tmp_name'], $zip_error);

    if ($zip === null) {
        output_error($zip_error . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    $folder_id = 0;

    // Create an array of imported items that we will use
    // to keep track of which items were actually created.
    $imported_items = array();

    // The files this import wrote, by id. With a tag, two entries of one name
    // in different folders (images/logo.png, blog/images/logo.png) want the
    // same tagged name: the second must not take the first for an old file
    // and rename it to a backup, or the first one's references end on the
    // second one's bytes.
    $imported_file_ids = array();

    // A zip is a stranger's directory listing: whoever made it chose the
    // names. Anything the web server would run or read as its own settings
    // is left in the archive, and the notice at the end says how many were.
    $skipped_blocked = 0;

    // Entries that were not read: too large to read whole, or unpacking to
    // something other than what they declare. Each is named in a warning.
    $skipped_unread = array();

    // loop through all archive items
    for ($archive_index = 0; $archive_index < $zip->numFiles; $archive_index++) {

        // The name as stored in the archive, undecoded, as a clean path: it
        // keys the item by the URL its references resolve to.
        $stat = $zip->statIndex($archive_index, ZipArchive::FL_ENC_RAW);
        $archive_item = array('filename' => pg_zip_entry_path(($stat === false) ? '' : (string) $stat['name']));

        // If this is a directory (or a nameless entry), then skip to next item.
        if (($archive_item['filename'] === '') || (substr($archive_item['filename'], -1) == '/')) {
            continue;
        }

        if (pg_upload_name_blocked(pg_basename($archive_item['filename']))) {
            log_activity(lang(array('string' => 'upload of {var:1} was refused because files of that type are not allowed', 'vars' => $archive_item['filename'])), $_SESSION['sessionusername']);
            $skipped_blocked++;
            continue;
        }

        // Read before anything is created for it: no larger than one entry
        // may be, and no further than its declared size.
        $content = pg_zip_entry_contents($zip, $archive_index, PG_ZIP_IMPORT_MAX_ENTRY, $read_error);

        // The warning is printed as HTML and the name is the archive's, in
        // whatever encoding it was written with.
        if ($content === null) {
            $shown_name = h(mb_convert_encoding($archive_item['filename'], 'UTF-8', 'UTF-8'));
            $skipped_unread[] = ($read_error === 'large')
                ? lang(array('string' => '{var:1} is larger than {var:2} MB.', 'vars' => array($shown_name, PG_ZIP_IMPORT_MAX_ENTRY / 1048576)))
                : lang(array('string' => '{var:1} could not be read from the archive.', 'vars' => $shown_name));
            continue;
        }

        // If we have not already prepared the folder, then do that.
        if (!$folder_id) {
            // Try to find an existing "Import ZIP File" folder.
            $import_zip_file_folder_id = db_value("SELECT folder_id FROM folder WHERE folder_name = 'Import ZIP File'");

            // If an "Import ZIP File" folder was not found, then create it.
            if (!$import_zip_file_folder_id) {
                $root_folder_id = db_value("SELECT folder_id FROM folder WHERE folder_parent = '0'");

                db(
                    "INSERT INTO folder (
                        folder_name,
                        folder_parent,
                        folder_level,
                        folder_order,
                        folder_user,
                        folder_timestamp)
                    VALUES (
                        'Import ZIP File',
                        '$root_folder_id',
                        '1',
                        '0',
                        '" . USER_ID . "',
                        UNIX_TIMESTAMP())");

                $import_zip_file_folder_id = mysqli_insert_id(db::$con);
            }

            $import_zip_file_folder_level = db_value("SELECT folder_level FROM folder WHERE folder_id = '$import_zip_file_folder_id'");

            $folder_level = $import_zip_file_folder_level + 1;

            // Set folder name to ZIP file name.
            $folder_name = $zip_file_name;

            // Add timestamp to folder name
            $folder_name .= ' ' . get_absolute_time(array('timestamp' => time(), 'format' => 'plain_text', 'timezone_type' => 'site'));

            // If the user supplied an import name, then add it to the folder name.
            if ($import_name != '') {
                $folder_name .= '-' . $import_name;
            }

            $folder_name = get_unique_name(array(
                'name' => $folder_name,
                'type' => 'folder'));
            
            // Create folder for this import.
            db(
                "INSERT INTO folder (
                    folder_name,
                    folder_parent,
                    folder_level,
                    folder_order,
                    folder_user,
                    folder_timestamp)
                VALUES (
                    '" . escape($folder_name) . "',
                    '$import_zip_file_folder_id',
                    '$folder_level',
                    '0',
                    '" . USER_ID . "',
                    UNIX_TIMESTAMP())");

            $folder_id = mysqli_insert_id(db::$con);
        }

        $url = 'http://example.com/' . $archive_item['filename'];
        $base_url = $url;

        $name = pg_basename($archive_item['filename']);
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $extension_lowercase = mb_strtolower($extension);

        if (
            ($extension_lowercase == 'html')
            || ($extension_lowercase == 'htm')
            || ($extension_lowercase == 'xhtml')
        ) {
            $type = 'html';

        } else if ($extension_lowercase == 'css') {
            $type = 'css';

        } else if ($extension_lowercase == 'js') {
            $type = 'js';

        } else {
            $type = 'general';
        }

        // If this is an HTML item then remove extension if one exists,
        // because we don't want the page or style name to have an extension.
        // We preserve all content before the first period, so this means
        // that multiple extensions will be removed (e.g. example.min.html -> example)
        if ($type == 'html') {
            $name = strtok($name, '.');
            $extension = '';
        }

        if ($name == '') {
            $name = 'home';
        }

        // If the user entered an import name, then add the import name to the
        // page name. A file gets it once its name is prepared, below, so the
        // 100-character limit shortens the name and never cuts the tag off.
        if (($import_name != '') && ($type == 'html')) {
            // If there is an extension in the name,
            // then place the import name before the extension.
            if ($extension != '') {
                $extension_position = mb_strpos($name, '.');

                $name = mb_substr($name, 0, $extension_position) . '-' . $import_name . mb_substr($name, $extension_position);

            // Otherwise there is not an extension,
            // so just place the import name after the name.
            } else {
                $name .= '-' . $import_name;
            }
        }

        $name = str_replace(' ', '-', $name);
        $name = str_replace('&', '-', $name);

        if ($type == 'html') {

            // If this is a liveSite page that we are scanning, then remove
            // dynamic liveSite code that we don't want to import or scan.
            // This avoids the frontend JS, jquery files, and etc. from being imported.
            // We don't want to import them because they are dynamically outputted.
            $content = preg_replace('/' . preg_quote('<!-- Start Pinegrap dynamic code -->') . '.*?' . preg_quote('<!-- End Pinegrap dynamic code -->') . '/s', '', $content);
            
            // If there is a base tag in the content, then get base URL from the tag.
            // We will need this in order to prepare URLs for images and etc.
            // Also we remove the base tag from the content, because we are going to change links.
            if (preg_match('/<\s*base\s+[^>]*href\s*=\s*["\'](.*?)["\'].*?>/is', $content, $match)) {
                $base_url = trim($match[1]);

                // Convert the base url to an absolute URL, in case it is relative.
                $base_url = url_to_absolute($url, $base_url);

                $base_hostname = str_replace('www.', '', mb_strtolower(parse_url($base_url, PHP_URL_HOST)));

                // If the base hostname is the allowed hostname,
                // then remove base tag because we don't want to use that in this system.
                // We leave the base tag if the hostname is an external site,
                // because we are not going to change/crawl URLs for items in that case,
                // and we want the references to those items to still work after
                // this HTML is imported into this system.
                if ($base_hostname == 'example.com') {
                    $content = preg_replace('/<\s*base\s+[^>]*href\s*=\s*["\'].*?["\'].*?>/is', '', $content);
                }
            }

            // Remove all meta charset tags from the HTML,
            // because we are going to add our own utf-8 charset tag,
            // so it is compatible with this system.
            $content = preg_replace('/<meta\s+[^>]*charset.*?>/i', '', $content);

            // The page's title, taken out of the markup: the page draws its own.
            list($title, $content) = pg_imported_page_take_title($content);

            // Get the meta description for the page so we can update the page property later.
            preg_match('/<meta\s+[^>]*name\s*=\s*["\']\s*description\s*["\'].*?>/i', $content, $matches);

            $meta_description = '';

            // If a meta description was found, then remember it and remove meta description tags.
            if (!empty($matches[0])) {
                preg_match('/content\s*=\s*["\'](.*?)["\']/i', $matches[0], $matches);

                $meta_description = unhtmlspecialchars(trim($matches[1]));

                // Remove all meta description tags from the HTML.
                $content = preg_replace('/<meta\s+[^>]*name\s*=\s*["\']\s*description\s*["\'].*?>/i', '', $content);
            }

            // Get the meta keywords for the page so we can update the page property later.
            preg_match('/<meta\s+[^>]*name\s*=\s*["\']\s*keywords\s*["\'].*?>/i', $content, $matches);

            $meta_keywords = '';

            // If a meta keywords was found, then remember it and remove meta keywords tags.
            if (!empty($matches[0])) {
                preg_match('/content\s*=\s*["\'](.*?)["\']/i', $matches[0], $matches);

                $meta_keywords = unhtmlspecialchars(trim($matches[1]));

                // Remove all meta keywords tags from the HTML.
                $content = preg_replace('/<meta\s+[^>]*name\s*=\s*["\']\s*keywords\s*["\'].*?>/i', '', $content);
            }

            // Now that we have removed all necessary title and meta tags,
            // let's add our own head content.
            $head_content =
                '    <meta charset="utf-8">' . "\n" .
                '    <title></title>' . "\n" .
                '    <meta_tags></meta_tags>';

            // If there is a head tag, then add the head content after that.
            if (preg_match('/<\bhead\b.*?>/i', $content) != 0) {
                $content = preg_replace('/(<\bhead\b.*?>)/i', '$1' . "\n" . $head_content, $content);
                
            // Otherwise, if there is an html tag, then add the head content after that.
            } else if (preg_match('/<html.*?>/i', $content) != 0) {
                $content = preg_replace('/(<html.*?>)/i', '$1' . "\n" . $head_content, $content);

            // Otherwise, if there is a doctype, then add the head content after that.
            } else if (preg_match('/<!doctype html.*?>/i', $content) != 0) {
                $content = preg_replace('/(<!doctype html.*?>)/i', '$1' . "\n" . $head_content, $content);
            }

            $page_name = get_unique_name(array(
                'name' => $name,
                'type' => 'page'));

            $name = $page_name;

            $style_name = get_unique_name(array(
                'name' => $name,
                'type' => 'style'));

            // Create style.
            db(
                "INSERT INTO style (
                    style_name,
                    style_type,
                    style_code,
                    style_user,
                    style_timestamp)
                VALUES (
                    '" . escape($style_name) . "',
                    'custom',
                    '" . escape($content) . "',
                    '" . USER_ID . "',
                    UNIX_TIMESTAMP())");

            $style_id = mysqli_insert_id(db::$con);

            // Create the page. The keywords scraped out of the imported markup go into
            // the promote on keyword field, because that is the one a page still reads.
            db(
                "INSERT INTO page (
                    page_name,
                    page_folder,
                    page_style,
                    page_title,
                    page_meta_description,
                    page_search_keywords,
                    page_user,
                    page_timestamp,
                    comments_disallow_new_comment_message)
                VALUES (
                    '" . escape($page_name) . "',
                    '$folder_id',
                    '$style_id',
                    '" . escape($title) . "',
                    '" . escape($meta_description) . "',
                    '" . escape(merge_keyword_lists($meta_keywords, '')) . "',
                    '" . USER_ID . "',
                    UNIX_TIMESTAMP(),
                    'We\'re sorry. New comments are no longer being accepted.')");

            $page_id = mysqli_insert_id(db::$con);
            // A reused id (MySQL 5.7) starts with no revisions of the page deleted under it.
            pg_page_revisions_forget($page_id);

            $imported_items[$url] = array(
                'url' => $url,
                'base_url' => $base_url,
                'name' => $name,
                'type' => $type,
                'page_id' => $page_id,
                'style_id' => $style_id);

        // Otherwise this is a regular file, so create file.
        } else {

            $name = prepare_file_name($name);

            // The tag goes in front of the extension (the first dot, as for
            // a page), written the way a stored name is.
            if ($import_name != '') {
                $file_tag = pg_ascii_file_name(str_replace(array(' ', '&'), '-', $import_name));
                $name = prepare_file_name(pg_file_name_add_suffix($name, $file_tag, true));
            }

            $sql_folder_id = $folder_id;
            $sql_description = '';

            // If this is a certain type of file, then prepare to mark file as design file.
            if (
                ($extension_lowercase == 'css')
                || ($extension_lowercase == 'js')
                || ($extension_lowercase == 'svg')
                || ($extension_lowercase == 'ttf')
                || ($extension_lowercase == 'otf')
                || ($extension_lowercase == 'eot')
                || ($extension_lowercase == 'woff')
                || ($extension_lowercase == 'woff2')
                || ($extension_lowercase == 'ico')
            ) {
                $sql_design = '1';

            } else {
                $sql_design = '0';
            }

            $old_file_backed_up = false;

            // If the user supplied a tag, then check to see if there is an existing
            // file with the name, because if there is, then we are going to backup
            // the old file and let this new file have the name.
            if ($import_name != '') {

                $old_file = db_item(
                    "SELECT
                        id,
                        folder AS folder_id,
                        description,
                        design
                    FROM files WHERE name = '" . e($name) . "'");

                // A file this import wrote is no old file: the new one takes a
                // name of its own below.
                if ($old_file && isset($imported_file_ids[(int) $old_file['id']])) {
                    $old_file = false;
                }

                // If an old file was found, then rename it.
                if ($old_file) {

                    // "-backup" goes in front of the last extension, within the
                    // column's 100 characters: a longer name was cut by the
                    // column while the disk file kept the whole one.
                    $backup_name = get_unique_name(array(
                        'name' => pg_file_name_add_suffix($name, 'backup'),
                        'type' => 'file'));

                    // The disk file first, so the row never names a file that
                    // is not there. A failed rename leaves the old file as it
                    // was and the new one takes a name of its own below.
                    if (!@rename(FILE_DIRECTORY_PATH . '/' . $name, FILE_DIRECTORY_PATH . '/' . $backup_name)) {
                        $old_file = false;
                    }
                }

                if ($old_file) {

                    // Update old file to have backup name in db.
                    db(
                        "UPDATE files
                        SET
                            name = '" . e($backup_name) . "',
                            user = '" . USER_ID . "',
                            timestamp = UNIX_TIMESTAMP()
                        WHERE id = '" . $old_file['id'] . "'");



                    log_activity( lang(array('string'=>'file was renamed during the ZIP file import ({var:1} -> {var:2})','vars'=>array($name,$backup_name))) );

                    $old_file_backed_up = true;

                    // Set the properties for the new file to the old file properties.
                    $sql_folder_id = $old_file['folder_id'];
                    $sql_description = $old_file['description'];
                    $sql_design = $old_file['design'];

                }

            }

            // If an old file was not backed up, then that means we need to a create
            // a new, unique name for this file.
            if (!$old_file_backed_up) {
                $name = get_unique_name(array(
                    'name' => $name,
                    'type' => 'file'));
            }

            // A failed write leaves the old file under its own name and its
            // row as it was; the item is reported as not imported instead of
            // a row with a missing or cut-off file.
            if (!pg_file_write_whole(FILE_DIRECTORY_PATH . '/' . $name, $content)) {
                log_activity(lang(array('string' => '{var:1} could not be written to disk.', 'vars' => $name)));

                // The disk file first, so the row never names a file that is
                // not there.
                if (
                    $old_file_backed_up
                    && @rename(FILE_DIRECTORY_PATH . '/' . $backup_name, FILE_DIRECTORY_PATH . '/' . $name)
                ) {
                    db(
                        "UPDATE files
                        SET name = '" . e($name) . "'
                        WHERE id = '" . $old_file['id'] . "'");
                }

                $skipped_unread[] = lang(array('string' => '{var:1} could not be written to disk.', 'vars' => h(mb_convert_encoding($archive_item['filename'], 'UTF-8', 'UTF-8'))));

                continue;
            }

            db(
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
                    '" . escape($name) . "',
                    '" . e($sql_folder_id) . "',
                    '" . e($sql_description) . "',
                    '" . escape($extension) . "',
                    '" . escape(filesize(FILE_DIRECTORY_PATH . '/' . $name)) . "',
                    '" . e($sql_design) . "',
                    '" . USER_ID . "',
                    UNIX_TIMESTAMP())");

            $file_id = mysqli_insert_id(db::$con);
            $imported_file_ids[(int) $file_id] = true;

            $imported_items[$url] = array(
                'url' => $url,
                'base_url' => $base_url,
                'name' => $name,
                'type' => $type,
                'file_id' => $file_id);
        }
    }

    $zip->close();

    update_imported_items($imported_items);

    $liveform->remove_form();

    $liveform_view_pages = new liveform('view_pages');
    $liveform_view_pages->add_notice(lang('Items in ZIP file have been imported.') . ' ');

    if ($skipped_blocked > 0) {
        $liveform_view_pages->add_warning(lang(array('string' => '{var:1} file(s) in the ZIP were left out because files of that type cannot be uploaded here.', 'vars' => $skipped_blocked)));
    }

    foreach ($skipped_unread as $warning) {
        $liveform_view_pages->add_warning($warning);
    }


    // Back to the screen that asked for the import when one named itself, and
    // to the page list otherwise -- which is where this screen has always
    // finished. The File Manager posts its own form here rather than carrying
    // a second copy of any of the above.
    go(pg_send_to_url(PATH . SOFTWARE_DIRECTORY . '/view_pages.php?query=' . urlencode($import_name)));
}

function get_protocol_relative_url($url)
{
    if (mb_substr($url, 0, 7) == 'http://') {
        return mb_substr($url, 5);

    } else if (mb_substr($url, 0, 8) == 'https://') {
        return mb_substr($url, 6);

    } else {
        return $url;
    }
}