<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name Pinegrap.
 * The final LiveSite update (2019) has been integrated into Pinegrap.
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

// This script can be run from the command line, in order to avoid client & server timeout issues
// for large imports.
// First param is URL.  Second param is tag.  Third param is follow depth.  All are required.
// Example: /usr/bin/php /path/to/livesite/import_design.php http://example.com tag 10
// Example with no tag: /usr/bin/php /path/to/livesite/import_design.php http://example.com '' 10

include('init.php');

pg_ini_set('max_execution_time', 0);
pg_ini_set('memory_limit', '-1');

require('url_to_absolute.php');
require_once('update_imported_items.php');
$command_line = '';
// If the script was run from the command line, then remember that. The SAPI
// name is what tells a shell run apart; a missing Host header does not, since
// a web request can leave that header out.
if (PHP_SAPI === 'cli') {

    $command_line = true;

} else {

    $user = validate_user();

    validate_area_access($user, 'designer');
}

// The import fetches every address it is given from the server itself, so a
// hosted site, which shares that server with other sites, goes without it.
if (pg_hosted()) {
    output_error(lang('This feature is not currently available.'));
}

include_once('liveform.class.php');
$liveform = new liveform('import_design');

// The button is one value; one sent as an array (submit_button[]=x) counts as
// not given: it ended in an error page.
pg_request_single_values(array('submit_button', 'scan_id'));

$action = '';

if ($command_line) {

    $action = 'import';

    $url = $argv[1];
    $import_name = $argv[2];
    $max_link_level = $argv[3];

    $allowed_hostname = str_replace('www.', '', mb_strtolower(parse_url($url, PHP_URL_HOST)));

    // Create an array that will keep track of which URLs have already been scanned.
    $scanned_urls = array();

    $scanned_items = array();

    if (is_numeric($max_link_level) == false) {
        $max_link_level = 0;
    }

    $max_imported_items = 999999;

    $max_scan_level = 20;
    $number_of_items = 0;

    $result = scan(array('url' => $url));

    // A shell run imports what it has just scanned; the folder is named then.
    $import_scan = array(
        'items' => $scanned_items,
        'url' => $url,
        'import_name' => $import_name,
        'folder_name' => '');
}

if (!empty($_REQUEST['submit_button'])) {
    $liveform->add_fields_to_session();
    $action = mb_strtolower($liveform->get_field_value('submit_button'));
}

if ($action and !$command_line) {

    // Both the scan and the import step make the server fetch addresses.
    validate_token_field();

    $liveform->validate_required_field('url', lang('URL is required.'));
    $liveform->validate_required_field('max_link_level', lang('Scan mode is required.'));

    // A request without the field (the required check above has marked it)
    // reads as '' rather than null, which mb_substr() deprecates.
    $url = (string) $liveform->get_field_value('url');
    $import_name = trim((string) $liveform->get_field_value('import_name'));

    // The tag is added to every name the import writes; a long one was cut
    // by the 100-character columns, and two imports got the same names.
    if (mb_strlen($import_name, 'UTF-8') > pg_site_import_tag_max_length()) {
        $liveform->mark_error('import_name', lang(array('string' => 'The tag can be at most {var:1} characters long.', 'vars' => array(pg_site_import_tag_max_length()))));
    }

    $url = import_design_start_url($url);

    // If the action is scan and there is not already an error for the URL field,
    // then check if that URL is online.
    if (
        ($action == 'scan')
        && ($liveform->check_field_error('url') == false)
    ) {
        $url_check = import_design_check_url($url);

        // An address inside the server's network is refused before anything
        // is fetched; said as such, since "no web page there" reads as a
        // typing mistake. An address that does not resolve, or a redirect
        // that leads inside, gets the general answer below.
        if (!$url_check['ok'] && ($url_check['ip'] !== '')) {
            $liveform->mark_error('url', lang('That address is inside the network of this server, so it is not read. The import reads public websites only.'));
        } else {
            // The browser's other requests do not wait for the other site.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');
            $check_session = pg_session_release();
            $url_exists = check_if_url_exists($url);
            pg_session_reopen($check_session);

            if ($url_exists == false) {
                $liveform->mark_error('url', lang('Sorry, we could not find a web page to start scanning at that URL. Please try a different URL.'));
            }
        }
    }

    if ($liveform->check_form_errors() == true) {
        go(PATH . SOFTWARE_DIRECTORY . '/import_design.php');
    }

    $allowed_hostname = str_replace('www.', '', mb_strtolower(parse_url($url, PHP_URL_HOST)));
}

// If the user did not click the import button yet, then show intro or preview screen.
if ($action != 'import') {
    switch ($action) {
        case '':
            // The scan makes the server fetch the address typed here, so the
            // form posts with a token like the import step does: a link that
            // starts a scan of an address of someone else's choosing is refused.
            $output_method = 'post';

            $current_max_link_level = $liveform->get_field_value('max_link_level');
            if ($current_max_link_level === '' || $current_max_link_level === false || $current_max_link_level === null) {
                $current_max_link_level = '1';
            }

            $scan_mode_error = $liveform->check_field_error('max_link_level');

            $output_fields =
                get_token_field() . '
                <div class="row">
                    <div class="col-12 lg:col-8 2xl:col-9 order-1">
                        <div class="card my-7">
                            <div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">' . h(lang('Import Settings')) . '</div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-12 my-3">
                                        <label for="url" class="form-label">' . lang('Website URL') . '</label>
                                        ' . $liveform->output_field(array('type'=>'text','name'=>'url','id'=>'url','class'=>'form-control','required'=>'required','inputmode'=>'url','spellcheck'=>'false','autocapitalize'=>'off','placeholder'=>'https://www.example.com')) . '
                                        <div class="form-text fg-secondary">' . lang('Enter the full address of the website to import pages and files from.') . '</div>
                                    </div>
                                    <div class="col-12 md:col-6 my-3">
                                        <label for="import_name" class="form-label">' . lang('Tag') . ' <span class="fg-secondary fw-normal">(' . lang('optional') . ')</span></label>
                                        ' . $liveform->output_field(array('type'=>'text','name'=>'import_name','id'=>'import_name','class'=>'form-control','maxlength'=>pg_site_import_tag_max_length(),'placeholder'=>lang('e.g. mysite'))) . '
                                        <div class="form-text fg-secondary">' . lang('Added to imported item names for easy identification.') . '</div>
                                    </div>
                                    <fieldset class="col-12 my-5"' . ($scan_mode_error ? ' aria-describedby="max_link_level_error"' : '') . '>
                                        <legend class="form-label d-block mb-3">' . lang('Scan Mode') . '</legend>
                                        ' . ($scan_mode_error ? '<div class="form-text fg-danger mb-3" id="max_link_level_error">' . lang('Scan mode is required.') . '</div>' : '') . '
                                        <div class="form-field mb-5">
                                            <input class="' . $liveform->create_error_class('max_link_level', 'radio') . '" type="radio" name="max_link_level" id="depth_0" value="0"' . ($current_max_link_level == '0' ? ' checked' : '') . '>
                                            <label class="" for="depth_0">
                                                <strong>' . lang('This page only') . '</strong>
                                                <span class="fg-secondary d-block small">' . lang('Only the entered URL is scanned along with its assets (images, CSS, JS).') . '</span>
                                            </label>
                                        </div>
                                        <div class="form-field">
                                            <input class="' . $liveform->create_error_class('max_link_level', 'radio') . '" type="radio" name="max_link_level" id="depth_1" value="1"' . ($current_max_link_level != '0' ? ' checked' : '') . '>
                                            <label class="" for="depth_1">
                                                <strong>' . lang('All linked content') . '</strong>
                                                <span class="fg-secondary d-block small">' . lang('All pages linked from the starting URL are also scanned.') . '</span>
                                            </label>
                                        </div>
                                    </fieldset>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 lg:col-4 2xl:col-3 order-2">
                        <div class="card my-7 position-sticky" style="top:3.3rem;">
                            <div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">' . h(lang('What Is Imported')) . '</div>
                            <div class="card-body">
                                <ul class="small ps-5 mb-0">
                                    <li class="mb-2">' . h(lang('Scan lists what was found; nothing is created until you click Import.')) . '</li>
                                    <li class="mb-2">' . h(lang('Each web page becomes a page with its own custom page style, in a new folder under Import My Site.')) . '</li>
                                    <li class="mb-2">' . h(lang('Every other file goes to Files; CSS, JavaScript, SVG, font and icon files are marked as design files.')) . '</li>
                                    <li class="mb-2">' . h(lang('Links between the imported items are rewritten to their new addresses.')) . '</li>
                                    <li class="mb-2">' . h(lang('With a tag, a file that already has the tagged name is kept as a -backup copy and the imported file takes its name.')) . '</li>
                                    <li>' . h(lang(array('string' => 'Only addresses on the same host as the website URL are read, at most {var:1} items.', 'vars' => array(pg_format_number(2500, 0))))) . '</li>
                                </ul>
                            </div>
                        </div>
                    </div>';

            $output_buttons = '<button type="submit" name="submit_button" value="Scan" class="btn my-1 btn-solid theme-primary"><i class="bi bi-search me-3" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Scan')) . '</span></button>';

            break;

        case 'scan':
            $output_method = 'post';

            // Each scan is kept under its own id, so the Import of one tab
            // takes that tab's scan and not the one another tab ran last.
            $scan_id = bin2hex(random_bytes(8));

            $output_fields =
                get_token_field() . '
                <input type="hidden" name="scan_id" value="' . h($scan_id) . '">
                ' . $liveform->output_field(array('type' => 'hidden', 'name' => 'url')) . '
                ' . $liveform->output_field(array('type' => 'hidden', 'name' => 'import_name')) . '
                ' . $liveform->output_field(array('type' => 'hidden', 'name' => 'max_link_level'));

            break;
    }

    $output_head =
        pg_page_shell([
            'title'=> lang('Import My Site'),
            'extra classes'=>'design',
            'icon'=>'design',
            'heading'=>lang('Import My Site'),
            'cancel'=>true
        ]) . '
<main id="content" class="container-fluid">
                    <div class="row">
                <div class="col-12">
                    ' . $liveform->output_errors() . '
                    ' . $liveform->output_notices() . '
            <form id="import_design_form" action="' . h($_SERVER['PHP_SELF']) . '" method="' . $output_method .'">
                ' . $output_fields;

    // The scan reads one address after another; the browser's other requests
    // do not wait for it. Let go before the first output, so the session can
    // be opened again after it.
    if ($action == 'scan') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');
        $scan_session = pg_session_release();

        // The host keeps ini_set() from turning the cookie off: the session
        // could not be opened after the output, so the scan holds it.
        if (ini_get('session.use_cookies')) {
            pg_session_reopen($scan_session);
            $scan_session = null;
        }
    }

    echo $output_head;

    if ($action == 'scan') {
        // Force the web server to send output after every echo call
        // so the user can see the scan progress.
        ob_end_flush();

        echo
            '<div class="card my-7">
            <div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">' . lang('Scan Results') . '</div>
            <div class="p-5">';

        // The address, the time of the scan and the tag. Kept with the scan,
        // so the folder the import creates is the one shown here.
        $folder_name = get_unique_name(array(
            'name' => pg_site_import_folder_name($url, get_absolute_time(array('timestamp' => time(), 'format' => 'plain_text', 'timezone_type' => 'site')), $import_name),
            'type' => 'folder'));

        // The parent folder is found by its stored name 'Import My Site';
        // the screen shows it in the panel's language.
        echo '<div class="import-tree">'
            . '<div class="d-flex align-items-center gap-3 py-1"><i class="bi bi-folder2-open fg-warning"></i><span class="small fw-medium">' . h(lang('Import My Site')) . '</span></div>'
            . '<div class="ms-5 d-flex align-items-center gap-3 py-1"><i class="bi bi-folder2 fg-warning"></i><span class="small fg-secondary text-break min-w-0">' . h($folder_name) . '</span></div>'
            . '<div class="ms-7 ps-5 border-start">';
        flush();

        // Create an array that will keep track of which URLs have already been scanned.
        $scanned_urls = array();

        $scanned_items = array();

        $max_link_level = $liveform->get_field_value('max_link_level');

        if (is_numeric($max_link_level) == false) {
            $max_link_level = 0;
        }

        $max_imported_items = 2500;

        $max_scan_level = 20;
        $number_of_items = 0;

        $result = scan(array('url' => $url));

        // Store the scan in the session under its id, with the address, the
        // tag and the folder name it showed, so that the Import of this form
        // creates exactly that. Added to what is stored now, as another tab
        // may have finished a scan meanwhile.
        pg_session_settle($scan_session);
        pg_session_reopen($scan_session);
        $_SESSION['software']['design']['import_design']['scans'] = pg_site_import_scans_add(
            $_SESSION['software']['design']['import_design']['scans'] ?? array(),
            $scan_id,
            array(
                'items' => $scanned_items,
                'url' => $url,
                'import_name' => $import_name,
                'folder_name' => $folder_name));

        echo '</div></div></div>'; // close border-start + import-tree + card p-3

        if ($result === false) {
            echo '<div class="card-footer"><div class="alert theme-danger mb-0"><strong>' . lang('Sorry, the scan could not be completed at this time.') . '</strong> ' . lang('Please try again later.') . '</div></div>';

            $output_buttons = '<button type="button" class="btn btn-solid theme-primary" onclick="window.location.href=\'import_design.php\'"><span class="material-icons me-3">refresh</span><span class="pg-btn-label">' . lang(array('string'=>'Restart') ) . '</span></button>';
        } else {
            $output_max_imported_items_warning = '';

            if ($number_of_items >= $max_imported_items) {
                $output_max_imported_items_warning = '<br><strong>' . lang(array('string' => 'Warning: The scan limit of {var:1} items has been reached.', 'vars' => array(pg_format_number($max_imported_items, 0)))) . '</strong>';
            }

            echo '<div class="card-footer"><div class="alert theme-success mb-0"><strong>' . lang('Scan completed successfully.') . '</strong> ' . lang('Click Import to transfer items to your site, or Restart to adjust settings and scan again.') . $output_max_imported_items_warning . '</div></div>';

            $output_buttons = '
            ' . pg_save_bar_return_button() . '
            <button type="button" class="btn btn-solid theme-warning" onclick="window.location.href=\'import_design.php\'"><span class="material-icons me-3">refresh</span><span class="pg-btn-label">' . lang(array('string'=>'Restart') ) . '</span></button>
            <button type="submit" name="submit_button" value="Import" class="btn btn-solid theme-primary"><span class="material-icons me-3">download</span><span class="pg-btn-label">' . lang(array('string'=>'Import') ) . '</span></button>';
        }        


        echo '</div>';
    }

    // The settings step lays its cards out as a form column and a status
    // column; its save bar is the third column of that row, which the
    // settings markup leaves open. The scan step streams its result in one
    // full-width card, so its bar stays outside a row.
    echo
        pg_save_bar('
                            ' . $output_buttons, array('after' => ($action == 'scan' ? '
                        <p class="small fg-secondary mt-2 mb-0" id="import_design_status" role="status" aria-live="polite"></p>' : ''))) . '
                ' . ($action == '' ? '</div>' : '') . '
            </form>
                </div>
            </div>
        
</main>';

    if ($action == 'scan') {
        echo '
<script>
(function () {
    // The scan-result form is sent once: the first submit goes, any later
    // one is cancelled until the page leaves. Import fetches every scanned
    // address and writes the pages with nothing sent to the browser, far
    // longer than the window guard\'s 3 seconds; a second press would wait
    // for the first run, find the scanned list already taken and never show
    // the result. The button is never disabled, so its value travels.
    var import_design_sent = false;
    var form = document.getElementById("import_design_form");
    var status = document.getElementById("import_design_status");
    if (!form) { return; }
    window.addEventListener("submit", function (event) {
        if (event.target !== form) { return; }
        if (import_design_sent) { event.preventDefault(); return; }
        if (event.defaultPrevented) { return; }
        import_design_sent = true;
        if (event.submitter && event.submitter.value === "Import") {
            form.setAttribute("aria-busy", "true");
            if (status) { status.textContent = "' . escape_javascript(lang('Importing…')) . '"; }
        }
    });
    window.addEventListener("pageshow", function (event) {
        if (!event.persisted) { return; }
        import_design_sent = false;
        form.removeAttribute("aria-busy");
        if (status) { status.textContent = ""; }
    });
})();
</script>';
    }

    echo output_footer();

    $liveform->unmark_errors();
    $liveform->clear_notices();

// Otherwise, the user clicked import, so import items.
} else {

    if (!$command_line) {
        validate_token_field();
    }

    if (!$command_line) {
        // Only the scan this form came from is imported; another tab's scan
        // stays for that tab.
        $scan_id = (string) ($_REQUEST['scan_id'] ?? '');
        $import_scan = ($scan_id !== '') ? ($_SESSION['software']['design']['import_design']['scans'][$scan_id] ?? null) : null;

        if (!is_array($import_scan)) {
            $liveform->mark_error('', lang('This scan has expired or was replaced. Please scan again.'));
            go(PATH . SOFTWARE_DIRECTORY . '/import_design.php');
        }

        unset($_SESSION['software']['design']['import_design']['scans'][$scan_id]);
    }

    // The address, the tag and the folder name come with the scan, not from
    // the form, so the folder says where its items came from.
    $scanned_items = $import_scan['items'] ?? array();
    $url = (string) ($import_scan['url'] ?? $url);
    $import_name = (string) ($import_scan['import_name'] ?? $import_name);
    $allowed_hostname = str_replace('www.', '', mb_strtolower((string) parse_url($url, PHP_URL_HOST)));

    // If there are no scanned items to import then add error
    // and forward user back to original screen.
    if (!$scanned_items) {
        $message = lang('Sorry, we could not find any items to import. Please try scanning again.');

        if ($command_line) {
            exit($message);
        } else {
            $liveform->mark_error('', $message);
            go(PATH . SOFTWARE_DIRECTORY . '/import_design.php');
        }
    }

    // The items are downloaded one after another, a second apart; the
    // browser's other requests do not wait for them. The scan is out of the
    // session by now, so a second press imports nothing.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');
    $import_session = pg_session_release();

    // Try to find an existing "Import My Site" folder.
    $import_my_site_folder_id = db_value("SELECT folder_id FROM folder WHERE folder_name = 'Import My Site'");

    // If an "Import My Site" folder was not found, then create it.
    if (!$import_my_site_folder_id) {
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
                'Import My Site',
                '$root_folder_id',
                '1',
                '0',
                '" . USER_ID . "',
                UNIX_TIMESTAMP())");

        $import_my_site_folder_id = mysqli_insert_id(db::$con);
    }

    $import_my_site_folder_level = db_value("SELECT folder_level FROM folder WHERE folder_id = '$import_my_site_folder_id'");

    $folder_level = $import_my_site_folder_level + 1;

    // The name the scan showed; checked again, since another import may
    // have taken it since.
    $folder_name = (string) ($import_scan['folder_name'] ?? '');

    if ($folder_name === '') {
        $folder_name = pg_site_import_folder_name($url, get_absolute_time(array('timestamp' => time(), 'format' => 'plain_text', 'timezone_type' => 'site')), $import_name);
    }

    $folder_name = get_unique_name(array(
        'name' => pg_import_name_fit($folder_name),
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
            '$import_my_site_folder_id',
            '$folder_level',
            '0',
            '" . USER_ID . "',
            UNIX_TIMESTAMP())");

    $folder_id = mysqli_insert_id(db::$con);

    // Create an array of imported items that we will use
    // to keep track of which scanned items were actually created.
    $imported_items = array();

    // Scanned items that were left out, each with its address and why
    // ('name' refused or 'download' failed), for the summary at the end.
    $skipped_items = array();

    // The files this import wrote, by id. With a tag, two addresses that end
    // in one name (/images/logo.png, /blog/images/logo.png) want the same
    // tagged name: the second must not take the first for an old file and
    // rename it to a backup, or the first one's references end on the second
    // one's bytes.
    $imported_file_ids = array();

    // Set once a file did not fit on the disk: the files after it are not
    // downloaded only to be refused the same way.
    $disk_full = false;

    // Loop through the scanned items in order to create them.
    foreach ($scanned_items as $item) {

        $url = $item['url'];
        $base_url = $item['base_url'];
        $type = $item['type'];
        $name = $item['name'];
        // Only file items carry these.
        $extension = $item['extension'] ?? '';
        $design = $item['design'] ?? false;

        // Imported files land in the files directory like uploads do, so the
        // upload rules apply: a name the web server would run, or one that
        // changes how it serves that directory (.htaccess), is skipped.
        if (($type != 'html') && pg_upload_name_blocked($name)) {
            $skipped_items[] = array('url' => $url, 'reason' => 'name');
            continue;
        }

        if (($type != 'html') && $disk_full) {
            $skipped_items[] = array('url' => $url, 'reason' => 'disk');
            continue;
        }

        import_design_too_large(false);

        $response = fetch_url_response($url);
        $content = ($response === false) ? false : $response['content'];

        // If the download failed (no answer, a refused address, a status
        // outside 200-399 or more bytes than an upload may have), then skip
        // to the next item.
        if ($content === false) {
            $skipped_items[] = array('url' => $url, 'reason' => (import_design_too_large() ? 'size' : 'download'));
            continue;
        }

        // A file is written to the disk the data folder is on; with too
        // little room left it is skipped before an old file is backed up,
        // rather than filling the disk the site and its database run on.
        if (($type != 'html') && !pg_explorer_disk_has_room(strlen($content))) {
            $disk_full = true;
            $skipped_items[] = array('url' => $url, 'reason' => 'disk');
            continue;
        }

        if ($item['type'] == 'html') {

            $content = import_design_page_markup($content, $response['content_type']);

            // If there is a base tag in the content, then get base URL from the tag.
            // We will need this in order to prepare URLs for images and etc.
            // Also we remove the base tag from the content, because we are going to change links.
            if (preg_match('/<\s*base\s+[^>]*href\s*=\s*["\'](.*?)["\'].*?>/is', $content, $match)) {
                $base_url = trim($match[1]);

                // Convert the base url to an absolute URL, in case it is relative.
                $base_url = resolve_url_for_scan($url, $base_url) ?: $url;

                $base_hostname = str_replace('www.', '', mb_strtolower(parse_url($base_url, PHP_URL_HOST)));

                // If the base hostname is the allowed hostname,
                // then remove base tag because we don't want to use that in this system.
                // We leave the base tag if the hostname is an external site,
                // because we are not going to change/crawl URLs for items in that case,
                // and we want the references to those items to still work after
                // this HTML is imported into this system.
                if ($base_hostname == $allowed_hostname) {
                    $content = preg_replace('/<\s*base\s+[^>]*href\s*=\s*["\'].*?["\'].*?>/is', '', $content);
                }
            }

            // Remove all meta charset tags from the HTML,
            // because we are going to add our own utf-8 charset tag,
            // so it is compatible with this system.
            $content = preg_replace('/<meta\s+[^>]*charset.*?>/i', '', $content);

            // Get the title for the page so we can update the page property later,
            // and remove the title elements, which the page draws itself.
            list($title, $content) = pg_imported_page_take_title($content);

            // The meta description and keywords go to the page's own
            // fields; their tags are taken out, as the page draws them.
            list($meta_description, $content) = pg_imported_page_take_meta($content, 'description');
            list($meta_keywords, $content) = pg_imported_page_take_meta($content, 'keywords');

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

            // Create style. db() ends the request on a failed query (a page
            // larger than max_allowed_packet), which left the items before
            // it with their links to the old site and said only "Query
            // failed."; the item is reported as not saved instead, on a
            // connection opened again when the failure closed it.
            $saved = db_q(
                "INSERT INTO style (
                    style_name,
                    style_type,
                    style_code,
                    style_user,
                    style_timestamp)
                VALUES (?, 'custom', ?, ?, UNIX_TIMESTAMP())",
                array((string) $style_name, (string) $content, (int) USER_ID));

            if ($saved === false) {
                $skipped_items[] = array('url' => $url, 'reason' => import_design_after_failed_save());
                continue;
            }

            $style_id = mysqli_insert_id(db::$con);

            // Create the page. The keywords scraped out of the imported markup go into
            // the promote on keyword field, because that is the one a page still reads.
            $saved = db_q(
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
                VALUES (?, ?, ?, ?, ?, ?, ?, UNIX_TIMESTAMP(), ?)",
                array(
                    (string) $page_name,
                    (int) $folder_id,
                    (int) $style_id,
                    (string) $title,
                    (string) $meta_description,
                    (string) merge_keyword_lists($meta_keywords, ''),
                    (int) USER_ID,
                    'We\'re sorry. New comments are no longer being accepted.'));

            // Without its page the style is no part of the site.
            if ($saved === false) {
                $reason = import_design_after_failed_save();
                db_q("DELETE FROM style WHERE style_id = ?", array((int) $style_id));
                $skipped_items[] = array('url' => $url, 'reason' => $reason);
                continue;
            }

            $page_id = mysqli_insert_id(db::$con);
            // A reused id (MySQL 5.7) starts with no revisions of the page deleted under it.
            pg_page_revisions_forget($page_id);
            pg_audit_brought('page', array($page_id));

            $imported_items[$url] = array(
                'url' => $url,
                'base_url' => $base_url,
                'name' => $name,
                'type' => $type,
                'page_id' => $page_id,
                'style_id' => $style_id);

            if ($command_line) {
                echo 'Imported Item:' . "\n";
                print_r($imported_items[$url]);
                echo 'Imported Item Count: ' . count($imported_items) . "\n";

                // Add a 1 second delay in order to avoid firewalls/Cloudflare/WordFence detecting
                // and blocking this import.
                sleep(1);
            }

        // Otherwise this is a regular file, so create file.
        } else {

            $old_file_backed_up = false;

            $sql_folder_id = $folder_id;
            $sql_description = '';

            if ($design == true) {
                $sql_design = '1';
            } else {
                $sql_design = '0';
            }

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
                    // was and the new one takes a name of its own below,
                    // instead of being written over the old file's bytes.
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

                    log_activity(lang(array('string' => 'file was renamed during import my site ({var:1} -> {var:2})', 'vars' => array($name, $backup_name))));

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
            if (!pg_photo_write_new(FILE_DIRECTORY_PATH . '/' . $name, $content)) {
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

                $skipped_items[] = array('url' => $url, 'reason' => 'write');

                continue;
            }

            $saved = db_q(
                "INSERT INTO files (
                    name,
                    folder,
                    description,
                    type,
                    size,
                    design,
                    user,
                    timestamp)
                VALUES (?, ?, ?, ?, ?, ?, ?, UNIX_TIMESTAMP())",
                array(
                    (string) $name,
                    (int) $sql_folder_id,
                    (string) $sql_description,
                    (string) $extension,
                    (int) filesize(FILE_DIRECTORY_PATH . '/' . $name),
                    (int) $sql_design,
                    (int) USER_ID));

            // A file with no row is in no folder and no list: it goes, and an
            // old file backed up for it takes its name back.
            if ($saved === false) {
                $reason = import_design_after_failed_save();

                @unlink(FILE_DIRECTORY_PATH . '/' . $name);

                if ($old_file_backed_up) {
                    import_design_restore_backup($name, $backup_name, $old_file['id']);
                }

                $skipped_items[] = array('url' => $url, 'reason' => $reason);

                continue;
            }

            $file_id = mysqli_insert_id(db::$con);
            $imported_file_ids[(int) $file_id] = true;
            pg_audit_brought('files', array($file_id));

            $imported_items[$url] = array(
                'url' => $url,
                'base_url' => $base_url,
                'name' => $name,
                'type' => $type,
                'file_id' => $file_id);

            if ($command_line) {
                echo 'Imported Item:' . "\n";
                print_r($imported_items[$url]);
                echo 'Imported Item Count: ' . count($imported_items) . "\n";

                // Add a 1 second delay in order to avoid firewalls/Cloudflare/WordFence detecting
                // and blocking this import.
                sleep(1);
            }
        }
    }

    update_imported_items($imported_items);

    $summary = import_design_import_summary(count($imported_items), $skipped_items);

    if ($command_line) {
        echo $summary['text'];
        exit('Complete');
    }

    $liveform->remove_form();

    $liveform_view_pages = new liveform('view_pages');

    if ($summary['failed']) {
        $liveform_view_pages->mark_error('', $summary['message']);
    } else {
        $liveform_view_pages->add_notice($summary['message']);
    }

    if ($summary['warning'] !== '') {
        $liveform_view_pages->add_warning($summary['warning']);
    }

    pg_session_settle($import_session);
    go(PATH . SOFTWARE_DIRECTORY . '/view_pages.php');
}

// The summary the final Import ends with. $imported_count is how many items
// were created; $skipped lists the left-out items as array('url' => …,
// 'reason' => 'name'|'download'|'write'|'size'|'disk'|'save'|'packet'). Answers 'failed' (nothing was imported),
// 'message' (plain text for the notice or the error), 'warning' (HTML naming
// up to $limit escaped addresses, then "and N more"; '' when nothing was
// skipped) and 'text' (the command-line summary listing every address).
function import_design_import_summary($imported_count, $skipped, $limit = 5)
{
    $imported_count = (int) $imported_count;
    $failed = ($imported_count === 0);

    if ($failed) {
        $message = lang('No items could be imported.');
    } else {
        $message = lang(array('string' => 'Items imported: {var:1}.', 'vars' => $imported_count));
    }

    $reasons = array(
        'name' => lang('file name not allowed'),
        'download' => lang('download failed'),
        'write' => lang('could not be written to disk'),
        'size' => lang('larger than the upload limit'),
        'disk' => lang('not enough free disk space'),
        'save' => lang('could not be saved'),
        'packet' => lang('could not be saved: too large for the database'),
    );

    $warning = '';
    $text = $message . "\n";

    if ($skipped) {
        $listed = array();

        foreach (array_slice($skipped, 0, $limit) as $item) {
            $reason = $reasons[$item['reason']] ?? $reasons['download'];
            $listed[] = h($item['url']) . ' (' . h($reason) . ')';
        }

        $warning = h(lang('These items were not imported:')) . ' ' . implode(', ', $listed);

        $more = count($skipped) - count($listed);

        if ($more > 0) {
            $warning .= ' ' . h(lang(array('string' => 'and {var:1} more', 'vars' => $more)));
        }

        $text .= lang('These items were not imported:') . "\n";

        foreach ($skipped as $item) {
            $text .= $item['url'] . ' (' . ($reasons[$item['reason']] ?? $reasons['download']) . ")\n";
        }
    }

    return array(
        'failed' => $failed,
        'message' => $message,
        'warning' => $warning,
        'text' => $text,
    );
}

// What a failed INSERT of an import item means, from the error number the
// connection gave: 'reason' for the summary ('packet' when the row was over
// max_allowed_packet, else 'save') and 'reconnect' when the connection may
// be gone. A packet over max_allowed_packet (1153) makes the server close
// the connection, so the next query answers 2006 "server has gone away";
// 2006 and 2013 are the connection lost, 0 is no number to read. Strict-mode
// errors and a lock timeout leave the connection open.
function import_design_save_failure($errno)
{
    $errno = (int) $errno;

    return array(
        'reason' => ($errno === 1153) ? 'packet' : 'save',
        'reconnect' => in_array($errno, array(0, 1153, 2006, 2013), true),
    );
}

// Called right after a failed INSERT of an import item, before any cleanup
// query: reads the error number and, when the connection may be gone, lets
// db_connect() ping it and open a new one, so the cleanup, the items after
// it and update_imported_items() run instead of db() ending the request
// with "Query failed." on the dead connection. Answers the summary reason.
function import_design_after_failed_save()
{
    $errno = 0;

    try {
        if (isset(db::$con) && db::$con) {
            $errno = (int) @mysqli_errno(db::$con);
        }
    } catch (Throwable $e) {
        $errno = 0;
    }

    $failure = import_design_save_failure($errno);

    if ($failure['reconnect']) {
        db_connect();

        // A new connection starts on the server's time zone; init.php set
        // the site's on the first one.
        if (isset(db::$con) && db::$con) {
            pg_site_session_zone_set();
        }
    }

    return $failure['reason'];
}

// Give an old file backed up for an import item its own name back, when the
// item was not imported after all. The disk file first, so the row never
// names a file that is not there.
function import_design_restore_backup($name, $backup_name, $old_file_id)
{
    if (@rename(FILE_DIRECTORY_PATH . '/' . $backup_name, FILE_DIRECTORY_PATH . '/' . $name)) {
        db_q("UPDATE files SET name = ? WHERE id = ?", array((string) $name, (int) $old_file_id));
    }
}

// A page name taken from an address or a tag, made one that opens at its
// own address: "?" would start the query string, "%" and "+" are refused by
// IIS request filtering (pg_designer_page_name_error()), "/" and "\" make
// a path of it, control characters are no part of a name. Each becomes a
// hyphen; an empty name is "home". Pure.
function import_design_page_name_safe($name)
{
    $name = preg_replace('/[?%+\\/\\\\\x00-\x1f\x7f]/', '-', (string) $name);

    return ($name === '') ? 'home' : $name;
}

function get_filetype_icon($extension) {
    $map = array(
        'aac'=>'bi-filetype-aac', 'ai'=>'bi-filetype-ai', 'bmp'=>'bi-filetype-bmp',
        'css'=>'bi-filetype-css', 'csv'=>'bi-filetype-csv', 'doc'=>'bi-filetype-doc',
        'docx'=>'bi-filetype-docx', 'exe'=>'bi-filetype-exe', 'gif'=>'bi-filetype-gif',
        'heic'=>'bi-filetype-heic', 'html'=>'bi-filetype-html', 'htm'=>'bi-filetype-html',
        'java'=>'bi-filetype-java', 'jpg'=>'bi-filetype-jpg', 'jpeg'=>'bi-filetype-jpg',
        'js'=>'bi-filetype-js', 'json'=>'bi-filetype-json', 'jsx'=>'bi-filetype-jsx',
        'mov'=>'bi-filetype-mov', 'mp3'=>'bi-filetype-mp3', 'mp4'=>'bi-filetype-mp4',
        'otf'=>'bi-filetype-otf', 'pdf'=>'bi-filetype-pdf', 'php'=>'bi-filetype-php',
        'ppt'=>'bi-filetype-ppt', 'pptx'=>'bi-filetype-pptx', 'psd'=>'bi-filetype-psd',
        'raw'=>'bi-filetype-raw', 'sass'=>'bi-filetype-sass', 'scss'=>'bi-filetype-scss',
        'sql'=>'bi-filetype-sql', 'svg'=>'bi-filetype-svg', 'tiff'=>'bi-filetype-tiff',
        'ttf'=>'bi-filetype-ttf', 'txt'=>'bi-filetype-txt', 'wav'=>'bi-filetype-wav',
        'woff'=>'bi-filetype-woff', 'woff2'=>'bi-filetype-woff', 'xls'=>'bi-filetype-xls',
        'xlsx'=>'bi-filetype-xlsx', 'xml'=>'bi-filetype-xml', 'yml'=>'bi-filetype-yml',
    );
    return isset($map[$extension]) ? $map[$extension] : 'bi-images';
}

function scan($properties) {

    global $command_line;
    global $import_name;
    global $scanned_urls;
    global $scanned_items;
    global $allowed_hostname;
    global $max_scan_level;
    global $max_link_level;
    global $max_imported_items;
    global $number_of_items;




    // A script found outside a page (no base address passed) falls back to
    // its own address below.
    $url = '';
    $base_url = '';

    if(isset($properties['url'])){
        $url = trim($properties['url']);
    }
    if(isset($properties['base_url'])){
        $base_url = trim($properties['base_url']);
    }
    $scan_level = isset($properties['scan_level']) ? $properties['scan_level'] : 0;
    $link_level = isset($properties['link_level']) ? $properties['link_level'] : 0;





    if (isset($scan_level) && is_numeric($scan_level) == false) {
        $scan_level = 0;
    }

    if (isset($link_level) && is_numeric($link_level) == false) {
        $link_level = 0;
    }

    if ($number_of_items >= $max_imported_items) {
        return false;
    }

    // Only http and https addresses are fetched, so a local file or another
    // stream wrapper can never be crawled.
    if (!import_design_url_is_web($url)) {
        return false;
    }

    $hostname = str_replace('www.', '', mb_strtolower(parse_url($url, PHP_URL_HOST)));

    if ($hostname != $allowed_hostname) {
        return false;
    }

    // Remove bookmark from the URL, if one exists,
    // because we do not care about that, and it might cause issues
    // later when we try to find things by the URL.
    $url = strtok($url, '#');

    // Get the URL parts in order to just get the path and query string
    // in order to determine if the url has already been crawled.
    // parse_url() leaves out a part the address does not have.
    $url_parts = parse_url($url);
    $url_parts = is_array($url_parts) ? $url_parts : array();
    $url_parts['path'] = $url_parts['path'] ?? '';
    $url_parts['query'] = $url_parts['query'] ?? '';

    $scanned_url = $url_parts['path'];

    if ($url_parts['query'] != '') {
        $scanned_url .= '?' . $url_parts['query'];
    }

    // If this URL has already been crawled, then don't crawl it again.
    if (isset($scanned_urls[$scanned_url]) && $scanned_urls[$scanned_url] == true) {
        return;
    }

    // Remember that this URL has now been crawled.
    $scanned_urls[$scanned_url] = true;

    // If this is not the first URL being crawled, and the URL is for the root of the site,
    // then don't crawl it.  We found that template sites often link back to the root
    // of their site and we don't normally want to crawl that root URL.
    if (
        ($scan_level > 0)
        &&
        (
            ($scanned_url == '')
            || ($scanned_url == '/')
        )
    ) {
        return false;
    }

    $extension = pathinfo($url_parts['path'], PATHINFO_EXTENSION);
    $extension_lowercase = mb_strtolower($extension);

    // For known binary file types, skip fetching during scan entirely.
    // The file will be downloaded on import. This avoids slow/blocked HEAD requests
    // and eliminates the double-request pattern (HEAD + GET) for every asset.
    $binary_extensions = array(
        'png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'tif', 'tiff',
        'svg', 'ico', 'ttf', 'otf', 'eot', 'woff', 'woff2',
        'mp4', 'mp3', 'wav', 'ogg', 'avi', 'mov', 'wmv',
        'pdf', 'zip', 'rar', 'gz', 'tar', '7z', 'swf', 'flv',
    );

    $content = null;
    $content_type = '';

    if (in_array($extension_lowercase, $binary_extensions)) {
        // Known binary type — no HTTP request needed during scan phase
        $type = 'general';

    } else {
        // Text file or unknown extension (HTML page without .html) —
        // do a single GET request to get both content and Content-Type
        $response = fetch_url_response($url);

        if ($response === false) {
            return false;
        }

        $content = $response['content'];
        $raw_ct = $response['content_type'];

        $charset_position = mb_strpos($raw_ct, ';');
        if ($charset_position !== false) {
            $raw_ct = mb_substr($raw_ct, 0, $charset_position);
        }
        $content_type = mb_strtolower(trim($raw_ct));

        if (
            ($content_type == 'text/html')
            || ($content_type == 'application/xhtml+xml')
            || ($extension_lowercase == 'html')
            || ($extension_lowercase == 'htm')
            || ($extension_lowercase == 'xhtml')
        ) {
            $type = 'html';

        } else if (
            ($content_type == 'text/css')
            || ($extension_lowercase == 'css')
        ) {
            $type = 'css';

        } else if (
            ($content_type == 'application/javascript')
            || ($content_type == 'application/x-javascript')
            || ($content_type == 'text/javascript')
            || ($extension_lowercase == 'js')
        ) {
            $type = 'js';

        } else {
            $type = 'general';
        }
    }

    // If the type is HTML but the extension is for some other type of file,
    // then that means that something is probably wrong, so let's not import this URL.
    // This might happen if, for example, a CSS file references a PNG file,
    // but that PNG file does not exist and the server serves an HTML error page
    // without a correct 404 response code.
    if (
        ($type == 'html')
        &&
        (
            ($extension_lowercase == 'css')
            || ($extension_lowercase == 'js')
            || ($extension_lowercase == 'gif')
            || ($extension_lowercase == 'jpg')
            || ($extension_lowercase == 'jpeg')
            || ($extension_lowercase == 'png')
        )
    ) {
        return false;
    }

    $number_of_items++;

    // Prepare name for item as it will appear in our system.

    $name = pg_basename($url_parts['path']);

    $name = rawurldecode($name);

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

    if ($url_parts['query'] != '') {
        // Sanitize query string for use in a file name: replace any character
        // that is not alphanumeric, dash, or underscore with a dash,
        // then collapse consecutive dashes and trim leading/trailing dashes.
        // This prevents characters like = from causing file creation failures.
        $query_for_name = preg_replace('/[^a-zA-Z0-9_]/', '-', $url_parts['query']);
        $query_for_name = preg_replace('/-+/', '-', $query_for_name);
        $query_for_name = trim($query_for_name, '-');

        // If there is an extension in the name,
        // then place the query string before the extension.
        if ($extension != '') {
            // The last period starts the real extension (bootstrap.min.css -> bootstrap.min-...css).
            $extension_position = mb_strrpos($name, '.');

            $name = mb_substr($name, 0, $extension_position) . '-' . $query_for_name . mb_substr($name, $extension_position);

        // Otherwise there is not an extension,
        // so just place the query string after the name.
        } else {
            $name .= '-' . $query_for_name;
        }
    }

    // If the user entered an import name, then add the import name to the item name.
    if ($import_name != '') {
        // If there is an extension in the name,
        // then place the import name before the extension.
        if ($extension != '') {
            // The last period starts the real extension (bootstrap.min.css -> bootstrap.min-...css).
            $extension_position = mb_strrpos($name, '.');

            $name = mb_substr($name, 0, $extension_position) . '-' . $import_name . mb_substr($name, $extension_position);

        // Otherwise there is not an extension,
        // so just place the import name after the name.
        } else {
            $name .= '-' . $import_name;
        }
    }

    $name = str_replace(' ', '-', $name);
    $name = str_replace('&', '-', $name);

    // If this is an HTML file then deal with that.
    if ($type == 'html') {

        // Note: we intentionally do NOT remove dynamic code blocks here during the scan phase,
        // because those blocks may contain CSS/JS/image links we want to discover.
        // Dynamic blocks are removed during the import phase when the content is saved.

        $base_url = '';

        // If there is a base tag in the content, then get base URL from the tag.
        // We will need this in order to prepare URLs for images and etc.
        // Also we remove the base tag from the content, because we are going to change links.
        if (preg_match('/<\s*base\s+[^>]*href\s*=\s*["\'](.*?)["\'].*?>/is', $content, $match)) {
            $base_url = trim($match[1]);

            // Convert the base url to an absolute URL, in case it is relative.
            $base_url = resolve_url_for_scan($url, $base_url) ?: $url;
        }

        // If a URL from a base tag was not found,
        // then set base URL to the page URL.
        if ($base_url == '') {
            $base_url = $url;
        }

        // The page name is the page's address: characters an address cannot
        // carry (decoded from %3F, %2F, or typed in the tag) are replaced.
        // Cut to the 100-character page column before the uniqueness check,
        // or the check never matches the cut name already stored.
        $name = pg_import_name_fit(import_design_page_name_safe($name));

        // Store a new name, before we create a unique version of the name,
        // so we can store the new name in the array and won't have to generate
        // it again during import.
        $new_name = $name;

        $page_name = get_unique_name(array(
            'name' => $name,
            'type' => 'page'));

        $name = $page_name;

        $style_name = get_unique_name(array(
            'name' => $name,
            'type' => 'style'));

        echo '<div class="tree-page-group mb-1">'
            . '<div class="d-flex gap-3 align-items-center py-1">'
            . '<span class="fg-secondary small" style="min-width:2rem;text-align:right">' . $number_of_items . '</span>'
            . '<i class="bi bi-window me-1 pages-color"></i>'
            . '<span class="text-break min-w-0" title="' . lang('Page Style') . ': ' . h($style_name) . '">' . h($page_name) . '</span>'
            . '</div>'
            . '<div class="tree-page-children ms-7 ps-5 border-start border-subtle-secondary">';
        flush();

        //echo '<div>Page:' . h($page_name) . '</div>';
        //echo '<div>Page Style:' . h($style_name) . '</div>';

        // Remember that we have now scanned this item.
        $scanned_items[$url] = array(
            'url' => $url,
            'base_url' => $base_url,
            'type' => $type,
            'name' => $new_name);

        if ($command_line) {
            echo 'Scanned Item:' . "\n";
            print_r($scanned_items[$url]);
            echo 'Scanned Item Count: ' . count($scanned_items) . "\n";

            // Add a 1 second delay in order to avoid firewalls/Cloudflare/WordFence detecting
            // and blocking this import.
            sleep(1);
        }

    // Otherwise this is some other type of file, so deal with that.
    } else {
        // If this is a CSS file, then set the base URL to the URL for the CSS file.
        if ($type == 'css') {
            $base_url = $url;

        // Otherwise if this is a JS file, then deal with base url differently.
        } else if ($type == 'js') {
            // Generally a base url is passed into this function from the parent HTML file
            // that included the js file, however if that did not happen,
            // then set the base url to the current URL of this JS file.
            if ($base_url == '') {
                $base_url = $url;
            }
        }

        $name = pg_import_name_fit(prepare_file_name($name), true);

        // Store a new name, before we create a unique version of the name,
        // so we can store the new name in the array and won't have to generate
        // it again during import.
        $new_name = $name;

        // If the user did not enter a tag, then get a unique name,
        // because for that situation we create a new unique name for files.
        if ($import_name == '') {
            $name = get_unique_name(array(
                'name' => $name,
                'type' => 'file'));
        }

        // If this is a design file then remember that for when we import the item,
        // and output the file name in the appropriate column.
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
            $design = true;

            echo '<div class="d-flex gap-3 align-items-center py-1"><span class="fg-secondary small" style="min-width:2rem;text-align:right">' . $number_of_items . '</span><i class="bi ' . get_filetype_icon($extension_lowercase) . ' me-1 design-color"></i><span class="small text-break min-w-0">' . h($name) . '</span></div>';
            flush();

        } else {
            $design = false;

            echo '<div class="d-flex gap-3 align-items-center py-1"><span class="fg-secondary small" style="min-width:2rem;text-align:right">' . $number_of_items . '</span><i class="bi ' . get_filetype_icon($extension_lowercase) . ' me-1 files-color"></i><span class="small text-break min-w-0">' . h($name) . '</span></div>';
            flush();
        }

        //echo '<div>File:' . h($name) . '</div>';

        // Remember that we have now scanned this item.
        $scanned_items[$url] = array(
            'url' => $url,
            'base_url' => $base_url,
            'type' => $type,
            'name' => $new_name,
            'extension' => $extension,
            'design' => $design);

        if ($command_line) {
            echo 'Scanned Item:' . "\n";
            print_r($scanned_items[$url]);
            echo 'Scanned Item Count: ' . count($scanned_items) . "\n";

            // Add a 1 second delay in order to avoid firewalls/Cloudflare/WordFence detecting
            // and blocking this import.
            sleep(1);
        }
    }

    // If we have not reached the max imported items yet,
    // and we have not reached the max crawl level yet,
    // and this is an HTML, CSS, or JS file, then crawl child items.
    if (
        ($number_of_items < $max_imported_items)
        && (isset($scan_level) && $scan_level < $max_scan_level)
        &&
        (
            ($type == 'html')
            || ($type == 'css')
            || ($type == 'js')
        )
    ) {
        $new_scan_level = $scan_level + 1;

        // If the type is html, then crawl various items in the HTML.
        if ($type == 'html') {


            preg_match_all('/<\s*img\s+[^>]*src\s*=\s*["\'](.*?)["\'].*?>/is', $content, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                scan(array(
                    'url' => resolve_url_for_scan($base_url, unhtmlspecialchars(trim($match[1]))),
                    'scan_level' => $new_scan_level));
            }

            preg_match_all('/<\s*link\s+[^>]*href\s*=\s*["\'](.*?)["\'].*?>/is', $content, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                preg_match('/rel\s*=\s*["\'](.*?)["\']/is', $match[0], $match_rel);

                $rel = mb_strtolower(trim($match_rel[1] ?? ''));

                // If the link tag is for a stylesheet or favicon,
                // then continue to crawl it.
                if (
                    ($rel == 'stylesheet')
                    || ($rel == 'alternate stylesheet')
                    || ($rel == 'icon')
                    || ($rel == 'shortcut icon')
                ) {
                    scan(array(
                        'url' => resolve_url_for_scan($base_url, unhtmlspecialchars(trim($match[1]))),
                        'scan_level' => $new_scan_level));
                }
            }

            preg_match_all('/<\s*script\s+[^>]*src\s*=\s*["\'](.*?)["\'].*?>/is', $content, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                scan(array(
                    'url' => resolve_url_for_scan($base_url, unhtmlspecialchars(trim($match[1]))),
                    'base_url' => $url,
                    'scan_level' => $new_scan_level));
            }

            preg_match_all('/<\s*source\s+[^>]*src\s*=\s*["\'](.*?)["\'].*?>/is', $content, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                scan(array(
                    'url' => resolve_url_for_scan($base_url, unhtmlspecialchars(trim($match[1]))),
                    'scan_level' => $new_scan_level));
            }

            preg_match_all('/<\s*embed\s+[^>]*src\s*=\s*["\'](.*?)["\'].*?>/is', $content, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                scan(array(
                    'url' => resolve_url_for_scan($base_url, unhtmlspecialchars(trim($match[1]))),
                    'scan_level' => $new_scan_level));
            }

            preg_match_all('/<\s*object\s+[^>]*data\s*=\s*["\'](.*?)["\'].*?>/is', $content, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                scan(array(
                    'url' => resolve_url_for_scan($base_url, unhtmlspecialchars(trim($match[1]))),
                    'scan_level' => $new_scan_level));
            }

            if (isset($link_level) && $link_level < $max_link_level) {
                $new_link_level = $link_level + 1;

                preg_match_all('/<\s*a\s+[^>]*href\s*=\s*["\'](.*?)["\'].*?>/is', $content, $matches, PREG_SET_ORDER);

                foreach ($matches as $match) {
                    $item_url = unhtmlspecialchars(trim($match[1]));

                    // If the anchor only contains a bookmark (e.g. #example),
                    // then don't scan this anchor.
                    if (mb_substr($item_url, 0, 1) == '#') {
                        continue;
                    }

                    $item_url = resolve_url_for_scan($base_url, $item_url);

                    scan(array(
                        'url' => $item_url,
                        'scan_level' => $new_scan_level,
                        'link_level' => $new_link_level));
                }
            }
        }

        // If the type is HTML or CSS then scan for CSS items.
        if (($type == 'html') || ($type == 'css')) {
            // Crawl all URL references first.  This includes import statements
            // that use "url" syntax, background images, and etc.

            preg_match_all('/url\(\s*["\']?(.*?)["\']?\s*\)/i', $content, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                scan(array(
                    'url' => resolve_url_for_scan($base_url, trim($match[1])),
                    'scan_level' => $new_scan_level));
            }

            // Crawl import statements that use @import "example.css" syntax without "url()".

            preg_match_all('/@import\s*["\'](.*?)["\']/i', $content, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                scan(array(
                    'url' => resolve_url_for_scan($base_url, trim($match[1])),
                    'scan_level' => $new_scan_level));
            }
        }

        // If the type is HTML or JS then scan resources in the JS.
        // This means that we look for files in <script> tags, inline JS (e.g. onmouseover="example")
        // and in the JS files themselves.
        if (($type == 'html') || ($type == 'js')) {
            // We just look for any resource enclosed in quotes.
            // We have added support for an optional query string part (e.g. ?name=value)
            // that can appear after the file extension.
            preg_match_all('/["\']\s*([^"\']*\.(css|js|gif|jpg|jpeg|png)(\?.*?)?)\s*["\']/i', $content, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $pass_base_url = '';

                // If this is a JS file, then pass the base URL
                // when we scan it, because paths in JS files are relative to the parent HTML.
                if (mb_strtolower($match[2]) == 'js') {
                    $pass_base_url = $base_url;
                }

                scan(array(
                    'url' => resolve_url_for_scan($base_url, trim($match[1])),
                    'base_url' => $pass_base_url,
                    'scan_level' => $new_scan_level));
            }
        }
    }

    // Close the page group wrapper opened when this page was output.
    if ($type == 'html') {
        echo '</div></div>'; // close tree-page-children + tree-page-group
        flush();
    }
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

function resolve_url_for_scan($base, $relative)
{
    $relative = trim($relative);

    if ($relative === '') return false;
    if ($relative[0] === '#') return false;
    if (stripos($relative, 'javascript:') === 0) return false;
    if (stripos($relative, 'data:') === 0) return false;

    // Already absolute
    if (preg_match('/^https?:\/\//i', $relative)) return $relative;

    // Protocol-relative
    if (substr($relative, 0, 2) === '//') {
        $scheme = parse_url($base, PHP_URL_SCHEME) ?: 'https';
        return $scheme . ':' . $relative;
    }

    $scheme   = parse_url($base, PHP_URL_SCHEME) ?: 'https';
    $host     = parse_url($base, PHP_URL_HOST) ?: '';
    $port     = parse_url($base, PHP_URL_PORT);
    $port_str = $port ? ':' . $port : '';

    // Root-relative
    if ($relative[0] === '/') {
        return $scheme . '://' . $host . $port_str . $relative;
    }

    // Relative path — resolve against base directory
    $base_path = parse_url($base, PHP_URL_PATH) ?: '/';
    $dir = substr($base_path, 0, (int)strrpos($base_path, '/') + 1);
    if ($dir === '') $dir = '/';

    $parts    = explode('/', $dir . $relative);
    $resolved = array();
    foreach ($parts as $part) {
        if ($part === '..') {
            array_pop($resolved);
        } elseif ($part !== '.') {
            $resolved[] = $part;
        }
    }

    return $scheme . '://' . $host . $port_str . implode('/', $resolved);
}

// A fetched page as the markup of its style: the dynamic blocks of a liveSite
// page taken out (the frontend JS and jQuery it prints are not imported),
// read as UTF-8 in the charset the server or the page names (kept as it was,
// its letters came out broken and MySQL cut the style code at the first of
// them), its XML declaration taken out, and PHP open tags defused: the style
// code is run through PHP when PHP_REGIONS is on, and a defused declaration
// showed as text at the top of the page.
function import_design_page_markup($content, $content_type)
{
    $content = remove_dynamic_code_blocks((string) $content);
    $content = pg_imported_page_to_utf8($content, import_design_header_charset($content_type));
    $content = pg_imported_page_drop_xml_declaration($content);

    return pg_defuse_php_tags($content);
}

// The charset a Content-Type header names, lower-cased, or ''.
function import_design_header_charset($content_type)
{
    if (preg_match('/;\s*charset\s*=\s*["\']?\s*([a-zA-Z0-9_.:-]+)/i', (string) $content_type, $match)) {
        return strtolower($match[1]);
    }

    return '';
}

function remove_dynamic_code_blocks($content)
{
    $start_marker = '<!-- Start liveSite dynamic code -->';
    $end_marker = '<!-- End liveSite dynamic code -->';

    while (true) {
        $start_pos = strpos($content, $start_marker);
        if ($start_pos === false) {
            break;
        }
        $end_pos = strpos($content, $end_marker, $start_pos);
        if ($end_pos === false) {
            break;
        }
        $content = substr($content, 0, $start_pos) . substr($content, $end_pos + strlen($end_marker));
    }

    return $content;
}

// The typed start address with its http or https scheme lower-cased (a phone
// may capitalise the first letter, an address may be pasted in capitals), or
// with http:// in front when no scheme is typed.
function import_design_start_url($url)
{
    if (preg_match('#^(https?)://#i', $url, $match)) {
        return mb_strtolower($match[1]) . substr($url, strlen($match[1]));
    }

    return 'http://' . $url;
}

// Whether an address has an http or https scheme, in any case.
function import_design_url_is_web($url)
{
    return (bool) preg_match('#^https?://#i', $url);
}

// Which address the import may fetch. Every fetch here is made by the server,
// so an address inside the network (127.0.0.1, 10.x, the cloud metadata
// address) must never be called, and a redirect is a second address nothing
// has looked at: redirects are not followed by curl or the stream wrapper but
// walked here, each hop checked the same way and the resolved address pinned.
// Plain http stays allowed: the importer reads public pages and sends nothing.
function import_design_check_url($url)
{
    if (!function_exists('api_http_check_url')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');
    }

    return api_http_check_url($url, true);
}

// Resolve a Location header against the address that answered it. A header
// with no usable target ends the walk.
function import_design_redirect_target($location, $from)
{
    $location = trim((string) $location);

    if ($location === '') {
        return '';
    }

    if (!preg_match('#^https?://#i', $location)) {
        $location = url_to_absolute($from, $location);
    }

    return is_string($location) ? $location : '';
}

// The importer reads pages the way a browser asks for them.
function import_design_user_agent()
{
    return 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
}

// The api_http_request() options of one hop: plain http allowed, HEAD asked
// again with GET on a 405, compressed answers undone, the whole body kept,
// and the answer's headers back for Content-Type and Location. Redirects are
// walked by import_design_fetch(), one checked hop at a time.
function import_design_fetch_options()
{
    return array(
        'allow_http' => true,
        'head_get_on_405' => true,
        'user_agent' => import_design_user_agent(),
        'decode' => true,
        'timeout' => 30,
        'max_body' => 0,
        'response_headers' => true,
    );
}

// An api_http_request() answer in the importer's shape, or false when nothing
// answered (an address refused or a cURL error).
function import_design_http_answer($result)
{
    if ((int) $result['status'] === 0) {
        return false;
    }

    $headers = isset($result['headers']) ? $result['headers'] : array();

    return array(
        'status' => (int) $result['status'],
        'content' => (string) $result['body'],
        'content_type' => isset($headers['content-type']) ? (string) $headers['content-type'] : '',
        'location' => isset($headers['location']) ? (string) $headers['location'] : '',
    );
}

// One request without redirects. Answers
// array('status' => int, 'content' => string, 'content_type' => string,
// 'location' => string) or false when nothing answered.
function import_design_fetch_once($url, $head_only)
{
    if (!function_exists('api_http_request')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');
    }

    if (!function_exists('curl_init')) {
        $check = import_design_check_url($url);

        if (!$check['ok']) {
            return false;
        }

        $context = get_http_stream_context($head_only ? 'HEAD' : 'GET');

        // The response headers are taken from the stream on every PHP version.
        // PHP 8.5 deprecates the variable file_get_contents() leaves them in and
        // reports a read of it when this file is compiled, even in a branch that
        // never runs there.
        $stream = @fopen($check['url'], 'rb', false, $context);

        if ($stream === false) {
            return false;
        }

        $meta = stream_get_meta_data($stream);
        $limit = import_design_max_bytes();
        $content = stream_get_contents($stream, ($limit > 0) ? $limit + 1 : -1);
        fclose($stream);

        if (($limit > 0) && is_string($content) && (strlen($content) > $limit)) {
            import_design_too_large(true);
            return false;
        }

        $response_headers = (isset($meta['wrapper_data']) && is_array($meta['wrapper_data'])) ? $meta['wrapper_data'] : array();

        if (!$response_headers) {
            return false;
        }

        $status = 0;
        $content_type = '';
        $location = '';

        foreach ($response_headers as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $match)) {
                $status = (int) $match[1];
                $content_type = '';
                $location = '';
            } elseif (stripos($header, 'Content-Type:') === 0) {
                $content_type = trim(substr($header, 13));
            } elseif (stripos($header, 'Location:') === 0) {
                $location = trim(substr($header, 9));
            }
        }

        return array(
            'status' => $status,
            'content' => ($content === false) ? '' : $content,
            'content_type' => $content_type,
            'location' => $location,
        );
    }

    // api_http_request() checks the address and pins cURL to it. The body is
    // taken piece by piece and the transfer ends once it passes the limit,
    // so a remote file larger than an upload may be is never held whole.
    $options = import_design_fetch_options();
    $limit = import_design_max_bytes();
    $body = '';
    $too_large = false;

    if ($limit > 0) {
        $options['write'] = function ($chunk) use (&$body, &$too_large, $limit) {
            if (!import_design_take_chunk($body, $chunk, $limit)) {
                $too_large = true;
                return false;
            }

            return true;
        };
    }

    $result = api_http_request($head_only ? 'HEAD' : 'GET', $url, $options);

    if ($too_large) {
        import_design_too_large(true);
        return false;
    }

    if ($limit > 0) {
        $result['body'] = $body;
    }

    return import_design_http_answer($result);
}

// The most bytes one fetched item may have: the single-file upload limit, as
// an imported file lands in Files like an upload does. 0 is no limit.
function import_design_max_bytes()
{
    $limits = function_exists('pg_upload_limits') ? pg_upload_limits() : array();

    return isset($limits['file_max']) ? (int) $limits['file_max'] : 0;
}

// Adds a piece of a body to $buffer unless that takes it past $limit bytes
// (0 is no limit). Answers false, with $buffer as it was, when it would.
function import_design_take_chunk(&$buffer, $chunk, $limit)
{
    $chunk = (string) $chunk;

    if (($limit > 0) && ((strlen($buffer) + strlen($chunk)) > $limit)) {
        return false;
    }

    $buffer .= $chunk;

    return true;
}

// Whether the last fetch ended because the item was larger than the limit;
// set by the fetch, cleared before each item of the import.
function import_design_too_large($set = null)
{
    static $too_large = false;

    if ($set !== null) {
        $too_large = (bool) $set;
    }

    return $too_large;
}

// The request with its redirects walked, at most five hops.
function import_design_fetch($url, $head_only = false)
{
    for ($hop = 0; $hop <= 5; $hop++) {
        $response = import_design_fetch_once($url, $head_only);

        if ($response === false) {
            return false;
        }

        if (($response['status'] >= 300) && ($response['status'] < 400)) {
            $next = import_design_redirect_target($response['location'], $url);

            if ($next === '') {
                return $response;
            }

            $url = $next;
            continue;
        }

        return $response;
    }

    return false;
}

function fetch_url_response($url)
{
    $response = import_design_fetch($url);

    if (($response === false) || ($response['status'] >= 400) || ($response['status'] < 200)) {
        return false;
    }

    return array('content' => $response['content'], 'content_type' => $response['content_type']);
}

function fetch_url_content($url)
{
    $response = fetch_url_response($url);
    if ($response === false) {
        return false;
    }
    return $response['content'];
}

function get_http_stream_context($method = 'GET')
{
    // Same verification as pg_curl_tls(): peer and name checked, against
    // the store the site chose (pg_ca_bundle_effective()).
    $ssl_options = array(
        'verify_peer' => true,
        'verify_peer_name' => true,
    );
    $ca_file = pg_ca_bundle_effective();
    if ($ca_file !== '') {
        $ssl_options['cafile'] = $ca_file;
    }

    // Redirects are walked by import_design_fetch(), one checked hop at a
    // time; a 3xx answer must not throw a warning, so its headers are kept.
    return stream_context_create(array(
        'http' => array(
            'method' => $method,
            'user_agent' => import_design_user_agent(),
            'follow_location' => 0,
            'ignore_errors' => true,
            'timeout' => 30,
        ),
        'ssl' => $ssl_options,
    ));
}

// Answers the headers of a page that exists (status 2xx or 3xx after the
// redirects are walked) or false; the address is checked the same way every
// other fetch is.
function check_if_url_exists($url)
{
    $response = import_design_fetch($url, true);

    if (($response === false) || ($response['status'] < 200) || ($response['status'] >= 400)) {
        return false;
    }

    return array('Content-Type' => $response['content_type']);
}
?>