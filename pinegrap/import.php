<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Import from another platform: a WordPress export (WXR) or a WooCommerce or
 * Shopify CSV is uploaded, its kind told from its content, read once as a
 * dry run, mapped onto a form, a folder or a product group, then written in
 * short requests (and by the general job while the screen is closed). The
 * report lists what was skipped or failed and why; Undo removes what the run
 * made within 30 days. The work is in includes/fn/importers.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');

// The progress and undo steps (ajax=1) are read by the screen's script as
// JSON: an ended session, a missing right or a stale token is answered here
// in that shape, as validate_user(), validate_area_access() and
// validate_token_field() would answer with HTML.
$import_ajax = (($_SERVER['REQUEST_METHOD'] === 'POST') && isset($_POST['ajax']) && ($_POST['ajax'] === '1'));

$import_json = function ($status, $body) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($body);
    exit;
};

if ($import_ajax) {

    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN) {
        $import_json(401, array('ok' => false, 'text' => lang('Your session has expired. Reload the page and sign in again.')));
    }

    if (!defined('USER_ROLE') || ((int) USER_ROLE > 2)) {
        $import_json(403, array('ok' => false, 'text' => lang('Access denied.')));
    }

    $import_session_token = (string) ($_SESSION['software']['token'] ?? '');
    $import_post_token = (isset($_POST['token']) && is_string($_POST['token'])) ? $_POST['token'] : '';

    if (($import_session_token === '') || !hash_equals($import_session_token, $import_post_token)) {
        $import_json(403, array('ok' => false, 'text' => lang('Your session expired. Reload the page and try again.')));
    }

} else {
    pg_upload_refuse_discarded_body();
}

$user = validate_user();
validate_area_access($user, 'manager');

if (!pg_import_ready()) {
    if ($import_ajax) {
        $import_json(409, array('ok' => false, 'text' => lang('Importing comes with an upgrade this site has not run yet.')));
    }

    output_error(h(lang('Importing comes with an upgrade this site has not run yet.')));
}

include_once('liveform.class.php');
$liveform = new liveform('import');

$screen_url = PATH . SOFTWARE_DIRECTORY . '/import.php';
$import_id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
$import = ($import_id > 0) ? pg_import_get($import_id) : null;

if (($import_id > 0) && ($import === null)) {
    if ($import_ajax) {
        $import_json(404, array('ok' => false, 'text' => lang('The import was not found.')));
    }

    output_error(h(lang('The import was not found.')));
}

// The redirects an import made as a CSV file (from,to,code), the form the
// short links screen exports and imports.
if (($import !== null) && (($_GET['export'] ?? '') === 'redirects') && pg_import_writer_load('redirect')) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="import-' . (int) $import['id'] . '-redirects.csv"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, private');

    echo pg_short_link_csv(pg_import_redirect_links((int) $import['id']), PATH);
    exit();
}

// The customers the file marks tax exempt, all of them, as a CSV file.
if (($import !== null) && (($_GET['export'] ?? '') === 'tax-exempt') && pg_import_writer_load('contact')) {
    $exempt = pg_import_tax_exempt_contacts($import);

    log_activity(lang(array('string' => '{var:1} contacts were exported', 'vars' => pg_format_number($exempt['total'], 0))), $_SESSION['sessionusername']);

    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, private');
    pg_csv_download_start('import-' . (int) $import['id'] . '-tax-exempt.csv');

    $line = function ($cells) {
        return rtrim(pg_csv_export_line($cells, array_keys($cells)), "\r\n") . "\n";
    };

    echo $line(array(lang('First Name'), lang('Last Name'), lang('Company'), lang('Email'), lang('Mobile Phone'), lang('Business Phone')));

    foreach ($exempt['contacts'] as $contact) {
        echo $line(array($contact['first_name'], $contact['last_name'], $contact['company'], $contact['email_address'], $contact['mobile_phone'], $contact['business_phone']));
    }

    exit();
}

// The short requests: a few seconds of work, then the screen asks again. The
// session is closed first so other panel tabs do not wait behind them.
if ($import_ajax) {

    session_write_close();

    if (function_exists('ignore_user_abort')) {
        pg_ignore_user_abort(true);
    }

    $import_step = (string) ($_POST['step'] ?? '');

    if ($import_step === 'run') {
        $run = pg_import_run($import_id, 8);
        $import_json(200, array('ok' => true, 'busy' => $run['busy'], 'status' => $run['status'], 'position' => $run['position'], 'totals' => pg_import_totals($run['counts'])));
    }

    if ($import_step === 'undo') {
        $undo = pg_import_undo($import_id, 8);

        if ($undo['done'] && !$undo['closed']) {
            log_activity(lang(array('string' => 'import {var:1} was undone', 'vars' => array($import_id))), $_SESSION['sessionusername'] ?? '');
        }

        $import_json(200, array('ok' => true, 'removed' => $undo['removed'], 'left' => $undo['left'], 'kept' => $undo['kept'], 'done' => $undo['done'], 'closed' => $undo['closed'], 'busy' => $undo['busy']));
    }

    $import_json(400, array('ok' => false, 'text' => lang('Invalid action.')));
}

// The choices of each mapping row type, for the rows a reader asks for.
$import_choices = function ($type) {

    // Several rows share a type (seven field rows): read once.
    static $cache = array();

    if (isset($cache[$type])) {
        return $cache[$type];
    }

    $choices = array();

    // The Recycle Bin and the Workspace's folder, each with what is below
    // it, are no destination: what the import put there nobody would see.
    $tree = pg_folder_access_tree();
    $workspace = (int) pg_workspace_folder_id();
    $hidden_folder = function ($folder_id) use ($tree, $workspace) {
        return pg_folder_in_bin_chain($tree['rows'], (int) $folder_id, (int) $tree['bin'])
            || pg_folder_in_bin_chain($tree['rows'], (int) $folder_id, $workspace);
    };

    if ($type === 'form') {
        $judged = pg_page_draft_judged_folders();

        foreach ((array) db_items("SELECT custom_form_pages.page_id, custom_form_pages.form_name, page.page_name, page.page_folder
            FROM custom_form_pages
            JOIN page ON custom_form_pages.page_id = page.page_id
            ORDER BY custom_form_pages.form_name, page.page_name") as $row) {
            if (!$hidden_folder($row['page_folder']) && check_edit_access($judged[(int) $row['page_id']] ?? $row['page_folder'])) {
                $form_name = (string) $row['form_name'];
                $page_name = (string) $row['page_name'];
                $choices[(string) (int) $row['page_id']] = (($form_name !== '') && ($form_name !== $page_name)) ? $form_name . ' (' . $page_name . ')' : $page_name;
            }
        }
    } elseif ($type === 'form_field') {
        foreach ((array) db_items("SELECT id, page_id, label, name, type, wysiwyg" . (pg_coll_ready() ? ', collection_kind' : '') . " FROM form_fields WHERE page_id > 0 ORDER BY page_id, sort_order, id") as $row) {
            $choices[(string) (int) $row['id']] = array('label' => ((string) $row['label'] !== '') ? (string) $row['label'] : (string) $row['name'], 'form' => (int) $row['page_id'], 'type' => (string) $row['type'], 'plain' => pg_import_field_plain($row['type'], $row['wysiwyg']), 'kind' => (string) ($row['collection_kind'] ?? ''));
        }
    } elseif ($type === 'folder') {
        $rows = array();
        $left_out = array_filter(array((int) $tree['bin'], $workspace));

        foreach ((array) db_items("SELECT folder_id, folder_name, folder_parent, folder_archived FROM folder ORDER BY folder_level, folder_order, folder_name") as $row) {
            $rows[(int) $row['folder_id']] = array('parent' => (int) $row['folder_parent'], 'name' => (string) $row['folder_name']);

            if ((string) $row['folder_archived'] === '1') {
                $left_out[] = (int) $row['folder_id'];
            }
        }

        foreach (pg_import_tree_choices($rows, $left_out) as $folder_id => $label) {
            if (check_edit_access($folder_id)) {
                $choices[(string) $folder_id] = $label;
            }
        }
    } elseif ($type === 'product_group') {
        $rows = array();

        foreach ((array) db_items("SELECT id, name, parent_id FROM product_groups WHERE 1 = 1" . pg_catalog_bin_live_sql('product_groups') . " ORDER BY name") as $row) {
            $rows[(int) $row['id']] = array('parent' => (int) $row['parent_id'], 'name' => (string) $row['name']);
        }

        $choices = pg_import_tree_choices($rows, array());
    }

    $cache[$type] = $choices;

    return $choices;
};

// The reader's mapping rows with their choices filled in. The kept file goes
// to the reader, as one kind may hold files that ask different rows.
$import_mapping_rows = function ($kind, $file = '') use ($import_choices) {

    $rows = array();

    if (!pg_import_reader_load($kind) || !function_exists('pg_import_' . $kind . '_mapping')) {
        return $rows;
    }

    foreach ((array) call_user_func('pg_import_' . $kind . '_mapping', (string) $file) as $name => $row) {
        $type = (string) ($row['type'] ?? 'select');
        $row['type'] = $type;
        $row['choices'] = ($type === 'select') ? (array) ($row['choices'] ?? array()) : (($type === 'text') ? array() : $import_choices($type));

        // A folder row's last choice leaves its kind out.
        if (isset($row['leave_out'])) {
            $row['choices'][PG_IMPORT_LEAVE_OUT] = (string) $row['leave_out'];
        }

        // A field row offers only the field types its writer fills; the
        // choices are the save's whitelist too.
        if ($type === 'form_field') {
            $types = (array) ($row['field_types'] ?? array());
            $row['choices'] = array_filter($row['choices'], function ($choice) use ($types) {
                return pg_import_field_fits($choice['type'] ?? '', $types, $choice['kind'] ?? '');
            });
        }

        $rows[(string) $name] = $row;
    }

    return $rows;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    validate_token_field();

    $import_action = (string) ($_POST['action'] ?? '');

    if ($import_action === 'upload') {

        $upload = (isset($_FILES['file']) && is_array($_FILES['file'])) ? $_FILES['file'] : null;
        $upload_limits = pg_upload_limits();
        $upload_refusal = pg_upload_file_refusal($upload, $upload_limits['file_max']);

        if ($upload_refusal !== '') {
            $liveform->mark_error('file', h($upload_refusal));
            go($screen_url);
        }

        if (($upload === null) || !is_string($upload['tmp_name'] ?? null) || ((int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) || !is_uploaded_file($upload['tmp_name'])) {
            $liveform->mark_error('file', h(lang('Choose an export file to import.')));
            go($screen_url);
        }

        $detected = pg_import_detect_file($upload['tmp_name']);
        $kind = $detected['kind'];

        if ($kind === '') {
            $liveform->mark_error('file', h($detected['refusal']));
            go($screen_url);
        }

        if (!pg_import_reader_load($kind)) {
            $liveform->mark_error('file', h(lang(array('string' => 'The file is a {var:1}, which this site cannot read yet.', 'vars' => array(pg_import_kinds()[$kind])))));
            go($screen_url);
        }

        $new_id = pg_import_create($kind, (string) ($upload['name'] ?? ''), (int) $user['id']);
        $new_import = pg_import_get($new_id);

        if (($new_id <= 0) || ($new_import === null) || !move_uploaded_file($upload['tmp_name'], pg_import_source_path($new_id, $new_import['file_name']))) {
            if ($new_id > 0) {
                db("DELETE FROM imports WHERE id = '" . (int) $new_id . "'");
            }

            $liveform->mark_error('file', h(lang('The file could not be kept on the server; check that the data folder is writable.')));
            go($screen_url);
        }

        if (function_exists('set_time_limit')) {
            pg_time_limit(60);
        }

        // One broken letter would end an XML export there, and a CSV saved by
        // Excel in the country's code page would lose its letters.
        require_once PG_FUNCTIONS_DIR . '/includes/fn/outside_text.php';

        if (pg_outside_file(pg_import_source_path($new_id, $new_import['file_name'])) !== '') {
            pg_import_discard($new_id);
            $liveform->mark_error('file', h(lang('The file could not be kept on the server; check that the data folder is writable.')));
            go($screen_url);
        }

        pg_import_dry_run($new_id, 20);

        $liveform->remove_form();
        go($screen_url . '?id=' . $new_id);
    }

    // A checked upload that is not wanted: nothing was written, so the row
    // and the kept file go.
    if (($import_action === 'discard') && ($import !== null)) {
        if (pg_import_discard($import_id)) {
            log_activity(lang(array('string' => 'import {var:1} ({var:2}) was discarded', 'vars' => array($import_id, $import['file_name']))), $_SESSION['sessionusername']);
            go($screen_url);
        }

        go($screen_url . '?id=' . $import_id);
    }

    if (($import_action === 'start') && ($import !== null) && ($import['status'] === 'dry_run')) {

        $rows = $import_mapping_rows($import['kind'], pg_import_source_path($import_id, $import['file_name']));
        $posted = (isset($_POST['map']) && is_array($_POST['map'])) ? $_POST['map'] : array();
        $clean = pg_import_mapping_clean($rows, $posted);

        // A field row belongs to the form row it names: a field of another
        // form is dropped.
        foreach ($rows as $name => $row) {
            if (($row['type'] === 'form_field') && isset($clean['mapping'][$name])) {
                $form_value = (int) ($clean['mapping'][(string) ($row['form'] ?? '')] ?? 0);

                if ((int) $row['choices'][$clean['mapping'][$name]]['form'] !== $form_value) {
                    unset($clean['mapping'][$name]);

                    if (!empty($row['required'])) {
                        $clean['missing'][] = $name;
                    }
                }
            }
        }

        if ($clean['missing']) {
            foreach ($clean['missing'] as $name) {
                $liveform->add_error(h(lang(array('string' => 'Choose {var:1}.', 'vars' => array((string) ($rows[$name]['label'] ?? $name))))));
            }

            go($screen_url . '?id=' . $import_id);
        }

        pg_import_start($import_id, $clean['mapping']);

        log_activity(lang(array('string' => 'import {var:1} ({var:2}) was started', 'vars' => array($import_id, $import['file_name']))), $_SESSION['sessionusername']);

        go($screen_url . '?id=' . $import_id);
    }

    go($screen_url . (($import !== null) ? '?id=' . $import_id : ''));
}

// ---- The screen ----------------------------------------------------------

$kinds = pg_import_kinds();
$writer_kinds = pg_import_writer_kinds();

$status_labels = array(
    'uploaded' => lang('Uploaded'),
    'dry_run'  => lang('Checked, not started'),
    'running'  => lang('Running'),
    'done'     => lang('Done'),
    'failed'   => lang('Stopped'),
    'undone'   => lang('Undone'),
);

// A finished import of a file that broke off does not say Done alone.
$status_text = function ($status, $cut) use ($status_labels) {
    return ($cut && ($status === 'done')) ? lang('Done, but the file ended early') : (string) ($status_labels[$status] ?? $status);
};

$notice = function ($text, $theme, $icon) {
    return '<div class="alert ' . $theme . ' my-7" role="status"><i class="bi ' . $icon . ' me-3" aria-hidden="true"></i>' . h($text) . '</div>';
};

$card = function ($title, $body) {
    return '<div class="card my-7">
        <h2 class="card-header bg-reset border-0 pg-title-section">' . h($title) . '</h2>
        <div class="card-body">' . $body . '</div>
    </div>';
};

// Text that follows a mapping row: what holds while a choice is made in it,
// and what holds while it is left out. The screen's script swaps the two.
$by_row = function ($row, $chosen, $left_out) {
    return ' data-pg-import-by="map_' . h($row['name']) . '" data-pg-import-out="' . h($row['out']) . '" data-pg-import-chosen="' . h($chosen) . '" data-pg-import-left-out="' . h($left_out) . '">' . h($row['chosen'] ? $chosen : $left_out);
};

// $by_rows: the kinds a mapping row makes or leaves out (kind => row).
$counts_table = function ($counts, $labels, $by_rows = array()) use ($writer_kinds, $by_row) {
    $rows = '';

    foreach ((array) $counts as $kind => $row) {
        $rows .= '<tr><th scope="row">' . h($writer_kinds[$kind] ?? $kind) . '</th>';

        $left_out = isset($by_rows[$kind]) ? pg_import_counts_left_out($counts, $kind, $by_rows[$kind]['moves'])[$kind] : $row;

        foreach (array_keys($labels) as $key) {
            $figure = pg_format_number((int) ($row[$key] ?? 0), 0);
            $rows .= '<td class="text-end"' . (isset($by_rows[$kind]) ? $by_row($by_rows[$kind], $figure, pg_format_number((int) ($left_out[$key] ?? 0), 0)) : '>' . h($figure)) . '</td>';
        }

        $rows .= '</tr>';
    }

    if ($rows === '') {
        return '<p class="mb-0">' . h(lang('Nothing to import was found in the file.')) . '</p>';
    }

    $head = '<th scope="col">' . h(lang('Kind')) . '</th>';

    foreach ($labels as $label) {
        $head .= '<th scope="col" class="text-end">' . h($label) . '</th>';
    }

    return '<div class="table-responsive"><table class="table"><thead><tr>' . $head . '</tr></thead><tbody>' . $rows . '</tbody></table></div>';
};

// The Undo card, also on a running import, which it stops first.
$undo_card = function ($label, $products) use ($card) {
    return $card(lang('Undo'), '
        <p>' . h(lang('Removes everything this import made. Items that were changed since are removed too.')) . '</p>
        <p>' . h(lang('A file that something else on the site shows by then stays, and the report names it.')) . '</p>'
        . ($products ? '
        <p>' . h(lang('Products go to the Recycle Bin and keep their orders there; the same file can then be imported again.')) . '</p>' : '') . '
        <p id="pg_import_undo_progress" role="status" aria-live="polite"></p>
        <button type="button" id="pg_import_undo" class="btn btn-outline theme-danger"><i class="bi bi-arrow-counterclockwise me-5" aria-hidden="true"></i><span class="pg-btn-label">' . h($label) . '</span></button>');
};

// The screen is a form column (what the operator fills or acts on) and a
// sticky status column written after it (the file and what it holds); a step with something to send has its buttons in a sticky bar
// below both. A form wraps the whole row so the bar's buttons submit it.
$main = '';
$side = '';
$buttons = '';
$form_open = '';
$form_close = '';
$before = '';
$field_list = array();

// One row of the status column's Summary: a label and its plain value.
$summary_row = function ($label, $value, $last = false) {
    return '
                <div class="d-flex justify-content-between gap-3 py-2' . ($last ? '' : ' border-bottom') . '">
                    <dt class="fw-normal">' . h($label) . '</dt>
                    <dd class="mb-0 fw-bold text-end text-break">' . h($value) . '</dd>
                </div>';
};

if ($import === null) {

    $form_open = '<form name="form" action="import.php" method="post" enctype="multipart/form-data">
        ' . get_token_field() . '
        <input type="hidden" name="action" value="upload">';
    $form_close = '</form>';

    $main .= $card(lang('Export file'), '
            <div class="row">
                <div class="col-12 pg-field-span-6">
                    <label for="file" class="form-label">' . h(lang('File')) . '</label>
                    <input type="file" id="file" name="file" class="' . $liveform->create_error_class('file', 'form-control') . '" accept=".xml,.csv,.txt,text/xml,application/xml,text/csv" aria-describedby="file_kinds" required>
                    <div id="file_kinds" class="form-text">' . h(lang('A WordPress or Squarespace site export (XML), a WooCommerce, Shopify, Squarespace, Webflow or Wix products CSV, a Shopify or Squarespace customers CSV, a Wix contacts CSV, a Webflow or Wix collection CSV, or a Webflow 301 redirects CSV.')) . '</div>
                    ' . pg_upload_limit_hint() . '
                </div>
            </div>');

    $buttons = '<button type="submit" class="btn my-1 btn-solid theme-success"><i class="bi bi-upload me-3" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Upload and check')) . '</span></button>';

    $side .= $card(lang('What Is Imported'), '
            <ul class="small ps-5 mb-0">
                <li class="mb-2">' . h(lang('The file is read first and nothing is written until you start.')) . '</li>
                <li class="mb-2">' . h(lang('Nothing is overwritten: an item imported already is skipped and named in the report. Everything the import makes can be undone for 30 days.')) . '</li>
                <li>' . h(lang('Only the exported file is read: there is no sign-in to the old service, and the look of the old site is not brought over. Import My Site copies a look from a web address.')) . '</li>
            </ul>');

    $list = '';

    foreach ((array) db_items("SELECT id, kind, file_name, status, counts, created_at, (report LIKE '%\"cut\":{%') AS cut FROM imports ORDER BY id DESC LIMIT 50") as $row) {
        $totals = pg_import_totals((array) json_decode((string) $row['counts'], true));
        $list .= '<tr>
            <td><a href="import.php?id=' . (int) $row['id'] . '">' . h($row['file_name']) . '</a></td>
            <td>' . h($kinds[$row['kind']] ?? $row['kind']) . '</td>
            <td>' . h($status_text($row['status'], !empty($row['cut']))) . '</td>
            <td class="text-end">' . h(pg_format_number($totals['made'], 0)) . '</td>
            <td>' . h(get_absolute_time(array('timestamp' => (int) $row['created_at'], 'format' => 'plain_text'))) . '</td>
        </tr>';
    }

    if ($list !== '') {
        $main .= $card(lang('Earlier imports'), '<div class="table-responsive"><table class="table"><thead><tr>
            <th scope="col">' . h(lang('File')) . '</th>
            <th scope="col">' . h(lang('Kind')) . '</th>
            <th scope="col">' . h(lang('Status')) . '</th>
            <th scope="col" class="text-end">' . h(lang('Made')) . '</th>
            <th scope="col">' . h(lang('Uploaded')) . '</th>
        </tr></thead><tbody>' . $list . '</tbody></table></div>');
    }

} else {

    $status = $import['status'];
    $cut = (array) (($status === 'dry_run') ? ($import['report']['dry']['cut'] ?? array()) : ($import['report']['cut'] ?? array()));
    // Before a run has ended its counts do not say yet whether it makes products.
    $makes_products = ($status === 'running') ? ($import['kind'] !== 'wordpress') : !empty($import['counts']['product']['made']);
    $summary = $card(lang('Summary'), '<dl class="mb-0">'
        . $summary_row(lang('File'), (string) $import['file_name'])
        . $summary_row(lang('Kind'), (string) ($kinds[$import['kind']] ?? $import['kind']))
        . $summary_row(lang('Status'), $status_text($status, (bool) $cut), true) . '
            </dl>');

    if ($cut && ($status !== 'undone')) {
        $main .= $notice(pg_import_cut_sentence($cut, $status !== 'dry_run'), 'theme-warning', 'bi-exclamation-triangle');
    }

    if ($status === 'dry_run') {

        $dry = (array) ($import['report']['dry'] ?? array());

        // The sentence below sends a person off to make a design: back here
        // the file is checked again.
        if (pg_import_check_design_changed($dry, pg_import_has_design())) {
            pg_time_limit(60);
            $dry = pg_import_dry_run($import_id, 20);
        }

        $mapping_rows = $import_mapping_rows($import['kind'], pg_import_source_path($import_id, $import['file_name']));

        // The check ran before the choice, so what it counts of a kind that
        // can be left out follows the row.
        $by_rows = pg_import_rows_by_kind($mapping_rows, (int) ($dry['page_comments'] ?? 0));

        // The pages there is no design for, said once and only while the pages
        // are not left out. The Studio opens for a designer.
        $no_design = (array) ($dry['no_design'] ?? array()) + array('count' => 0, 'reason' => '');

        if ($no_design['count'] > 0) {
            $row = $by_rows['page'] ?? null;
            $main .= '<div class="alert theme-warning my-7" role="status"' . ($row ? ' data-pg-import-while="map_' . h($row['name']) . '" data-pg-import-out="' . h($row['out']) . '"' . ($row['chosen'] ? '' : ' hidden') : '') . '><i class="bi bi-exclamation-triangle me-3" aria-hidden="true"></i><span>'
                . h(lang(array('string' => '{var:1} page(s) of this file cannot be placed, because the site has no design yet; a design is chosen or made in the Page Design Studio.', 'vars' => array(pg_format_number($no_design['count'], 0)))))
                . (((int) $user['role'] <= 1) ? ' <a class="alert-link" href="view_system_styles.php">' . h(lang('Open the Page Design Studio')) . '</a>' : '') . '</span></div>';
        }

        // What goes with a row left out says so here, as the row is changed.
        $left_out = '';

        foreach ($by_rows as $kind => $row) {
            $new = (int) ($dry['counts'][$kind]['made'] ?? 0);
            $moves = ($row['moves'] === null) ? $new : min($new, $row['moves']);
            $moves += ($kind === 'page') ? $no_design['count'] : 0;

            if ($moves > 0) {
                $left_out .= '<p class="small fg-secondary"' . $by_row($row, '', ($writer_kinds[$kind] ?? $kind) . ' (' . pg_format_number($moves, 0) . '): ' . $row['left_out']) . '</p>';
            }
        }

        $price_tax = !empty($dry['counts']['product']['made']) ? pg_import_price_tax_sentence(pg_tax_switched_on(), pg_prices_include_tax()) : '';

        // The dry run tallies what the writer will refuse under failed.
        $side .= $summary . $card(lang('What the file holds'), $counts_table($dry['counts'] ?? array(), array('made' => lang('New'), 'skipped' => lang('Already here'), 'failed' => lang('Cannot be placed')), $by_rows)
            . $left_out
            . (!empty($dry['redirects']) ? '<p class="small fg-secondary">' . h(lang('The addresses the items had on the old site are redirected too. Those redirects are counted in the report.')) . '</p>' : '')
            . (!empty($dry['tax_exempt']) ? '<p>' . h(lang(array('string' => 'Customers the file marks tax exempt: {var:1}', 'vars' => array(pg_format_number((int) $dry['tax_exempt'], 0))))) . '</p>
            <p class="small fg-secondary">' . h(pg_import_tax_exempt_sentence()) . '</p>' : '')
            . (($price_tax !== '') ? '<p class="small fg-secondary">' . h($price_tax) . '</p>' : '')
            . (empty($dry['complete']) ? '<p class="small fg-secondary mb-0">' . h(lang('The file is large; only its first part was counted. The import reads all of it.')) . '</p>' : '')
            . '<p class="small fg-secondary mt-5 mb-0">' . h(lang('Nothing is overwritten: an item imported already is skipped and named in the report. Everything the import makes can be undone for 30 days.')) . '</p>
            <p class="small fg-secondary mt-3 mb-0">' . h(lang(array('string' => 'An upload that is not started is removed with its file after {var:1} days.', 'vars' => array(PG_IMPORT_UNSTARTED_DAYS)))) . '</p>');

        $mapping = '';

        // The fields of the offered forms go to the script once, by form,
        // and fill a field row's select when a form is chosen, keeping the
        // types the row takes: printed as options in every row they weighed
        // a megabyte on a site with many forms.
        foreach ($mapping_rows as $name => $row) {

            // A text row is typed, not chosen (a collection's old address).
            if ($row['type'] === 'text') {
                $help = (string) ($row['help'] ?? '');
                $mapping .= '
                <div class="col-12 md:col-6 my-3">
                    <label for="map_' . h($name) . '" class="form-label">' . h((string) ($row['label'] ?? $name)) . '</label>
                    <input type="text" id="map_' . h($name) . '" name="map[' . h($name) . ']" class="form-control" maxlength="191" value="' . h((string) ($row['default'] ?? '')) . '" placeholder="' . h((string) ($row['placeholder'] ?? '')) . '"' . ($help !== '' ? ' aria-describedby="map_' . h($name) . '_help"' : '') . (!empty($row['required']) ? ' required' : '') . '>
                    ' . ($help !== '' ? '<div id="map_' . h($name) . '_help" class="form-text">' . h($help) . '</div>' : '') . '
                </div>';
                continue;
            }

            $options = '<option value="">' . h((string) ($row['first'] ?? (empty($row['required']) ? lang('Leave out') : lang('Choose')))) . '</option>';
            $for = '';

            if ($row['type'] === 'form_field') {
                $forms = (array) ($mapping_rows[(string) ($row['form'] ?? '')]['choices'] ?? array());

                foreach ($row['choices'] as $value => $choice) {
                    if (isset($forms[(string) (int) $choice['form']])) {
                        $field_list[(string) (int) $choice['form']][(string) $value] = array((string) $value, (string) $choice['label'], (string) $choice['type'], !empty($choice['plain']));
                    }
                }

                $for = ' data-pg-import-form="map_' . h((string) ($row['form'] ?? '')) . '" data-pg-import-types="' . h(json_encode(array_values((array) ($row['field_types'] ?? array())))) . '"'
                    . (((string) ($row['guess'] ?? '') !== '') ? ' data-pg-import-guess="' . h((string) $row['guess']) . '"' : '');
            } else {
                // A row may name the choice it starts on.
                $default = (string) ($row['default'] ?? '');

                foreach ($row['choices'] as $value => $choice) {
                    $options .= '<option value="' . h((string) $value) . '"' . ((($default !== '') && ((string) $value === $default)) ? ' selected' : '') . '>' . h((string) $choice) . '</option>';
                }
            }

            $help = (string) ($row['help'] ?? '');

            // What a formatted text loses in a plain field is said at the
            // field, as soon as one is chosen (the screen's script).
            $plain_note = '';

            if (($row['type'] === 'form_field') && !empty($row['formatted'])) {
                $for .= ' data-pg-import-plain="map_' . h($name) . '_plain"';
                $plain_note = '<div id="map_' . h($name) . '_plain" role="status" data-pg-import-text="' . h(lang('This field holds plain text: the headings, links, tables and pictures of the text will be lost. To keep them, turn on the rich-text editor of this field in its form, or choose another field.')) . '"></div>';
            }

            $mapping .= '
                <div class="col-12 md:col-6 my-3">
                    <label for="map_' . h($name) . '" class="form-label">' . h((string) ($row['label'] ?? $name)) . '</label>
                    <select id="map_' . h($name) . '" name="map[' . h($name) . ']" class="form-control"' . $for . ($help !== '' ? ' aria-describedby="map_' . h($name) . '_help"' : '') . (!empty($row['required']) ? ' required' : '') . '>' . $options . '</select>
                    ' . ($help !== '' ? '<div id="map_' . h($name) . '_help" class="form-text">' . h($help) . '</div>' : '') . $plain_note . '
                </div>';
        }

        // Discard is its own form, outside the start form (forms do not
        // nest); its button in the bar names it with the form attribute.
        $before = '<form id="pg_import_discard" action="import.php" method="post">
            ' . get_token_field() . '
            <input type="hidden" name="action" value="discard">
            <input type="hidden" name="id" value="' . (int) $import_id . '">
        </form>';

        $form_open = '<form action="import.php" method="post">
            ' . get_token_field() . '
            <input type="hidden" name="action" value="start">
            <input type="hidden" name="id" value="' . (int) $import_id . '">';
        $form_close = '</form>';

        $main .= $card(lang('Where it goes'), ($mapping !== '' ? '<div class="row">' . $mapping . '
            </div>' : '<p class="mb-0">' . h(lang('Nothing to choose for this kind of export.')) . '</p>'));

        // What the run will not write, by reason, with the names.
        $unplaced = '';

        foreach (pg_import_unplaced_rows($dry['unplaced'] ?? array(), $no_design) as $row) {
            $unplaced .= '<tr>
                <td>' . h($writer_kinds[$row['kind']] ?? $row['kind']) . '</td>
                <td class="text-end">' . h(pg_format_number($row['count'], 0)) . '</td>
                <td class="text-break">' . h($row['reason']) . '<ul class="list-unstyled small fg-secondary mt-2 mb-0">';

            foreach ($row['names'] as $name) {
                $unplaced .= '<li>' . h($name) . '</li>';
            }

            $unplaced .= (($row['more'] > 0) ? '<li>' . h(lang(array('string' => 'and {var:1} more.', 'vars' => array(pg_format_number($row['more'], 0))))) . '</li>' : '') . '</ul></td>
            </tr>';
        }

        if ($unplaced !== '') {
            $more = (int) ($dry['unplaced']['more'] ?? 0);
            $main .= $card(lang('Cannot be placed'), '<p>' . h(lang('The import leaves these out. Everything else is imported.')) . '</p>
                <div class="table-responsive"><table class="table"><thead><tr>
                <th scope="col">' . h(lang('Kind')) . '</th>
                <th scope="col" class="text-end">' . h(lang('Count')) . '</th>
                <th scope="col">' . h(lang('Why')) . '</th>
            </tr></thead><tbody>' . $unplaced . '</tbody></table></div>'
                . (($more > 0) ? '<p class="mb-0">' . h(lang(array('string' => 'and {var:1} more.', 'vars' => array(pg_format_number($more, 0))))) . '</p>' : ''));
        }

        $sample = '';

        foreach ((array) ($dry['lines'] ?? array()) as $line) {
            $by = $by_rows[$line['kind'] ?? ''] ?? null;
            $by = (($line['kind'] ?? '') !== 'comment' || !empty($line['with_page'])) ? $by : null;
            $refusal = (string) ($line['refusal'] ?? '');
            $new = empty($line['gone']) && empty($line['seen']) && (($refusal === '') || (($no_design['count'] > 0) && ($refusal === $no_design['reason'])));
            $sample .= '<tr>
                <td>' . h($writer_kinds[$line['kind'] ?? ''] ?? ($line['kind'] ?? '')) . '</td>
                <td>' . h((string) ($line['title'] ?? '')) . '</td>
                <td class="text-break" style="min-width:14rem;">' . h((string) ($line['detail'] ?? '')) . '</td>
                <td style="min-width:14rem;"' . (($by && $new) ? $by_row($by, $refusal, $by['left_out']) : '>' . (!empty($line['gone']) ? h(lang('Imported already, and deleted on this site since.')) : (!empty($line['seen']) ? h(lang('Imported already')) : h($refusal)))) . '</td>
            </tr>';
        }

        if ($sample !== '') {
            $main .= $card(lang('First items'), '<div class="table-responsive"><table class="table"><thead><tr>
                <th scope="col">' . h(lang('Kind')) . '</th>
                <th scope="col">' . h(lang('Title')) . '</th>
                <th scope="col">' . h(lang('Details')) . '</th>
                <th scope="col">' . h(lang('Note')) . '</th>
            </tr></thead><tbody>' . $sample . '</tbody></table></div>');
        }

        $buttons = '<button type="submit" form="pg_import_discard" class="btn my-1 btn-outline theme-secondary"><i class="bi bi-x-lg me-3" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Discard the upload')) . '</span></button>
                <button type="submit" class="btn my-1 btn-solid theme-success"><i class="bi bi-play me-3" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Start the import')) . '</span></button>';

    } elseif ($status === 'running') {

        $totals = pg_import_totals($import['counts']);

        $side .= $summary;

        $main .= $card(lang('Importing'), '
            <p id="pg_import_progress" role="status" aria-live="polite">' . h(lang(array('string' => '{var:1} item(s) read: {var:2} made, {var:3} skipped, {var:4} failed.', 'vars' => array((int) $import['cursor'], $totals['made'], $totals['skipped'], $totals['failed'])))) . '</p>
            <p class="small fg-secondary mb-0">' . h(lang('You can leave this screen; the general job carries on.')) . '</p>');

        $main .= $undo_card(lang('Stop and undo the import'), $makes_products);

    } else {

        // The groups of the check, with what failed beside them.
        $groups = pg_import_result_groups($import['counts']);
        $report = $card(lang('Report'), ($groups !== null)
            ? $counts_table($groups, array('made' => lang('Made'), 'seen' => lang('Already here'), 'skipped' => lang('Skipped'), 'failed' => lang('Failed')))
            : $counts_table($import['counts'], array('made' => lang('Made'), 'skipped' => lang('Skipped'), 'failed' => lang('Failed'))));

        $redirects = (int) ($import['counts']['redirect']['made'] ?? 0);
        $binned = (int) ($import['report']['binned'] ?? 0);

        if ($binned > 0) {
            $main .= $notice(lang(array('string' => 'Products the undo moved to the Recycle Bin: {var:1}. They keep their orders there. Importing the file again makes them anew.', 'vars' => array(pg_format_number($binned, 0)))), 'theme-info', 'bi-info-circle');
        }

        if (($redirects > 0) && ($status !== 'undone')) {
            $main .= $card(lang('Redirects'), '
                <p>' . h(lang(array('string' => '{var:1} old address(es) now send visitors to what they became (301). They are listed with the short links.', 'vars' => array(pg_format_number($redirects, 0))))) . '</p>
                <a class="btn btn-outline theme-secondary" href="' . h($screen_url . '?id=' . (int) $import['id'] . '&export=redirects') . '"><i class="bi bi-download me-5" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Download the redirects (CSV)')) . '</span></a>');
        }

        // The customers the file marks tax exempt: the first of them here,
        // all of them in the file. After Undo only who stayed is named.
        $exempt = pg_import_writer_load('contact') ? pg_import_tax_exempt_contacts($import, 50) : array('total' => 0, 'gone' => 0, 'no_contact' => 0);

        if (($exempt['total'] > 0) || (($status !== 'undone') && ($exempt['gone'] + $exempt['no_contact'] > 0))) {
            require_once(PG_FUNCTIONS_DIR . '/includes/import/write_contact.php');
            $names = '';

            foreach ($exempt['contacts'] as $contact) {
                $names .= '<tr>
                    <td><a href="edit_contact.php?id=' . (int) $contact['id'] . '">' . h(pg_import_tax_exempt_name($contact)) . '</a></td>
                    <td>' . h($contact['company']) . '</td>
                    <td class="text-break" style="min-width:14rem;">' . h($contact['email_address']) . '</td>
                </tr>';
            }

            $more = $exempt['total'] - count($exempt['contacts']);
            $main .= $card(lang('Tax exempt in the old shop'), '
                <p>' . h(lang(array('string' => 'Customers the file marks tax exempt: {var:1}', 'vars' => array(pg_format_number($exempt['total'] + $exempt['gone'] + $exempt['no_contact'], 0))))) . '</p>
                <p>' . h(pg_import_tax_exempt_sentence()) . '</p>'
                . (($exempt['gone'] > 0) ? '<p>' . h(lang(array('string' => 'Deleted here since, so not named: {var:1}', 'vars' => array(pg_format_number($exempt['gone'], 0))))) . '</p>' : '')
                . (($exempt['no_contact'] > 0) ? '<p>' . h(lang(array('string' => 'Rows marked tax exempt that made no contact: {var:1}', 'vars' => array(pg_format_number($exempt['no_contact'], 0))))) . '</p>' : '')
                . (($names !== '') ? '<div class="table-responsive"><table class="table"><thead><tr>
                    <th scope="col">' . h(lang('Name')) . '</th>
                    <th scope="col">' . h(lang('Company')) . '</th>
                    <th scope="col">' . h(lang('Email')) . '</th>
                </tr></thead><tbody>' . $names . '</tbody></table></div>'
                . (($more > 0) ? '<p>' . h(lang(array('string' => 'and {var:1} more.', 'vars' => array(pg_format_number($more, 0))))) . '</p>' : '') . '
                <a class="pg-button pg-button-quiet pg-button-sm" href="' . h($screen_url . '?id=' . (int) $import['id'] . '&export=tax-exempt') . '"><i class="bi bi-download" aria-hidden="true"></i>' . h(lang('Download the customers (CSV)')) . '</a>' : ''));
        }

        $lines = '';
        $line_results = array('made' => lang('Made, with a note'), 'skipped' => lang('Skipped'), 'failed' => lang('Failed'), 'kept' => lang('Kept'));

        foreach ((array) ($import['report']['lines'] ?? array()) as $line) {
            $lines .= '<tr>
                <td>' . h($line_results[$line['result'] ?? ''] ?? lang('Skipped')) . '</td>
                <td>' . h($writer_kinds[$line['kind'] ?? ''] ?? ($line['kind'] ?? '')) . '</td>
                <td>' . h((string) (($line['title'] ?? '') !== '' ? $line['title'] : ($line['key'] ?? ''))) . '</td>
                <td class="text-break" style="min-width:14rem;white-space:pre-line;">' . h((string) ($line['reason'] ?? '')) . '</td>
            </tr>';
        }

        $counted = '';

        foreach (pg_import_report_counted((array) $import['report'], $status === 'undone') as $sentence) {
            $counted .= '<p' . (($lines === '') ? ' class="mb-0"' : '') . '>' . h($sentence) . '</p>';
        }

        if ($lines !== '') {
            $more = (int) ($import['report']['more'] ?? 0);
            $main .= $card(lang('Notes, skipped and failed'), $counted . '<div class="table-responsive"><table class="table"><thead><tr>
                <th scope="col">' . h(lang('Result')) . '</th>
                <th scope="col">' . h(lang('Kind')) . '</th>
                <th scope="col">' . h((lang(array('string' => 'Item (of a list)', 'if_known' => true)) ?? lang('Item'))) . '</th>
                <th scope="col">' . h(lang('Why')) . '</th>
            </tr></thead><tbody>' . $lines . '</tbody></table></div>'
                . (($more > 0) ? '<p class="mb-0">' . h(lang(array('string' => 'and {var:1} more.', 'vars' => array(pg_format_number($more, 0))))) . '</p>' : ''));
        } elseif ($counted !== '') {
            $main .= $card(lang('Notes, skipped and failed'), $counted);
        }

        if (pg_import_undo_open($status, $import['finished_at'], time())) {
            $main .= $undo_card(lang('Undo the import'), $makes_products);
        }

        // The counts open the form column: their five columns do not fit the
        // status column.
        $main = $report . $main;
        $side .= $summary;
    }
}

$import_texts = array(
    'progress' => lang('{var:1} item(s) read: {var:2} made, {var:3} skipped, {var:4} failed.'),
    'undo'     => lang('{var:1} removed, {var:2} left.'),
    'kept'     => lang('{var:1} item(s) of a kind this site cannot remove yet stay.'),
    'confirm'  => lang('Remove everything this import made?') . ' ' . lang('Files that something else on the site shows stay.') . (!empty($makes_products) ? ' ' . lang('Products go to the Recycle Bin.') : ''),
    'confirm_button' => lang('Undo the import'),
    'error'    => lang('The request did not get an answer; try again.'),
);

print
pg_page_shell(
    array(
        'title' => lang('Import'),
        'extra classes' => 'page pg-measure-edit',
        'icon' => 'page',
        'heading' => lang('Import from another platform'),
        'heading_description' => lang('Bring in posts, pages, files, comments, products and customers from a WordPress, WooCommerce or Shopify export.'),
        'breadcrumb' => ($import === null)
            ? array(array('label' => lang('Import')))
            : array(array('label' => lang('Import'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/import.php'), array('label' => $import['file_name'])),
    )
) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->output_notices() . '
    ' . $before . '
    ' . $form_open . '
    <div class="row">
        <div class="col-12 lg:col-8 2xl:col-9 order-1">
            ' . $main . '
        </div>
        <div class="col-12 lg:col-4 2xl:col-3 order-2">
            <div class="position-sticky" style="top:3.3rem;">
                ' . $side . '
            </div>
        </div>
        ' . (($buttons !== '') ? pg_save_bar('
                        ' . $buttons) : '') . '
    </div>
    ' . $form_close . '
</main>
<script>
(function () {
    var id = ' . (int) $import_id . ';
    var token = ' . json_encode((string) ($_SESSION['software']['token'] ?? '')) . ';
    var texts = ' . json_encode($import_texts) . ';
    var fill = function (text, vars) {
        return text.replace(/\{var:(\d+)\}/g, function (m, n) { return String(vars[n - 1]); });
    };
    var post = function (step) {
        var body = new URLSearchParams();
        body.set("ajax", "1");
        body.set("id", String(id));
        body.set("token", token);
        body.set("step", step);
        return fetch("import.php", {method: "POST", body: body, credentials: "same-origin"}).then(function (r) { return r.json(); });
    };

    // A field row lists only the fields of the form chosen above it, of the
    // types the row takes (an empty list takes every type).
    var fields = ' . (json_encode((object) array_map('array_values', $field_list), JSON_HEX_TAG | JSON_HEX_AMP) ?: '{}') . ';
    document.querySelectorAll("[data-pg-import-form]").forEach(function (select) {
        var form = document.getElementById(select.getAttribute("data-pg-import-form"));
        if (!form) { return; }
        var types = JSON.parse(select.getAttribute("data-pg-import-types") || "[]");
        var first = select.options[0];
        var squash = function (text) { return String(text).toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ""); };
        var guess = squash(select.getAttribute("data-pg-import-guess") || "");
        var sync = function () {
            var kept = select.value;
            while (select.options.length > 1) { select.remove(1); }
            (fields[form.value] || []).forEach(function (field) {
                if (types.length && types.indexOf(field[2]) === -1) { return; }
                var option = new Option(field[1], field[0]);
                if (field[3]) { option.setAttribute("data-pg-import-plain-field", "1"); }
                select.add(option);
            });
            select.value = kept;
            if (select.value !== kept) { select.value = first.value; }
            // A column row starts on the field whose name matches its heading.
            if (select.value === "" && guess !== "") {
                for (var i = 1; i < select.options.length; i++) {
                    if (squash(select.options[i].text) === guess) { select.value = select.options[i].value; break; }
                }
            }
        };
        form.addEventListener("change", sync);
        sync();
    });

    // A formatted text sent to a plain field: what it loses, under the field.
    var warn = function () {
        document.querySelectorAll("[data-pg-import-plain]").forEach(function (select) {
            var note = document.getElementById(select.getAttribute("data-pg-import-plain"));
            var chosen = select.options[select.selectedIndex];
            var plain = !!chosen && chosen.hasAttribute("data-pg-import-plain-field");
            note.className = plain ? "form-text fg-warning" : "";
            note.textContent = plain ? note.getAttribute("data-pg-import-text") : "";
            if (plain) { select.setAttribute("aria-describedby", note.id); } else { select.removeAttribute("aria-describedby"); }
        });
    };
    document.addEventListener("change", warn);
    window.addEventListener("pageshow", warn);

    // A kind that a row makes or leaves out: its counts and notes follow it,
    // also when the browser brings the page back with a choice made before.
    var follow = function () {
        document.querySelectorAll("[data-pg-import-by]").forEach(function (cell) {
            var row = document.getElementById(cell.getAttribute("data-pg-import-by"));
            if (row) { cell.textContent = cell.getAttribute(row.value === cell.getAttribute("data-pg-import-out") ? "data-pg-import-left-out" : "data-pg-import-chosen"); }
        });
        // What is said only while the row makes its kind.
        document.querySelectorAll("[data-pg-import-while]").forEach(function (part) {
            var row = document.getElementById(part.getAttribute("data-pg-import-while"));
            if (row) { part.hidden = (row.value === part.getAttribute("data-pg-import-out")); }
        });
    };
    document.addEventListener("change", follow);
    window.addEventListener("pageshow", follow);

    var undoing = false;
    var progress = document.getElementById("pg_import_progress");
    if (progress) {
        var run = function () {
            if (undoing) { return; }
            post("run").then(function (a) {
                if (undoing) { return; }
                if (!a.ok) { progress.textContent = a.text || texts.error; return; }
                if (a.status === "running" || a.busy) {
                    if (!a.busy) { progress.textContent = fill(texts.progress, [a.position, a.totals.made, a.totals.skipped, a.totals.failed]); }
                    setTimeout(run, a.busy ? 3000 : 200);
                } else {
                    window.location.reload();
                }
            }, function () { progress.textContent = texts.error; });
        };
        run();
    }

    var undo = document.getElementById("pg_import_undo");
    if (undo) {
        var status = document.getElementById("pg_import_undo_progress");
        var step = function () {
            post("undo").then(function (a) {
                if (!a.ok) { status.textContent = a.text || texts.error; undo.disabled = false; return; }
                // Undone already or past its 30 days (a stale tab): the
                // reloaded screen shows where it stands.
                if (a.closed) { window.location.reload(); return; }
                // A run step or another undo holds the import: ask later.
                if (a.busy) { setTimeout(step, 3000); return; }
                status.textContent = fill(texts.undo, [a.removed, a.left]);
                if (a.done) {
                    // The kept count is read before the screen reloads.
                    if (a.kept > 0) {
                        status.textContent = fill(texts.kept, [a.kept]);
                        setTimeout(function () { window.location.reload(); }, 4000);
                    } else {
                        window.location.reload();
                    }
                } else {
                    setTimeout(step, 200);
                }
            }, function () { status.textContent = texts.error; undo.disabled = false; });
        };
        var ask = (typeof window.pgConfirm === "function")
            ? function () { return window.pgConfirm({message: texts.confirm, confirmText: texts.confirm_button, variant: "danger"}); }
            : function () { return Promise.resolve(window.confirm(texts.confirm)); };
        undo.addEventListener("click", function () {
            ask().then(function (yes) {
                if (!yes) { return; }
                undoing = true;
                undo.disabled = true;
                step();
            });
        });
    }
})();
</script>
' .
output_footer();

$liveform->remove_form();
