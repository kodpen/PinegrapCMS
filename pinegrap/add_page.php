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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_type_pane.php');

$liveform_add_page = new liveform('add_page');

$user = validate_user();
validate_area_access($user, 'user');

// if the user has a user role and has create pages turned off, then output error
if (($user['role'] == '3') && ($user['create_pages'] == FALSE)) {
    log_activity(lang("access denied because user does not have access to create pages"), $_SESSION['sessionusername']);
    output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

if (!$_POST) {
    // A refused save comes back with what was typed; otherwise the form opens
    // with the defaults of a new page.
    $posted = pg_page_form_posted($liveform_add_page);
    $noindex_ready = pg_page_noindex_ready();
    $seo_extras_ready = pg_page_seo_extras_ready();

    $form_check_boxes = $noindex_ready ? array('sitemap', 'noindex', 'nofollow') : array('sitemap');

    if ($seo_extras_ready) {
        $form_check_boxes[] = 'noarchive';
    }

    $form_values = pg_page_form_redraw_fields(
        array(
            'folder' => '',
            'style' => '',
            'mobile_style_id' => '',
            'layout_type' => 'system',
            'title' => '',
            'meta_description' => '',
            'sitemap' => '1',
            'noindex' => '0',
            'nofollow' => '0',
            'canonical_url' => '',
            'noarchive' => '0',
            'max_snippet' => '',
        ),
        $posted,
        $form_check_boxes);

    // if user role is Administrator, Designer, or Manager, then allow user to select style and mobile style for page
    if ($user['role'] < 3) {
        $output_style = '<select class="form-control" id="style" name="style">' . select_style($form_values['style']) . '</select>';
        $output_mobile_style = '<select class="form-control" id="mobile_style_id" name="mobile_style_id">' . get_mobile_style_options($form_values['mobile_style_id']) . '</select>';

    // else user has a user role
    } else {
        $output_style = lang('Default') . ' (' . lang('inherit') . ')';
        $output_mobile_style = lang('Default') . ' (' . lang('inherit') . ')';
    }

    // The folder the File Manager's New Page was pressed in, when the user may
    // put a page there; otherwise a new page has no preselected folder.
    $page_folder = $form_values['folder'];
    $asked_folder = is_scalar($_GET['folder'] ?? null) ? (int) $_GET['folder'] : 0;

    if (($page_folder === '') && ($asked_folder > 0) && pg_folder_edit_access($asked_folder, $user['id'], $user['role']) && !pg_page_folder_in_workspace($asked_folder)) {
        $page_folder = $asked_folder;
    }

    // Search engine indexing. The block is only built where the columns behind
    // it exist: a switch that saves nothing is worse than no switch at all.
    // A new page starts open to search engines, so both switches start off and
    // nofollow starts unavailable, the way the master switch leaves it.
    $output_noindex_rows = '';

    if ($noindex_ready == TRUE) {
        $noindex_checked = ($form_values['noindex'] == 1) ? ' checked="checked"' : '';
        $nofollow_checked = ($form_values['nofollow'] == 1) ? ' checked="checked"' : '';
        $nofollow_disabled = ($form_values['noindex'] == 1) ? '' : ' disabled="disabled"';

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
    // noindex (includes/fn/seo.php), where the columns exist, as Edit Page
    // offers them. A refused value comes back as typed, with the reason above
    // the form; the hidden field tells the save that this form carried the
    // three.
    $output_seo_extra_rows = '';

    if ($seo_extras_ready == TRUE) {
        $canonical_invalid = $liveform_add_page->check_field_error('canonical_url') ? ' is-invalid' : '';
        $max_snippet_invalid = $liveform_add_page->check_field_error('max_snippet') ? ' is-invalid' : '';
        $noarchive_checked = ($form_values['noarchive'] == 1) ? ' checked="checked"' : '';

        $output_seo_extra_rows =
            '<div class="col-12 mt-1 mb-3" id="canonical_url_row">
                <input type="hidden" name="seo_extras" value="1">
                <label for="canonical_url" class="form-label">' . lang('Canonical Address') . '</label>
                <input type="text" value="' . h((string) $form_values['canonical_url']) . '" name="canonical_url" id="canonical_url" class="form-control' . $canonical_invalid . '" maxlength="2000" placeholder="https://" autocomplete="off" spellcheck="false">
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
                <input type="number" value="' . h((string) $form_values['max_snippet']) . '" name="max_snippet" id="max_snippet" class="form-control' . $max_snippet_invalid . '" min="-1" max="' . pg_page_max_snippet_limit() . '" step="1">
                ' . pg_page_form_seo_help('max_snippet', lang('How much text a search result may quote; empty lets the search engine decide.'), lang('The most characters of text a search result may quote from the page. Leave empty to let the search engine decide; -1 is no limit, 0 is no text snippet.'), '') . '
            </div>';
    }

    // A new page opens on the standard type; the other types' rows are
    // printed hidden with the defaults of a new page and shown by the type
    // picker. A refused save opens on the type chosen, with its settings; a
    // link may ask for a type (preset_type), as the designer's Create New Form.
    $form_page_type = pg_page_form_redraw_type(array('type' => $_GET['preset_type'] ?? ''), 'standard', $user);
    $form_page_type = pg_page_form_redraw_type($posted, $form_page_type, $user);
    $form_layout_type = ($form_values['layout_type'] == 'custom') ? 'custom' : 'system';
    $page_type_fields = pg_page_form_type_fields(
        $form_page_type,
        $form_layout_type,
        pg_page_form_redraw_type_properties(pg_page_form_new_page_properties(), $form_page_type, $posted),
        $user,
        0,
        true);
    $output_wysiwyg_editor_code = $page_type_fields['wysiwyg'];

    echo
    pg_page_shell(
        array(
            'title'=> lang('Create Page'),
            'extra classes'=>'page pg-measure-edit',
            'icon'=>'page',
            'heading'=>lang('Create Page'),
            'heading_description' => lang('Create a new page, place it in a folder, and add any built-in features.'),
            // Back where the operator came from, when the link said where.
            'cancel'=>array('enable'=>'true','url'=>pg_send_to_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_pages.php')),
            'breadcrumb' => array(
                array('label' => lang('Pages'), 'url' => pg_send_to_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_pages.php')),
                array('label' => lang('Create Page')),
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
                ' . $liveform_add_page->output_errors() . '
                ' . $liveform_add_page->output_notices() . '
                
                <form name="form" action="add_page.php" method="post">
                    ' . get_token_field() . '
                    <input type="hidden" name="send_to" value="' . h(pg_send_to_url('')) . '" />
                    <div class="row">
                        <!-- Form column first in the source; below lg the type choice is drawn above it. -->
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
                                                        ' . $liveform_add_page->output_field(array('type'=>'text','id'=>'name','name'=>'name','placeholder'=>lang('Page Name'),'maxlength'=>'100', 'class'=>'form-control ', 'required'=>'required', 'aria-describedby'=>'name_hint')) . '
                                                    </div>
                                                    <div class="form-text" id="name_hint">' . lang('This option determines the url address of the page.') . ' <code>' . h(URL_SCHEME . HOSTNAME . OUTPUT_PATH . '{' . lang('Page Name') . '}') . '</code></div>
                                                </div>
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
                                                    <select class="form-control" id="folder" name="folder">' . pg_page_select_folder($page_folder) . '</select>
                                                    <div class="form-text">' . lang('Page Access Control, Design &amp; Common Content') . '</div>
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
                                            </div>
                                        </div>
                                    </div>
                                ' . $page_type_fields['properties'] . '
                                    <div class="card my-7">
                                        <div class="card-header bg-reset border-0 pg-title-section">
                                            ' . lang('Search Engine Optimization') . '
                                        </div>
                                        <div class="card-body">
                                            <div class="row">
                                                ' . pg_page_form_search_text_rows($form_values['title'], $form_values['meta_description']) . '
                                                <div class="col-12 my-5" id="sitemap_row">
                                                    <div class="form-field">
                                                        <div class="switch"><input class="" type="checkbox" id="sitemap" name="sitemap" value="1"' . (($form_values['sitemap'] == 1) ? ' checked="checked"' : '') . '></div>
                                                        <label class="" for="sitemap">' . lang('Include in Site Map') . '</label>
                                                    </div>
                                                </div>
                                                ' . $output_noindex_rows . '
                                                ' . $output_seo_extra_rows . '
                                            </div>
                                        </div>
                                    </div>
                        </div>
                        <!-- Below lg the type choice comes first: the form below follows it. -->
                        <div class="col-12 lg:col-4 2xl:col-3 order-0 lg:order-2">
                            <!-- 3.3rem keeps the box below the fixed top bar. -->
                            <div class="position-sticky mt-7" style="top:3.3rem;">
                                ' . $page_type_fields['selector'] . '
                            </div>
                        </div>
                        <!-- Sticky on its own column: the row is as tall as the form. -->
                        <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                                <div class="container">
                                    <div class=" btn-group flex-wrap justify-content-center">
                                        <button type="submit" id="create_button" name="submit_save" value="Save" class="btn my-1  btn-solid theme-success "><i class="bi bi-floppy me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang(array('string'=>'Save') ) . '</span></button>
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
    </script>
</main>' .
        output_footer();
    
    // The errors, notices and typed values are shown once.
    $liveform_add_page->remove_form();
    
} else {
    validate_token_field();

    // Every check below reads the type: one that is no page type is a
    // standard page, as the form offers it first.
    $_POST['type'] = pg_page_type_posted($_POST['type'] ?? null, 'standard');

    // A type the user was not given is saved as a standard page, so the
    // checks below read the type the page is saved as.
    if (!pg_page_type_user_may_set($user, $_POST['type'])) {
        $_POST['type'] = 'standard';
    }

    $form_url = URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/add_page.php' . ((pg_send_to_url('') !== '') ? '?send_to=' . urlencode(pg_send_to_url('')) : '');

    // A folder deleted or binned while the form was open, or the Workspace
    // folder: refused before anything is written, with what was typed. It
    // goes before the access check, which answers a missing folder with an
    // error page and would stop the request on a posted array.
    pg_page_form_refuse($liveform_add_page, pg_page_form_folder_errors($_POST['folder'] ?? ''), $form_url);

    // verify that user has access to create page in the requested folder
    if (check_edit_access((string) $_POST['folder']) == false) {
        log_activity(lang('access denied because user does not have access to create page in the requested folder'), $_SESSION['sessionusername']);
        output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    $name = (isset($_POST['name']) && is_string($_POST['name'])) ? trim($_POST['name']) : '';
    
    // If the page name field is blank.
    if ($name == '') {
        $liveform_add_page->add_fields_to_session();
        $liveform_add_page->mark_error('name', lang('The page must have a name. Please type in a name for the page.'));
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/add_page.php');
        exit();
    }
    
    $clean_name = pg_page_form_clean_name($name, $_POST['type']);
    pg_page_form_refuse($liveform_add_page, array_filter(array('name' => $clean_name['error'])), $form_url);
    $name = $clean_name['name'];

    if (check_name_availability(array('name' => $name)) == false) {
        $liveform_add_page->add_fields_to_session();
        $liveform_add_page->mark_error('name', pg_page_form_name_taken_error($name));
        header('Location: ' . $form_url);
        exit();
    }
    
    // A form name another page holds, or settings the form cannot run with.
    if ($_POST['type'] == 'custom form') {
        pg_page_form_refuse($liveform_add_page, pg_page_type_custom_form_errors(0), $form_url);
    }

    // A contact group, private folder or custom form out of a basic user's
    // reach.
    pg_page_form_refuse($liveform_add_page, pg_page_type_create_reach_errors(
        $_POST['type'],
        $_POST,
        $user['role'],
        function ($contact_group_id) use ($user) {
            return validate_contact_group_access($user, $contact_group_id);
        },
        function ($folder_id) {
            return check_edit_access($folder_id);
        },
        function ($page_id) {
            return db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $page_id . "'");
        }), $form_url);

    // A number box out of its range would be cut by its column without a word.
    pg_page_form_refuse($liveform_add_page, pg_page_form_number_errors($_POST['type'], $_POST), $form_url);

    // The canonical address and the snippet length are checked before
    // anything is written (pg_page_canonical_url_check(),
    // pg_page_max_snippet_check()). A refused value goes back to the form as
    // typed. The three are written only when the form carried them.
    $seo_extras_ready = pg_page_seo_extras_ready();
    $seo_extras_sent = $seo_extras_ready && (($_POST['seo_extras'] ?? '') == 1);
    $canonical_check = array('ok' => true, 'value' => '', 'error' => '');
    $max_snippet_check = array('ok' => true, 'value' => null, 'error' => '');

    if ($seo_extras_sent) {
        $canonical_raw = (isset($_POST['canonical_url']) && is_string($_POST['canonical_url'])) ? $_POST['canonical_url'] : '';
        $max_snippet_raw = $_POST['max_snippet'] ?? '';

        $canonical_check = pg_page_canonical_url_check($canonical_raw);
        $max_snippet_check = pg_page_max_snippet_check($max_snippet_raw);

        if (!$canonical_check['ok'] || !$max_snippet_check['ok']) {
            // Everything typed comes back; the refused value trimmed.
            $liveform_add_page->add_fields_to_session();

            if (!$canonical_check['ok']) {
                $liveform_add_page->mark_error('canonical_url', pg_page_canonical_url_message($canonical_check['error'], h($name)));
                $liveform_add_page->assign_field_value('canonical_url', trim($canonical_raw));
            }

            if (!$max_snippet_check['ok']) {
                $liveform_add_page->mark_error('max_snippet', pg_page_max_snippet_message(h($name)));
                $liveform_add_page->assign_field_value('max_snippet', is_string($max_snippet_raw) ? trim($max_snippet_raw) : '');
            }

            header('Location: ' . $form_url);
            exit();
        }
    }

    // if user role is Administrator, Designer, or Manager, then allow user to set style and mobile style for folder
    if ($user['role'] < 3) {
        // A style deleted while the form was open, or one the pickers do
        // not offer, would leave the page without regions.
        pg_page_form_refuse($liveform_add_page, pg_page_form_style_errors($_POST), $form_url);
    } else {
        // The style pickers are not shown: the page inherits its folder's.
        $_POST['style'] = 0;
    }

    $style_values = pg_page_form_new_page_styles($user['role'], $_POST);

    $type = $_POST['type'];

    // An administrator or designer picks the layout type of a type that has
    // one; everybody else, and every other type, starts on the system layout.
    $layout_type = pg_page_type_pane_layout_type($type, $_POST['layout_type'] ?? null, 'system', USER_ROLE);
    
    // An unchecked box is absent from the POST and stored as 0, and so is
    // the box of a type that is never in the site map (its row is hidden
    // but stays ticked), as Edit Page does.
    $index_flags = pg_page_form_index_flags((($_POST['sitemap'] ?? '') == 1) && pg_page_form_sitemap_type($type), $_POST);
    $sitemap = $index_flags['sitemap'];
    $sql_noindex = pg_page_form_noindex_sql($index_flags, pg_page_noindex_ready());
    $sql_noindex_columns = $sql_noindex['columns'];
    $sql_noindex_values = $sql_noindex['values'];
    $sql_seo_extras = pg_page_form_seo_extras_insert_sql($seo_extras_ready, $seo_extras_sent, $canonical_check['value'], $_POST['noarchive'] ?? '', $max_snippet_check['value']);

    // The browser title and description as typed, empty when left empty.
    $search_texts = array(
        is_string($_POST['title'] ?? null) ? $_POST['title'] : '',
        is_string($_POST['meta_description'] ?? null) ? $_POST['meta_description'] : '',
    );

    // insert row into page table
    //
    // page_home and page_search are literals: a new page is never the home page
    // and starts outside the site search. Both literals have to match their
    // column types - page_home is ENUM('no','yes') (a numeric string would be
    // read as an enum index) and page_search is an INT column - because a
    // server running with STRICT_TRANS_TABLES, the default since MySQL 5.7 and
    // MariaDB 10.2, rejects a mistyped value and page creation fails on the
    // query.
    $query =
        "INSERT INTO page (
            page_name,
            page_folder,
            page_type,
            layout_type,
            page_home,
            page_search,
            page_search_keywords,
            page_timestamp,
            page_user,
            page_style,
            mobile_style_id,
            page_title,
            page_meta_description,
            comments_disallow_new_comment_message,
            $sql_noindex_columns
            {$sql_seo_extras['columns']}
            sitemap)
        VALUES (
            ?,
            ?,
            ?,
            ?,
            'no',
            '0',
            '',
            UNIX_TIMESTAMP(),
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            $sql_noindex_values
            {$sql_seo_extras['values']}
            '" . $sitemap . "')";
    $result = db_q($query, array_merge(
        array(
            (string) $name,
            (string) ($_POST['folder'] ?? ''),
            (string) $type,
            (string) $layout_type,
            (string) $user['id'],
        ),
        $style_values,
        $search_texts,
        array((string) lang('We\'re sorry. New comments are no longer being accepted.')),
        $sql_seo_extras['params']
    )) or output_error('Query failed.');
    $page_id = mysqli_insert_id(db::$con);
    // A reused id (MySQL 5.7) starts with no revisions of the page deleted under it.
    pg_page_revisions_forget($page_id);

    // A page that did not exist before this request. Announced here and
    // not in the duplicate or import paths: those create pages in bulk and
    // an integration learns more from one listing than from fifty events.
    pg_announce('page.created', array('id' => (int) $page_id, 'name' => $name));
    
    // set page type properties, if necessary
    $properties = pg_page_form_type_properties_from_post($type, $page_id);

    switch ($type) {
        case 'custom form':
            // If commerce is enabled and the user has access to commerce, then save offer properties.
            if ((ECOMMERCE) && (USER_MANAGE_ECOMMERCE)) {
                $properties['offer'] = ($_POST['custom_form_offer'] ?? 0);
                $properties['offer_id'] = $_POST['custom_form_offer_id'] ?? '';
                $properties['offer_days'] = $_POST['custom_form_offer_days'] ?? '';
                $properties['offer_eligibility'] = $_POST['custom_form_offer_eligibility'] ?? '';
            }

            break;

        case 'form list view':
            // A new form list view starts with search on, its results shown
            // and 25 to a page.
            if ($type == 'form list view') {
                $properties['maximum_number_of_results_per_page'] = 25;
                $properties['search'] = 1;
                $properties['search_label'] = lang('Search');
                $properties['show_results_by_default'] = 1;
            }

            break;
    }

    pg_page_form_save_type_links($type, $page_id, $user, $properties);

    // if page type has a table for properties, create record in page type table
    if (check_for_page_type_properties($type) == true) {
        create_or_update_page_type_record($type, $properties);
    }

    // get style so that we can create regions
    // if default was selected for style
    if (($_POST['style'] ?? 0) == 0) {
        $style = get_style($_POST['folder']);
    // else default was not selected
    } else {
        $style = $_POST['style'];
    }

    // get style code
    $result = db_q("SELECT style_code FROM style WHERE style_id = ?", array((string) $style)) or output_error('Query failed');
    $row = mysqli_fetch_assoc($result);
    // No style anywhere up the folders: the page starts without regions.
    $style_code = (string) ($row['style_code'] ?? '');

    // create regions
    $pregion_count = 1;
    preg_match_all('/<pregion>.*?<\/pregion>/i', $style_code, $regions);
    foreach ($regions[0] as $region)
    {
        $region_name = time() .'_' . $pregion_count;
        $query = "INSERT INTO pregion (pregion_name, pregion_content, pregion_page, pregion_order, pregion_user, pregion_timestamp) VALUES (?, '', ?, ?, ?, UNIX_TIMESTAMP())";
        $result = db_q($query, array((string) $region_name, (string) $page_id, (string) $pregion_count, (string) $user['id'])) or output_error('Query failed');
        $pregion_count++;
    }

    log_activity(lang(array('string'=>'page ({var:1}) was created','vars'=>$name)), $_SESSION['sessionusername']);

    pg_audit_record('create', 'page', (int) $page_id);

    // A custom form page, or a page with a shipping, billing or express order
    // form switched on, goes on to the form designer.
    $form_type = pg_page_form_designer_redirect($type, $_POST);

    if ($form_type !== false) {
        $query_string_from = '';
        
        // if the page is a shipping address and arrival page, then prepare from
        if ($type == 'shipping address and arrival') {
            $query_string_from = '?from=control_panel';
        }
        
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_fields.php?page_id=' . $page_id . $form_type . '&send_to=' . urlencode(PATH . $name . $query_string_from));
        
    // A page nothing draws opens on Edit Page, which says so: on the site it
    // would be an empty page.
    } elseif (pg_page_form_design_missing($_POST['style'] ?? 0, $style, '')) {
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_page.php?id=' . (int) $page_id);

    // else we don't need to forward the user to the form designer so forward the user to the page
    } else {
        $query_string_from = '';
        
        // if page type is a certain page type, then prepare from
        switch ($type) {
            case 'view order':
            case 'custom form':
            case 'custom form confirmation':
            case 'calendar event view':
            case 'catalog detail':
            case 'shipping address and arrival':
            case 'shipping method':
            case 'logout':
                $query_string_from = '?from=control_panel';
                break; 
        }
        
        // forward user to view page
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path($name) . $query_string_from);
    }
}