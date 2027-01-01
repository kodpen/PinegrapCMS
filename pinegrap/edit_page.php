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
require_once(dirname(__FILE__) . '/seo.php');
require_once(dirname(__FILE__) . '/seo_structure.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_type_pane.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_home.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

$liveform = new liveform('edit_page');

$user = validate_user();
validate_area_access($user, 'user');

// The folder check below decides who may edit or delete the page, so it has
// to run on the id the handler further down reads: $_POST for a submit, $_GET
// for the form. $_REQUEST can also be fed by a cookie of the same name, which
// would let the check pass on one page while the handler changes another.
$requested_page_id = $_POST ? ($_POST['id'] ?? '') : ($_GET['id'] ?? '');

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile, an id sent as an array): a
// "not found" screen instead of PHP notices from the unchecked row below or
// an error page.
$id = is_scalar($requested_page_id) ? (int) $requested_page_id : 0;

// The visual designer's page type pane reads and saves the page's type
// fields here (includes/fn/page_type_pane.php): JSON, no redirect, and only
// the type fields and the layout type are written.
if (($_GET['properties'] ?? '') === '1') {
    pg_page_type_pane_request($user, $id);
}

if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM page WHERE page_id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// The view of the Pages list this screen was opened from: the back arrow, the
// breadcrumb and a deletion return to it. It is not send_to, which would also
// take a Save to the list instead of the page.
$pages_filter = is_string($_REQUEST['filter'] ?? null) ? $_REQUEST['filter'] : '';
$pages_filter = preg_match('/^[a-z0-9_]+$/', $pages_filter) ? $pages_filter : '';
$pages_url = PATH . SOFTWARE_DIRECTORY . '/view_pages.php' . (($pages_filter !== '') ? '?filter=' . $pages_filter : '');
$pages_filter_query = ($pages_filter !== '') ? '&filter=' . $pages_filter : '';

// get page's folder in order to validate folder access
$result = db_q("SELECT page_id, page_folder FROM page WHERE page_id = ?", array((string) $requested_page_id)) or output_error('Query failed.');
$row = mysqli_fetch_assoc($result);

if (!$row['page_id']) {
    output_error(lang('Sorry, the page could not be found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

if (pg_page_edit_access($row['page_id'], $row['page_folder']) == false) {
    log_activity(lang('access denied because user does not have access to modify folder'), $_SESSION['sessionusername']);
    output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

if (!$_POST) {
    $query =
        "SELECT
            page_id,
            page_name,
            page_folder,
            page_home,
            page_search,
            page_search_keywords,
            page_style,
            mobile_style_id,
            page_title,
            page_meta_description,
            sitemap,
            " . (pg_page_noindex_ready() ? "noindex, nofollow," : "'0' AS noindex, '0' AS nofollow,") . "
            " . (pg_page_seo_extras_ready() ? "canonical_url, noarchive, max_snippet," : "'' AS canonical_url, '0' AS noarchive, NULL AS max_snippet,") . "
            page_type,
            layout_type,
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
            " . (pg_seo_schema_ready() ? "seo_flags, seo_checked_at," : "'0' AS seo_flags, '0' AS seo_checked_at,") . "
            " . (pg_ai_fields_ready('page') ? "ai_fields," : "NULL AS ai_fields,") . "
            seo_analysis,
            seo_analysis_current
        FROM page
        WHERE page_id = ?";
    $result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    
    $page_id = $row['page_id'];
    $page_name = $row['page_name'];
    $page_folder = $row['page_folder'];
    // A page sent to the Recycle Bin is shown under its own name and keeps
    // it: the name field is read only, a restore comes first.
    $page_binned = pg_folder_holds_binned_row($page_folder, pg_recycle_bin_folder_id());
    $page_shown_name = pg_row_shown_name($page_name, $page_id, $page_folder, pg_recycle_bin_folder_id());
    $page_home = $row['page_home'];
    $page_search = $row['page_search'];
    $page_search_keywords = $row['page_search_keywords'];
    $page_style = $row['page_style'];
    $mobile_style_id = $row['mobile_style_id'];
    $page_title = $row['page_title'];
    $page_meta_description = $row['page_meta_description'];
    $page_ai_fields = $row['ai_fields'];

    // A visual-editor page (its own style is a visual design) has no
    // regions to edit here; an old bookmark or a hand-typed URL lands in the
    // visual editor instead.
    if (pg_page_is_visual_design(array('page_style' => $page_style, 'has_tree' => 0))) {
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/' . pg_page_edit_url(array('page_id' => $page_id, 'page_style' => $page_style)));
        exit();
    }
    // seo_checked_at travels with the rest: pg_seo_row_scored() asks it
    // first, and a row without it falls back to seo_analysis_current, which
    // means "the number is up to date" rather than "there is a number". Every
    // save marks the record stale, so the panel would go blank after each one
    // and claim the score had never been calculated.
    $seo_row = array(
        'seo_score' => $row['seo_score'],
        'seo_flags' => $row['seo_flags'],
        'seo_checked_at' => $row['seo_checked_at'],
        'seo_analysis' => $row['seo_analysis'],
        'seo_analysis_current' => $row['seo_analysis_current'],
    );
    $sitemap = $row['sitemap'];
    $noindex = (int) ($row['noindex'] ?? 0);
    $nofollow = (int) ($row['nofollow'] ?? 0);
    $page_canonical_url = (string) ($row['canonical_url'] ?? '');
    $page_noarchive = (int) ($row['noarchive'] ?? 0);
    $page_max_snippet = (($row['max_snippet'] ?? null) === null) ? '' : (string) $row['max_snippet'];
    $page_type = $row['page_type'];
    $layout_type = $row['layout_type'];
    $comments = $row['comments'];
    $comments_label = $row['comments_label'];
    $comments_message = $row['comments_message'];
    $comments_rating = $row['comments_rating'];
    $comments_allow_new_comments = $row['comments_allow_new_comments'];
    $comments_disallow_new_comment_message = $row['comments_disallow_new_comment_message'];
    $comments_automatic_publish = $row['comments_automatic_publish'];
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

    $output_wysiwyg_editor_code = '';
    
    $output_subnav_page_type  = '';
    
    // Get page type
    if ($page_type != '') {
        $output_subnav_page_type = '<li>' . lang('Page Type') . ': ' . h(get_page_type_name($page_type)) . '</li>';
    }
    
    $output_subnav_short_link = '';

    // Get most recent short link for this page if one exists.
    $query =
        "SELECT name
        FROM short_links
        WHERE
            (destination_type = 'page')
            AND (page_id = ?)
        ORDER BY last_modified_timestamp DESC
        LIMIT 1";
    $result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');
    $short_link = mysqli_fetch_assoc($result);

    // if there is a short link, then prepare to output description in the summary card
    // ($short_link is null when the page has no short link)
    if (!empty($short_link['name'])) {
        $output_subnav_short_link = '<li>' . lang('Short Link') . ': ' . h($short_link['name']) . '</li>';
    }
    
    $output_subnav_home = '';

    // Only set for the page types that have a next / skip page, but always printed below.
    $output_subnav_next_page = '';
    $output_subnav_skip_page = '';
    
    // if this is a home page, then prepare to output description in the summary card
    if ($page_home == 'yes') {
        $output_subnav_home = '<span class="badge material-icons fg-primary align-middle">home</span>';
    }
    
    $output_subnav_search = '';
    $output_subnav_search_keywords = '';
    
    // if search is enabled, then prepare to output description in the summary card
    if ($page_search == 1) {
        $output_subnav_search = '<li>' . lang('Searchable') . '</li>';
        
        // if there are search keywords, then prepare to output description in the summary card
        if ($page_search_keywords != '') {
            $output_subnav_search_keywords = '<li>' . lang('Keyword') . ': ' . h($page_search_keywords) . '</li>';
        }
    }
    
    // Check to see if the page has page type properties
    $check_for_page_type_properties = check_for_page_type_properties($page_type);
    // If the page has page type properties.
    if ($check_for_page_type_properties == true) {
        // Get the page type properties.
        $page_type_properties = get_page_type_properties($page_id, $page_type);
        
        // if there is a next page,
        // and the page type is not catalog detail,
        // or ordering is enabled,
        // then prepare to output next page
        if (
            (isset($page_type_properties['next_page_id']) == true)
            &&
            (
                ($page_type != 'catalog detail')
                || (($page_type_properties['allow_customer_to_add_product_to_order'] ?? '') == 1)
            )
        ) {
            // Get the next page name and output the next page.
            $next_page_name = get_page_name(($page_type_properties['next_page_id'] ?? ''));
            // Next page is blank then output none.
            if ($next_page_name == '') {
                $output_subnav_next_page = '<li>' . lang('Next Page') . ': ' . lang('None') . '</li>';
            // else output name
            } else {
                $output_subnav_next_page = '<li>' . lang('Next Page') . ': ' . pg_page_subnav_link($next_page_name, null, (int) $page_type_properties['next_page_id']) . '</li>';
            }
        } else if((isset($page_type_properties['add_button_next_page_id']) && (($page_type_properties['add_button_next_page_id'] ?? '') != 0))) {
            // Get the next page name and output the next page. 
            $next_page_name = get_page_name(($page_type_properties['add_button_next_page_id'] ?? ''));
            // Next page is blank then output none.
            if ($next_page_name == '') {
                $output_subnav_next_page = '<li>' . lang('Next Page') . ': ' . lang('None') . '</li>';
            // else output name
            } else {
                $output_subnav_next_page = '<li>' . lang('Next Page') . ': ' . pg_page_subnav_link($next_page_name, null, (int) $page_type_properties['add_button_next_page_id']) . '</li>';
            }
        } else {
            // If no next page set the variable to blank.
            $output_subnav_next_page = '';
        }
        
        if((isset($page_type_properties['skip_button_next_page_id']) && (($page_type_properties['skip_button_next_page_id'] ?? '') != 0))) {
            // Get the next page name and output the next page.
            $skip_page_name = get_page_name(($page_type_properties['skip_button_next_page_id'] ?? ''));
            $output_subnav_skip_page = '<li>' . lang('Skip Page') . ': ' . pg_page_subnav_link($skip_page_name, null, (int) $page_type_properties['skip_button_next_page_id']) . '</li>';
        } else {
            // If no next page set the variable to blank.
            $output_subnav_skip_page = '';
        }
    }

    // A refused save (a name in use, a custom form that cannot run, ...)
    // comes back with what was typed in place of the stored page. The
    // heading, the sub-navigation and the button bar keep describing the
    // stored page.
    $posted = pg_page_form_posted($liveform, $page_id);

    $form_check_boxes = array(
        'sitemap', 'search', 'comments', 'comments_rating', 'comments_allow_new_comments',
        'comments_automatic_publish', 'comments_allow_user_to_select_name', 'comments_require_login_to_comment',
        'comments_allow_file_attachments', 'comments_show_submitted_date_and_time',
        'comments_administrator_email_conditional_administrators', 'comments_watchers_managed_by_submitter',
    );

    if ($user['role'] < 3) {
        $form_check_boxes[] = 'home';
    }

    if (pg_page_noindex_ready()) {
        $form_check_boxes[] = 'noindex';
        $form_check_boxes[] = 'nofollow';
    }

    if (pg_page_seo_extras_ready()) {
        $form_check_boxes[] = 'noarchive';
    }

    // A draft's Folder is the one it goes to when it is published: 0, an
    // empty field, while its own is gone and a person has to choose one.
    $stored_form_folder = pg_page_is_draft($page_folder) ? (int) pg_page_draft_publish_folder($page_id) : (int) $page_folder;

    // What these fields are stored as now, posted along with the form: the
    // save writes only the ones changed on the screen
    // (pg_page_form_keep_unmoved()). Only the fields this user is shown.
    $opened_values = array(
        'name' => $page_shown_name,
        'folder' => $stored_form_folder,
        'search' => $page_search,
        'sitemap' => $sitemap,
    ) + pg_page_form_page_fields($row, pg_page_seo_extras_ready());

    if ($user['role'] < 3) {
        $opened_values += array('home' => ($page_home == 'yes') ? 'yes' : '0', 'style' => $page_style, 'mobile_style_id' => $mobile_style_id);
    }

    if (pg_page_noindex_ready()) {
        $opened_values += array('noindex' => $noindex, 'nofollow' => $nofollow);
    }

    $form_values = pg_page_form_redraw_fields(
        array(
            'name' => $page_name,
            'folder' => $stored_form_folder,
            'style' => $page_style,
            'mobile_style_id' => $mobile_style_id,
            'layout_type' => $layout_type,
            'title' => $page_title,
            'meta_description' => $page_meta_description,
            'search_keywords' => $page_search_keywords,
            'search' => $page_search,
            'home' => ($page_home == 'yes') ? 'yes' : '0',
            'sitemap' => $sitemap,
            'noindex' => $noindex,
            'nofollow' => $nofollow,
            'canonical_url' => $page_canonical_url,
            'noarchive' => $page_noarchive,
            'max_snippet' => $page_max_snippet,
            'comments' => $comments,
            'comments_label' => $comments_label,
            'comments_message' => $comments_message,
            'comments_rating' => $comments_rating,
            'comments_allow_new_comments' => $comments_allow_new_comments,
            'comments_disallow_new_comment_message' => $comments_disallow_new_comment_message,
            'comments_automatic_publish' => $comments_automatic_publish,
            'comments_allow_user_to_select_name' => $comments_allow_user_to_select_name,
            'comments_require_login_to_comment' => $comments_require_login_to_comment,
            'comments_allow_file_attachments' => $comments_allow_file_attachments,
            'comments_show_submitted_date_and_time' => $comments_show_submitted_date_and_time,
            'comments_administrator_email_to_email_address' => $comments_administrator_email_to_email_address,
            'comments_administrator_email_subject' => $comments_administrator_email_subject,
            'comments_administrator_email_conditional_administrators' => $comments_administrator_email_conditional_administrators,
            'comments_submitter_email_page_id' => $comments_submitter_email_page_id,
            'comments_submitter_email_subject' => $comments_submitter_email_subject,
            'comments_watcher_email_page_id' => $comments_watcher_email_page_id,
            'comments_watcher_email_subject' => $comments_watcher_email_subject,
            'comments_watchers_managed_by_submitter' => $comments_watchers_managed_by_submitter,
        ),
        $posted,
        $form_check_boxes);

    // A refused save comes back on the folder it was opened with, which may
    // have gone to the bin since: the picker keeps it, or the browser would
    // post its first folder as if it had been chosen.
    $kept_form_folder = (!$page_binned && pg_page_form_unmoved($posted, 'folder')) ? (int) $form_values['folder'] : $stored_form_folder;

    // A name typed before the page went to the bin is not drawn again.
    if ($page_binned) {
        $form_values['name'] = $page_shown_name;
    }

    $page_title = $form_values['title'];
    $page_meta_description = $form_values['meta_description'];
    $page_search_keywords = $form_values['search_keywords'];
    $page_search = $form_values['search'];
    $page_home = $form_values['home'];
    $sitemap = $form_values['sitemap'];
    $noindex = (int) $form_values['noindex'];
    $nofollow = (int) $form_values['nofollow'];
    $page_canonical_url = (string) $form_values['canonical_url'];
    $page_noarchive = (int) $form_values['noarchive'];
    $page_max_snippet = (string) $form_values['max_snippet'];
    $comments = $form_values['comments'];
    $comments_label = $form_values['comments_label'];
    $comments_message = $form_values['comments_message'];
    $comments_rating = $form_values['comments_rating'];
    $comments_allow_new_comments = $form_values['comments_allow_new_comments'];
    $comments_disallow_new_comment_message = $form_values['comments_disallow_new_comment_message'];
    $comments_automatic_publish = $form_values['comments_automatic_publish'];
    $comments_allow_user_to_select_name = $form_values['comments_allow_user_to_select_name'];
    $comments_require_login_to_comment = $form_values['comments_require_login_to_comment'];
    $comments_allow_file_attachments = $form_values['comments_allow_file_attachments'];
    $comments_show_submitted_date_and_time = $form_values['comments_show_submitted_date_and_time'];
    $comments_administrator_email_to_email_address = $form_values['comments_administrator_email_to_email_address'];
    $comments_administrator_email_subject = $form_values['comments_administrator_email_subject'];
    $comments_administrator_email_conditional_administrators = $form_values['comments_administrator_email_conditional_administrators'];
    $comments_submitter_email_page_id = $form_values['comments_submitter_email_page_id'];
    $comments_submitter_email_subject = $form_values['comments_submitter_email_subject'];
    $comments_watcher_email_page_id = $form_values['comments_watcher_email_page_id'];
    $comments_watcher_email_subject = $form_values['comments_watcher_email_subject'];
    $comments_watchers_managed_by_submitter = $form_values['comments_watchers_managed_by_submitter'];

    $page_design_missing = pg_page_design_missing_stored($page_id, $page_style, $page_folder);

    // if user is above a user role, then prepare to output style and mobile style pick list, because user has access to select style
    if ($user['role'] < 3) {
        $output_style = '<select class="form-control" id="style" name="style">' . select_style($form_values['style']) . '</select>';
        $output_mobile_style = '<select class="form-control" id="mobile_style_id" name="mobile_style_id">' . get_mobile_style_options($form_values['mobile_style_id']) . '</select>';
        
    // else user has a user role, so prepare to just output style and mobile style name
    } else {
        // if there is a style set for this page, then prepare to just output style name
        if ($page_style != 0) {
            // get style name
            $query = "SELECT style_name FROM style WHERE style_id=?";
            $result = db_q($query, array((string) $page_style)) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);
            $style_name = $row['style_name'];
            
            $output_style = h($style_name);
            
        // else there is not a style set for this page, so output default
        } else {
            $output_style = lang('Default') . ' (' . lang('inherit') . ')';
        }

        // if there is a mobile style set for this page, then prepare to just output mobile style name
        if ($mobile_style_id != 0) {
            // get mobile style name
            $query = "SELECT style_name FROM style WHERE style_id=?";
            $result = db_q($query, array((string) $mobile_style_id)) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);
            $mobile_style_name = $row['style_name'];
            
            $output_mobile_style = h($mobile_style_name);
            
        // else there is not a mobile style set for this page, so output default
        } else {
            $output_mobile_style = lang('Default') . ' (' . lang('inherit') . ')';
        }
    }
    
    // The page type area below is only prepared when this user may set the
    // page's type; the form template prints these three either way.
    $output_button_bar_buttons = array();
    $output_page_type_selector = '';
    $output_page_type_properties = '';

    // if user is above a user role or page type is accessible by this user, then prepare to output page type area
    if (pg_page_type_user_may_set($user, $page_type)) {
        $page_type_properties = array();

        if (check_for_page_type_properties($page_type)) {
            $page_type_properties[$page_type] = get_page_type_properties($page_id, $page_type);
        }

        $stored_properties = ($page_type_properties[$page_type] ?? null) ?: array();

        $opened_values += array('type' => $page_type, 'layout_type' => ($layout_type == 'custom') ? 'custom' : 'system')
            + pg_page_form_type_stored_fields($page_type, $page_id, $stored_properties)
            + array_map('json_encode', pg_page_form_type_groups($page_type, $page_id, $user));

        $output_edit_custom_form = '';
        $output_layout_buttons = '';
        $output_edit_form_list_view = '';
        $output_edit_form_item_view = '';
        $output_edit_custom_shipping_form = '';
        $output_edit_custom_billing_form = '';

        // If this page draws a custom layout, and user is an admin or
        // designer, then output layout buttons in the button bar. Asked as
        // the layout editor asks it (pg_layout_drawn_pages()): the style's
        // layout type, when it has one, wins over the page's own, so the
        // link is never one the editor refuses and never missing for a page
        // the editor opens.
        $pg_layout_drawn_custom = false;

        if (check_if_page_type_supports_layout($page_type) && (USER_ROLE < 2)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

            $pg_layout_drawn = pg_layout_drawn_pages(array((int) $page_id));
            $pg_layout_drawn_custom = isset($pg_layout_drawn[(int) $page_id])
                && pg_layout_drawn_custom($pg_layout_drawn[(int) $page_id]['drawn']);
        }

        if ($pg_layout_drawn_custom) {
            // The same target as the form screen's link. A page whose own
            // style is a visual design never reaches this screen (it is sent
            // to the designer above), so this is the classic link in practice.
            $edit_layout_url = pg_layout_edit_url(
                $page_id,
                $page_style,
                pg_page_is_visual_design(array('page_style' => $page_style)),
                USER_ROLE,
                pg_hosted());

            $output_layout_buttons =
                '<a class="btn btn-sm btn-text theme-secondary" href="' . h($edit_layout_url) . '" target="_top"><i class="bi bi-code-slash me-2" aria-hidden="true"></i>' . lang('Edit Layout') . '</a>
                <a class="btn btn-sm btn-text theme-secondary" href="generate_layout.php?page_id=' . $page_id . '"><i class="bi bi-file-earmark-code me-2" aria-hidden="true"></i>' . lang('Generate Layout') . '</a>';
        }

        switch ($page_type) {
            case 'custom form':
                $output_edit_custom_form = '<a class="btn btn-sm btn-text theme-secondary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_fields.php?page_id=' . $page_id . '&amp;send_to=' . h(urlencode(REQUEST_URL)) . '"><i class="bi bi-ui-checks me-2" aria-hidden="true"></i>' . lang('Edit Custom Form') . '</a>';
                break;

            case 'form list view':
                $output_edit_form_list_view = '<a class="btn btn-sm btn-text theme-secondary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_form_list_view.php?page_id=' . $page_id . '&amp;send_to=' . h(urlencode(REQUEST_URL)) . '"><i class="bi bi-list-ul me-2" aria-hidden="true"></i>' . lang('Edit Form List View') . '</a>';
                break;

            case 'form item view':
                $output_edit_form_item_view = '<a class="btn btn-sm btn-text theme-secondary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_form_item_view.php?page_id=' . $page_id . '&amp;send_to=' . h(urlencode(REQUEST_URL)) . '"><i class="bi bi-file-earmark-text me-2" aria-hidden="true"></i>' . lang('Edit Form Item View') . '</a>';
                break;

            case 'express order':
                if (($stored_properties['shipping_form'] ?? '')) {
                    $output_edit_custom_shipping_form = '<a class="btn btn-sm btn-text theme-secondary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_fields.php?page_id=' . $page_id . '&amp;form_type=shipping&amp;send_to=' . h(urlencode(REQUEST_URL)) . '"><i class="bi bi-ui-checks me-2" aria-hidden="true"></i>' . lang('Edit Custom Shipping Form') . '</a>';
                }

                if (($stored_properties['form'] ?? '') == '1') {
                    $output_edit_custom_billing_form = '<a class="btn btn-sm btn-text theme-secondary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_fields.php?page_id=' . $page_id . '&amp;form_type=billing&amp;send_to=' . h(urlencode(REQUEST_URL)) . '"><i class="bi bi-ui-checks me-2" aria-hidden="true"></i>' . lang('Edit Custom Billing Form') . '</a>';
                }

                break;

            case 'shipping address and arrival':
                if (($stored_properties['form'] ?? '') == '1') {
                    $output_edit_custom_shipping_form = '<a class="btn btn-sm btn-text theme-secondary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_fields.php?page_id=' . $page_id . '&amp;send_to=' . h(urlencode(REQUEST_URL)) . '"><i class="bi bi-ui-checks me-2" aria-hidden="true"></i>' . lang('Edit Custom Shipping Form') . '</a>';
                }

                break;

            case 'billing information':
                if (($stored_properties['form'] ?? '') == '1') {
                    $output_edit_custom_billing_form = '<a class="btn btn-sm btn-text theme-secondary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_fields.php?page_id=' . $page_id . '&amp;send_to=' . h(urlencode(REQUEST_URL)) . '"><i class="bi bi-ui-checks me-2" aria-hidden="true"></i>' . lang('Edit Custom Billing Form') . '</a>';
                }

                break;
        }

        $output_button_bar_buttons = array(
            $output_edit_custom_form,
            $output_edit_form_list_view,
            $output_edit_form_item_view,
            $output_edit_custom_shipping_form,
            $output_edit_custom_billing_form,
            $output_layout_buttons,
        );

        // A refused save opens on the type chosen, with its settings as typed.
        $form_page_type = pg_page_form_redraw_type($posted, $page_type, $user);
        $form_layout_type = ($form_values['layout_type'] == 'custom') ? 'custom' : 'system';

        // The Support Request section draws a refused save as typed too.
        if (function_exists('pg_support_form_redraw')) {
            pg_support_form_redraw($posted);
        }

        $page_type_fields = pg_page_form_type_fields(
            $form_page_type,
            $form_layout_type,
            pg_page_form_redraw_type_properties($page_type_properties, $form_page_type, $posted),
            $user,
            $page_id,
            true);

        $output_page_type_selector = $page_type_fields['selector'];
        $output_page_type_properties = $page_type_fields['properties'];
        $output_wysiwyg_editor_code = $page_type_fields['wysiwyg'];
    }
    
    // find search default
    $search_checked = '';

    if ($page_search == 1) {
        $search_checked = ' checked="checked"';
    }
    
    $output_home_page_rows = '';
    
    // if user is above a user role, then prepare to output home page rows, because user is allowed to set home page
    if ($user['role'] < 3) {
        $home_checked = '';
        
        // if this page is a home page, then prepare to check home page check box
        if ($page_home == 'yes') {
            $home_checked = ' checked="checked"';
        }
        
        $output_home_page_rows =
            '<div class="col-12 my-5">
                <div class="form-field">
                    <div class="switch"><input value="yes"' . $home_checked . ' id="home" name="home" class="" type="checkbox" /></div>
                    <label class="" for="home">' . lang('Set As Homepage') . '</label>
                </div>
            </div>';
    }

    // A manager may have a renamed page's old address send visitors on: a
    // 301 short link from it (pg_short_link_page_renamed()). The box is on by
    // default and shown while the name differs from the stored one
    // (bindPageRenameRedirect() in assets/js/backend.src.js).
    $output_name_redirect_row = '';

    if (($user['role'] < 3) && !$page_binned && pg_short_link_redirects_ready()) {
        $output_name_redirect_row =
            '<div class="col-12 d-none" id="name_redirect_row" data-current-name="' . h($page_name) . '">
                <div class="form-field">
                    <input type="hidden" name="name_redirect" value="0" />
                    <div class="switch"><input value="1"' . (pg_page_form_redraw_box($posted, 'name_redirect', true, 'name_redirect') ? ' checked="checked"' : '') . ' id="name_redirect" name="name_redirect" type="checkbox" role="switch" /></div>
                    <label class="" for="name_redirect">' . lang('Send visitors of the old address here (301 redirect)') . ' <span class="fg-secondary">' . OUTPUT_PATH . h($page_name) . '</span></label>
                </div>
            </div>';
    }
    
    $sitemap_row_style = ' d-none';
    
    // if the selected page type is a valid page type for the sitemap, then show sitemap row
    if (
        ($page_type == 'standard')
        || ($page_type == 'folder view')
        || ($page_type == 'photo gallery')
        || ($page_type == 'custom form')
        || ($page_type == 'form list view')
        || ($page_type == 'form item view')
        || ($page_type == 'form view directory')
        || ($page_type == 'calendar view')
        || ($page_type == 'calendar event view')
        || ($page_type == 'catalog')
        || ($page_type == 'catalog detail')
        || ($page_type == 'express order')
        || ($page_type == 'order form')
        || ($page_type == 'shopping cart')
        || ($page_type == 'search results')
    ) {
        $sitemap_row_style = '';
    }
    
    // Search engine indexing. The block is only built where the columns behind
    // it exist: a switch that saves nothing is worse than no switch at all.
    //
    // nofollow arrives disabled unless the page is already closed to search
    // engines, which is the state the master switch would put it in anyway -
    // bindPageIndexingSwitches() keeps the two in step from then on.
    $output_noindex_rows = '';

    if (pg_page_noindex_ready() == TRUE) {

        $noindex_checked = ($noindex == 1) ? ' checked="checked"' : '';
        $nofollow_checked = ($nofollow == 1) ? ' checked="checked"' : '';
        $nofollow_disabled = ($noindex == 1) ? '' : ' disabled="disabled"';

        $output_noindex_rows =
            '<div class="col-12 my-5" id="noindex_row">
                <div class="form-field">
                    <div class="switch"><input class="" type="checkbox" id="noindex" name="noindex" value="1"' . $noindex_checked . '></div>
                    <label class="" for="noindex">' . lang('Close to Search Engines (noindex)') . '</label>
                </div>
                <div class="form-text">' . lang('The page is served with a noindex robots tag and is left out of the site map.') . '</div>
                <div class="form-field mt-5 ms-7">
                    <div class="switch"><input class="" type="checkbox" id="nofollow" name="nofollow" value="1"' . $nofollow_checked . $nofollow_disabled . '></div>
                    <label class="" for="nofollow">' . lang('Do Not Follow Links on This Page (nofollow)') . '</label>
                </div>
                ' . pg_page_form_seo_help('nofollow', lang('Leave off so search engines keep finding the pages this one links to.'), lang('Leave this off so that search engines keep discovering the items this page links to. Turn it on for a widget page whose links already appear on a page that is indexed.'), ' ms-7') . '
            </div>';
    }

    // The page's own canonical address and the robots directives besides
    // noindex (includes/fn/seo.php), where the columns exist. A value the save
    // refused comes back as it was typed, with the reason above the form; the
    // hidden field tells the save that this form carried the three.
    $output_seo_extra_rows = '';

    if (pg_page_seo_extras_ready() == TRUE) {

        $canonical_invalid = '';
        $max_snippet_invalid = '';

        if ($liveform->check_field_error('canonical_url')) {
            $page_canonical_url = (string) $liveform->get_field_value('canonical_url');
            $canonical_invalid = ' is-invalid';
        }

        if ($liveform->check_field_error('max_snippet')) {
            $page_max_snippet = (string) $liveform->get_field_value('max_snippet');
            $max_snippet_invalid = ' is-invalid';
        }

        $noarchive_checked = ($page_noarchive == 1) ? ' checked="checked"' : '';

        $output_seo_extra_rows =
            '<div class="col-12 mt-1 mb-3" id="canonical_url_row">
                <input type="hidden" name="seo_extras" value="1">
                <label for="canonical_url" class="form-label">' . lang('Canonical Address') . '</label>
                <input type="text" value="' . h($page_canonical_url) . '" name="canonical_url" id="canonical_url" class="form-control' . $canonical_invalid . '" maxlength="2000" placeholder="https://" autocomplete="off" spellcheck="false">
                ' . pg_page_form_seo_help('canonical_url', lang('Leave empty to use this page\'s own address; fill it in when the page repeats another one.'), lang('Leave empty to use the address of this page. Fill it in when the page repeats another one, to name the address search engines should list instead: a full address starting with https://, or a path on this site such as /about-us. Products, posts and other items shown through this page keep their own address.'), '') . '
            </div>
            <div class="col-12 my-5" id="noarchive_row">
                <div class="form-field">
                    <div class="switch"><input class="" type="checkbox" id="noarchive" name="noarchive" value="1"' . $noarchive_checked . '></div>
                    <label class="" for="noarchive">' . lang('Do Not Keep a Cached Copy (noarchive)') . '</label>
                </div>
                ' . pg_page_form_seo_help('noarchive', lang('Asks search engines not to show a cached copy of the page.'), lang('Asks search engines not to keep or show a cached copy of the page. Like the snippet length, it is left out while the page is closed to search engines.'), '') . '
            </div>
            <div class="col-12 md:col-6 mt-1 mb-3" id="max_snippet_row">
                <label for="max_snippet" class="form-label">' . lang('Snippet Length (max-snippet)') . '</label>
                <input type="number" value="' . h($page_max_snippet) . '" name="max_snippet" id="max_snippet" class="form-control' . $max_snippet_invalid . '" min="-1" max="' . pg_page_max_snippet_limit() . '" step="1">
                ' . pg_page_form_seo_help('max_snippet', lang('How much text a search result may quote; empty lets the search engine decide.'), lang('The most characters of text a search result may quote from the page. Leave empty to let the search engine decide; -1 is no limit, 0 is no text snippet.'), '') . '
            </div>';
    }

    // if sitemap is enabled, then check the checkbox
    $sitemap_checked = '';

    if ($sitemap == '1') {
        $sitemap_checked = ' checked="checked"';
    }
    
    $comments_checked = '';
    $comments_allow_new_comments_checked = '';
    $comments_automatic_publish_checked = '';
    $comments_allow_user_to_select_name_checked = '';
    $comments_require_login_to_comment_checked = '';
    $comments_allow_file_attachments_checked = '';
    $comments_show_submitted_date_and_time_checked = '';
    $comments_administrator_email_row_style = ' d-none';
    $comments_administrator_email_conditional_administrators_checked = '';
    $comments_administrator_email_conditional_administrators_row_style = ' d-none';
    $comments_submitter_email_row_style = ' d-none';
    $comments_watcher_email_row_style = ' d-none';
    $comments_watchers_managed_by_submitter_checked = '';
    $comments_watchers_managed_by_submitter_row_style = ' d-none';
    
    // if comments are on then prepare the fields to be outputted
    if ($comments == '1') {
        // check the comments checkbox
        $comments_checked = ' checked="checked"';
        
        $comments_administrator_email_row_style = '';
        
        // if the page type is form item view then display the submitter specific rows
        if ($page_type == 'form item view') {
            $comments_administrator_email_conditional_administrators_row_style = '';
            $comments_submitter_email_row_style = '';
        }

        $comments_watcher_email_row_style = '';

        // If the page type is form item view then display the watches managed by submitter field
        if ($page_type == 'form item view') {
            $comments_watchers_managed_by_submitter_row_style = '';
        }
    }
   
    $comments_rating_checked = '';

    if ($comments_rating == '1') {
        // check the comments rating checkbox
        $comments_rating_checked = ' checked="checked"';
    }
    



    // An empty label is shown in the site's language (get_comment_label());
    // the field stays empty, with that word as its placeholder, so a save
    // does not store the English default.
    $comments_label = pg_comment_label_stored($comments_label);

    // if allow new comments is on or if comments are disabled, then check the checkbox
    if (($comments_allow_new_comments == '1') || ($comments == '0')) {
        $comments_allow_new_comments_checked = ' checked="checked"';
    }
    
    // if comments automatic publish is on or if comments are disabled, then check the checkbox
    if (($comments_automatic_publish == '1') || ($comments == '0')) {
        $comments_automatic_publish_checked = ' checked="checked"';
    }
    
    // if comments allow user to select name is on or if comments are disabled, then check the checkbox
    if (($comments_allow_user_to_select_name == '1') || ($comments == '0')) {
        $comments_allow_user_to_select_name_checked = ' checked="checked"';
    }
    
    // if comments require login to comment is on and comments are enabled, then check the checkbox
    if (($comments_require_login_to_comment == '1') && ($comments == '1')) {
        $comments_require_login_to_comment_checked = ' checked="checked"';
    }
    
    // if comments allow file attachments is on and comments are enabled, then check the checkbox
    if (($comments_allow_file_attachments == '1') && ($comments == '1')) {
        $comments_allow_file_attachments_checked = ' checked="checked"';
    }
    
    // if show submitted date and time is on or if comments are disabled, then check the checkbox
    if (($comments_show_submitted_date_and_time == '1') || ($comments == '0')) {
        $comments_show_submitted_date_and_time_checked = ' checked="checked"';
    }
    
    // if conditional administrators is enabled, then check the checkbox
    if ($comments_administrator_email_conditional_administrators == '1') {
        $comments_administrator_email_conditional_administrators_checked = ' checked="checked"';
    }

    // If watchers managed by submitter is enabled, then check the checkbox.
    if ($comments_watchers_managed_by_submitter == '1') {
        $comments_watchers_managed_by_submitter_checked = ' checked="checked"';
    }
    
    $output_delete_button = '';

    // if the user is at least a manager or has access to delete pages, then output the delete button
    if (($user['role'] < '3') || ($user['delete_pages'] == TRUE)) {
        // With the recycle bin installed the page goes there; one already in
        // it is deleted for good.
        require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
        $delete_confirmation = (pg_recycle_ready() && !pg_recycle_is_inside($page_folder))
            ? lang('This page will be moved to the Recycle Bin.')
            : lang(array('string'=>'WARNING: This {var:1} will be permanently deleted.','vars'=>array(lang('page'))));
        // The live flows that send the page as an e-mail are named.
        $delete_confirmation = h(trim($delete_confirmation . ' ' . pg_explorer_page_mail_flows_text(pg_explorer_page_mail_flows($user, array($page_id)), false)));
        $output_delete_button = '<button type="submit" name="submit_delete" value="Delete" class="btn my-1  btn-solid theme-danger " data-confirm-content="' . $delete_confirmation . '"><i class="bi bi-trash me-3" aria-hidden="true"></i><span class="pg-btn-label" >' . lang(array('string'=>'Delete') ) . '</span></button>';
    }

    // Each folder names who may open its pages: the help under the submitter
    // e-mail page follows the folder chosen (bindPageCommentReaders()).
    $output_folder_options = preg_replace_callback('~<option value="(\d+)"~', function ($option) {
        return $option[0] . ' data-access="' . h(get_access_control_type((int) $option[1])) . '"';
    }, pg_page_select_folder($form_values['folder'], $kept_form_folder));

    $output_folder_hint = '';

    if ($stored_form_folder === 0) {
        $output_folder_options = '<option value="0" data-access="private"' . ((int) $form_values['folder'] === 0 ? ' selected' : '') . '>' . h(lang('Choose a folder')) . '</option>' . $output_folder_options;
        $output_folder_hint = '<div class="form-text fg-warning">' . h(pg_page_draft_folder_hint($page_id)) . '</div>';
    }

    // "Write with AI" beside the browser title and description
    // (includes/fn/ai_write.php): the model reads them and the page's name
    // from the form, the page's folder, headings and text from the site.
    $ai_page_context = array('page_title' => 'title', 'meta_description' => 'meta_description', 'page_name' => 'name');
    $ai_title_button = pg_ai_write_button($user, array('target' => 'seo_title', 'record' => 'page', 'record_id' => $page_id, 'field' => 'title', 'context' => $ai_page_context));
    $ai_description_button = pg_ai_write_button($user, array('target' => 'seo_description', 'record' => 'page', 'record_id' => $page_id, 'field' => 'meta_description', 'context' => $ai_page_context));

    // A text that came from an accepted draft carries a marker beside its
    // label while it is as the draft left it: editing it by hand, the
    // marker's button or saving the field empty takes the mark off
    // (pg_ai_fields_marker(), assets/js/pg_ai_fields.js); the hidden
    // ai_fields input carries the list to the save. A mark whose text was
    // changed elsewhere is not shown and goes with the next save
    // (pg_ai_fields_marked()). Nothing of it is drawn while the column is
    // missing.
    $ai_marks_ready = pg_ai_fields_ready('page');
    $ai_marks = $ai_marks_ready ? pg_ai_fields_marked('page', $page_ai_fields, array('page_title' => $page_title, 'page_meta_description' => $page_meta_description)) : array();
    $ai_title_marker = $ai_marks_ready ? pg_ai_fields_marker('page_title', 'title', in_array('page_title', $ai_marks, true)) : '';
    $ai_description_marker = $ai_marks_ready ? pg_ai_fields_marker('page_meta_description', 'meta_description', in_array('page_meta_description', $ai_marks, true)) : '';

    // Empty, and not drawn, when the page has no edit buttons or the user may
    // not set its type.
    $output_button_bar = pg_screen_toolbar(array(
        'secondary' => $output_button_bar_buttons,
    ));

    // The page's facts (access, type, short link, search, next pages) and
    // its SEO score, read beside the form in the status column.
    $output_summary_card =
        '<div class="card mb-7">
            <h2 class="card-header bg-reset border-0 pg-title-section d-flex align-items-center gap-3">
                ' . lang('Summary') . '<span class="ms-auto" data-pg-seo-badge="page:' . (int) $page_id . '">' . pg_seo_render_badge($seo_row) . '</span>
            </h2>
            <div class="card-body">
                <ul class="list-unstyled mb-0 d-grid gap-2" style="overflow-wrap:anywhere">
                    <li>' . $output_subnav_home . lang('Access') . ': ' . h(get_access_control_type_name(get_access_control_type($page_folder))) . '</li>
                    ' . $output_subnav_page_type . $output_subnav_short_link . $output_subnav_search . $output_subnav_search_keywords . $output_subnav_next_page . $output_subnav_skip_page . '
                </ul>
            </div>
        </div>';

    // The record this screen shows, named to the top bar's "Ask the assistant".
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
    pg_assistant_panel_subject('page', $id);

    print
    pg_page_shell(
        array(
            'title'=> lang('Edit Page'),
            'extra classes'=>'page pg-measure-edit',
            'icon'=>'page',
            'heading'=>lang('Edit Page'),
            'heading_description' => lang('View and update the page, move it to another folder, or change its built-in features.'),
            // Cancel and the breadcrumb go back where the operator came from,
            // when the screen that opened this one said where that was.
            'cancel'=>array('enable' => 'true', 'url' => pg_send_to_url($pages_url)),
            'breadcrumb' => array(
                array('label' => lang('Pages'), 'url' => pg_send_to_url($pages_url)),
                array('label' => $page_shown_name),
            ),
        )
    ) . '
<main id="content" class="container-fluid">
    <script>
        //language objects for js for this page
        translate["Save"] = "' . lang('Save') . '";
        translate["Save & Continue"] = "' . lang('Save & Continue') . '";
    </script>
            ' . $output_wysiwyg_editor_code . '
        <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->output_notices() . '
                ' . $liveform->get_warnings() . '
                ' . $output_button_bar . '
                <form name="form" action="edit_page.php" method="post"' . pg_record_form_attributes('page', $id, (bool) $posted) . '>
                    ' . get_token_field() . '
                    <input type="hidden" name="send_to" value="' . h(($_GET['send_to'] ?? '')) . '" />
                    <input type="hidden" name="filter" value="' . h($pages_filter) . '" />
                    <input type="hidden" name="id" value="' . h($_GET['id']) . '" />
                    ' . pg_page_form_was_fields($opened_values, $posted) . '
                    ' . ($ai_marks_ready ? pg_ai_fields_input('page', $ai_marks) : '') . '
                    <div class="row">
                        <!-- Form column first: below lg the columns stack in source order. -->
                        <div class="col-12 lg:col-8 2xl:col-9 order-1">
                                    <div class="card my-7">
                                        <div class="card-header bg-reset border-0 pg-title-section">
                                        ' . lang('Name and Address') . '
                                        </div>
                                        <div class="card-body">
                                            <div class="row">
                                                <div class="col-12 md:col-8 lg:col-6 my-3">
                                                    <label for="name" class="form-label">' . lang('Page Name') . '</label>
                                                    <div class="input-group ">
                                                        <span class="input-group-text material-icons" aria-hidden="true">public</span>
                                                        <input name="name" id="name" aria-describedby="name_hint" type="text" value="' . h($form_values['name']) . '" placeholder="' . lang('Page Name') . '" maxlength="100" class="form-control" required="required"' . ($page_binned ? ' readonly="readonly"' : '') . ' />
                                                    </div>
                                                    <div class="form-text" id="name_hint">' . ($page_binned ? h(pg_page_form_binned_name_text()) . '<br>' : '') . lang('This option determines the url address of the page.') . ' <code>' . h(URL_SCHEME . HOSTNAME . OUTPUT_PATH . '{' . lang('Page Name') . '}') . '</code></div>
                                                </div>
                                                ' . $output_name_redirect_row . '
                                                ' . $output_home_page_rows . '
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card my-7">
                                        <div class="card-header bg-reset border-0 pg-title-section">
                                            ' . lang('Folder and Style') . '
                                        </div>
                                        <div class="card-body">
                                            <div class="row">
                                                <div class="col-12 md:col-6 my-3">
                                                    <label for="folder" class="form-label">' . lang('Folder') . '</label>
                                                    <select class="form-control" id="folder" name="folder">' . $output_folder_options . '</select>
                                                    <div class="form-text">' . lang('Page Access Control, Design &amp; Common Content') . '</div>
                                                    ' . (pg_page_is_draft($page_folder) ? '<div class="form-text">' . lang('This page is a draft. It goes to this folder when it is published.') . '</div>' : '') . $output_folder_hint . '
                                                    ' . ($page_binned ? '<div class="form-text">' . h(pg_page_form_binned_text()) . '</div>' : '') . '
                                                </div>
                                            </div>
                                            <div class="row mt-7">
                                                <div class="col-12 md:col-6 my-3">
                                                    <label for="style" class="form-label">' . lang('Desktop Page Style') . '</label>
                                                    ' . $output_style . '
                                                </div>
                                                <div class="col-12 md:col-6 my-3">
                                                    <label for="mobile_style_id" class="form-label">' . lang('Mobile Page Style') . '</label>
                                                    ' . $output_mobile_style . '
                                                </div>
                                                <div class="col-12 form-text">' . lang('Override Folder\'s Default Page Styles') . '</div>
                                                ' . ($page_design_missing ? '<div class="col-12 form-text" id="page_design_missing">' . pg_pill(lang('Empty page'), 'warning') . ' ' . h(pg_page_form_design_missing_text($user['role'] < 3)) . '</div>' : '') . '
                                            </div>
                                        </div>
                                    </div>
                                ' . $output_page_type_properties . '
                                    <div class="card my-7">
                                        <div class="card-header bg-reset border-0 pg-title-section">
                                            ' . lang('Search Engine Optimization') . '
                                        </div>
                                        <div class="card-body">
                                            <div class="row">
                                                ' . pg_page_form_search_text_rows($page_title, $page_meta_description, array('title_button' => $ai_title_button, 'title_marker' => $ai_title_marker, 'description_button' => $ai_description_button, 'description_marker' => $ai_description_marker)) . '
                                                <div class="col-12 my-5' . $sitemap_row_style . '" id="sitemap_row">
                                                    <div class="form-field">
                                                        <div class="switch"><input value="1"' . $sitemap_checked . ' id="sitemap" name="sitemap" class="" type="checkbox" /></div>
                                                        <label class="" for="sitemap">' . lang('Include in Site Map') . '</label>
                                                    </div>
                                                </div>
                                                ' . $output_noindex_rows . '
                                                ' . $output_seo_extra_rows . '
                                                <div class="col-12">
                                                    ' . pg_seo_render_checklist($seo_row, 'page', $page_id) . '
                                                    ' . pg_seo_render_run_script() . '
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card my-7">
                                        <div class="card-header bg-reset border-0 pg-title-section">
                                            ' . lang('Site Search') . '
                                        </div>
                                        <div class="card-body">
                                            <div class="row">
                                                <div class="col-12 my-5">
                                                    <div class="form-field">
                                                        <div class="switch"><input value="1"' . $search_checked . ' id="search" name="search" class="collapse-switcher" type="checkbox"  data-bs-target="#show_or_hide_search"/></div>
                                                        <label class="" for="search">' . lang('Include in Site Search') . '</label>
                                                    </div>
                                                    <div class="collapse border rounded p-5 mt-3 mb-3" id="show_or_hide_search">
                                                        <div class="row">
                                                            <div class="col-12 mt-5 mb-3">
                                                                <label for="search_keywords" class="form-label">' . lang('Promote on Keyword') . '</label>
                                                                <input value="' . h($page_search_keywords) . '" type="text" name="search_keywords" id="search_keywords" class="form-control tagin min-height-tagin" data-pg-chips data-placeholder="' . lang('Add tags') . '"/>' . pg_fields_script() . '
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="card my-7">
                                        <div class="card-header bg-reset border-0 pg-title-section">
                                            ' . lang('Comments Feature') . '
                                        </div>
                                        <div class="card-body">
                                            <div class="row">
                                                <div class="col-12 my-3">
                                                    <div class="form-field">
                                                        <div class="switch"><input value="1"' . $comments_checked . ' id="comments" name="comments" class="collapse-switcher"  type="checkbox" role="switch" data-page-type="' . h($page_type) . '" data-bs-target="#show_or_hide_comments" /></div>
                                                        <label class="" for="comments">' . lang('Enable Comments') . '</label>
                                                    </div>
                                                    <div class="collapse border rounded p-5 mt-3 mb-3" id="show_or_hide_comments">
                                                        <div class="row">
                                                            <div class="col-12 md:col-6 lg:col-4 my-3">
                                                                <label for="comments_label" class="form-label">' . lang('Comment Label') . '</label>
                                                                <input value="' . h($comments_label) . '" type="text" name="comments_label" id="comments_label" class="form-control" maxlength="100" placeholder="' . h(lang('Comment')) . '"/>
                                                            </div>
                                                            <div class="col-12 md:col-6 lg:col-8 my-3">
                                                                <label for="comments_message" class="form-label">' . lang('Add Comment Message') . '</label>
                                                                <input value="' . h($comments_message) . '" type="text" name="comments_message" id="comments_message" class="form-control" maxlength="255"/>
                                                            </div>
                                                            <div class="col-12 my-3">
                                                                <label for="comments_disallow_new_comment_message" class="form-label">' . lang('Do Not Allow New Comments Message') . '</label>
                                                                <input value="' . h($comments_disallow_new_comment_message) . '" type="text" name="comments_disallow_new_comment_message" id="comments_disallow_new_comment_message" class="form-control" maxlength="255"/>
                                                            </div>
                                                            <div class="col-12 my-1 mt-5">
                                                                <div class="form-field">
                                                                    <div class="switch"><input type="checkbox" id="comments_allow_new_comments" name="comments_allow_new_comments" class="" role="switch" value="1"' . $comments_allow_new_comments_checked . ' /></div>
                                                                    <label class="" for="comments_allow_new_comments">' . lang('Allow New Comments') . '</label>
                                                                </div>
                                                            </div>
                                                            <div class="col-12 my-1">
                                                                <div class="form-field">
                                                                    <div class="switch"><input type="checkbox" id="comments_automatic_publish" name="comments_automatic_publish" class="" role="switch" value="1"' . $comments_automatic_publish_checked . ' /></div>
                                                                    <label class="" for="comments_automatic_publish">' . lang('Automatically Publish Comments') . '</label>
                                                                </div>
                                                            </div>
                                                            <div class="col-12 my-1">
                                                                <div class="form-field">
                                                                    <div class="switch"><input type="checkbox" id="comments_rating" name="comments_rating" class="" role="switch" value="1"' . $comments_rating_checked . ' /></div>
                                                                    <label class="" for="comments_rating">' . lang('Enable Rating') . '</label>
                                                                </div>
                                                            </div>
                                                            
                                                            <div class="col-12 my-1">
                                                                <div class="form-field">
                                                                    <div class="switch"><input type="checkbox" id="comments_allow_user_to_select_name" name="comments_allow_user_to_select_name" class="" role="switch" value="1"' . $comments_allow_user_to_select_name_checked . ' /></div>
                                                                    <label class="" for="comments_allow_user_to_select_name">' . lang('Allow User to Select Name') . '</label>
                                                                </div>
                                                            </div>
                                                            <div class="col-12 my-1">
                                                                <div class="form-field">
                                                                    <div class="switch"><input type="checkbox" id="comments_require_login_to_comment" name="comments_require_login_to_comment" class="" role="switch" value="1"' . $comments_require_login_to_comment_checked . ' /></div>
                                                                    <label class="" for="comments_require_login_to_comment">' . lang('Require Login to Comment') . '</label>
                                                                </div>
                                                            </div>
                                                            <div class="col-12 my-1">
                                                                <div class="form-field">
                                                                    <div class="switch"><input type="checkbox" id="comments_allow_file_attachments" name="comments_allow_file_attachments" class="" role="switch" value="1"' . $comments_allow_file_attachments_checked . ' /></div>
                                                                    <label class="" for="comments_allow_file_attachments">' . lang('Allow File Attachments') . '</label>
                                                                </div>
                                                            </div>
                                                            <div class="col-12 my-1">
                                                                <div class="form-field">
                                                                    <div class="switch"><input type="checkbox" id="comments_show_submitted_date_and_time" name="comments_show_submitted_date_and_time" class="" role="switch" value="1"' . $comments_show_submitted_date_and_time_checked . ' /></div>
                                                                    <label class="" for="comments_show_submitted_date_and_time">' . lang('Show Submitted Date & Time') . '</label>
                                                                </div>
                                                            </div>
                                                            <div class="col-12 my-1 mb-5' . $comments_watchers_managed_by_submitter_row_style . '" id="comments_watchers_managed_by_submitter_row">
                                                                <div class="form-field">
                                                                    <div class="switch"><input type="checkbox" id="comments_watchers_managed_by_submitter" name="comments_watchers_managed_by_submitter" class="" role="switch" value="1"' . $comments_watchers_managed_by_submitter_checked . ' /></div>
                                                                    <label class="" for="comments_watchers_managed_by_submitter">' . lang('Allow submitter to manage watchers') . '</label>
                                                                </div>
                                                            </div>
                                                            <div class="col-12 my-3 mt-7' . $comments_administrator_email_row_style . '" id="comments_administrator_email_row">
                                                                <h5>' . lang('E-mail moderator when a comment is added') . '</h5>
                                                                <div class="row">
                                                                    <div class="col-12 md:col-6 lg:col-4 my-3">
                                                                        <label for="comments_administrator_email_to_email_address" class="form-label">' . lang('To E-mail Address') . '</label>
                                                                        <input value="' . h($comments_administrator_email_to_email_address) . '" type="email" class="form-control' . ($liveform->check_field_error('comments_administrator_email_to_email_address') ? ' is-invalid' : '') . '" id="comments_administrator_email_to_email_address" name="comments_administrator_email_to_email_address" maxlength="100" inputmode="email" data-inputmask-alias="email"/>
                                                                    </div>
                                                                    <div class="col-12 md:col-6 lg:col-8 my-3">
                                                                        <label for="comments_administrator_email_subject" class="form-label">' . lang('Subject') . '</label>
                                                                        <input value="' . h($comments_administrator_email_subject) . '" type="text" name="comments_administrator_email_subject" id="comments_administrator_email_subject" class="form-control" maxlength="255"/>
                                                                    </div> 
                                                                    <div class="col-12 my-5' . $comments_administrator_email_conditional_administrators_row_style . '" id="comments_administrator_email_conditional_administrators_row">
                                                                        <div class="form-field">
                                                                            <div class="switch"><input type="checkbox" id="comments_administrator_email_conditional_administrators" name="comments_administrator_email_conditional_administrators" class="" role="switch" value="1"' . $comments_administrator_email_conditional_administrators_checked . ' /></div>
                                                                            <label class="" for="comments_administrator_email_conditional_administrators">' . lang('Also send e-mail to custom form conditional administrators') . '</label>
                                                                        </div>
                                                                    </div>

                                                                </div>
                                                            </div>
                                                            <div class="col-12 my-3 mt-7' . $comments_submitter_email_row_style . '" id="comments_submitter_email_row">
                                                                <h5>' . lang('E-mail custom form submitter when a comment is published') . '</h5>
                                                                <div class="row">
                                                                    <div class="col-12 lg:col-6 my-3">
                                                                        <label for="comments_submitter_email_page_id" class="form-label">' . lang('Page') . '</label>
                                                                        ' . pg_picker_field('page', 'comments_submitter_email_page_id', $comments_submitter_email_page_id) . '
                                                                        <div class="form-text' . (pg_comment_mails_past_access(get_access_control_type($form_values['folder']), $comments_submitter_email_page_id) ? '' : ' d-none') . '" id="comments_submitter_email_reads">' . lang('The sender of the form gets the comment\'s text by e-mail even if they cannot open this page.') . '</div>
                                                                    </div>
                                                                    <div class="col-12 md:col-6 lg:col-8 my-3">
                                                                        <label for="comments_submitter_email_subject" class="form-label">' . lang('Subject') . '</label>
                                                                        <input value="' . h($comments_submitter_email_subject) . '" type="text" name="comments_submitter_email_subject" id="comments_submitter_email_subject" class="form-control" maxlength="255"/>
                                                                    </div> 
                                                                </div> 
                                                            </div> 
                                                            <div class="col-12 my-3 mt-7' . $comments_watcher_email_row_style . '" id="comments_watcher_email_row">
                                                                <h5>' . lang('E-mail watchers when a comment is published') . '</h5>
                                                                <div class="row">
                                                                    <div class="col-12 lg:col-6 my-3">
                                                                        <label for="comments_watcher_email_page_id" class="form-label">' . lang('Page') . '</label>
                                                                        ' . pg_picker_field('page', 'comments_watcher_email_page_id', $comments_watcher_email_page_id) . pg_picker_script() . '
                                                                    </div>
                                                                    <div class="col-12 md:col-6 lg:col-8 my-3">
                                                                        <label for="comments_watcher_email_subject" class="form-label">' . lang('Subject') . '</label>
                                                                        <input value="' . h($comments_watcher_email_subject) . '" type="text" name="comments_watcher_email_subject" id="comments_watcher_email_subject" class="form-control" maxlength="255"/>
                                                                    </div> 
                                                                </div> 
                                                            </div> 
                                                        </div> 
                                                    </div> 
                                                </div> 
                                            </div>
                                        </div>
                                    </div>
                        </div>
                        <div class="col-12 lg:col-4 2xl:col-3 order-2">
                            <!-- 3.3rem keeps the box below the fixed top bar. -->
                            <div class="position-sticky mt-7" style="top:3.3rem;">
                                ' . $output_page_type_selector . '
                                ' . $output_summary_card . '
                            </div>
                        </div>
                        <!-- Sticky on its own column: the row is as tall as the form. -->
                        <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                                <div class="container">
                                    <div class=" btn-group flex-wrap justify-content-center">
                                        <button type="submit" id="create_button" name="submit_save" value="Save" class="btn my-1  btn-solid theme-success "><i class="bi bi-floppy me-3" aria-hidden="true"></i><span class="pg-btn-label" >' . lang(array('string'=>'Save') ) . '</span></button>
                                        ' . $output_delete_button . '
                                    </div>
                                </div>
                            </nav>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    <script>
    // SEO character counters — logic in assets/js/backend.src.js
    ' . pg_page_form_search_text_counters() . '

    // Indexing switch dependencies — logic in assets/js/backend.src.js
    bindPageIndexingSwitches();

    // Page type rows and the comments switch — logic in assets/js/backend.src.js
    bindPageTypePicker();

    // Who reads the comments by e-mail — logic in assets/js/backend.src.js
    bindPageCommentReaders();

    // The old address of a renamed page — logic in assets/js/backend.src.js
    bindPageRenameRedirect();
    </script>
    ' . pg_ai_write_assets() . '
    ' . ($ai_marks_ready ? pg_ai_fields_assets() : '') . '
</main>' .
    output_footer();

    $liveform->remove_form('edit_page');

// else -> process
} else {
    validate_token_field();

    // The page form draws no list: a field posted as one (name[]=x) stopped
    // the save in trim() or escape() with an error page. The save is refused
    // before anything is written.
    $page_lists = pg_request_unexpected_lists($_POST);

    if ($page_lists) {
        $liveform->add_error(lang(array('string' => 'Sorry, the value you entered for {var:1} is not valid.', 'vars' => h(implode(', ', $page_lists)))));
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_page.php?id=' . $id . $pages_filter_query . ((($_POST['send_to'] ?? '') !== '') ? '&send_to=' . urlencode((string) $_POST['send_to']) : ''));
        exit();
    }

    // get current page data
    $query =
        "SELECT
            page_id,
            page_name,
            page_type,
            layout_type,
            page_title,
            page_meta_description,
            seo_analysis_current,
            page_search,
            page_search_keywords,
            page_folder,
            page_style,
            mobile_style_id,
            page_home,
            " . (pg_page_noindex_ready() ? "noindex, nofollow," : "'0' AS noindex, '0' AS nofollow,") . "
            " . (pg_page_seo_extras_ready() ? "canonical_url, noarchive, max_snippet," : "'' AS canonical_url, '0' AS noarchive, NULL AS max_snippet,") . "
            " . (pg_ai_fields_ready('page') ? "ai_fields," : "NULL AS ai_fields,") . "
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
            sitemap
        FROM page
        WHERE page_id = ?";
    $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    $page_id = $row['page_id'];

    // The whole row as it was, for the audit trail of the save or delete below.
    $audit_before = pg_audit_fetch('page', $page_id);
	$current_page_name = $row['page_name'];
    $current_page_type = $row['page_type'];
    $current_layout_type = $row['layout_type'];
    $current_page_title = $row['page_title'];
    $current_page_meta_description = $row['page_meta_description'];
    $current_seo_analysis_current = $row['seo_analysis_current'];
    $current_page_search = $row['page_search'];
    $current_search_keywords = $row['page_search_keywords'];
    $current_page_folder = $row['page_folder'];
    // What messages and the log call the page: its own name in the Recycle Bin.
    $current_shown_name = pg_row_shown_name($current_page_name, $page_id, $current_page_folder, pg_recycle_bin_folder_id());
    // A draft stays in the Drafts folder: the posted folder is the one it
    // goes to when published, compared and checked against that one.
    $page_draft_folder = (int) pg_page_draft_folder_id(false);
    $current_form_folder = pg_page_is_draft($current_page_folder) ? pg_page_draft_publish_folder($page_id) : (int) $current_page_folder;
    $current_page_style = $row['page_style'];
    $current_mobile_style_id = $row['mobile_style_id'];
    $current_sitemap = $row['sitemap'];
    $current_page_home = $row['page_home'];
    $current_noindex = $row['noindex'];
    $current_nofollow = $row['nofollow'];
    $current_ai_fields = $row['ai_fields'];
    $current_page_fields = pg_page_form_page_fields($row, pg_page_seo_extras_ready());
    
    // if page was selected for delete, check if user has access and then delete page
    if (($_POST['submit_delete'] ?? '') == 'Delete') {
        // if the user has a user role and the user does not have access to delete pages, then output error
        if (($user['role'] == '3') && ($user['delete_pages'] == FALSE)) {
            log_activity(lang('access denied because user does not have access to delete pages'), $_SESSION['sessionusername']);
            output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        // With the recycle bin installed the page goes there, the way the file
        // manager deletes it, and keeps everything it had until the bin is
        // emptied. A page already in the bin is deleted for good below.
        require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

        if (pg_recycle_ready()) {
            $recycled = pg_recycle_page($page_id, $user);

            if ($recycled['status'] == 'error') {
                output_error(h($recycled['message']) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
            }

            if ($recycled['status'] == 'binned') {
                log_activity(lang(array('string' => 'page ({var:1}) was moved to the Recycle Bin', 'vars' => $current_page_name)), $_SESSION['sessionusername']);

                $liveform_view_pages = new liveform('view_pages');
                $liveform_view_pages->add_notice(lang('The page was moved to the Recycle Bin.')
                    . ($recycled['home'] ? ' ' . lang('It was the home page: the site has no home page until another page is marked as home.') : ''));

                header('Location: ' . URL_SCHEME . HOSTNAME . $pages_url);
                exit();
            }
        }
        
        // A page with submitted forms, a classic custom form or a designed
        // page's Form widget, is not deleted: the submissions reference it.
        $query = "SELECT id FROM forms WHERE page_id = ?";
        $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');

        // if there are submitted forms for this page, do not delete page and notify user
        if (mysqli_num_rows($result) > 0) {
            $liveform->mark_error('', pg_page_form_submissions_text(pg_folder_holds_binned_row($current_page_folder, pg_recycle_bin_folder_id())));
            
            // forward user to edit page screen
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_page.php?id=' . $_POST['id'] . $pages_filter_query . '&send_to=' . urlencode($_POST['send_to'] ?? ''));
            exit();
        }
        
        // if this page was a search results page type, then remove the keywords from the tag cloud
        if ($current_page_type == 'search results') {
            delete_tag_cloud_keywords_for_search_results_page($_POST['id']);
        }
        
        // delete page
        $query = "DELETE FROM page WHERE page_id = ?";
        $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');

        pg_audit_record('delete', 'page', $page_id, $audit_before);
        // A page deleted from the bin leaves no restore record behind.
        if (function_exists('pg_recycle_forget')) {
            pg_recycle_forget('page', $page_id);
        }
        
        // delete regions
        $query = "DELETE FROM pregion WHERE pregion_page = ?";
        $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
        
        // delete form fields for page
        $query = "DELETE FROM form_fields WHERE page_id = ?";
        $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
        
        // delete form field options for page
        $query = "DELETE FROM form_field_options WHERE page_id = ?";
        $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');

        // Delete target options for page.
        db("DELETE FROM target_options WHERE page_id = '" . escape($_POST['id'] ?? '') . "'");
        
        // if this page is a form list view, delete records from related tables.
        if ($current_page_type == 'form list view') {
            $query = "DELETE FROM form_list_view_filters WHERE page_id = ?";
            $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');

            $query = "DELETE FROM form_list_view_browse_fields WHERE page_id = ?";
            $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
            
            $query = "DELETE FROM form_view_directories_form_list_views_xref WHERE form_list_view_page_id = ?";
            $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
        }
        
        // if this page is a form view directory, delete form_view_directories_form_list_views_xref records
        if ($current_page_type == 'form view directory') {
            $query = "DELETE FROM form_view_directories_form_list_views_xref WHERE form_view_directory_page_id = ?";
            $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
        }
        
        // delete views for this page that the form view directory feature uses
        pg_sfv_delete_views('page_id', $_POST['id']);
        
        // delete calendar_views_calendars_xref records
        $query = "DELETE FROM calendar_views_calendars_xref WHERE page_id = ?";
        $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
        
        // delete calendar_event_views_calendars_xref records
        $query = "DELETE FROM calendar_event_views_calendars_xref WHERE page_id = ?";
        $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
        
        // if page type has a table for properties, delete page type record of properties
        if (check_for_page_type_properties($current_page_type) == true) {
            $page_type_table_name = str_replace(' ', '_', $current_page_type) . '_pages';
            
            $query = "DELETE FROM $page_type_table_name WHERE page_id = '" . escape($_POST['id'] ?? '') . "'";
            $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
        }
        
        // get comment attachments for this page, so they can be deleted
        $query = 
            "SELECT
                comments.id as comment_id,
                files.id,
                files.name
            FROM comments
            LEFT JOIN files ON comments.file_id = files.id
            WHERE
                (comments.page_id = ?)
                AND (files.id IS NOT NULL)";
        $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
        
        $attachments = array();
        
        // loop through the attachments in order to add them to array
        while ($row = mysqli_fetch_assoc($result)) {
            $attachments[] = $row;
        }
        
        // loop through the attachments so they can be deleted
        foreach ($attachments as $attachment) {
            // check if the file attachment is used by another comment (multiple comments can share the same file attachment when pages are duplicated)
            $query = "SELECT id FROM comments WHERE (file_id = ?) AND (id != ?)";
            $result = db_q($query, array((string) $attachment['id'], (string) $attachment['comment_id'])) or output_error('Query failed.');
            
            // if the file attachment is not used by another comment, then delete the file
            if (mysqli_num_rows($result) == 0) {
                // delete file from database
                $query = "DELETE FROM files WHERE id = ?";
                $result = db_q($query, array((string) $attachment['id'])) or output_error('Query failed.');
                
                // delete file on file system
                @unlink(FILE_DIRECTORY_PATH . '/' . $attachment['name']);
                pg_image_derivative_forget(array($attachment['id']));
                
                // log that the file was deleted
                log_activity(lang(array('string'=>'file attachment ({var:1}) for a comment was deleted because the page ({var:2}) was deleted','vars'=>array($attachment['name'],$current_shown_name))), $_SESSION['sessionusername']);
            }
        }
        
        // delete the panel notifications of the page's comments, then the comments
        pg_comment_delete_page_notifications($_POST['id'] ?? 0);

        // delete the likes of the page's comments, then the comments
        pg_comment_likes_forget_comments("page_id = ?", array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
        $query = "DELETE FROM comments WHERE page_id = ?";
        $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
        
        // delete submitted_form_info for page
        $query = "DELETE FROM submitted_form_info WHERE page_id = ?";
        $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
        
        // delete allow new comments data for this page
        $query = "DELETE FROM allow_new_comments_for_items WHERE page_id = ?";
        $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
        
        // delete stored SEO structure findings for this page.
        // Guarded on the table existing, because a page can be deleted on an
        // installation that has not run the upgrade that creates it.
        if (pg_schema_has('seo_issue')) {
            db("DELETE FROM seo_issue WHERE (entity_type = 'page') AND (entity_id = '" . (int) ($_POST['id'] ?? 0) . "')");
        }

        // Both directions of the link graph: the rows this page produced and
        // the rows naming it as a destination. Leaving the latter would make
        // pages that linked here look connected to something that is gone.
        if (pg_schema_has('seo_link')) {
            db("DELETE FROM seo_link WHERE (from_type = 'page') AND (from_id = '" . (int) ($_POST['id'] ?? 0) . "')");
            db("DELETE FROM seo_link WHERE (to_type = 'page') AND (to_id = '" . (int) ($_POST['id'] ?? 0) . "')");
        }

        // delete watchers for this page
        $query = "DELETE FROM watchers WHERE page_id = ?";
        $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
        
        // remove this page's keywords from the tag cloud
        update_tag_cloud_keywords_for_page($_POST['id'], 0, '', $current_page_search, $current_search_keywords);

        // Check if this page has short links, in order to determine if we need to delete them.
        $query =
            "SELECT COUNT(*)
            FROM short_links
            WHERE
                (destination_type = 'page')
                AND (page_id = ?)";
        $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
        $row = mysqli_fetch_row($result);

        // If a short link exists, then delete them.
        if ($row[0] != 0) {
            $query =
                "DELETE FROM short_links
                WHERE
                    (destination_type = 'page')
                    AND (page_id = ?)";
            $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
        }

        db("DELETE FROM preview_styles WHERE page_id = '" . escape($_POST['id'] ?? '') . "'");

        // If a layout file exists, then delete it.
        if (file_exists(LAYOUT_DIRECTORY_PATH . '/' . $page_id . '.php')) {
            unlink(LAYOUT_DIRECTORY_PATH . '/' . $page_id . '.php');
        }
        
        log_activity(lang(array('string'=>'page ({var:1}) was deleted','vars'=>$current_shown_name)), $_SESSION['sessionusername']);
        
        // add notice
        $liveform_view_pages = new liveform('view_pages');
        $liveform_view_pages->add_notice(lang('The page has been deleted.'));
        
        // forward user to view pages
        header('Location: ' . URL_SCHEME . HOSTNAME . $pages_url);
        exit();
        
    // else page was edited, not deleted
    } else {
        // A field nobody changed on this screen keeps what is stored now: a
        // colleague may have moved the page to a private folder, taken it out
        // of the searches or made another page the home page since the screen
        // opened. Everything below reads the folder and the switches from
        // $_POST, so they are set there.
        $folder_unmoved = pg_page_form_unmoved($_POST, 'folder');

        // The settings go together with the type they belong to: a page that
        // took another type since the screen opened keeps that type with the
        // settings it has now, and nothing posted for the old one is written.
        $type_moved = pg_page_form_type_moved($_POST, $current_page_type);
        $current_type_fields = array();

        if (!$type_moved && pg_page_form_unmoved($_POST, 'type') && check_for_page_type_properties($current_page_type)) {
            $current_type_fields = pg_page_form_type_stored_fields($current_page_type, $page_id, get_page_type_properties($page_id, $current_page_type) ?: array());
            $_POST = pg_page_form_keep_groups($_POST, pg_page_form_type_groups($current_page_type, $page_id, $user));
        }

        $posted_texts = array('page_title' => $_POST['title'] ?? '', 'page_meta_description' => $_POST['meta_description'] ?? '');

        $_POST = pg_page_form_keep_unmoved($_POST, array(
            'name' => $current_shown_name,
            'folder' => $current_form_folder,
            'search' => $current_page_search,
            'sitemap' => $current_sitemap,
            'home' => ($current_page_home == 'yes') ? 'yes' : '0',
            'style' => $current_page_style,
            'mobile_style_id' => $current_mobile_style_id,
            'noindex' => $current_noindex,
            'nofollow' => $current_nofollow,
            'type' => $current_page_type,
            'layout_type' => $current_layout_type,
        ) + $current_page_fields + $current_type_fields);

        $kept_texts = array_keys(array_diff_assoc($posted_texts, array('page_title' => $_POST['title'] ?? '', 'page_meta_description' => $_POST['meta_description'] ?? '')));

        $name = trim($_POST['name']);
        
        // If the page name field is blank.
        if ($name == '') {
            $liveform->add_fields_to_session();
            $liveform->mark_error('name', lang('The page must have a name. Please type in a name for the page.'));
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_page.php?id=' . $_POST['id'] . $pages_filter_query . '&send_to=' . urlencode($_POST['send_to'] ?? ''));
            exit();
        }

        // The canonical address and the snippet length are checked before
        // anything is written (pg_page_canonical_url_check(),
        // pg_page_max_snippet_check()). A refused value goes back to the form
        // as typed. The three are written only when the form carried them.
        $seo_extras_sent = pg_page_seo_extras_ready() && (($_POST['seo_extras'] ?? '') == 1);
        $canonical_check = array('ok' => true, 'value' => '', 'error' => '');
        $max_snippet_check = array('ok' => true, 'value' => null, 'error' => '');

        if ($seo_extras_sent) {
            $canonical_raw = (isset($_POST['canonical_url']) && is_string($_POST['canonical_url'])) ? $_POST['canonical_url'] : '';
            $max_snippet_raw = $_POST['max_snippet'] ?? '';

            $canonical_check = pg_page_canonical_url_check($canonical_raw);
            $max_snippet_check = pg_page_max_snippet_check($max_snippet_raw);

            // Everything typed comes back; the refused value as a string.
            if (!$canonical_check['ok'] || !$max_snippet_check['ok']) {
                $liveform->add_fields_to_session();
            }

            if (!$canonical_check['ok']) {
                $liveform->mark_error('canonical_url', pg_page_canonical_url_message($canonical_check['error'], h($current_shown_name)));
                $liveform->assign_field_value('canonical_url', trim($canonical_raw));
            }

            if (!$max_snippet_check['ok']) {
                $liveform->mark_error('max_snippet', pg_page_max_snippet_message(h($current_shown_name)));
                $liveform->assign_field_value('max_snippet', is_string($max_snippet_raw) ? trim($max_snippet_raw) : '');
            }

            if (!$canonical_check['ok'] || !$max_snippet_check['ok']) {
                header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_page.php?id=' . (int) $page_id . $pages_filter_query . '&send_to=' . urlencode((string) ($_POST['send_to'] ?? '')));
                exit();
            }
        }
        
        // The gate at the top of the file covers the folder the page is in
        // now; moving the page needs edit rights to the destination as well,
        // the same check add_page.php makes for a new page.
        if (
            ((int) $current_form_folder != (int) ($_POST['folder'] ?? 0))
            && (check_edit_access($_POST['folder'] ?? '') == false)
        ) {
            log_activity(lang('access denied because user does not have access to modify folder'), $_SESSION['sessionusername']);
            output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        // Whether this user may set a page to the given type: roles above
        // basic user may set any type, a basic user needs the matching flag.
        // add_page.php applies the same list to a new page.
        $user_can_set_page_type = function ($page_type) use ($user) {
            return pg_page_type_user_may_set($user, $page_type);
        };

        // A type the software does not know would not fit the page_type
        // column, so the page keeps its current type instead. The value is
        // read from $_POST in every step below, so it is corrected there.
        $_POST['type'] = pg_page_type_posted($_POST['type'] ?? null, $current_page_type);

        $form_url = URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_page.php?id=' . (int) $_POST['id'] . $pages_filter_query . '&send_to=' . urlencode((string) ($_POST['send_to'] ?? ''));

        // A folder that is not there, or a move into the Workspace folder or
        // the Recycle Bin, would leave the page where nobody sees it.
        // A draft's empty Folder left empty is no choice: the page's other
        // fields are saved, and it stays a draft until one is chosen.
        if (((int) $current_form_folder !== 0) || ((int) ($_POST['folder'] ?? 0) !== 0)) {
            pg_page_form_refuse($liveform, pg_page_form_folder_errors($_POST['folder'] ?? '', (int) $current_form_folder), $form_url);
        }

        // A page in the Recycle Bin takes no other name either: a restore
        // gives it its own back.
        $page_binned = pg_folder_holds_binned_row($current_page_folder, pg_recycle_bin_folder_id());

        if (pg_binned_row_renamed($name, $current_page_name, $page_id, $current_page_folder, pg_recycle_bin_folder_id())) {
            pg_page_form_refuse($liveform, array('name' => pg_page_form_binned_name_text()), $form_url);
        }

        // A style deleted while the form was open, or one the pickers do not
        // offer; the stored ones are kept as they are.
        if ($user['role'] < 3) {
            pg_page_form_refuse($liveform, pg_page_form_style_errors($_POST, (int) $current_page_style, (int) $current_mobile_style_id), $form_url);
        }

        $clean_name = pg_page_form_clean_name($name, $_POST['type']);
        pg_page_form_refuse($liveform, array_filter(array('name' => $clean_name['error'])), $form_url);
        // In the bin the page keeps the parked name it is stored under.
        $name = $page_binned ? $current_page_name : $clean_name['name'];

        if (check_name_availability(array('name' => $name, 'ignore_item_id' => $_POST['id'], 'ignore_item_type' => 'page', 'ignore_redirects_to_page' => $_POST['id'])) == false) {
            $liveform->add_fields_to_session();
            $liveform->mark_error('name', pg_page_form_name_taken_error($name));
            header('Location: ' . $form_url);
            exit();
        }
        
        // The save writes the page type and its properties only when the
        // user may set the current page type, and the type the page is being
        // changed to as well. The second test is what keeps a basic user from
        // turning a standard page into a type they were never given.
        $may_save_page_type = !$type_moved
            && $user_can_set_page_type($current_page_type)
            && (($_POST['type'] == $current_page_type) || $user_can_set_page_type($_POST['type']));

        // A form name another page holds, or settings the form cannot run
        // with. The settings are checked only when this save writes them: a
        // user who may not set the type is not shown these fields, posts none
        // of them, and keeps the stored ones.
        if (($_POST['type'] == 'custom form') && !$type_moved) {
            pg_page_form_refuse($liveform, pg_page_type_custom_form_errors((int) $_POST['id'], $may_save_page_type), $form_url);
        }

        // A number box out of its range would be cut by its column without a
        // word; read only when this save writes the type's fields.
        if ($may_save_page_type) {
            pg_page_form_refuse($liveform, pg_page_form_number_errors($_POST['type'], $_POST) + pg_whatsapp_form_errors($_POST['type'], (int) $_POST['id'], $_POST) + pg_support_form_errors($_POST['type'], (int) $_POST['id'], $_POST), $form_url);
        }

        // The comments moderator is one address, checked while comments are
        // on (the box is hidden otherwise).
        if (isset($_POST['comments_administrator_email_to_email_address'])) {
            $_POST['comments_administrator_email_to_email_address'] = pg_email_one_spelling($_POST['comments_administrator_email_to_email_address']);
        }

        if (($_POST['comments'] ?? '') == '1') {
            pg_page_form_refuse($liveform, pg_email_field_errors(array('comments_administrator_email_to_email_address' => $_POST['comments_administrator_email_to_email_address'] ?? '')), $form_url);
        }
        
        // if user is above a user role, then deal with home page checkbox
        if ($user['role'] < 3) {
            $home_value = pg_page_home_value($_POST['home'] ?? '');
            $sql_home_page = " page_home = '" . $home_value . "',";
            
        // else this user does not have access to change the home page property
        } else {
            $home_value = '';
            $sql_home_page = '';
        }

        // Assume that pretty URLs were disabled previously for this page, until we find out otherwise.
        // We use this in order to determine later if we need to update address names for submitted forms.
        $pretty_urls_old = false;

        // If this is a custom form, then get previous pretty URL status.
        if ($current_page_type == 'custom form') {
            $pretty_urls_old = check_if_pretty_urls_are_enabled($_POST['id']);
        }
        
        // Set when the save went on without a part it refused (the type
        // change, a contact group or private folder): the message is shown
        // on this screen, not left for its next visit.
        $save_refused_part = false;

        if ($may_save_page_type) {
            // assume that we can update the page type until we find out otherwise
            $update_page_type = true;
            
            // if the submitted page type is different from the current page type and this page is a custom form,
            // we need to check if there are submitted forms for this page,
            // because software will not allow the page type for this page to be changed if there are submitted forms for this page
            if (($current_page_type != $_POST['type']) && ($current_page_type == 'custom form')) {
                $query = "SELECT id FROM forms WHERE page_id = ?";
                $result = db_q($query, array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');

                if (mysqli_num_rows($result) > 0) {
                    $update_page_type = false;
                    $save_refused_part = true;
                    $liveform->mark_error('', lang('The page type for this page could not be changed because there are submitted forms for this page.  All submitted forms for this page must be deleted before the page type for this page is allowed to be changed.'));
                }
            }
            
            // The current form flags are only looked up inside the matching
            // page type case below, but the form designer redirect test reads
            // them for every page type.
            $current_shipping_address_and_arrival_form = '';
            $current_billing_information_form = '';

            // if we can update the page type, then update page type and tag cloud table if needed
            if ($update_page_type == true) {
                // if the page type was changed and the original page type was a search results page type, then remove the keywords for the products and product groups if there are any to remove
                if (($current_page_type != $_POST['type']) && ($current_page_type == 'search results')) {
                    delete_tag_cloud_keywords_for_search_results_page($_POST['id']);
                }
                
                $checked = pg_page_type_properties_for_save($_POST['type'], $_POST['id'], $user);
                $properties = $checked['properties'];

                foreach ($checked['errors'] as $checked_error) {
                    $save_refused_part = true;
                    $liveform->mark_error('', $checked_error);
                }

                $old_properties = array('shipping_form' => $checked['before']['shipping_form'], 'form' => $checked['before']['form']);
                $current_shipping_address_and_arrival_form = $checked['before']['shipping_address_and_arrival_form'];
                $current_billing_information_form = $checked['before']['billing_information_form'];

                pg_page_form_save_type_links($_POST['type'], $_POST['id'], $user, $properties);
                
                // A changed type drops the rows the old type kept: its
                // options, calendars, filters and form list links.
                pg_page_type_change_drop($current_page_type, $_POST['type'], (int) $_POST['id']) or output_error('Query failed.');
                
                // if new page type has a table for properties, create record in page type table
                if (check_for_page_type_properties($_POST['type']) == true) {
                    create_or_update_page_type_record($_POST['type'], $properties);

                    // Translate on save: a form's title, button and messages go to the engine.
                    if (($_POST['type'] == 'custom form') && function_exists('pg_tr_owner_auto_saved')) {
                        pg_tr_owner_auto_saved('form', (int) $_POST['id'], (int) $user['id']);
                    }
                }
                
                // A layout edited for the old type is not drawn for the new one.
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');
                $sql_page_type = " page_type = '" . escape($_POST['type'] ?? '') . "',"
                    . pg_layout_type_change_sql($current_page_type, $_POST['type'] ?? '');
                
            // else we cannot update the page type, so don't allow page type to be updated
            } else {
                $sql_page_type = '';
            }
            
        // else this user does not have access to change the page type property
        } else {
            $sql_page_type = '';
        }

        // A user allowed to change the page type sets the layout type too
        // (pg_page_type_pane_layout_type(): a type with a layout, either value
        // for an administrator or designer, back to system for anybody else);
        // otherwise, or for a value that is no layout type, it stays as stored.
        $layout_type = $sql_page_type
            ? pg_page_type_pane_layout_type($_POST['type'], $_POST['layout_type'] ?? null, (string) $current_layout_type, USER_ROLE)
            : $current_layout_type;
        
        // call the function that is responsible for updating the tag cloud table for pages
        update_tag_cloud_keywords_for_page($_POST['id'], $_POST['search'] ?? '', $_POST['search_keywords'] ?? '', $current_page_search, $current_search_keywords);
        
        $sql_style_fields = "";

        // if user role is Administrator, Designer, or Manager, then allow user to change desktop style and mobile style for page
        if ($user['role'] < 3) {
            $sql_style_fields =
                "page_style = '" . (int) ($_POST['style'] ?? 0) . "',
                mobile_style_id = '" . (int) ($_POST['mobile_style_id'] ?? 0) . "',";
        }

        // if sitemap was enabled and the selected page type is a valid page type for the sitemap,
        // then include this page in the sitemap
        if ((($_POST['sitemap'] ?? 0) == 1) && pg_page_form_sitemap_type($_POST['type'])) {
            $sitemap = 1;
            
        // else sitemap was disabled or the selected page type is not a valid page type for the sitemap,
        // so do not include this page in the sitemap
        } else {
            $sitemap = 0;
        }
        
        $index_flags = pg_page_form_index_flags($sitemap, $_POST);
        $sitemap = $index_flags['sitemap'];
        $sql_noindex = pg_page_form_noindex_sql($index_flags, pg_page_noindex_ready());
        $sql_noindex = $sql_noindex['set'];

        $sql_seo_extras = "";

        if ($seo_extras_sent) {
            $sql_seo_extras =
                "canonical_url = '" . e($canonical_check['value']) . "',
                noarchive = '" . ((($_POST['noarchive'] ?? '') == 1) ? 1 : 0) . "',
                max_snippet = " . (($max_snippet_check['value'] === null) ? "NULL" : "'" . (int) $max_snippet_check['value'] . "'") . ",";
        }

        $sql_seo_analysis_current = "";

        // If the seo analysis is current and any field the SEO score reads
        // has changed, then prepare to clear the current status. Beyond the
        // title and description: the promoted keywords feed the site search
        // check, the name feeds the URL check, and the folder, search and
        // sitemap switches decide which checks apply to the page at all.
        if (
            ($current_seo_analysis_current == 1)
            && (
                ($current_page_title != $_POST['title'])
                || ($current_page_meta_description != $_POST['meta_description'])
                || ($current_search_keywords != ($_POST['search_keywords'] ?? ''))
                || ($current_page_name != $name)
                || ((int) $current_form_folder != (int) ($_POST['folder'] ?? 0))
                || ((int) $current_page_search != (int) ($_POST['search'] ?? 0))
                || ((int) $current_sitemap != (int) $sitemap)
            )
        ) {
            $sql_seo_analysis_current = "seo_analysis_current = '0',";
        }

        // Which of the two texts is an accepted "Write with AI" draft as it
        // was used: the columns the screen posts, each marked on the text
        // saved now; without a list, the stored marks whose text this save
        // leaves as it was. An edited or emptied text loses its mark
        // (pg_ai_fields_after_save()).
        $sql_ai_fields = "";

        if (pg_ai_fields_ready('page')) {
            $current_ai_marks = pg_ai_fields_marked('page', $current_ai_fields, array('page_title' => $current_page_title, 'page_meta_description' => $current_page_meta_description));
            $ai_fields = pg_ai_fields_after_save('page', pg_page_form_kept_ai_fields($_POST['ai_fields'] ?? null, $current_ai_marks, $kept_texts), $current_ai_fields, array(
                'page_title' => $_POST['title'] ?? '',
                'page_meta_description' => $_POST['meta_description'] ?? '',
            ));

            $sql_ai_fields = "ai_fields = " . (($ai_fields === null) ? "NULL" : "'" . e($ai_fields) . "'") . ",";
        }

        $folder_write = pg_page_form_folder_write($_POST['folder'] ?? '', (int) $current_page_folder, $page_draft_folder);

        // A draft or a page in the recycle bin cannot be the home page: the
        // site root would send visitors to the sign-in page or find no home
        // page at all. The page is saved without the flag and the home page
        // stays where it was.
        $home_refused = '';

        if (($home_value === 'yes') && !pg_page_home_claimable($folder_write['page_folder'], pg_page_home_off_site_folder_ids())) {
            $home_value = 'no';
            $sql_home_page = " page_home = 'no',";
            $home_refused = pg_page_is_draft($folder_write['page_folder'])
                ? lang('Publish this draft before marking it as the home page: a draft cannot be the home page.')
                : lang('Move this page out of the Recycle Bin before marking it as the home page.');
        }

        // update page
        $query =
            "UPDATE page
            SET
                page_name = '" . escape($name) . "',
                page_folder = '" . (int) $folder_write['page_folder'] . "',
                $sql_page_type
                layout_type = '" . e($layout_type) . "',
                $sql_home_page
                page_search = '" . escape($_POST['search'] ?? '') . "',
                page_search_keywords = '" . escape($_POST['search_keywords'] ?? '') . "',
                page_timestamp = UNIX_TIMESTAMP(),
                page_user = '" . $user['id'] . "',
                $sql_style_fields
                page_title = '" . escape($_POST['title'] ?? '') . "',
                page_meta_description = '" . escape($_POST['meta_description'] ?? '') . "',
                sitemap = '" . $sitemap . "',
                $sql_noindex
                $sql_seo_extras
                $sql_ai_fields
                $sql_seo_analysis_current
                comments = '" . escape($_POST['comments'] ?? '') . "',
                comments_label = '" . e($_POST['comments_label'] ?? '') . "',
                comments_message = '" . e($_POST['comments_message'] ?? '') . "',
                comments_rating = '" . escape($_POST['comments_rating'] ?? '') . "',
                comments_allow_new_comments = '" . escape($_POST['comments_allow_new_comments'] ?? '') . "',
                comments_disallow_new_comment_message = '" . escape($_POST['comments_disallow_new_comment_message'] ?? '') . "',
                comments_automatic_publish = '" . escape($_POST['comments_automatic_publish'] ?? '') . "',
                comments_allow_user_to_select_name = '" . escape($_POST['comments_allow_user_to_select_name'] ?? '') . "',
                comments_require_login_to_comment = '" . escape($_POST['comments_require_login_to_comment'] ?? '') . "',
                comments_allow_file_attachments = '" . escape($_POST['comments_allow_file_attachments'] ?? '') . "',
                comments_show_submitted_date_and_time = '" . escape($_POST['comments_show_submitted_date_and_time'] ?? '') . "',
                comments_administrator_email_to_email_address = '" . escape($_POST['comments_administrator_email_to_email_address'] ?? '') . "',
                comments_administrator_email_subject = '" . escape($_POST['comments_administrator_email_subject'] ?? '') . "',
                comments_administrator_email_conditional_administrators = '" . escape($_POST['comments_administrator_email_conditional_administrators'] ?? '') . "',
                comments_submitter_email_page_id = '" . escape($_POST['comments_submitter_email_page_id'] ?? '') . "',
                comments_submitter_email_subject = '" . escape($_POST['comments_submitter_email_subject'] ?? '') . "',
                comments_watcher_email_page_id = '" . escape($_POST['comments_watcher_email_page_id'] ?? '') . "',
                comments_watcher_email_subject = '" . escape($_POST['comments_watcher_email_subject'] ?? '') . "',
                comments_watchers_managed_by_submitter = '" . escape($_POST['comments_watchers_managed_by_submitter'] ?? '') . "'
            WHERE page_id = '" . escape($_POST['id'] ?? '') . "'";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

        // A draft's Folder is where Publish puts it; a draft moved into the
        // Drafts folder by hand has no row yet. An untouched Folder leaves the
        // row as it is, also while the folder it names is gone and the screen
        // shows the root folder or none in its place.
        if ((int) $folder_write['draft_folder'] > 0) {
            db("INSERT INTO page_drafts (page_id, folder_id, drafted_at, drafted_by)
                VALUES ('" . (int) $page_id . "', '" . (int) $folder_write['draft_folder'] . "', UNIX_TIMESTAMP(), '" . (int) $user['id'] . "')
                ON DUPLICATE KEY UPDATE folder_id = " . ($folder_unmoved ? 'folder_id' : 'VALUES(folder_id)'));
        }

        // A new name is a new address: a redirect of the page's own that held
        // the name goes, and the old name sends visitors here when a manager
        // left the box under the name on.
        // What became of the old address is said on the next screen
        // (pg_page_rename_notice()).
        $renamed_said = array('notes' => array(), 'warnings' => array());

        if ((string) $name !== (string) $current_page_name) {
            $renamed_said = pg_short_link_page_renamed_messages(pg_short_link_page_renamed($page_id, $current_page_name, $name,
                ($user['role'] < 3) && (($_POST['name_redirect'] ?? '') == 1), $user['id'], $current_page_folder), PATH);
        }

        // The site has one home page: a page saved as the home page takes the
        // flag from every other page, and the next screen names them.
        if ($home_refused !== '') {
            $renamed_said['warnings'] = array_merge((array) ($renamed_said['warnings'] ?? array()), array($home_refused));
        }

        if ($home_value === 'yes') {
            $no_longer_home = pg_page_home_claim($page_id);

            if ($no_longer_home) {
                $renamed_said['notes'] = array_merge((array) ($renamed_said['notes'] ?? array()), array(
                    lang(array('string' => 'No longer the home page: {var:1}', 'vars' => array(implode(', ', $no_longer_home)))),
                ));
            }
        }

        // If this page is a custom form, and pretty URLs were disabled before this update,
        // and now they are enabled, then update address names for submitted forms for pretty URLs feature.
        if (
            ($_POST['type'] == 'custom form')
            && ($pretty_urls_old == false)
            && (check_if_pretty_urls_are_enabled($_POST['id']) == true)
        ) {
            update_multiple_submitted_form_address_names($_POST['id']);
        }
        
        // Score the page now rather than leaving it for a list visit or the
        // nightly job. Every field the meta half reads was just written by the
        // UPDATE above, and the operator is one click away from the card that
        // shows the number - a card that would otherwise still be showing the
        // score of what they just replaced.
        //
        // The markup half is not run here: nothing on this screen changes it.
        // Content is saved by save_region_content.php, which runs it there.
        if (pg_seo_schema_ready()) {
            pg_seo_recalculate('page', array((int) $page_id));
        }

        log_activity(lang(array('string' => '{var:1} ({var:2}) was modified', 'vars' => array(lang('page'), $page_binned ? $current_shown_name : $name))), $_SESSION['sessionusername']);

        pg_audit_record('update', 'page', $page_id, $audit_before);

        // As the same settings saved through the API or in the Workspace.
        pg_announce('page.updated', array('id' => (int) $page_id, 'name' => (string) ($page_binned ? $current_shown_name : $name)));

        $send_to = $_POST['send_to'] ?? '';
        
        // If there is not a send to value
        if ((isset($send_to) == FALSE) || ($send_to == '')) {
                $send_to = PATH . $name;
        }
        
        // If the page name has changed, or if the page type has been changed
        // from a page type that does not require from=control_panel to one that does
        // then update the send_to, so that it will work
        if (
            ($name != $current_page_name)
            ||
            (
                (check_if_page_type_requires_from_control_panel($current_page_type) == false)
                && (check_if_page_type_requires_from_control_panel($_POST['type']) == true)
            )
        ) {
            $query_string_from = '';

            if (check_if_page_type_requires_from_control_panel($_POST['type']) == true) {
                $query_string_from = '?from=control_panel';
            }
            
            $send_to = PATH . encode_url_path($name) . $query_string_from;
        }
        
        // A form this save switched on is set up in the form designer next.
        $form_type = pg_page_form_designer_redirect($_POST['type'], $_POST, array(
            'type' => $current_page_type,
            'shipping_address_and_arrival_form' => $current_shipping_address_and_arrival_form ?? '',
            'billing_information_form' => $current_billing_information_form ?? '',
            'shipping_form' => $old_properties['shipping_form'] ?? '',
            'form' => $old_properties['form'] ?? '',
        ));

        if ($form_type !== false) {
            $location = URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_fields.php?page_id=' . $_POST['id'] . $form_type . '&send_to=' . urlencode($send_to);

        // else we don't need to forward the user to the form designer so forward the user to the page
        } else {
            $location = URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to);
        }

        if ($save_refused_part) {
            $location = URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_page.php?id=' . (int) $_POST['id'] . $pages_filter_query . '&send_to=' . urlencode($send_to);
        }

        // A site page shows no panel notice, so a save with something to
        // say about the old address comes back to this screen; its back
        // arrow still leads where the save was going.
        $rename_notice = pg_page_rename_notice($renamed_said, $location,
            URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_page.php?id=' . (int) $_POST['id'] . $pages_filter_query . '&send_to=' . urlencode($send_to));

        if ($rename_notice['form'] !== '') {
            $liveform_next = new liveform($rename_notice['form']);

            foreach ($rename_notice['notes'] as $note) {
                $liveform_next->add_notice($note);
            }

            foreach ($rename_notice['warnings'] as $warning) {
                $liveform_next->add_warning($warning);
            }
        }

        header('Location: ' . $rename_notice['location']);
    }
}