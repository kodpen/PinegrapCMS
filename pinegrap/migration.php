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
// Administrators only, like the design menu entry that leads here.
validate_area_access($user, 'administrator');

if ((defined('MIG') == false) || (MIG != true)) {
    output_error(lang('This feature is not currently available.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

include_once('liveform.class.php');
$liveform = new liveform('migration');

// If the form was not just submitted, then show form.
if (!$_POST) {
    print
    pg_page_shell([
        'title'=> lang('Migration'),
        'extra classes'=>'design pg-measure-edit pg-measure-single',
        'icon'=>'design',
        'heading'=>lang('Migration'),
        'heading_description' => lang('Copy items from a source site to this site.'),
    ]) . '
<main id="content" class="container-fluid">
            <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->output_notices() . '
                
                <form action="migration.php" method="post">
                    ' . get_token_field() . '
                    <div class="row">
                        <div class="col-12">
                            <div class="card my-7">
                                <h2 class=\"card-header bg-reset border-0 pg-title-section\">' . lang('Source Site Login Info') . '</h2>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-12 my-3">
                                            <label for="url" class="form-label">' . lang('API URL') . '</label>
                                            <div class="input-group ">
                                                <label class="input-group-text material-icons" aria-hidden="true">public</label>
                                                ' . $liveform->output_field(array('type'=>'url', 'name'=>'url', 'id'=>'url', 'placeholder' => 'https://', 'class'=>'form-control', 'required'=>'required', 'aria-describedby'=>'url_hint')) . '
                                            </div>
                                            <div class="form-text" id="url_hint">' . lang('Example') . ': <code>https://www.example.com/pinegrap/api.php</code></div>
                                            <div class="form-text">' . lang('If source site supports it, make sure to use \'https\' URL so login info is sent securely.') . '</div>
                                        </div>
                                        <div class="col-12 md:col-6 my-1">
                                            <label class="form-label" for="username">' . lang('Email') . '</label>
                                            ' . $liveform->output_field(array('type'=>'text', 'name'=>'username', 'id'=>'username', 'class'=>'form-control', 'size'=>'30', 'required'=>'required', 'autocomplete'=>'new-password')) . '
                                        </div>
                                        <div class="col-12 md:col-6 my-1">
                                            <label class="form-label" for="password">' . lang('Password') . '</label>
                                            ' . $liveform->output_field(array('type'=>'password', 'name'=>'password', 'id'=>'password', 'class'=>'form-control', 'size'=>'30', 'required'=>'required', 'autocomplete'=>'new-password')) . '
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="card my-7">
                                <h2 class=\"card-header bg-reset border-0 pg-title-section\">' . lang('Items to Migrate') . '</h2>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-12 my-3">
                                            <div class="form-field">
                                                <div class="switch">' . $liveform->output_field(array('type'=>'checkbox', 'id'=>'styles', 'name'=>'styles', 'value'=>'1', 'class'=>'no-bs')) . '</div>
                                                <label class="" for="styles">' . lang('Page Styles') . '</label>
                                            </div>
                                        </div>
                                        <div class="col-12 my-3">
                                            <div class="form-field">
                                                <div class="switch">' . $liveform->output_field(array('type'=>'checkbox', 'id'=>'common_regions', 'name'=>'common_regions', 'value'=>'1', 'class'=>'no-bs')) . '</div>
                                                <label class="" for="common_regions">' . lang('Common Regions') . '</label>
                                            </div>
                                        </div>
                                        <div class="col-12 my-3">
                                            <div class="form-field">
                                                <div class="switch">' . $liveform->output_field(array('type'=>'checkbox', 'id'=>'designer_regions', 'name'=>'designer_regions', 'value'=>'1', 'class'=>'no-bs')) . '</div>
                                                <label class="" for="designer_regions">' . lang('Designer Regions') . '</label>
                                            </div>
                                        </div>
                                        <div class="col-12 my-3">
                                            <div class="form-field">
                                                <div class="switch">' . $liveform->output_field(array('type'=>'checkbox', 'id'=>'folders_and_pages', 'name'=>'folders_and_pages', 'value'=>'1', 'class'=>'no-bs')) . '</div>
                                                <label class="" for="folders_and_pages">' . lang('Folders & Pages') . '</label>
                                            </div>
                                        </div>
                                        <div class="col-12 my-3">
                                            <div class="form-field">
                                                <div class="switch">' . $liveform->output_field(array('type'=>'checkbox', 'id'=>'designs', 'name'=>'designs', 'value'=>'1', 'class'=>'no-bs', 'aria-describedby'=>'designs_hint')) . '</div>
                                                <label class="" for="designs">' . lang('Designs') . '</label>
                                                <div class="form-text" id="designs_hint">' . lang('Each design comes with its pages, shared components, widgets, forms, look and design files; its pages and styles are then left out of the classic copy. The source must run a current Pinegrap version.') . '</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    ' . pg_save_bar('
                                <button type="submit" id="submit_migrate" name="submit_migrate" value="Migrate" class="btn my-1  btn-solid theme-success "><span class="material-icons me-3">drive_file_move</span><span class="pg-btn-label">' . lang(array('string'=>'Migrate') ) . '</span></button>') . '
                </form>
            </div>
        </div>
    
</main>' .
    output_footer();

    $liveform->remove_form();

// Otherwise the form was just submitted, so process form.
} else {
    validate_token_field();
    
    $liveform->add_fields_to_session();
    
    $liveform->validate_required_field('url', lang(array('string'=>'{var:1} is required','vars'=>lang('API URL'))) );
    $liveform->validate_required_field('username', lang(array('string'=>'{var:1} is required','vars'=>lang('Email'))));
    $liveform->validate_required_field('password', lang(array('string'=>'{var:1} is required','vars'=>lang('Password'))));

    // The source site's password is read here once and never kept in the
    // session, so the form is never drawn with it again.
    $source_password = (string) $liveform->get_field_value('password');
    $liveform->assign_field_value('password', '');

    if (($liveform->check_field_error('url') == false) && (pg_migration_url_valid($liveform->get_field_value('url')) == false)) {
        $liveform->mark_error('url', lang('The API URL must be a valid http or https address.'));
    }

    // If no items have been selected to be migrated, then add error.
    if (
        ($liveform->get_field_value('styles') == 0)
        && ($liveform->get_field_value('common_regions') == 0)
        && ($liveform->get_field_value('designer_regions') == 0)
        && ($liveform->get_field_value('folders_and_pages') == 0)
        && ($liveform->get_field_value('designs') == 0)
    ) {
        $liveform->mark_error('', lang('Please select at least one type of item to migrate.'));
    }

    // If there is not already an error, then send test API request
    // in order to determine if URL and login info works.
    if ($liveform->check_form_errors() == false) {    
        $response = send_api_request(array(
            'url' => $liveform->get_field_value('url'),
            'request' => array(
                'username' => $liveform->get_field_value('username'),
                'password' => $source_password,
                'action' => 'test')));

        // If the response is blank, then there was a communication error,
        // so output error about that.
        if ($response['status'] == '') {
            $liveform->mark_error('url', lang('Sorry, there was a communication error with the source site. Please check to make sure the API URL is correct.') . pg_migration_error_suffix($response));
        } else if ($response['status'] == 'error') {
            $liveform->mark_error('username', h($response['message'] !== '' ? $response['message'] : lang('Invalid login.')));
            $liveform->mark_error('password', '');
        }
    }

    // If there is not already an error and styles were selected,
    // then try to get them from source site.
    if (
        ($liveform->check_form_errors() == false)
        && ($liveform->get_field_value('styles') == 1)
    ) {
        $response = send_api_request(array(
            'url' => $liveform->get_field_value('url'),
            'request' => array(
                'username' => $liveform->get_field_value('username'),
                'password' => $source_password,
                'action' => 'get_styles',
                'code' => true)));

        // If the request was successful, then store styles for later.
        if ($response['status'] == 'success') {
            $styles = array();

            if (isset($response['styles']) && is_array($response['styles'])) {
                $styles = $response['styles'];
            }

        // Otherwise the request failed, so add error.
        } else {
            $output_error_message = pg_migration_error_suffix($response);

            $liveform->mark_error('styles', lang('Page Styles could not be retrieved from the source site, so the migration was aborted.') . $output_error_message);
        }
    }

    // If there is not already an error and common regions were selected,
    // then try to get them from source site.
    if (
        ($liveform->check_form_errors() == false)
        && ($liveform->get_field_value('common_regions') == 1)
    ) {
        $response = send_api_request(array(
            'url' => $liveform->get_field_value('url'),
            'request' => array(
                'username' => $liveform->get_field_value('username'),
                'password' => $source_password,
                'action' => 'get_common_regions')));

        // If the request was successful, then store common regions for later.
        if ($response['status'] == 'success') {
            $common_regions = array();

            if (isset($response['common_regions']) && is_array($response['common_regions'])) {
                $common_regions = $response['common_regions'];
            }

        // Otherwise the request failed, so add error.
        } else {
            $output_error_message = pg_migration_error_suffix($response);

            $liveform->mark_error('common_regions', lang('Common Regions could not be retrieved from the source site, so the migration was aborted.') . $output_error_message);
        }
    }

    // If there is not already an error and designer regions were selected,
    // then try to get them from source site.
    if (
        ($liveform->check_form_errors() == false)
        && ($liveform->get_field_value('designer_regions') == 1)
    ) {
        $response = send_api_request(array(
            'url' => $liveform->get_field_value('url'),
            'request' => array(
                'username' => $liveform->get_field_value('username'),
                'password' => $source_password,
                'action' => 'get_designer_regions',
                'content' => true)));

        // If the request was successful, then store designer regions for later.
        if ($response['status'] == 'success') {
            $designer_regions = array();

            if (isset($response['designer_regions']) && is_array($response['designer_regions'])) {
                $designer_regions = $response['designer_regions'];
            }

        // Otherwise the request failed, so add error.
        } else {
            $output_error_message = pg_migration_error_suffix($response);

            $liveform->mark_error('designer_regions', lang('Designer Regions could not be retrieved from the source site, so the migration was aborted.') . $output_error_message);
        }
    }

    // If there is not already an error and folders & pages were selected,
    // then try to get folders from source site.
    if (
        ($liveform->check_form_errors() == false)
        && ($liveform->get_field_value('folders_and_pages') == 1)
    ) {
        $response = send_api_request(array(
            'url' => $liveform->get_field_value('url'),
            'request' => array(
                'username' => $liveform->get_field_value('username'),
                'password' => $source_password,
                'action' => 'get_folders')));

        // If the request was successful, then store folders for later.
        if ($response['status'] == 'success') {
            $folders = array();

            if (isset($response['folders']) && is_array($response['folders'])) {
                $folders = $response['folders'];
            }

        // Otherwise the request failed, so add error.
        } else {
            $output_error_message = pg_migration_error_suffix($response);

            $liveform->mark_error('folders_and_pages', lang('Folders could not be retrieved from the source site, so the migration was aborted.') . $output_error_message);
        }
    }

    // If there is not already an error and folders & pages were selected,
    // then try to get pages from source site.
    if (
        ($liveform->check_form_errors() == false)
        && ($liveform->get_field_value('folders_and_pages') == 1)
    ) {
        $response = send_api_request(array(
            'url' => $liveform->get_field_value('url'),
            'request' => array(
                'username' => $liveform->get_field_value('username'),
                'password' => $source_password,
                'action' => 'get_pages')));

        // If the request was successful, then store pages for later.
        if ($response['status'] == 'success') {
            $pages = array();

            if (isset($response['pages']) && is_array($response['pages'])) {
                $pages = $response['pages'];
            }

        // Otherwise the request failed, so add error.
        } else {
            $output_error_message = pg_migration_error_suffix($response);

            $liveform->mark_error('folders_and_pages', lang('Pages could not be retrieved from the source site, so the migration was aborted.') . $output_error_message);
        }
    }

    // The visual designs, built by the source as templates.
    $carry_designs = ($liveform->get_field_value('designs') == 1);
    $designs = array();

    if (($liveform->check_form_errors() == false) && $carry_designs) {
        $response = send_api_request(array(
            'url' => $liveform->get_field_value('url'),
            'request' => array(
                'username' => $liveform->get_field_value('username'),
                'password' => $source_password,
                'action' => 'get_designs')));

        if (($response['status'] == 'success') && isset($response['designs']) && is_array($response['designs'])) {
            $designs = $response['designs'];
        } else {
            $liveform->mark_error('designs', lang('Designs could not be retrieved from the source site, so the migration was aborted. An older source site cannot send them; update it first.') . pg_migration_error_suffix($response));
        }
    }

    // A visual design and its pages never come as classic rows: their
    // classic columns hold no content. They come with the designs, or are
    // counted for a notice when the designs are not carried. With the
    // designs carried, a folder holding only design pages is left out too,
    // because the design install creates its own folders.
    $left_out_styles = 0;
    $left_out_pages = 0;
    if (isset($styles)) {
        $kept = array_values(array_filter($styles, function ($style) {
            return !pg_migration_style_carried_by_design($style);
        }));
        $left_out_styles = count($styles) - count($kept);
        $styles = $kept;
    }
    if (isset($pages)) {
        if ($carry_designs && isset($folders)) {
            $design_only_folders = pg_migration_design_only_folder_ids($folders, $pages);
            $folders = array_values(array_filter($folders, function ($folder) use ($design_only_folders) {
                return !(is_array($folder) && isset($folder['id']) && isset($design_only_folders[$folder['id']]));
            }));
        }
        $kept = array_values(array_filter($pages, function ($page) {
            return !pg_migration_page_carried_by_design($page);
        }));
        $left_out_pages = count($pages) - count($kept);
        $pages = $kept;
    }

    // If there is an error, forward user back to previous screen.
    if ($liveform->check_form_errors() == true) {
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/migration.php');
        exit();
    }

    $message_detail = '';

    // Create array that will be responsible for mainting a relationship
    // between old ids (at the source site) and new ids (at this site) for styles.
    // The key will be the old id and the value will be the new id.
    // This allows us to assign migrated folders and pages to the correct new style ids.
    $style_ids = array();

    // If styles were selected to be migrated and there is at least one style, then create them.
    if (
        ($liveform->get_field_value('styles') == 1)
        && (count($styles) > 0)
    ) {
        // Loop through the styles in order to add them.
        foreach ($styles as $style) {
            $original_style_name = $style['name'];

            $style['name'] = get_unique_name(array(
                'name' => $style['name'],
                'type' => 'style'));

            // If style name was updated in order to be unique,
            // and this is a system style, then update style name in body class.
            if (
                ($style['name'] != $original_style_name)
                && ($style['type'] == 'system')
            ) {
                $style['code'] = str_replace(get_class_name($original_style_name), get_class_name($style['name']), $style['code']);
            }

            // Add style to database.
            db(
                "INSERT INTO style (
                    style_name,
                    style_type,
                    style_layout,
                    style_empty_cell_width_percentage,
                    style_code,
                    style_head,
                    social_networking_position,
                    additional_body_classes,
                    collection,
                    layout_type,
                    style_user,
                    style_timestamp)
                VALUES (
                    '" . escape($style['name']) . "',
                    '" . escape($style['type']) . "',
                    '" . escape($style['layout']) . "',
                    '" . escape($style['empty_cell_width_percentage']) . "',
                    '" . escape($style['code']) . "',
                    '" . escape($style['head']) . "',
                    '" . escape($style['social_networking_position']) . "',
                    '" . escape($style['additional_body_classes']) . "',
                    '" . escape($style['collection']) . "',
                    '" . e($style['layout_type']) . "',
                    '" . USER_ID . "',
                    UNIX_TIMESTAMP())");

            $new_style_id = mysqli_insert_id(db::$con);
            
            // If the style is a system style, then add cells to database.
            if ($style['type'] == 'system') {
                foreach ($style['cells'] as $cell) {
                    db(
                        "INSERT INTO system_style_cells (
                            style_id,
                            area,
                            `row`, # Backticks for reserved word.
                            col,
                            region_type,
                            region_name)
                        VALUES (
                            '$new_style_id',
                            '" . escape($cell['area']) . "',
                            '" . escape($cell['row']) . "',
                            '" . escape($cell['col']) . "',
                            '" . escape($cell['region_type']) . "',
                            '" . escape($cell['region_name']) . "')");
                }
            }

            // Update array so that we can remember the old and new ids for this style,
            // so that we can set the style correctly for migrated folders and pages below.
            $style_ids[$style['id']] = $new_style_id;
        }

        $number_of_styles = count($styles);

        if ($number_of_styles > 1) {
            $plural_suffix = 's';
            $verb = 'were';

        } else {
            $plural_suffix = '';
            $verb = 'was';
        }

        if ($message_detail != '') {
            $message_detail .= ', ';
        }

        $message_detail .= lang(array('string'=>'{var:1} Page Style{suffix:1}','vars'=>number_format($number_of_styles),'suffix'=>$plural_suffix));
    }

    // If common regions were selected to be migrated and there is at least one common regions, then create them.
    if (
        ($liveform->get_field_value('common_regions') == 1)
        && (count($common_regions) > 0)
    ) {
        // Loop through the common regions in order to add them.
        foreach ($common_regions as $common_region) {
            $common_region['name'] = get_unique_name(array(
                'name' => $common_region['name'],
                'type' => 'common_region'));

            db(
                "INSERT INTO cregion (
                    cregion_name,
                    cregion_content,
                    cregion_designer_type,
                    cregion_user,
                    cregion_timestamp)
                VALUES (
                    '" . escape($common_region['name']) . "',
                    '" . escape($common_region['content']) . "',
                    'no',
                    '" . USER_ID . "',
                    UNIX_TIMESTAMP())");
        }

        $number_of_common_regions = count($common_regions);

        if ($number_of_common_regions > 1) {
            $plural_suffix = 's';
            $verb = 'were';

        } else {
            $plural_suffix = '';
            $verb = 'was';
        }

        if ($message_detail != '') {
            $message_detail .= ', ';
        }
        $message_detail .= lang(array('string'=>'{var:1} Common Region{suffix:1}','vars'=>number_format($number_of_common_regions),'suffix'=>$plural_suffix));

    }

    // If designer regions were selected to be migrated and there is at least one designer regions, then create them.
    if (
        ($liveform->get_field_value('designer_regions') == 1)
        && (count($designer_regions) > 0)
    ) {
        // Loop through the designer regions in order to add them.
        foreach ($designer_regions as $designer_region) {
            $designer_region['name'] = get_unique_name(array(
                'name' => $designer_region['name'],
                'type' => 'designer_region'));

            db(
                "INSERT INTO cregion (
                    cregion_name,
                    cregion_content,
                    cregion_designer_type,
                    cregion_user,
                    cregion_timestamp)
                VALUES (
                    '" . escape($designer_region['name']) . "',
                    '" . escape($designer_region['content']) . "',
                    'yes',
                    '" . USER_ID . "',
                    UNIX_TIMESTAMP())");
        }

        $number_of_designer_regions = count($designer_regions);

        if ($number_of_designer_regions > 1) {
            $plural_suffix = 's';
            $verb = 'were';

        } else {
            $plural_suffix = '';
            $verb = 'was';
        }

        if ($message_detail != '') {
            $message_detail .= ', ';
        }
        $message_detail .= lang(array('string'=>'{var:1} Designer Region{suffix:1}','vars'=>number_format($number_of_designer_regions),'suffix'=>$plural_suffix));

    }

    // If folders & pages were selected to be migrated and there is at least one folder, then create them.
    if (
        ($liveform->get_field_value('folders_and_pages') == 1)
        && (count($folders) > 0)
    ) {
        // Prepare name for migration folder where we will put all imported folders.
        // If a "Migration" folder already exists, then we will use "Migration[1]" or etc.
        $migration_folder_name = get_unique_name(array(
            'name' => lang('Migration'),
            'type' => 'folder'));

        $root_folder_id = db_value("SELECT folder_id FROM folder WHERE folder_parent = '0'");

        // Create a parent migration folder in order to have a place to put all imported folders.
        db(
            "INSERT INTO folder (
                folder_name,
                folder_parent,
                folder_level,
                folder_order,
                folder_user,
                folder_timestamp)
            VALUES (
                '$migration_folder_name',
                '$root_folder_id',
                '1',
                '0',
                '" . USER_ID . "',
                UNIX_TIMESTAMP())");

        $migration_folder_id = mysqli_insert_id(db::$con);

        // Create array that will be responsible for mainting a relationship
        // between old ids (at the source site) and new ids (at this site).
        // The key will be the old id and the value will be the new id.
        // This allows us to assign child folders to the new correct id for
        // their parent folders.
        $folder_ids = array();

        // Loop through the folders in order to add them.
        foreach ($folders as $folder) {
            // If this folder is a root folder, then set the parent folder id
            // to the migration folder that we created.
            if ($folder['parent_folder_id'] == 0) {
                $folder['parent_folder_id'] = $migration_folder_id;

            // Otherwise this folder is not a root folder, so figure out new parent folder id,
            // because its parent has already been created in this site and it has a new id.
            } else {
                $folder['parent_folder_id'] = $folder_ids[$folder['parent_folder_id']];
            }

            // Update the level (1 more than parent), because it might now be different in this site.
            $parent_folder_level = db_value("SELECT folder_level FROM folder WHERE folder_id = '" . escape($folder['parent_folder_id']) . "'");
            $folder['level'] = $parent_folder_level + 1;

            // Add folder to database.
            db(
                "INSERT INTO folder (
                    folder_name,
                    folder_parent,
                    folder_level,
                    folder_style,
                    mobile_style_id,
                    folder_order,
                    folder_access_control_type,
                    folder_archived,
                    folder_user,
                    folder_timestamp)
                VALUES (
                    '" . escape($folder['name']) . "',
                    '" . escape($folder['parent_folder_id']) . "',
                    '" . escape($folder['level']) . "',
                    '" . escape($style_ids[$folder['style_id']] ?? 0) . "',
                    '" . escape($style_ids[$folder['mobile_style_id']] ?? 0) . "',
                    '" . escape($folder['sort_order']) . "',
                    '" . escape($folder['access_control_type']) . "',
                    '" . escape($folder['archived']) . "',
                    '" . USER_ID . "',
                    UNIX_TIMESTAMP())");

            $new_folder_id = mysqli_insert_id(db::$con);
            
            // Update array so that we can remember the old and new ids for this folder.
            $folder_ids[$folder['id']] = $new_folder_id;
        }

        $number_of_folders = count($folders);

        if ($number_of_folders > 1) {
            $plural_suffix = 's';
            $verb = 'were';

        } else {
            $plural_suffix = '';
            $verb = 'was';
        }

        if ($message_detail != '') {
            $message_detail .= ', ';
        }
        $message_detail .= lang(array('string'=>'{var:1} Folder{suffix:1}','vars'=>number_format($number_of_folders),'suffix'=>$plural_suffix));

        // Create array that will be responsible for mainting a relationship
        // between old ids (at the source site) and new ids (at this site) for pages.
        // The key will be the old id and the value will be the new id.
        // This allows us to set page type properties and etc. to the new page ids.
        $page_ids = array();

        // Loop through the pages in order to add them.
        foreach ($pages as $page) {
            // Get a new unique page name if page name is already in use.
            $page['name'] = get_unique_name(array(
                'name' => $page['name'],
                'type' => 'page'));

            // Add page to database.  We disable home pages that are migrated.
            db(
                "INSERT INTO page (
                    page_name,
                    page_folder,
                    page_style,
                    mobile_style_id,
                    page_home,
                    page_title,
                    page_search,
                    page_search_keywords,
                    page_meta_description,
                    page_meta_keywords,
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
                    comments_submitter_email_subject,
                    comments_watcher_email_subject,
                    comments_watchers_managed_by_submitter,
                    seo_score,
                    seo_analysis,
                    seo_analysis_current,
                    sitemap,
                    " . (pg_page_noindex_ready() ? "noindex,
                    nofollow," : "") . "
                    system_region_header,
                    system_region_footer,
                    page_user,
                    page_timestamp)
                VALUES (
                    '" . escape($page['name']) . "',
                    '" . escape($folder_ids[$page['folder_id']]) . "',
                    '" . (int)($style_ids[$page['style_id']] ?? 0) . "',
                    '" . (int)($style_ids[$page['mobile_style_id']] ?? 0) . "',
                    'no',
                    '" . escape($page['title']) . "',
                    '" . escape($page['search']) . "',
                    '" . escape($page['search_keywords']) . "',
                    '" . escape($page['meta_description']) . "',
                    '" . escape($page['meta_keywords']) . "',
                    '" . escape($page['type']) . "',
                    '" . e($page['layout_type']) . "',
                    '" . e($page['layout_modified']) . "',
                    '" . escape($page['comments']) . "',
                    '" . e($page['comments_label']) . "',
                    '" . e($page['comments_message']) . "',
                    '" . escape($page['comments_rating']) . "',
                    '" . escape($page['comments_allow_new_comments']) . "',
                    '" . escape($page['comments_disallow_new_comment_message']) . "',
                    '" . escape($page['comments_automatic_publish']) . "',
                    '" . escape($page['comments_allow_user_to_select_name']) . "',
                    '" . escape($page['comments_require_login_to_comment']) . "',
                    '" . escape($page['comments_allow_file_attachments']) . "',
                    '" . escape($page['comments_show_submitted_date_and_time']) . "',
                    '" . escape($page['comments_administrator_email_to_email_address']) . "',
                    '" . escape($page['comments_administrator_email_subject']) . "',
                    '" . escape($page['comments_administrator_email_conditional_administrators']) . "',
                    '" . escape($page['comments_submitter_email_subject']) . "',
                    '" . escape($page['comments_watcher_email_subject']) . "',
                    '" . escape($page['comments_watchers_managed_by_submitter']) . "',
                    '" . escape($page['seo_score']) . "',
                    '" . escape($page['seo_analysis']) . "',
                    '" . escape($page['seo_analysis_current']) . "',
                    '" . escape($page['sitemap']) . "',
                    " . (pg_page_noindex_ready() ? "'" . (int) ($page['noindex'] ?? 0) . "',
                    '" . (int) ($page['nofollow'] ?? 0) . "'," : "") . "
                    '" . escape($page['system_region_header']) . "',
                    '" . escape($page['system_region_footer']) . "',
                    '" . USER_ID . "',
                    UNIX_TIMESTAMP())");

            $new_page_id = mysqli_insert_id(db::$con);
            // A reused id (MySQL 5.7) starts with no revisions of the page deleted under it.
            pg_page_revisions_forget($new_page_id);

            // Register the page in the tag cloud, which is built from the promote on
            // keyword list of the pages that are in the site search. Both keyword fields
            // are copied across verbatim above: a migration reproduces the source site,
            // and the source has its own upgrade history to have merged them already.
            update_tag_cloud_keywords_for_page(
                $new_page_id,
                $page['search'],
                $page['search_keywords'],
                0,
                '');

            // Loop through page regions in order to add them to database.
            foreach ($page['page_regions'] as $page_region) {
                db(
                    "INSERT INTO pregion (
                        pregion_name,
                        pregion_content,
                        pregion_page,
                        pregion_order,
                        collection,
                        pregion_user,
                        pregion_timestamp)
                    VALUES (
                        '" . escape($page_region['name']) . "',
                        '" . escape($page_region['content']) . "',
                        '$new_page_id',
                        '" . escape($page_region['sort_order']) . "',
                        '" . escape($page_region['collection']) . "',
                        '" . USER_ID . "',
                        UNIX_TIMESTAMP())");
            }

            // Update array so that we can remember the old and new ids for this page.
            $page_ids[$page['id']] = $new_page_id;
        }

        // Loop through the pages again in order to add page type properties to database.
        // This runs once every page is added, so that a page id in the properties
        // can be given the copied page's new id (pg_migration_page_type_properties()).
        $page_type_columns = array();
        foreach ($pages as $page) {
            // If this page's type has page type properties, then add them to database.
            if (
                (check_for_page_type_properties($page['type']) == true)
                && isset($page['page_type_properties'])
                && is_array($page['page_type_properties'])
            ) {
                // Only this site's columns: a key the source sends goes into the
                // query as a column name.
                $page_type_table = str_replace(' ', '_', $page['type']) . '_pages';
                if (!isset($page_type_columns[$page_type_table])) {
                    $page_type_columns[$page_type_table] = db_values("SHOW COLUMNS FROM `" . $page_type_table . "`");
                }

                create_or_update_page_type_record($page['type'], pg_migration_page_type_properties(
                    $page['page_type_properties'],
                    $page_type_columns[$page_type_table],
                    $page_ids[$page['id']],
                    $page_ids));
            }
        }

        $number_of_pages = count($pages);

        if ($number_of_pages > 1) {
            $plural_suffix = 's';
            $verb = 'were';

        } else {
            $plural_suffix = '';
            $verb = 'was';
        }

        if ($message_detail != '') {
            $message_detail .= ', ';
        }
        $message_detail .= lang(array('string'=>'{var:1} Page{suffix:1}','vars'=>number_format($number_of_pages),'suffix'=>$plural_suffix));
    }

    // The visual designs, each installed the way a template is, with this
    // site's ids; one that fails takes back what it wrote and is named.
    if ($carry_designs && $designs) {
        $design_count = 0;

        foreach ($designs as $design) {
            $source_name = (is_array($design) && isset($design['name']) && is_scalar($design['name'])) ? (string)$design['name'] : '';
            $entry = pg_migration_design_entry($design);

            if ($entry === null) {
                $reason = (is_array($design) && isset($design['error']) && is_scalar($design['error'])) ? ' ' . (string)$design['error'] : '';
                $liveform->add_notice(h(lang(array('string' => 'The design "{var:1}" was not migrated.', 'vars' => $source_name)) . $reason));
                continue;
            }

            // The classic copy above has run: a link to a page it carried
            // gets this site's number, any other source number is dropped.
            $result = pg_migration_import_design($entry, $user, isset($page_ids) ? $page_ids : array(), isset($folder_ids) ? $folder_ids : array());

            if (empty($result['ok'])) {
                $liveform->add_notice(h(lang(array('string' => 'The design "{var:1}" was not migrated.', 'vars' => $entry['name'])) . ' ' . $result['error']));
                continue;
            }

            $design_count++;
            $line = lang(array('string' => 'The design "{var:1}" was migrated as "{var:2}" with {var:3} pages.', 'vars' => array($entry['name'], $result['style_name'], number_format($result['pages']))));

            if ($result['files']['kept']) {
                $line .= ' ' . lang(array('string' => 'These design files were not copied because this site already uses their names: {var:1}.', 'vars' => implode(', ', $result['files']['kept'])));
            }

            if ($result['links_dropped'] > 0) {
                $line .= ' ' . lang(array('string' => '{var:1} links pointed to a page that was not carried.', 'vars' => number_format($result['links_dropped'])));
            }

            if ($result['groups_dropped'] > 0) {
                $line .= ' ' . lang(array('string' => '{var:1} settings named a contact group of the source site and now have no contact group.', 'vars' => number_format($result['groups_dropped'])));
            }

            if ($result['records_dropped'] > 0) {
                $line .= ' ' . lang(array('string' => '{var:1} settings named a product group, calendar or product of the source site and are now not set.', 'vars' => number_format($result['records_dropped'])));
            }

            foreach ($result['warnings'] as $warning) {
                $line .= ' ' . (string)$warning;
            }

            $liveform->add_notice(h($line));
        }

        if ($design_count > 0) {
            if ($message_detail != '') {
                $message_detail .= ', ';
            }

            $message_detail .= lang(array('string' => '{var:1} Design{suffix:1}', 'vars' => number_format($design_count), 'suffix' => ($design_count > 1) ? 's' : ''));
        }
    }

    if (!$carry_designs && ($left_out_styles > 0 || $left_out_pages > 0)) {
        $liveform->add_notice(h(lang(array('string' => '{var:1} design styles and {var:2} design pages were not copied. Tick Designs to carry them.', 'vars' => array(number_format($left_out_styles), number_format($left_out_pages))))));
    }

    if ($message_detail !== '') {
        log_activity(lang(array('string'=>'migration was completed ({var:1})','vars'=>$message_detail)), USER_USERNAME);

        $liveform->add_notice(lang(array('string'=>'The items that you requested have been migrated ({var:1}).','vars'=>h($message_detail))));
    } elseif (!($carry_designs && $designs) && ($left_out_styles + $left_out_pages) === 0) {
        $liveform->add_notice(lang('No items to migrate were found on the source site.'));
    }

    // Forward user back to migration screen.
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/migration.php');
}

// Create function that will be responsible for using cURL to send API request.
// Properties:
// url: The API URL
// request: An array of values that this function will convert to JSON.
function send_api_request($properties)
{
    $url = $properties['url'];
    $request = $properties['request'];

    // A request that failed in cURL, an HTTP error page or a body that is
    // not JSON comes back with an empty status and the reason, which the
    // callers show as a communication error.
    return pg_migration_response(pg_curl_run('POST', $url, pg_migration_request_options(encode_json($request))));
}