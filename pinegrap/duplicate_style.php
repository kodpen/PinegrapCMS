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
validate_area_access($user, 'designer');

validate_token_field();

// An id sent as an array (?id[]=x) is no record: (int) would read it as 1
// and copy style 1.
if (isset($_GET['id']) && !is_scalar($_GET['id'])) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// The second press of a double click opens the copy already made.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/duplicate_once.php');
pg_duplicate_open_repeat('style', (int) ($_GET['id'] ?? 0));

// get original style information
$query =
    "SELECT
        style_name as name,
        style_type as type,
        style_layout as layout,
        style_empty_cell_width_percentage AS empty_cell_width_percentage,
        style_code as code,
        style_head AS head,
        social_networking_position,
        theme_id,
        additional_body_classes,
        collection,
        layout_type,
        style_tree_json as tree_json
    FROM style
    WHERE style_id = ?";
$result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');
$style = mysqli_fetch_assoc($result);

// The id comes straight from the query string, so it can point at a style
// that was deleted meanwhile. Without this the INSERT below would still run
// and leave an unnamed, untyped style row behind.
if (!$style) {
    output_error(lang('Sorry, the item could not be found.'), 404);
}

$original_style_name = $style['name'];

$new_style_name = get_unique_name(array(
    'name' => $original_style_name,
    'type' => 'style'));

// if the style is a system style, then update style name in body class to new style name
if ($style['type'] == 'system') {
    $style['code'] = str_replace(get_class_name($original_style_name), get_class_name($new_style_name), $style['code']);
}

// create new style
$query =
    "INSERT INTO style (
        style_name,
        style_type,
        style_layout,
        style_empty_cell_width_percentage,
        style_code,
        style_head,
        social_networking_position,
        theme_id,
        additional_body_classes,
        collection,
        layout_type,
        style_tree_json,
        style_user,
        style_timestamp)
    VALUES (
        ?,
        ?,
        ?,
        ?,
        ?,
        ?,
        ?,
        ?,
        ?,
        ?,
        ?,
        ?,
        ?,
        UNIX_TIMESTAMP())";
$result = db_q($query, array((string) $new_style_name, (string) $style['type'], (string) $style['layout'], (string) $style['empty_cell_width_percentage'], (string) $style['code'], (string) $style['head'], (string) $style['social_networking_position'], (string) $style['theme_id'], (string) $style['additional_body_classes'], (string) $style['collection'], (string) $style['layout_type'], (($style['tree_json'] === null) ? null : (string) $style['tree_json']), (string) $user['id'])) or output_error('Query failed.');
$new_style_id = mysqli_insert_id(db::$con);

// A copy is built on the same framework, and started from the same template.
if (pg_style_framework_ready()) {
    db("UPDATE style dst, style src
        SET dst.style_framework        = src.style_framework,
            dst.style_template         = src.style_template,
            dst.style_template_version = src.style_template_version
        WHERE dst.style_id = '" . (int)$new_style_id . "'
          AND src.style_id = '" . (int)$_GET['id'] . "'");
}

// ...and wears the same look and colour palette.
if (function_exists('pg_design_look_ready') && pg_design_look_ready()) {
    db("UPDATE style dst, style src
        SET dst.style_look    = src.style_look,
            dst.style_palette = src.style_palette
        WHERE dst.style_id = '" . (int)$new_style_id . "'
          AND src.style_id = '" . (int)$_GET['id'] . "'");
}

// ...and opens in the same colour mode.
if (function_exists('pg_design_color_mode_ready') && pg_design_color_mode_ready()) {
    db("UPDATE style dst, style src
        SET dst.style_color_mode = src.style_color_mode
        WHERE dst.style_id = '" . (int)$new_style_id . "'
          AND src.style_id = '" . (int)$_GET['id'] . "'");
}

// ...and writes the same meta tags in the head. The pages' own lists are
// copied with the rest of their columns below.
if (pg_meta_tags_ready()) {
    db("UPDATE style dst, style src
        SET dst.style_meta_tags = src.style_meta_tags
        WHERE dst.style_id = '" . (int)$new_style_id . "'
          AND src.style_id = '" . (int)$_GET['id'] . "'");
}

// Multi-page visual design: the shared assets sit on the style and every
// attached page owns its layout. Copy both halves — a duplicated design with
// no pages would open as an empty editor, and a duplicate that left the
// pages pointing at the ORIGINAL style would silently edit that one.
// Page names get the same "(2)" uniqueness treatment as the style name.
if ($style['layout'] === 'visual_designer' && pg_multi_page_design_ready()) {
    db("UPDATE style dst, style src
        SET dst.style_custom_css   = src.style_custom_css,
            dst.style_custom_js    = src.style_custom_js,
            dst.style_custom_fonts = src.style_custom_fonts
        WHERE dst.style_id = '" . (int)$new_style_id . "'
          AND src.style_id = '" . (int)$_GET['id'] . "'");

    // Only the pages on the site: a page in the Recycle Bin keeps its
    // page_style, and its copy would land in the bin folder with no bin row
    // of its own: no deletion date, no folder to go back to, never purged.
    $src_pages = db_items(
        "SELECT * FROM page
         WHERE page_style = '" . (int)$_GET['id'] . "'
           AND " . pg_page_visual_design_sql() . pg_designer_not_binned_sql('page_folder') . "
         ORDER BY page_id ASC");
    $copied_ids = array();
    $form_copies = array();   // the form widgets of the new design's pages
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_copy_parts.php');
    foreach ((array)$src_pages as $src_page) {
        $new_page_name = get_unique_name(array(
            'name' => $src_page['page_name'],
            'type' => 'page'));
        // Copy every column except the identity ones, then repoint the
        // style FK. SELECT * + drop-identity rather than a hand-written
        // column list, so a column added to `page` later is not silently
        // left behind (same reasoning as pg_pb_copy_row()).
        $cols = array();
        $vals = array();
        foreach ($src_page as $col => $val) {
            if ($col === 'page_id') continue;
            $cols[] = '`' . $col . '`';
            if ($col === 'page_name')       { $vals[] = "'" . e($new_page_name) . "'"; continue; }
            if ($col === 'page_style')      { $vals[] = "'" . (int)$new_style_id . "'"; continue; }
            if ($col === 'page_home')       { $vals[] = "''"; continue; }   // never two home pages
            // A copy does not inherit the original's scheduled times: it
            // would go on the site, or come off it, beside the original.
            if ($col === 'publish_at' || $col === 'unpublish_at') { $vals[] = "'0'"; continue; }
            $vals[] = ($val === null) ? 'NULL' : "'" . e($val) . "'";
        }
        db("INSERT INTO page (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")");
        $new_page_id = (int)mysqli_insert_id(db::$con);
        // A reused id (MySQL 5.7) starts with no revisions of the page deleted under it.
        pg_page_revisions_forget($new_page_id);
        if ($new_page_id > 0) $copied_ids[(string)(int)$src_page['page_id']] = $new_page_id;

        // The copy of a draft lands in the drafts folder with its original,
        // so it also needs the folder it goes back to when it is published.
        if ($new_page_id > 0 && pg_page_is_draft($src_page['page_folder'])) {
            db("INSERT IGNORE INTO page_drafts (page_id, folder_id, drafted_at, drafted_by)
                SELECT '$new_page_id', folder_id, UNIX_TIMESTAMP(), '" . (int)$user['id'] . "'
                FROM page_drafts
                WHERE page_id = '" . (int)$src_page['page_id'] . "'");
        }

        // What the page keeps outside its row: its form, its tag cloud
        // keywords, the texts of its regions and its page type's settings.
        if ($new_page_id > 0) {
            pg_audit_copied('page', $new_page_id, (int) $src_page['page_id']);
            pg_page_copy_own_form_widgets($new_page_id, $user['id'], $form_copies);
            pg_page_copy_designed_form($src_page['page_id'], $new_page_id, $src_page['page_type'], $user['id']);
            update_tag_cloud_keywords_for_page($new_page_id, $src_page['page_search'], $src_page['page_search_keywords'], 0, '');
            pg_page_copy_region_texts($src_page['page_id'], $new_page_id, $user['id']);
            pg_page_copy_type_settings($src_page['page_id'], $new_page_id, $src_page['page_type'], $user['id']);
        }
    }

    // The copied pages lead to one another, not to the original design's.
    pg_page_copy_relink($copied_ids);

    // A design file limited to some pages follows them to their copies
    // (pg_design_asset_on_page()); left alone it would name the original's.
    $copied_assets = db_item("SELECT style_custom_css, style_custom_js FROM style WHERE style_id = '" . (int)$new_style_id . "'");
    if ($copied_assets && $copied_ids) {
        $asset_css = pg_designer_resolve_asset_page_refs((string)$copied_assets['style_custom_css'], '', $copied_ids);
        $asset_js  = pg_designer_resolve_asset_page_refs((string)$copied_assets['style_custom_js'], '', $copied_ids);
        if ($asset_css !== (string)$copied_assets['style_custom_css'] || $asset_js !== (string)$copied_assets['style_custom_js']) {
            db("UPDATE style
                SET style_custom_css = '" . e($asset_css) . "', style_custom_js = '" . e($asset_js) . "'
                WHERE style_id = '" . (int)$new_style_id . "'");
        }
    }
}

// if the style is a system style, then duplicate cells in database
if ($style['type'] == 'system') {
    // get cells from database in order to duplicate them
    $query =
        "SELECT
            area,
            `row`, # Backticks for reserved word.
            col,
            region_type,
            region_name
        FROM system_style_cells
        WHERE style_id = ?";
    $result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');
    
    $cells = array();
    
    // loop through the cells in order to add them to array
    while ($row = mysqli_fetch_assoc($result)) {
        $cells[] = $row;
    }
    
    // loop through the cells in order to add them to the database
    foreach ($cells as $cell) {
        $query =
            "INSERT INTO system_style_cells (
                style_id,
                area,
                `row`, # Backticks for reserved word.
                col,
                region_type,
                region_name)
            VALUES (
                ?,
                ?,
                ?,
                ?,
                ?,
                ?)";
        $result = db_q($query, array((string) $new_style_id, (string) $cell['area'], (string) $cell['row'], (string) $cell['col'], (string) $cell['region_type'], (string) $cell['region_name'])) or output_error('Query failed.');
    }
}
// The copy's line names the design it was made from, so the original's
// Activity list shows the duplicate too.
$audit_after = pg_audit_fetch('style', $new_style_id);
if ($audit_after) {
    pg_audit('create', 'style', $new_style_id, array(), $audit_after + array('copied_from' => (string) (int) $_GET['id']), pg_audit_label_of('style', $audit_after));
}
log_activity(lang(array('string'=>'{var:1} ({var:2}) was duplicated','vars'=>array(lang('page style'), $original_style_name) )), $_SESSION['sessionusername']);

// Edit Custom Page Style prints its notices; the system style screen keeps
// its own per-style notices and would never show this one.
if ($style['type'] == 'custom') {
    include_once('liveform.class.php');
    $liveform = new liveform('edit_custom_style');
    $liveform->add_notice(lang(array('string' => 'The {var:1} has been duplicated, and you are now editing the duplicate.', 'vars' => lang('page style'))));
}

$copy_url = PATH . SOFTWARE_DIRECTORY . '/edit_' . $style['type'] . '_style.php?id=' . $new_style_id;
pg_duplicate_remember('style', $_GET['id'], $new_style_id, $copy_url, ($style['type'] == 'custom') ? $liveform : null);

header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_' . $style['type'] . '_style.php?id=' . $new_style_id);
?>