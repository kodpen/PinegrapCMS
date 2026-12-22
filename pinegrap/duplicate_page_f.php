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

/**
 * Find and replace inside a layout tree, without breaking the JSON.
 *
 * Regions get a plain str_replace over their markup. A tree cannot: the
 * moment a replacement carries a quote or a backslash the column stops
 * being decodable and the page has no layout left at all. Only the decoded
 * leaf strings are substituted; keys are structural and stay untouched.
 *
 * Returns the original string when it does not decode, so an unreadable
 * tree is copied as it is rather than replaced with nothing.
 */
function duplicate_page_tree_find_replace($json, $keywords) {

    if (trim((string) $json) === '') {
        return (string) $json;
    }

    $tree = json_decode((string) $json, true);

    if (!is_array($tree)) {
        return (string) $json;
    }

    array_walk_recursive($tree, function (&$value) use ($keywords) {
        if (is_string($value)) {
            $value = find_replace(array('content' => $value, 'keywords' => $keywords));
        }
    });

    return json_encode($tree, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * A page name after Duplicate Folder's Find & Replace, cleaned by the rules
 * the page screens apply (pg_page_form_clean_name()): trimmed, a space, &, ?,
 * % or + made _, a / made _ on a catalog or catalog detail page, and cut to
 * the column (pg_name_max_length()) before get_unique_name() looks for a free
 * one; 'no-name' when nothing is left. A replacement could otherwise give the
 * copy an address that breaks, or a name the column cuts back into the name
 * of another page. Pure.
 */
function pg_duplicate_page_replaced_name($name, $page_type) {

    $name = str_replace(array(' ', '&', '?', '%', '+'), '_', trim((string) $name));

    if (($page_type === 'catalog') || ($page_type === 'catalog detail')) {
        $name = str_replace('/', '_', $name);
    }

    $name = mb_substr($name, 0, pg_name_max_length());

    return ($name === '') ? 'no-name' : $name;
}

/**
 * Whether a page in this folder sits in the Recycle Bin (the bin or a folder
 * below it); $bin_ids is pg_recycle_bin_folder_ids(). A copy of a binned page
 * lands in the bin's folder with no bin record of its own, so it is refused,
 * as the File Manager's paste refuses it. Pure.
 */
function pg_duplicate_page_binned($folder_id, $bin_ids) {

    return in_array((int) $folder_id, array_map('intval', (array) $bin_ids), true);
}

/**
 * The form records the copied comments are about (item_type submitted_form),
 * each once: their comment count and newest comment on the copy are rebuilt
 * after the copy (pg_comment_refresh_record_info()), or a form list view
 * linked to the copy showed them with no comments. Pure.
 */
function pg_duplicate_page_comment_records($comments) {

    $records = array();

    foreach ((array) $comments as $comment) {
        if (is_array($comment) && (($comment['item_type'] ?? '') === 'submitted_form') && ((int) ($comment['item_id'] ?? 0) > 0)) {
            $records[(int) $comment['item_id']] = true;
        }
    }

    return array_keys($records);
}

/**
 * Copies a page's custom layout file for its duplicate, with the ids of the
 * duplicate's own form fields ($field_id_map, pg_layout_field_id_map()).
 *
 * @param string $from the original's layout file
 * @param string $to   the duplicate's
 * @param array  $field_id_map
 * @param string $page_type
 * @return bool false when the layout could not be read or written whole;
 *              nothing is left at $to then
 */
function pg_duplicate_page_layout_copy($from, $to, $field_id_map, $page_type) {

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

    $layout_code = @file_get_contents($from);

    return ($layout_code !== false)
        && pg_file_write_whole($to, pg_layout_remap_field_ids($layout_code, $field_id_map, $page_type));
}

/**
 * Deletes a duplicate that could not be finished, through the pages screen's
 * delete path. Whoever may duplicate a page may lack the right to delete one,
 * or any right on the Drafts folder a variant is copied into, so the rights
 * are not asked: nobody has seen this page yet.
 */
function pg_duplicate_page_take_back($page_id, $user) {

    // The bin's functions with everything they call.
    require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

    pg_delete_page_record($page_id, array('id' => (int) $user['id'], 'role' => 0, 'delete_pages' => true));

    // The settings of a designed form, whatever the page type is.
    db("DELETE FROM custom_form_pages WHERE page_id = '" . (int) $page_id . "'");
}

function duplicate_page($request) {

    $user = validate_user();

    // if the user has a user role and has create pages turned off, then output error
    if (($user['role'] == '3') && ($user['create_pages'] == FALSE)) {
        log_activity(lang('access denied because user does not have access to duplicate pages'));
        output_error(lang('Access denied.'));
    }

    // get original page's info
    $result = db_q("SELECT * FROM page WHERE page_id = ?", array((string) $request['page']['id'])) or output_error('Query failed');
    $row = mysqli_fetch_array($result);

    if (!$row) {
        return error_response(lang('Sorry, the page could not be found.'));
    }

    if (pg_duplicate_page_binned($row['page_folder'], pg_recycle_bin_folder_ids())) {
        require_once(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_names.php');

        return error_response(pg_recycle_binned_message($row['page_name'], $row['page_id']));
    }

    $page_id = $row['page_id'];
    $page_type = $row['page_type'];
    $layout_type = $row['layout_type'];
    $layout_modified = $row['layout_modified'];
    $page_folder = $row['page_folder'];
    $page_name = $row['page_name'];
    $page_style = $row['page_style'];
    $mobile_style_id = $row['mobile_style_id'];
    $page_title = $row['page_title'];
    $page_search = $row['page_search'];
    $page_meta_description = $row['page_meta_description'];
    $page_meta_keywords = $row['page_meta_keywords'];
    $page_search_keywords = $row['page_search_keywords'];
    $sitemap = $row['sitemap'];
    $noindex = $row['noindex'] ?? 0;
    $nofollow = $row['nofollow'] ?? 0;
    $comments = $row['comments'];
    $comments_label = $row['comments_label'];
    $comments_message = $row['comments_message'];
    $comments_rating = $row['comments_rating'];
    $comments_allow_new_comments = $row['comments_allow_new_comments'];
    $comments_automatic_publish = $row['comments_automatic_publish'];
    $comments_disallow_new_comment_message = $row['comments_disallow_new_comment_message'];
    $comments_allow_user_to_select_name = $row['comments_allow_user_to_select_name'];
    $comments_require_login_to_comment = $row['comments_require_login_to_comment'];
    $comments_allow_file_attachments = $row['comments_allow_file_attachments'];
    $comments_show_submitted_date_and_time = $row['comments_show_submitted_date_and_time'];
    $comments_administrator_email_to_email_address = $row['comments_administrator_email_to_email_address'];
    $comments_administrator_email_subject = $row['comments_administrator_email_subject'];
    $comments_administrator_email_conditional_administrators = $row['comments_administrator_email_conditional_administrators'];
    $comments_submitter_email_page_id = $row['comments_submitter_email_page_id'];
    $comments_submitter_email_subject = $row['comments_submitter_email_subject'];
    $comments_watcher_email_page_id = $row['comments_watcher_email_page_id'];
    $comments_watcher_email_subject = $row['comments_watcher_email_subject'];
    $comments_watchers_managed_by_submitter = $row['comments_watchers_managed_by_submitter'];
    $system_region_header = $row['system_region_header'];
    $system_region_footer = $row['system_region_footer'];

    // A visual design page keeps its whole body in these two columns and has
    // no regions at all, so a copy made without them is an empty page wearing
    // the original's name. Only read where 4.22 has run.
    $multi_page_design = pg_multi_page_design_ready();
    $page_tree_json = $multi_page_design ? (string) $row['page_tree_json'] : '';
    $page_tree_code = $multi_page_design ? (string) $row['page_tree_code'] : '';

    if (check_edit_access($page_folder) == false) {
        log_activity(lang('access denied because user does not have access to modify folder'));
        output_error(lang('Access denied.'));
    }

    // A draft is not copied out of the Drafts folder: the copy would be on the
    // site past the draft's approval, experiment and bundle holds. A page
    // copied into the Drafts folder is a new version or a variant here, whose
    // caller writes its page_drafts row; the File Manager's paste refuses it.
    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/handle_items.php');

    $target_folder_id = (int) ($request['folder']['id'] ?? $page_folder);

    if (pg_explorer_copy_page_refusal($page_folder, $target_folder_id, pg_page_draft_folder_id(false)) === 'draft') {
        return error_response(pg_explorer_page_refusal_message('draft', $page_name));
    }

    // if the user does not have access to create this type of page, then set the page type to standard
    if (
        ($user['role'] == 3)
        &&
        (
            ($page_type == 'change password')
            || ($page_type == 'set password')
            || (($page_type == 'email a friend') && ($user['set_page_type_email_a_friend'] == FALSE))
            || ($page_type == 'error')
            || (($page_type == 'folder view') && ($user['set_page_type_folder_view'] == FALSE))
            || ($page_type == 'forgot password')
            || ($page_type == 'login')
            || ($page_type == 'logout')
            || (($page_type == 'photo gallery') && ($user['set_page_type_photo_gallery'] == FALSE))
            || ($page_type == 'search results')
            || ($page_type == 'registration entrance')
            || ($page_type == 'registration confirmation')
            || ($page_type == 'membership entrance')
            || ($page_type == 'membership confirmation')
            || ($page_type == 'my account')
            || ($page_type == 'my account profile')
            || ($page_type == 'email preferences')
            || ($page_type == 'view order')
            || ($page_type == 'update address book')
            || (($page_type == 'custom form') && ($user['set_page_type_custom_form'] == FALSE))
            || (($page_type == 'custom form confirmation') && ($user['set_page_type_custom_form_confirmation'] == FALSE))
            || (($page_type == 'form list view') && ($user['set_page_type_form_list_view'] == FALSE))
            || (($page_type == 'form item view') && ($user['set_page_type_form_item_view'] == FALSE))
            || (($page_type == 'form view directory') && ($user['set_page_type_form_view_directory'] == FALSE))
            || (($page_type == 'calendar view') && (($user['manage_calendars'] == FALSE) || ($user['set_page_type_calendar_view'] == FALSE)))
            || (($page_type == 'calendar event view') && (($user['manage_calendars'] == FALSE) || ($user['set_page_type_calendar_event_view'] == FALSE)))
            || (($page_type == 'catalog') && ($user['set_page_type_catalog'] == FALSE))
            || (($page_type == 'catalog detail') && ($user['set_page_type_catalog_detail'] == FALSE))
            || (($page_type == 'express order') && ($user['set_page_type_express_order'] == FALSE))
            || (($page_type == 'order form') && ($user['set_page_type_order_form'] == FALSE))
            || (($page_type == 'shopping cart') && ($user['set_page_type_shopping_cart'] == FALSE))
            || (($page_type == 'shipping address and arrival') && ($user['set_page_type_shipping_address_and_arrival'] == FALSE))
            || (($page_type == 'shipping method') && ($user['set_page_type_shipping_method'] == FALSE))
            || (($page_type == 'billing information') && ($user['set_page_type_billing_information'] == FALSE))
            || (($page_type == 'order preview') && ($user['set_page_type_order_preview'] == FALSE))
            || (($page_type == 'order receipt') && ($user['set_page_type_order_receipt'] == FALSE))
            || ($page_type == 'affiliate sign up form')
            || ($page_type == 'affiliate sign up confirmation')
            || ($page_type == 'affiliate welcome')
        )
    ) {
        $page_type = 'standard';
    }

    $original_page_name = $page_name;

    // Single page duplicates pass only the page id.
    $request['find_replace_keywords'] = $request['find_replace_keywords'] ?? '';
    $request['folder'] = $request['folder'] ?? 0;

    if ($request['find_replace_keywords']) {

        require_once(dirname(__FILE__) . '/find_replace.php');

        $page_name = pg_duplicate_page_replaced_name(find_replace(array(
            'content' => $page_name,
            'keywords' => $request['find_replace_keywords'])), $page_type);

        $page_title = find_replace(array(
            'content' => $page_title,
            'keywords' => $request['find_replace_keywords']));

        $page_meta_description = find_replace(array(
            'content' => $page_meta_description,
            'keywords' => $request['find_replace_keywords']));

        $page_meta_keywords = find_replace(array(
            'content' => $page_meta_keywords,
            'keywords' => $request['find_replace_keywords']));

        $page_search_keywords = find_replace(array(
            'content' => $page_search_keywords,
            'keywords' => $request['find_replace_keywords']));

        // The generated markup takes the same pass the regions take. The tree
        // it came from cannot: it is JSON, and a replacement carrying a quote
        // or a backslash would leave the page with no readable layout at all.
        // Substituting the decoded strings keeps the two in step.
        $page_tree_code = find_replace(array(
            'content' => $page_tree_code,
            'keywords' => $request['find_replace_keywords']));

        $page_tree_json = duplicate_page_tree_find_replace($page_tree_json, $request['find_replace_keywords']);
    }

    $page_name = get_unique_name(array(
        'name' => $page_name,
        'type' => 'page'));

    // If a new folder for the new page was passed in the request (e.g. for duplicate folder), then
    // use that folder.
    if ($request['folder']) {
        $folder = $request['folder'];

    // Otherwise, use the same folder as the page we are duplicating.
    } else {
        $folder['id'] = $page_folder;
    }

    // page.ai_fields (2026.11.0) is copied where the table has it, which the
    // SELECT * above shows: the copy keeps the marks of the texts it writes
    // unchanged, so a title or description changed by find and replace
    // loses its mark.
    $ai_fields = pg_ai_fields_copy('page', $row, array(
        'page_title'            => $page_title,
        'page_meta_description' => $page_meta_description,
    ));

    // insert row into page table
    $query = "INSERT INTO page (
                page_name,
                page_folder,
                page_style,
                mobile_style_id,
                page_title,
                page_search,
                page_meta_description,
                page_meta_keywords,
                page_search_keywords,
                sitemap,
                " . (pg_page_noindex_ready() ? "noindex,
                nofollow," : "") . "
                " . ($multi_page_design ? "page_tree_json,
                page_tree_code," : "") . "
                " . (($ai_fields !== false) ? "ai_fields," : "") . "
                page_type,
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
                system_region_header,
                system_region_footer,
                page_user,
                page_timestamp)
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
                " . (pg_page_noindex_ready() ? "'" . (int) $noindex . "',
                '" . (int) $nofollow . "'," : "") . "
                " . ($multi_page_design ? "?,
                ?," : "") . "
                " . (($ai_fields !== false) ? (($ai_fields === null) ? "NULL," : "?,") : "") . "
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
    // The values in column order; the optional columns add theirs only
    // when their placeholders are in the text.
    $page_values = array(
        (string) $page_name,
        (string) $folder['id'],
        (string) $page_style,
        (string) $mobile_style_id,
        (string) $page_title,
        (string) $page_search,
        (string) $page_meta_description,
        (string) $page_meta_keywords,
        (string) $page_search_keywords,
        (string) $sitemap);

    if ($multi_page_design) {
        $page_values[] = (string) $page_tree_json;
        $page_values[] = (string) $page_tree_code;
    }

    if (($ai_fields !== false) && ($ai_fields !== null)) {
        $page_values[] = (string) $ai_fields;
    }

    $page_values = array_merge($page_values, array(
        (string) $page_type,
        (string) $layout_type,
        (string) $layout_modified,
        (string) $comments,
        (string) $comments_label,
        (string) $comments_message,
        (string) $comments_rating,
        (string) $comments_allow_new_comments,
        (string) $comments_disallow_new_comment_message,
        (string) $comments_automatic_publish,
        (string) $comments_allow_user_to_select_name,
        (string) $comments_require_login_to_comment,
        (string) $comments_allow_file_attachments,
        (string) $comments_show_submitted_date_and_time,
        (string) $comments_administrator_email_to_email_address,
        (string) $comments_administrator_email_subject,
        (string) $comments_administrator_email_conditional_administrators,
        (string) $comments_submitter_email_page_id,
        (string) $comments_submitter_email_subject,
        (string) $comments_watcher_email_page_id,
        (string) $comments_watcher_email_subject,
        (string) $comments_watchers_managed_by_submitter,
        (string) $system_region_header,
        (string) $system_region_footer,
        (string) $user['id']));

    $result=db_q($query, $page_values) or output_error('Query failed');

    $new_page['id'] = mysqli_insert_id(db::$con);
    // A reused id (MySQL 5.7) starts with no revisions of the page deleted under it.
    pg_page_revisions_forget($new_page['id']);
    $new_page['name'] = $page_name;

    // The page's own meta tags go with it.
    if (pg_meta_tags_ready()) {
        db("UPDATE page dst, page src
            SET dst.page_meta_tags = src.page_meta_tags
            WHERE dst.page_id = '" . (int)$new_page['id'] . "'
              AND src.page_id = '" . (int)$page_id . "'");
    }

    // ...and so does its own JSON-LD (Page Settings of the visual designer).
    if (pg_page_custom_jsonld_ready()) {
        db("UPDATE page dst, page src
            SET dst.custom_jsonld = src.custom_jsonld
            WHERE dst.page_id = '" . (int)$new_page['id'] . "'
              AND src.page_id = '" . (int)$page_id . "'");
    }

    // ...and its canonical address and robots directives (page settings).
    if (pg_page_seo_extras_ready()) {
        db("UPDATE page dst, page src
            SET dst.canonical_url = src.canonical_url,
                dst.noarchive = src.noarchive,
                dst.max_snippet = src.max_snippet
            WHERE dst.page_id = '" . (int)$new_page['id'] . "'
              AND src.page_id = '" . (int)$page_id . "'");
    }

    // A form widget in the copied tree describes fields that belong to the
    // page, not to the widget, so the copy needs rows of its own. This is the
    // same call the visual editor makes on every save; it reads the widgets
    // off the new page's tree, creates what they ask for, and stamps the ids
    // back. Returns without touching anything when the page has no form.
    if ($page_tree_json !== '') {
        // A designed form copies the original form's settings first, under
        // a numbered name as a classic form page does (the page type
        // properties below carry a classic page's), and its settings that
        // name a field then point at the copy's own field.
        $copied_form_fields = false;

        if (($page_type != 'custom form') && _pg_cf_page_form_widgets($new_page['id'])) {
            $original_form_name = (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '" . (int) $page_id . "' LIMIT 1");

            if ($original_form_name !== '') {
                $copied_form_fields = pg_cf_copy_form_settings($page_id, $new_page['id'],
                    $original_form_name . '[' . get_duplicate_form_name_number($original_form_name) . ']');
            }
        }

        pg_cf_reconcile_page_form($new_page['id'], $user['id']);

        if ($copied_form_fields !== false) {
            pg_cf_copy_form_field_settings($new_page['id'], $copied_form_fields);
        }
    }

    // call the function that updates the tag cloud table
    update_tag_cloud_keywords_for_page($new_page['id'], $page_search, $page_search_keywords, 0, '');

    // get region info
    $result=db_q("SELECT pregion_content, pregion_order, collection FROM pregion WHERE pregion_page = ? ORDER BY pregion_order", array((string) $page_id)) or output_error('Query failed');
    // create duplicate regions
    while($row=mysqli_fetch_array($result)) {

        $region_name = time() .'_'. $row['pregion_order'];

        if ($request['find_replace_keywords']) {
            $row['pregion_content'] = find_replace(array(
                'content' => $row['pregion_content'],
                'keywords' => $request['find_replace_keywords']));
        }

        $result_insert=db_q("INSERT INTO pregion (pregion_name, pregion_content, pregion_page, pregion_order, collection, pregion_user, pregion_timestamp) VALUES (?, ?, ?, ?, ?, ?, UNIX_TIMESTAMP())", array((string) $region_name, (string) $row['pregion_content'], (string) $new_page['id'], (string) $row['pregion_order'], (string) $row['collection'], (string) $user['id'])) or output_error('Query failed');
    }

    // if page might have a form, then duplicate form fields and form field options
    if (
        ($page_type == 'custom form')
        || ($page_type == 'shipping address and arrival')
        || ($page_type == 'billing information')
        || ($page_type == 'express order')
    ) {
        // Every column of the fields, their choices and pick list targets;
        // fields a designed form widget on the copy already wrote are kept.
        pg_cf_copy_page_fields($page_id, $new_page['id'], $user['id']);
    }

    // if page type is form list view, duplicate filters and browse fields
    if ($page_type == 'form list view') {
        $query = "SELECT * FROM form_list_view_filters WHERE page_id = ?";
        $result = db_q($query, array((string) $page_id)) or output_error('Query failed.');
        
        $filters = array();
        
        while ($row = mysqli_fetch_assoc($result)) {
            $filters[] = $row;
        }
        
        foreach ($filters as $filter) {
            // create filter
            $query = "INSERT INTO form_list_view_filters (
                        page_id,
                        standard_field,
                        form_field_id,
                        operator,
                        value,
                        dynamic_value,
                        dynamic_value_attribute)
                     VALUES (
                        ?,
                        ?,
                        ?,
                        ?,
                        ?,
                        ?,
                        ?)";
            $result = db_q($query, array(
                (string) $new_page['id'],
                (string) $filter['standard_field'],
                (string) $filter['form_field_id'],
                (string) $filter['operator'],
                (string) $filter['value'],
                (string) $filter['dynamic_value'],
                (string) $filter['dynamic_value_attribute'])) or output_error('Query failed.');
        }

        // Get browse fields.
        $query = "SELECT * FROM form_list_view_browse_fields WHERE page_id = ?";
        $result = db_q($query, array((string) $page_id)) or output_error('Query failed.');
        $browse_fields = mysqli_fetch_items($result);
        
        // Loop through browse fields in order to add them to database.
        foreach ($browse_fields as $browse_field) {
            $query =
                "INSERT INTO form_list_view_browse_fields (
                    page_id,
                    form_field_id,
                    number_of_columns,
                    sort_order,
                    shortcut,
                    date_format)
                VALUES (
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?)";
            $result = db_q($query, array(
                (string) $new_page['id'],
                (string) $browse_field['form_field_id'],
                (string) $browse_field['number_of_columns'],
                (string) $browse_field['sort_order'],
                (string) $browse_field['shortcut'],
                (string) $browse_field['date_format'])) or output_error('Query failed.');
        }
    }

    // if page type is form view directory, duplicate form list views that are selected for the form view directory
    if ($page_type == 'form view directory') {
        $query =
            "SELECT
                form_list_view_page_id as page_id,
                form_list_view_name as name,
                subject_form_field_id
            FROM form_view_directories_form_list_views_xref
            WHERE form_view_directory_page_id = ?";
        $result = db_q($query, array((string) $page_id)) or output_error('Query failed.');
        
        $form_list_views = array();
        
        // loop through the form list views in order to add them to array
        while ($row = mysqli_fetch_assoc($result)) {
            $form_list_views[] = $row;
        }
        
        // loop through the form list views in order to add records to database
        foreach ($form_list_views as $form_list_view) {
            // create form list view connection to form view directory
            $query =
                "INSERT INTO form_view_directories_form_list_views_xref (
                    form_view_directory_page_id,
                    form_list_view_page_id,
                    form_list_view_name,
                    subject_form_field_id)
                VALUES (
                   ?,
                   ?,
                   ?,
                   ?)";
            $result = db_q($query, array(
                (string) $new_page['id'],
                (string) $form_list_view['page_id'],
                (string) $form_list_view['name'],
                (string) $form_list_view['subject_form_field_id'])) or output_error('Query failed.');
        }
    }

    // if page type is calendar view, duplicate calendars for view
    if ($page_type == 'calendar view') {
        $query = "SELECT calendar_id FROM calendar_views_calendars_xref WHERE page_id = ?";
        $result = db_q($query, array((string) $page_id)) or output_error('Query failed.');
        
        $calendars = array();
        
        while ($row = mysqli_fetch_assoc($result)) {
            $calendars[] = $row['calendar_id'];
        }
        
        foreach ($calendars as $calendar_id) {
            // create calendar connection to view
            $query =
                "INSERT INTO calendar_views_calendars_xref (
                   page_id,
                   calendar_id)
                VALUES (
                   ?,
                   ?)";
            $result = db_q($query, array((string) $new_page['id'], (string) $calendar_id)) or output_error('Query failed.');
        }
    }

    // if page type is calendar event view, duplicate calendars for view
    if ($page_type == 'calendar event view') {
        $query = "SELECT calendar_id FROM calendar_event_views_calendars_xref WHERE page_id = ?";
        $result = db_q($query, array((string) $page_id)) or output_error('Query failed.');
        
        $calendars = array();
        
        while ($row = mysqli_fetch_assoc($result)) {
            $calendars[] = $row['calendar_id'];
        }
        
        foreach ($calendars as $calendar_id) {
            // create calendar connection to view
            $query =
                "INSERT INTO calendar_event_views_calendars_xref (
                   page_id,
                   calendar_id)
                VALUES (
                   ?,
                   ?)";
            $result = db_q($query, array((string) $new_page['id'], (string) $calendar_id)) or output_error('Query failed.');
        }
    }

    // if this is a search results page, then update the keywords for this page for the tag cloud
    if ($page_type == 'search results') {
        // get search catalog items and product group id for this page
        $query = "SELECT search_catalog_items, product_group_id FROM search_results_pages WHERE page_id = ?";
        $result = db_q($query, array((string) $page_id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        $new_search_catalog_items = $row['search_catalog_items'];
        $new_product_group_id = $row['product_group_id'];
        
        // call function that will add the keywords and xref records to the database
        update_tag_cloud_keywords_for_search_results_page_type($new_page['id'], $new_search_catalog_items, $new_product_group_id);
    }

    // if page type has a table for properties, get properties so we can add properties for new page
    if (check_for_page_type_properties($page_type) == true) {

        $properties = get_page_type_properties($page_id, $page_type);
        
        // remove id from properties because it is the id of the original page
        unset($properties['id']);
        
        // update the page id for the properties to be the new page id
        $properties['page_id'] = $new_page['id'];
        
        // if this page is a custom form page, then we need to create a unique form name
        if ($page_type == 'custom form') {
            $properties['form_name'] = $properties['form_name'] . '[' . get_duplicate_form_name_number($properties['form_name']) . ']';
        }
        
        create_or_update_page_type_record($page_type, $properties);

        // If this is a form list or item view then also duplicate collection B properties.
        if ($page_type == 'form list view' or $page_type == 'form item view') {

            $properties = get_page_type_properties($page_id, $page_type, 'b');

            // If collection B properties were found, then duplicate them.
            if ($properties) {

                // remove id from properties because it is the id of the original page
                unset($properties['id']);
                
                // update the page id for the properties to be the new page id
                $properties['page_id'] = $new_page['id'];
                
                create_or_update_page_type_record($page_type, $properties);
            }
        }
    }

    // Duplicate the comments that are connected to this page, oldest first.
    // A reply always has a higher id than the comment it answers, so that
    // comment is copied first and a copied reply names its copy
    // (pg_comment_copy_parent_id()). The column is written only once it
    // exists (2026.11.0, 11.0.31).
    $query = "SELECT * FROM comments WHERE page_id = ? ORDER BY id";
    $result = db_q($query, array((string) $page_id)) or output_error('Query failed.');

    $comments = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $comments[] = $row;
    }

    $comment_replies = pg_comment_replies_ready();

    // original comment id => id of its copy
    $comment_copies = array();

    foreach ($comments as $comment) {
        $sql_parent_column = '';
        $sql_parent_value = '';

        if ($comment_replies) {
            $sql_parent_column = ",
               parent_id";
            $sql_parent_value = ",
               '" . pg_comment_copy_parent_id(isset($comment['parent_id']) ? $comment['parent_id'] : 0, $comment_copies) . "'";
        }

        // The store's answer under a review and whether the comment is a
        // question or its answer, once those columns are there.
        foreach (pg_comment_copy_columns($comment, $comment_copies, pg_review_replies_ready(), pg_product_questions_ready()) as $column => $value) {
            $sql_parent_column .= ",
               " . $column;
            $sql_parent_value .= ",
               " . (($value === null) ? 'NULL' : "'" . e((string) $value) . "'");
        }

        // create comment
        $query =
            "INSERT INTO comments (
               page_id,
               item_id,
               item_type,
               name,
               message,
               file_id,
               published,
               rating,
               publish_date_and_time,
               publish_cancel,
               featured,
               created_user_id,
               created_timestamp,
               last_modified_user_id,
               last_modified_timestamp$sql_parent_column)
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
               ?,
               ?$sql_parent_value)";
        $result = db_q($query, array(
            (string) $new_page['id'],
            (string) $comment['item_id'],
            (string) $comment['item_type'],
            (string) $comment['name'],
            (string) $comment['message'],
            (string) $comment['file_id'],
            (string) $comment['published'],
            (string) $comment['rating'],
            (string) $comment['publish_date_and_time'],
            (string) $comment['publish_cancel'],
            (string) $comment['featured'],
            (string) $comment['created_user_id'],
            (string) $comment['created_timestamp'],
            (string) $comment['last_modified_user_id'],
            (string) $comment['last_modified_timestamp'])) or output_error('Query failed.');

        $comment_copies[(int) $comment['id']] = (int) mysqli_insert_id(db::$con);
    }

    // The counters a form list view shows for each record, on the copy.
    foreach (pg_duplicate_page_comment_records($comments) as $record_id) {
        pg_comment_refresh_record_info($new_page['id'], 'submitted_form', $record_id);
    }

    // An item whose new comments were closed (or opened) on its own stays so
    // on the copy; without these rows it followed the page's switch again.
    db_q("INSERT INTO allow_new_comments_for_items (page_id, item_id, item_type, allow_new_comments)
        SELECT ?, item_id, item_type, allow_new_comments
        FROM allow_new_comments_for_items
        WHERE page_id = ?", array((string) $new_page['id'], (string) $page_id)) or output_error('Query failed.');

    // Duplicate preview style records.

    $preview_styles = db_items(
        "SELECT
            theme_id,
            style_id,
            device_type
        FROM preview_styles
        WHERE page_id = '" . e($page_id) . "'");

    foreach ($preview_styles as $preview_style) {
        db(
            "INSERT INTO preview_styles (
                page_id,
                theme_id,
                style_id,
                device_type)
            VALUES (
                '" . e($new_page['id']) . "',
                '" . $preview_style['theme_id'] . "',
                '" . $preview_style['style_id'] . "',
                '" . $preview_style['device_type'] . "')");
    }

    // Before the layout: a copy taken back below reads as made, then deleted.
    pg_audit_record('create', 'page', (int) $new_page['id']);

    // If the page type supports a layout and this page has a custom layout,
    // and there is a layout file on the file system, then duplicate the layout file.
    if (
        check_if_page_type_supports_layout($page_type)
        && file_exists(LAYOUT_DIRECTORY_PATH . '/' . $page_id . '.php')
    ) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

        // The copy's form fields have ids of their own (copied above), and
        // a form page's layout names its fields by id: copied as it stood,
        // the copy's form drew no labels and its answers were posted under
        // the original's field ids, so the copy's fields stayed empty.
        $form_field_rows = "SELECT id, name, form_type FROM form_fields WHERE page_id = '%d' ORDER BY sort_order, id";
        $field_id_map = pg_layout_field_id_map(
            (array) db_items(sprintf($form_field_rows, (int) $page_id)),
            (array) db_items(sprintf($form_field_rows, (int) $new_page['id'])));

        // Without its layout (a full disk, a folder PHP may not write) the
        // copy would open empty, so it is taken back and the caller told.
        if (!pg_duplicate_page_layout_copy(
            LAYOUT_DIRECTORY_PATH . '/' . $page_id . '.php',
            LAYOUT_DIRECTORY_PATH . '/' . $new_page['id'] . '.php',
            $field_id_map,
            $page_type)) {

            pg_duplicate_page_take_back($new_page['id'], $user);

            return error_response(lang(array('string' => 'The page {var:1} was not duplicated: its layout could not be copied on the disk.', 'vars' => array($original_page_name))));
        }
    }
    
    // The copy of a draft stays in the drafts folder with its original, so it
    // also needs the folder it goes back to when it is published. Written
    // after the layout: a copy taken back above has no draft record.
    if (pg_page_is_draft($folder['id'])) {
        db("INSERT IGNORE INTO page_drafts (page_id, folder_id, drafted_at, drafted_by)
            SELECT '" . (int)$new_page['id'] . "', folder_id, UNIX_TIMESTAMP(), '" . (int)$user['id'] . "'
            FROM page_drafts
            WHERE page_id = '" . (int)$page_id . "'");
    }

    log_activity(lang(array('string'=>'{var:1} ({var:2}) was duplicated','vars'=>array(lang('page'), $original_page_name) )), $_SESSION['sessionusername']);

    return array(
        'status' => 'success',
        'page' => $new_page);
}

function get_duplicate_form_name_number($form_name, $number = 1) {

    // check to see if there is already a form name for the one that we want to use
    $query = "SELECT form_name FROM custom_form_pages where form_name = ?";
    $result = db_q($query, array((string) $form_name . '[' . $number . ']')) or output_error('Query failed.');

    // if there is a result, then there is already a page with that form name
    if (mysqli_num_rows($result) > 0) {
        return get_duplicate_form_name_number($form_name, $number + 1);
    // else there is not a page with that form name already, so use that number
    } else {
        return $number;
    }
}