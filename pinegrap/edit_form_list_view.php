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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/form_item_view_form.php');
$user = validate_user();
validate_area_access($user, 'user');

// The page is one value; one sent as an array (?page_id[]=x) counts as not
// given: it ended in an error page.
pg_request_single_values(array('page_id'));

// Get various properties for page that we will use in various places below.
// Every read and write below takes $page['id'], the page whose folder rights
// are checked: a page id read again from $_GET or $_POST could differ from
// $_REQUEST (a cookie or another request_order) and reach another page.
$page = db_item(
    "SELECT
        page_id AS id,
        page_name AS name,
        page_folder AS folder_id,
        page_style AS style_id,
        mobile_style_id AS mobile_style_id,
        page_type
    FROM page
    WHERE page_id = '" . e($_REQUEST['page_id'] ?? '') . "'");

// Only a form list view page has a form list view to edit: any other page
// has no form_list_view_pages row, and a save would write one for it.
if (!$page || $page['page_type'] !== 'form list view') {
    output_error(lang('Sorry, the page could not be found.'), 404);
}

// validate user's access
if (pg_page_edit_access($page['id'], $page['folder_id']) == false) {
    log_activity(lang('access denied to edit form list view because user does not have access to modify folder that form list view is in'), $_SESSION['sessionusername']);
    output_error(lang('Access was denied, because you do not have access to modify the folder that the form list view is in.'));
}

// get custom form page and folder, in order to validate user's access
$query = "SELECT
            form_list_view_pages.custom_form_page_id,
            page.page_folder,
            custom_form_pages.form_name
         FROM form_list_view_pages
         LEFT JOIN page ON form_list_view_pages.custom_form_page_id = page.page_id
         LEFT JOIN custom_form_pages ON form_list_view_pages.custom_form_page_id = custom_form_pages.page_id
         WHERE
            (form_list_view_pages.page_id = ?)
            AND (form_list_view_pages.collection = 'a')";
$result = db_q($query, array((string) $page['id'])) or output_error('Query failed.');
$row = mysqli_fetch_assoc($result);

// A form list view saved before its first edit has no row yet.
if (!$row) {
    $row = array('custom_form_page_id' => '', 'page_folder' => '', 'form_name' => null);
}

$custom_form_page_id = $row['custom_form_page_id'];
$custom_form_folder_id = $row['page_folder'];
$custom_form_name = $row['form_name'];

// validate user's access to custom form
if (pg_page_edit_access($custom_form_page_id, $custom_form_folder_id) == false) {
    log_activity(lang('access denied to edit form list view because user does not have access to modify folder that custom form is in'), $_SESSION['sessionusername']);
    output_error(lang('Access was denied, because you do not have access to modify the folder that the custom form is in.'));
}

// Get the current style that is shown for this page for this user, so we can figure
// out the collection.  This might be the style that a designer is previewing
// or the activated style if the user is not previewing a style.
$preview_style = get_preview_style(array(
    'page_id' => $page['id'],
    'folder_id' => $page['folder_id'],
    'page_style_id' => $page['style_id'],
    'page_mobile_style_id' => $page['mobile_style_id'],
    'device_type' => $_SESSION['software']['device_type']));

// Get the collection for the style so we can show/save data for the
// right collection
$collection = db_value("SELECT collection FROM style WHERE style_id = '" . e($preview_style['id']) . "'");

// if form has not been submitted
if (!$_POST) {

    $form = new liveform('edit_form_list_view');

    // Get activated style in order to figure out if the user is editing fields
    // for a collection that is different from the activated collection.

    $activated_style = get_activated_style(array(
        'page_id' => $page['id'],
        'folder_id' => $page['folder_id'],
        'page_style_id' => $page['style_id'],
        'page_mobile_style_id' => $page['mobile_style_id'],
        'device_type' => $_SESSION['software']['device_type']));

    $activated_collection = db_value("SELECT collection FROM style WHERE style_id = '" . e($activated_style['id']) . "'");

    $collection_field_marker = '';

    // If the user is editing fields for a collection that is different from
    // the activated collection, then add warning, so user understands.
    if ($activated_collection != $collection) {
        $form->add_notice(lang('You are currently previewing a Page Style that has a different collection than the activated Page Style. This means that updates to the collection field marked below, will not affect the production Page. Once the new Page Style is activated, then the updates will go live. However, updates to any other fields will go live instantly. You can find more info about collections under the Page Style help.'));

        // Show marker next to collection fields, so user understands which
        // fields are collection fields.
        $collection_field_marker = ' <span class="fg-success">' . lang('Collection Field') . '</span>';
    }

    // Get collection A info for this form list view.  We get the collection A
    // info even if the style is set to collection B, because we only support
    // collection B for the 4 HTML/layout fields for now.
    $query =
        "SELECT
            custom_form_page_id,
            header,
            layout,
            footer,
            order_by_1_standard_field,
            order_by_1_form_field_id,
            order_by_1_type,
            order_by_2_standard_field,
            order_by_2_form_field_id,
            order_by_2_type,
            order_by_3_standard_field,
            order_by_3_form_field_id,
            order_by_3_type,
            maximum_number_of_results,
            maximum_number_of_results_per_page,
            search,
            search_label,
            search_advanced,
            search_advanced_show_by_default,
            search_advanced_layout,
            browse,
            browse_show_by_default_form_field_id,
            show_results_by_default
        FROM form_list_view_pages
        WHERE
            (page_id = ?)
            AND (collection = 'a')";
    $result = db_q($query, array((string) $page['id'])) or output_error('Query failed.');

    // if there is not a record for this form list view, then this is the first time it is being edited
    if (mysqli_num_rows($result) == 0) {
        $first_edit = true;
    } else {
        $first_edit = false;
    }

    // A first edit has no row: every setting starts empty.
    $row = mysqli_fetch_assoc($result) ?: array();

    $custom_form_page_id = $row['custom_form_page_id'] ?? '';
    $header = $row['header'] ?? '';
    $layout = $row['layout'] ?? '';
    $footer = $row['footer'] ?? '';
    $order_by_1_standard_field = $row['order_by_1_standard_field'] ?? '';
    $order_by_1_form_field_id = $row['order_by_1_form_field_id'] ?? '';
    $order_by_1_type = $row['order_by_1_type'] ?? '';
    $order_by_2_standard_field = $row['order_by_2_standard_field'] ?? '';
    $order_by_2_form_field_id = $row['order_by_2_form_field_id'] ?? '';
    $order_by_2_type = $row['order_by_2_type'] ?? '';
    $order_by_3_standard_field = $row['order_by_3_standard_field'] ?? '';
    $order_by_3_form_field_id = $row['order_by_3_form_field_id'] ?? '';
    $order_by_3_type = $row['order_by_3_type'] ?? '';
    $maximum_number_of_results = $row['maximum_number_of_results'] ?? '';
    $maximum_number_of_results_per_page = $row['maximum_number_of_results_per_page'] ?? '';
    $search = $row['search'] ?? '';
    $search_label = $row['search_label'] ?? '';
    $search_advanced = $row['search_advanced'] ?? '';
    $search_advanced_show_by_default = $row['search_advanced_show_by_default'] ?? '';
    $search_advanced_layout = $row['search_advanced_layout'] ?? '';
    $browse = $row['browse'] ?? '';
    $browse_show_by_default_form_field_id = $row['browse_show_by_default_form_field_id'] ?? '';
    $show_results_by_default = $row['show_results_by_default'] ?? '';

    // If the style is set to collection b, then get page type properties for that collection.
    if ($collection == 'b') {

        // A view never saved while a collection B style was previewed has no
        // collection B row yet: its four fields start empty.
        $properties = get_page_type_properties($page['id'], 'form list view', 'b') ?: array();

        // We only currently support collections for the 4 fields below,
        // so that is why we only override those properties for collection B.
        $header = $properties['header'] ?? '';
        $layout = $properties['layout'] ?? '';
        $footer = $properties['footer'] ?? '';
        $search_advanced_layout = $properties['search_advanced_layout'] ?? '';

    }

    // if order by is a standard field, use standard field value
    if ($order_by_1_standard_field) {
        $order_by_1 = $order_by_1_standard_field;

    // else order by is a custom field, use custom form field id
    } else {
        $order_by_1 = $order_by_1_form_field_id;
    }

    $output_order_by_1_type_style = '';

    // if order by is blank or random, then hide ascending/descending pick list
    if (($order_by_1 == '0') || ($order_by_1 == 'random')) {
        $output_order_by_1_type_style = ' style="display: none"';
    }

    // if order by is a standard field, use standard field value
    if ($order_by_2_standard_field) {
        $order_by_2 = $order_by_2_standard_field;

    // else order by is a custom field, use custom form field id
    } else {
        $order_by_2 = $order_by_2_form_field_id;
    }

    $output_order_by_2_type_style = '';

    // if order by is blank or random, then hide ascending/descending pick list
    if (($order_by_2 == '0') || ($order_by_2 == 'random')) {
        $output_order_by_2_type_style = ' style="display: none"';
    }

    // if order by is a standard field, use standard field value
    if ($order_by_3_standard_field) {
        $order_by_3 = $order_by_3_standard_field;

    // else order by is a custom field, use custom form field id
    } else {
        $order_by_3 = $order_by_3_form_field_id;
    }

    $output_order_by_3_type_style = '';

    // if order by is blank or random, then hide ascending/descending pick list
    if (($order_by_3 == '0') || ($order_by_3 == 'random')) {
        $output_order_by_3_type_style = ' style="display: none"';
    }

    // if maximum number of results is 0, then set to empty string
    if ($maximum_number_of_results == 0) {
        $maximum_number_of_results = '';
    }

    // if this is the first time that this form list view is being edited, then set default value for maximum number of results per page
    if ($first_edit == true) {
        $maximum_number_of_results_per_page = 100;
    }

    // if maximum number of results per page is 0, then set to empty string
    if ($maximum_number_of_results_per_page == 0) {
        $maximum_number_of_results_per_page = '';
    }

    // the standard fields the view can sort and filter by
    $standard_fields = pg_form_list_view_fields();

    // get custom fields
    $query =
        "SELECT
            id,
            name,
            type,
            label,
            wysiwyg
        FROM form_fields
        WHERE
            (page_id = ?)
            AND (type != 'information')
            AND (name != '')
        ORDER BY sort_order";
    $result = db_q($query, array((string) $custom_form_page_id)) or output_error('Query failed.');

    $custom_fields = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $custom_fields[] = $row;
    }

    // get filters
    $query =
        "SELECT
            form_field_id,
            standard_field,
            operator,
            value,
            dynamic_value,
            dynamic_value_attribute
        FROM form_list_view_filters
        WHERE page_id = ?
        ORDER BY id";
    $result = db_q($query, array((string) $page['id'])) or output_error('Query failed.');

    $filters = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $filters[] = $row;
    }

    // Every field of the form, the ones this screen does not offer included: a
    // filter on one of those is applied, one on a field outside them closes
    // the list.
    $form_fields = db_items("SELECT id FROM form_fields WHERE page_id = '" . e($custom_form_page_id) . "'");

    $output_filters_for_javascript = '';
    $count = 0;

    // loop through filters in order to prepare output for javascript
    foreach ($filters as $filter) {
        // get field type
        $field_type = '';

        // if a standard field was selected for filter
        if ($filter['standard_field'] != '') {
            $field = $filter['standard_field'];

            // get field type by looping through standard fields, so that we know how to prepare data for output
            foreach ($standard_fields as $standard_field) {
                // if this is the standard field that was selected for this filter, then set field type and break out of loop
                if ($standard_field['value'] == $filter['standard_field']) {
                    $field_type = $standard_field['type'];
                    break;
                }
            }

        // else a custom field was selected for the filter
        } else {
            $field = $filter['form_field_id'];

            // get field type by looping through custom fields, so that we know how to prepare data for output
            foreach ($custom_fields as $custom_field) {
                // if this is the custom field that was selected for this filter, then set field type and break out of loop
                if ($custom_field['id'] == $filter['form_field_id']) {
                    $field_type = $custom_field['type'];
                    break;
                }
            }
        }

        // if dynamic value attribute is equal to 0, then set to empty string
        if ($filter['dynamic_value_attribute'] == 0) {
            $filter['dynamic_value_attribute'] = '';
        }

        // Why this filter closes the list, if it does ('field' or 'operator').
        $problem = pg_form_list_view_filter_problem($filter, $form_fields, $standard_fields);

        $output_filters_for_javascript .=
            'filters[' . $count . '] = new Array();
            filters[' . $count . ']["problem"] = "' . $problem . '";
            filters[' . $count . ']["field"] = "' . escape_javascript($field) . '";
            filters[' . $count . ']["operator"] = "' . $filter['operator'] . '";
            filters[' . $count . ']["value"] = "' . escape_javascript(pg_form_list_view_filter_value_for_screen($filter['value'], $field_type)) . '";
            filters[' . $count . ']["dynamic_value"] = "' . $filter['dynamic_value'] . '";
            filters[' . $count . ']["dynamic_value_attribute"] = "' . $filter['dynamic_value_attribute'] . '";' . "\n";

        $count++;
    }

    // The form's fields, the standard fields and a sample line per format for
    // the variables card; each entry types its token in at the cursor of the
    // header, layout or footer editor last focused.
    $variables_help = pg_cf_variables_help($custom_form_page_id);

    // initialize array for storing field options for filters
    $field_options = array();
    $field_options[] = array('name' => lang('System Fields'), 'value' => '<optgroup>');

    $output_advanced_search_available_standard_fields = '';

    // loop through all standard fields
    foreach ($standard_fields as $standard_field) {
        $field_options[] = array('name' => $standard_field['name'], 'value' => $standard_field['value'], 'type' => $standard_field['type']);
    }

    // The advanced search's layout may name every standard field.
    foreach (get_standard_fields_for_view() as $standard_field) {
        $output_advanced_search_available_standard_fields .= '<li class="list-group-item py-1" >{{name: \'' . h($standard_field['value']) . '\'}}</li>';
    }

    $field_options[] = array('name' => '', 'value' => '</optgroup>');
    $field_options[] = array('name' => lang('Form Fields'), 'value' => '<optgroup>');

    $output_advanced_search_available_custom_fields = '';

    // loop through all custom fields
    foreach ($custom_fields as $custom_field) {
        $field_options[] = array('name' => $custom_field['name'], 'value' => $custom_field['id'], 'type' => $custom_field['type']);
        $output_advanced_search_available_custom_fields .= '<li class="list-group-item py-1" >{{name: \'' . h($custom_field['name']) . '\'}}</li>';
    }

    $field_options[] = array('name' => '', 'value' => '</optgroup>');

    $output_field_options_for_javascript = '';
    $count = 0;

    // loop through all field options in order to prepare javascript array
    foreach ($field_options as $field_option) {
        $output_field_options_for_javascript .=
            'field_options[' . $count . '] = new Array();
            field_options[' . $count . ']["name"] = "' . escape_javascript($field_option['name']) . '";
            field_options[' . $count . ']["value"] = "' . escape_javascript($field_option['value']) . '";
            field_options[' . $count . ']["type"] = "' . escape_javascript($field_option['type'] ?? '') . '";' . "\n";

        // if there are value options, then add value options to javascript array
        if (isset($field_option['value_options']) == true) {
            $output_field_options_for_javascript .=
                'field_options[' . $count . ']["value_options"] = new Array();' . "\n";

            $count_2 = 0;

            // loop through value options in order to add options to javascript array
            foreach ($field_option['value_options'] as $value_option) {
                $output_field_options_for_javascript .=
                    'field_options[' . $count . ']["value_options"][' . $count_2 . '] = new Array();
                    field_options[' . $count . ']["value_options"][' . $count_2 . ']["name"] = "' . escape_javascript($value_option['name']) . '";
                    field_options[' . $count . ']["value_options"][' . $count_2 . ']["value"] = "' . escape_javascript($value_option['value']) . '";' . "\n";

                $count_2++;
            }
        }

        $count++;
    }

    $output_javascript =
        '<script>
            var last_filter_number = 0;
                var filters = new Array();
                ' . $output_filters_for_javascript . '
                var field_options = new Array();
                ' . $output_field_options_for_javascript . '
                window.onload = initialize_filters;
        </script>';

    // Put the javascript into the head of the document.
    $output_header = preg_replace('/(<\/head>)/i', $output_javascript .'$1', pg_page_shell([
        'title'=> lang('Edit Form List View'),
        'extra classes'=>'design pg-measure-edit',
        'icon'=>'design',
        'heading'=>lang('Edit Form List View'),
        'heading_description' => lang('Update this page\'s display of data from multiple submitted forms.'),
        'cancel'=>array('enable'=>'true','url'=>pg_send_to_url('edit_page.php?id=' . (int)$page['id']))
    ,
            'breadcrumb' => array(array('label' => lang('All My Pages'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_pages.php'), array('label' => lang('Edit Form List View'))),
        ]) . '<main id="content" class="container-fluid">' );

    // Get MySQL version so we can know if advanced search and browse are supported.
    $query = "SELECT VERSION()";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
    $row = mysqli_fetch_row($result);
    $mysql_version = $row[0];

    $mysql_version_parts = explode('.', $mysql_version);
    $mysql_major_version = $mysql_version_parts[0];
    $mysql_minor_version = $mysql_version_parts[1];

    // Assume that MySQL version is old until we find out otherwise.
    $mysql_version_new = false;

    // If the MySQL version is at least 4.1 then remember that MySQL version is new.
    if (
        (
            ($mysql_major_version == 4)
            && ($mysql_minor_version >= 1)
        )
        || ($mysql_major_version >= 5)
    ) {
        $mysql_version_new = true;
    }

    // If the MySQL version is new then prepare hidden field so that JavaScript knows what to do.
    if ($mysql_version_new == true) {
        $output_mysql_version_new_hidden_field = '<input type="hidden" id="mysql_version_new" name="mysql_version_new" value="true" />';

    // Otherwise the MySQL version is old so prepare hidden field with value for that.
    } else {
        $output_mysql_version_new_hidden_field = '<input type="hidden" id="mysql_version_new" name="mysql_version_new" value="false" />';
    }

    $output_search_checked = '';

    // Assume that various rows of fields should be hidden until we find out otherwise.
    $output_search_advanced_row_style = ' style="display: none"';

    // If search is enabled, then check check box and determine if other rows should be shown.
    if ($search == 1) {
        $output_search_checked = ' checked="checked"';


        // If the MySQL version is new then prepare advanced search.
        if ($mysql_version_new == true) {
            $output_search_advanced_row_style = '';
        }
    }

    $output_search_advanced_checked = '';

    // If advanced search is enabled, then check check box.
    if ($search_advanced == 1) {
        $output_search_advanced_checked = ' checked="checked"';
    }

    $output_search_advanced_show_by_default_checked = '';

    // If show by default is enabled, then check check box.
    if ($search_advanced_show_by_default == 1) {
        $output_search_advanced_show_by_default_checked = ' checked="checked"';
    }

    $output_browse_container_style = ' style="display: none"';

    // If the MySQL version is new then prepare browse.
    // The browse field list is always shown on this screen.
    $calendar_view_calendars_row_style = '';

    if ($mysql_version_new == true) {
        // Show browse container.
        $output_browse_container_style = '';

        $output_browse_checked = '';

        // Assume that browse rows should be hidden until we find out otherwise.

        // If browse is enabled, then check check box and show browse rows.
        if ($browse == 1) {
            $output_browse_checked = ' checked="checked"';
        }

        // Get current active browse fields so that we know which need to be checked.
        $query =
            "SELECT
                form_field_id,
                number_of_columns,
                sort_order,
                shortcut,
                date_format
            FROM form_list_view_browse_fields
            WHERE page_id = ?";
        $result = db_q($query, array((string) $page['id'])) or output_error('Query failed.');

        $browse_fields = array();

        while ($row = mysqli_fetch_assoc($result)) {
            $browse_fields[$row['form_field_id']] = $row;
        }

        $output_browse_show_by_default_form_field_id_options = '<option value="">-' . lang(array('string'=>'Select {var:1}','vars'=>lang('form field'))) . '-</option>';
        $output_browse_field_rows = '';

        // Loop through the custom form fields in order to prepare options for show by default pick list
        // and to output an option in the browse fields for each one.
        foreach ($custom_fields as $field) {
            // If this field is not a text area or the rich-text editor is disabled for the text area,
            // then continue to output option for this field.
            if (($field['type'] != 'text area') || ($field['wysiwyg'] == 0)) {
                $output_label = $field['label'];

                // If the last character of the label if a colon, then remove the colon,
                // because the label will eventually appear in a pick list so a colon does not make sense.
                if (mb_substr($output_label, -1) == ':') {
                    $output_label = mb_substr($output_label, 0, -1);
                }

                // If the label is not blank, then continue to process this field.
                if ($output_label != '') {
                    $output_selected = '';

                    // If this field is the show by default field, then select it.
                    if ($field['id'] == $browse_show_by_default_form_field_id) {
                        $output_selected = ' selected="selected"';
                    }

                    // Add option for show by default pick list for this field.
                    $output_browse_show_by_default_form_field_id_options .= '<option value="' . $field['id'] . '"' . $output_selected . '>' . h($output_label) . '</option>';

                    $output_checked = '';
                    $output_shortcut_checked = '';
                    $output_number_of_columns_cell_style = 'display: none';
                    $output_sort_order_cell_style = 'display: none';
                    $output_sort_order_ascending_selected = ' selected = "selected"';
                    $output_sort_order_descending_selected = '';
                    $output_shortcut_cell_style = 'display: none';
                    $output_date_format_cell_style = 'display: none';
                    $output_date_format_field = '';

                    // If this browse field is date or date & time field then include date format field.
                    if (($field['type'] == 'date') || ($field['type'] == 'date and time')) {
                        $output_date_format_field = 
                            '<label for="browse_field_' . $field['id'] . '_date_format" class="form-label">' . lang('Format') . '</label>
                            <input value="' . h(isset($browse_fields[$field['id']]) ? $browse_fields[$field['id']]['date_format'] : '') . '" name="browse_field_' . $field['id'] . '_date_format" id="browse_field_' . $field['id'] . '_date_format" type="text" class="form-control" size="20" maxlength="255" />';
                    }

                    // If this field is an active browse field, then check check box.
                    if (isset($browse_fields[$field['id']]) == true) {
                        $output_checked = ' checked="checked"';

                        $output_number_of_columns_cell_style = '';
                        $output_sort_order_cell_style = '';

                        switch ($browse_fields[$field['id']]['sort_order']) {
                            case 'ascending':
                                $output_sort_order_ascending_selected = ' selected = "selected"';
                                break;

                            case 'descending':
                                $output_sort_order_descending_selected = ' selected = "selected"';
                                break;
                        }

                        $output_shortcut_cell_style = '';

                        // If shortcut is enabled, then check it.
                        if ($browse_fields[$field['id']]['shortcut'] == 1) {
                            $output_shortcut_checked = ' checked="checked"';
                        }

                        // If this browse field is date or date & time field
                        // then show date format cell.
                        if (($field['type'] == 'date') || ($field['type'] == 'date and time')) {
                            $output_date_format_cell_style = '';
                        }
                    }

                    $output_number_of_columns = isset($browse_fields[$field['id']]) ? $browse_fields[$field['id']]['number_of_columns'] : '';

                    // If the number of columns is blank or 0, then set it to the default.
                    if (($output_number_of_columns == 0) || ($output_number_of_columns == '')) {
                        $output_number_of_columns = '3';
                    }

                    $output_browse_field_rows .=
                        '<div class="form-field">
                            <input type="checkbox" id="browse_field_' . $field['id'] . '" name="browse_field_' . $field['id'] . '" value="1"' . $output_checked . ' class="check collapse-switcher" data-bs-target="#browse_field_' . $field['id'] . '_row" onclick="show_or_hide_edit_form_list_view_browse_field(' . $field['id'] . ')"/>
                            <label class="" for="browse_field_' . $field['id'] . '">' . h($output_label) . '</label>
                        </div>
                        <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="browse_field_' . $field['id'] . '_row">
                            <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                            <div class="popover-body">
                                <div class="row">
                                    <div class="col-12 lg:col-6 xl:col-4 my-1" id="browse_field_' . $field['id'] . '_number_of_columns_cell" style="' . $output_number_of_columns_cell_style . '" >
                                        <label for="browse_field_' . $field['id'] . '_number_of_columns" class="form-label">' . lang('Columns') . '</label>
                                        <input value="' . $output_number_of_columns . '" name="browse_field_' . $field['id'] . '_number_of_columns" id="browse_field_' . $field['id'] . '_number_of_columns" type="text" class="form-control" size="2" maxlength="3" />
                                    </div>
                                    <div class="col-12 lg:col-6 xl:col-4 my-1" id="browse_field_' . $field['id'] . '_sort_order_cell" style="' . $output_sort_order_cell_style . '">
                                        <label for="browse_field_' . $field['id'] . '_sort_order" class="form-label">' . lang('Sorting') . '</label>
                                        <select class="form-control" name="browse_field_' . $field['id'] . '_sort_order" id="browse_field_' . $field['id'] . '_sort_order"><option value="ascending"' . $output_sort_order_ascending_selected . '>' . lang('Ascending') . '</option><option value="descending"' . $output_sort_order_descending_selected . '>' . lang('Descending') . '</option></select>
                                    </div>
                                    <div class="col-12 lg:col-6 xl:col-4 my-1" id="browse_field_' . $field['id'] . '_date_format_cell" style="' . $output_date_format_cell_style . '">
                                        ' . $output_date_format_field . '
                                    </div>
                                    <div class="col-12 my-3" id="browse_field_' . $field['id'] . '_shortcut_cell" style="' . $output_shortcut_cell_style . '">
                                        <div class="form-field">
                                            <input type="checkbox" id="browse_field_' . $field['id'] . '_shortcut" name="browse_field_' . $field['id'] . '_shortcut" value="1"' . $output_shortcut_checked . ' class="check" />
                                            <label class="" for="browse_field_' . $field['id'] . '_shortcut">' . lang('Shortcut') . '</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>';
                }
            }
        }
    }

    $output_show_results_by_default_checked = '';

    // If show results by default is enabled, then check check box.
    if ($show_results_by_default == 1) {
        $output_show_results_by_default_checked = ' checked="checked"';
    }

    // The header field's id is "header_content", not "header": the control
    // panel header already carries an id of "header", and the editor is
    // attached by id.

    print $output_header . '
    
    <script type="text/javascript" language="JavaScript 1.2">

        //We add new language data to translate object
        translate["contains"] = "' . lang('contains') . '";
        translate["does not contain"] = "' . lang('does not contain') . '";
        translate["is equal to"] = "' . lang('is equal to') . '";
        translate["is not equal to"] = "' . lang('is not equal to') . '";
        translate["is less than"] = "' . lang('is less than') . '";
        translate["is less than or equal to"] = "' . lang('is less than or equal to') . '";
        translate["is greater than"] = "' . lang('is greater than') . '";
        translate["is greater than or equal to"] = "' . lang('is greater than or equal to') . '";
        translate["Current Date"] = "' . lang('Current Date') . '";
        translate["Current Date & Time"] = "' . lang('Current Date & Time') . '";
        translate["Day(s) Ago"] = "' . lang('Day(s) Ago') . '";
        translate["Current Time"] = "' . lang('Current Time') . '";
        translate["Viewer"] = "' . lang('Viewer') . '";
        translate["Viewer\'s E-mail Address"] = "' . lang('Viewer\'s E-mail Address') . '";
    </script>
            <div class="row">
            <div class="col-12">
                ' . $form->get_messages() . '
                <dialog class="dialog dialog-xl" id="hints" aria-labelledby="hints_title">
                            <div class="dialog-header">
                                <h5 class="dialog-title" id="hints_title">' . lang('Hints') . '</h5>
                                <button type="button" title="' . lang('Close') . '" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
                            </div>
                            <div class="dialog-body ">
                                <div class="row">
                                    <div class="col-12 my-5">
                                        <p>' . lang('Copy tags from Fields and paste in the layout below.') . '</p>
                                        <p>' . lang('To link to a Form Item View Page, create a link and set the link URL to ^^form_item_view^^ (e.g. &lt;a href="^^form_item_view^^"&gt;Example&lt;/a&gt;). The system will then automatically create a URL. If the link does not work then make sure that a Form Item View Page is set in the page properties for this Form List View.') . '</p>
                                        <p>' . lang('Use the following URL format to link to files and embed images') . ':</p>
                                        <p class="mt-3 mb-7 p-5 bg-black rounded-4 fg-white">{path}^^example^^</p>
                                        <p>' . lang('Use the following format to output different content depending on whether there is a value or not') . ':</p>
                                        <p class="mt-3 mb-7 p-5 bg-black rounded-4 fg-white">[[' . lang('There is a value') . ': ^^example^^ || ' . lang('There is not a value') . ']]</p>
                                        <p>' . lang('Use the following format to output different content depending on whether Comparison Operators.') . ' ("==","===","!=","<>","!==","<",">","<=",">="):</p>
                                        <p class="mt-3 mb-7 p-5 bg-black rounded-4 fg-white">{if ^^example^^ == \'VALUE\'} ' . lang('Equal') . ' {else} ' . lang('Not Equal') . ' {endif}<br/>{if ^^example^^ == \'VALUE\'} ' . lang('Equal') . ' {endif}</p>
                                        <p>' . lang(array('string'=>'Use the following format to customize the date format for date and date & time fields. The format can either be a {var:1} or "relative" for a relative time (e.g. "2 minutes ago", "2 minutes from now").','vars'=>lang('<a href="http://php.net/manual/en/function.date.php" target="_blank">PHP date format</a>'))) . '</p>
                                        <p class="mt-3 mb-7 p-5 bg-black rounded-4 fg-white">^^submitted_date_and_time^^%%l, F j, Y \a\t g:i A%%<br />^^submitted_date_and_time^^%%relative%%</p>
                                        <p>' . lang('Use the following format to print one text for a ticked check box and another for an empty one; either text may be left empty.') . '</p>
                                        <p class="mt-3 mb-7 p-5 bg-black rounded-4 fg-white">' . h('^^example^^%%' . lang('Yes') . '|' . lang('No') . '%%') . '</p>
                                        <p>' . lang('Use the following URL format to link directly to the newest comment') . ':</p>
                                        <p class="mt-3 mb-7 p-5 bg-black rounded-4 fg-white">#c-^^newest_comment_id^^</p>
                                    </div>
                                </div>
                            </div>
                </dialog>
                
                <dialog class="dialog dialog-xl" id="hints_for_advanced_search" aria-labelledby="hints_for_advanced_search_title">
                            <div class="dialog-header">
                                <h5 class="dialog-title" id="hints_for_advanced_search_title">' . lang('Hints') . '</h5>
                                <button type="button" title="' . lang('Close') . '" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
                            </div>
                            <div class="dialog-body ">
                                <div class="row">
                                    <div class="col-12 my-5">
                                        <p>' . lang('Copy tags from Fields and paste in the layout below.') . '</p>
                                        <p>' . lang('You may add additional properties to any field for further customization. See help for available properties.') . '</p>
                                    </div>
                                </div>
                            </div>
                </dialog>
                <form action="edit_form_list_view.php" method="post">
                    ' . get_token_field() . '
                    <input type="hidden" name="send_to" value="' . h(($_GET['send_to'] ?? '')) . '" />
                    <input type="hidden" name="page_id" value="' . h($page['id']) . '" />
                    <input type="hidden" id="last_filter_number" name="last_filter_number" value="0" />
                    ' . $output_mysql_version_new_hidden_field . '
                    <div class="row">
                        <div class="col-12 lg:col-8 2xl:col-9 order-1">
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                ' . lang('Field Options') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <div class="row">
                                        <div class="col-12 my-3">
                                            <div class="form-text text-start">' . lang(array('string'=>'Header (code that is outputted before the list of Submitted Forms){var:1}','vars'=>$collection_field_marker)) . '</div>
                                            <textarea id="header_content" name="header_content" aria-label="' . h(lang('Header')) . '">' . h($header) . '</textarea>
                                            ' . pg_code_editor_attach(array('id' => 'header_content', 'code_type' => 'mixed')) . '
                                        </div>
                                        <div class="col-12 my-3">
                                            <div class="form-text text-start">' . lang(array('string'=>'Display layout of submitted form data fields within View{var:1}','vars'=>$collection_field_marker)) . '</div>
                                            <textarea id="layout" name="layout" aria-label="' . h(lang('Layout')) . '">' . h($layout) . '</textarea>
                                            ' . pg_code_editor_attach(array('id' => 'layout', 'code_type' => 'mixed')) . '
                                        </div>
                                        <div class="col-12 my-3">
                                            <div class="form-text text-start">' . lang(array('string'=>'Footer (code that is outputted after the list of Submitted Forms){var:1}','vars'=>$collection_field_marker)) . '</div>
                                            <textarea id="footer_content" name="footer_content" aria-label="' . h(lang('Footer')) . '">' . h($footer) . '</textarea>
                                            ' . pg_code_editor_attach(array('id' => 'footer_content', 'code_type' => 'mixed')) . '
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                ' . lang('Sort & Filter Options') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <div class="row">
                                        <div class="col-12 my-3">
                                            <div class="row g-2 align-items-center my-3">
                                                <label for="order_by_1" class="col-12 md:col form-label mb-0">' . lang('Summarize by') . '</label>
                                                <div class="col-12 md:col"><select class="form-control" id="order_by_1" name="order_by_1" onchange="change_order_by(1)">' . select_order_by($order_by_1, pg_form_list_view_order_fields(), $custom_fields, TRUE) . '</select></div>
                                                <label for="order_by_1_type" class="col-12 md:col form-label mb-0">' . lang('order by') . '</label>
                                                <div class="col-12 md:col"><select class="form-control" id="order_by_1_type" name="order_by_1_type"' . $output_order_by_1_type_style . '>' . select_order_by_type($order_by_1_type) . '</select></div>
                                            </div>
                                            <div class="row g-2 align-items-center my-3">
                                                <label for="order_by_2" class="col-12 md:col form-label mb-0">' . lang('and then by') . '</label>
                                                <div class="col-12 md:col"><select class="form-control" id="order_by_2" name="order_by_2" onchange="change_order_by(2)">' . select_order_by($order_by_2, pg_form_list_view_order_fields(), $custom_fields, FALSE) . '</select></div>
                                                <label for="order_by_2_type" class="col-12 md:col form-label mb-0">' . lang('order by') . '</label>
                                                <div class="col-12 md:col"><select class="form-control" id="order_by_2_type" name="order_by_2_type"' . $output_order_by_2_type_style . '>' . select_order_by_type($order_by_2_type) . '</select></div>
                                            </div>
                                            <div class="row g-2 align-items-center my-3">
                                                <label for="order_by_3" class="col-12 md:col form-label mb-0">' . lang('and finally by') . '</label>
                                                <div class="col-12 md:col"><select class="form-control" id="order_by_3" name="order_by_3" onchange="change_order_by(3)">' . select_order_by($order_by_3, pg_form_list_view_order_fields(), $custom_fields, FALSE) . '</select></div>
                                                <label for="order_by_3_type" class="col-12 md:col form-label mb-0">' . lang('order by') . '</label>
                                                <div class="col-12 md:col"><select class="form-control" id="order_by_3_type" name="order_by_3_type"' . $output_order_by_3_type_style . '>' . select_order_by_type($order_by_3_type) . '</select></div>
                                            </div>
                                        </div>
                                        <div class="col-12 pg-field-span-3 my-3">
                                            <label for="maximum_number_of_results" class="form-label">' . lang('Maximum Number of Results') . '</label>
                                            <input value="' . $maximum_number_of_results . '" type="text" name="maximum_number_of_results" id="maximum_number_of_results" class="form-control" size="7" maxlength="10" inputmode="numeric" data-inputmask-alias="integer" data-inputmask-allowminus="false" style="text-align: right;" />
                                            <div class="form-text">' . lang('leave blank for no limit') . '</div>
                                        </div>
                                        <div class="col-12 pg-field-span-3 my-3">
                                            <label for="maximum_number_of_results_per_page" class="form-label">' . lang('Maximum Number of Results Per Page') . '</label>
                                            <input value="' . $maximum_number_of_results_per_page . '" type="text" name="maximum_number_of_results_per_page" id="maximum_number_of_results_per_page" class="form-control" size="7" maxlength="10" inputmode="numeric" data-inputmask-alias="integer" data-inputmask-allowminus="false" style="text-align: right;" />
                                            <div class="form-text">' . lang('leave blank for no limit') . '</div>
                                        </div>
                                        <div class="col-12 my-3">
                                            <h4 class="pg-group-label">' . lang('Filters') . '</h4>
                                        </div>
                                        <div>
                                            <button type="button" onclick="create_filter()" class="button btn btn-solid theme-primary">' . lang('Add Filter') . '</button>' . get_date_picker_format() . pg_fields_script() . '
                                        </div>
                                        <div class="table-responsive">
                                            <table id="filter_table" class="chart_no_hover table pg-embedded-table">
                                                <thead>
                                                    <tr>
                                                        <th class="text-nowrap pg-embedded-table-text">' . lang('Field') . '</th>
                                                        <th class="text-nowrap pg-embedded-table-text">' . lang('Operator') . '</th>
                                                        <th class="text-nowrap pg-embedded-table-text">' . lang('Value') . '</th>
                                                        <th class="text-nowrap pg-embedded-table-text">' . lang('Dynamic Value') . '</th>
                                                        <th class="text-nowrap">&nbsp;</th>
                                                    </tr>
                                                </thead>
                                                <tbody></tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                ' . lang('Search & Browser Options') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <div class="row">
                                        <div class="col-12 my-3">
                                            <div class="form-field">
                                                <div class="switch"><input value="1"' . $output_search_checked . ' id="search" name="search" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#show_or_hide_edit_form_list_view_search" /></div>
                                                <label class="" for="search">' . lang('Enable Search') . '</label>
                                                <div class="form-text" for="search">' . lang('Allow Visitor to search data') . '</div>
                                            </div>
                                            <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="show_or_hide_edit_form_list_view_search">
                                                <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                                                <div class="popover-body">
                                                    <div class="row">
                                                        <div class="col-12 my-1">
                                                            <label for="search_label" class="form-label">' . lang('Label') . '</label>
                                                            <input name="search_label" id="search_label" type="text" value="' . h($search_label) . '" size="30" maxlength="100" class="form-control" />
                                                        </div>
                                                        <div class="col-12 my-3" id="search_advanced_row"' . $output_search_advanced_row_style . '>
                                                            <div class="form-field">
                                                                <div class="switch"><input value="1"' . $output_search_advanced_checked . ' id="search_advanced" name="search_advanced" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#show_or_hide_edit_form_list_view_search_advanced" /></div>
                                                                <label class="" for="search_advanced">' . lang('Enable Advanced Search') . '</label>
                                                            </div>
                                                            <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="show_or_hide_edit_form_list_view_search_advanced">
                                                                <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                                                                <div class="popover-body">
                                                                    <div class="row">
                                                                        <div class="col-12 my-1">
                                                                            <div class="form-field">
                                                                                <div class="switch"><input value="1"' . $output_search_advanced_show_by_default_checked . ' id="search_advanced_show_by_default" name="search_advanced_show_by_default" class="" type="checkbox" role="switch" onclick="if (this.checked == true) {document.getElementById(\'browse_show_by_default_form_field_id\').selectedIndex = 0}" /></div>
                                                                                <label class="" for="search_advanced_show_by_default">' . lang('Expand by Default') . '</label>
                                                                            </div>
                                                                        </div>
                                                                        <div class="col-12 my-1">
                                                                            <h4 class="pg-group-label">' . lang('All available fields for advanced search') . '</h4>
                                                                        </div>
                                                                        <div class="col-12 md:col-auto lg:col my-3">
                                                                            <p class="mb-0 fg-primary ">' . lang('System Fields') . '</p>
                                                                            <ul class="list-group overflow-auto pe-1" style="min-height:100px;height:150px;max-height:500px;resize: vertical;">
                                                                                ' . $output_advanced_search_available_standard_fields . '
                                                                            </ul>
                                                                        </div>
                                                                        <div class="col-12 md:col-auto lg:col my-3">
                                                                            <p class="mb-0 forms-color">' . lang('Form Fields') . '</p>
                                                                            <ul class="list-group overflow-auto pe-1" style="min-height:100px;height:150px;max-height:500px;resize: vertical;">
                                                                                ' . $output_advanced_search_available_custom_fields . '
                                                                            </ul>
                                                                        </div>
                                                                        <div class="col-12 md:col-auto lg:col my-3">
                                                                            <p class="mb-0 fg-success">' . lang('Buttons') . '</p>
                                                                            <ul class="list-group overflow-auto pe-1" style="min-height:100px;height:150px;max-height:500px;resize: vertical;">
                                                                                <li class="list-group-item py-1" >{{name: \'submit_button\'}}</li> 
                                                                                <li class="list-group-item py-1" >{{name: \'clear_button\'}}</li>
                                                                            </ul>
                                                                        </div>
                                                                        <div class="col-12 text-end my-3">
                                                                            <button type="button" class="btn btn-link pg-link-secondary" data-bs-toggle="dialog" data-bs-target="#hints_for_advanced_search"><span class="material-icons me-1" aria-hidden="true">info</span>' . lang('Hints') . '</button>
                                                                        </div>
                                                                        <div class="col mt-5">
                                                                            <div class="form-text text-start" id="search_advanced_layout_label">' . lang(array('string'=>'Layout of fields in advanced search{var:1}','vars'=>$collection_field_marker)) . '</div>
                                                                            <textarea id="search_advanced_layout" name="search_advanced_layout" aria-labelledby="search_advanced_layout_label">' . h($search_advanced_layout) . '</textarea>
                                                                            ' . pg_code_editor_attach(array('id' => 'search_advanced_layout', 'code_type' => 'mixed')) . '
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-12 my-3"' . $output_browse_container_style . '>
                                            <div class="form-field">
                                                <div class="switch"><input value="1"' . $output_browse_checked . ' id="browse" name="browse" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#show_or_hide_edit_form_list_view_browse" /></div>
                                                <label class="" for="browse">' . lang('Enable Browse') . '</label>
                                                <div class="form-text" for="browse">' . lang('Allow Visitor to browse data') . '</div>
                                            </div>
                                            <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="show_or_hide_edit_form_list_view_browse">
                                                <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                                                <div class="popover-body">
                                                    <div class="row">
                                                        <div class="col-12 pg-field-span-6 my-1">
                                                            <label for="browse_show_by_default_form_field_id" class="form-label">' . lang('Expand by Default') . '</label>
                                                            <select class="form-control" id="browse_show_by_default_form_field_id" name="browse_show_by_default_form_field_id" onchange="if (this.selectedIndex != 0) {document.getElementById(\'search_advanced_show_by_default\').checked = false}">' . $output_browse_show_by_default_form_field_id_options . '</select>
                                                        </div>
                                                        <div class="col-12 my-3" id="calendar_view_calendars_row" style="' . $calendar_view_calendars_row_style . '">
                                                            <h5 class="pg-group-label">' . lang('Select Fields') . '</h5>
                                                            <div class="card multiselect-checkbox-container rounded-0 mb-7">
                                                                <div class="card-body overflow-auto" >
                                                                    ' . $output_browse_field_rows . '
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-12 my-3">
                                            <div class="form-field">
                                                <div class="switch"><input value="1"' . $output_show_results_by_default_checked . ' id="show_results_by_default" name="show_results_by_default" class="" type="checkbox" role="switch" /></div>
                                                <label class="" for="show_results_by_default">' . lang('Show Results by Default') . '</label>
                                                <div class="form-text" for="show_results_by_default">' . lang('Show all results before Visitor filters results by browsing or searching') . '</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 lg:col-4 2xl:col-3 order-2">
                            <!-- 3.3rem: the fixed control panel header covers the top of the window. -->
                            <div class="position-sticky" style="top:3.3rem;">
                                <div class="card mb-7">
                                    <h2 class="card-header bg-reset border-0 pg-title-section">
                                        ' . lang('Summary') . '
                                    </h2>
                                    <div class="card-body pt-0">
                                        <dl class="mb-0">
                                            <div class="d-flex justify-content-between gap-3 py-2 border-bottom">
                                                <dt class="fw-normal">' . lang('Page') . '</dt>
                                                <dd class="mb-0 fw-bold text-end text-break">' . h(pg_row_own_name($page['name'], $page['id'])) . '</dd>
                                            </div>
                                            <div class="d-flex justify-content-between gap-3 py-2">
                                                <dt class="fw-normal">' . lang('Displays submitted forms from') . '</dt>
                                                <dd class="mb-0 fw-bold text-end text-break">' . (isset($custom_form_name) ? h($custom_form_name) : lang('None')) . '</dd>
                                            </div>
                                        </dl>
                                    </div>
                                </div>
                                ' . pg_form_item_view_form_variables($variables_help, array(
                                    'mail' => false,
                                    'hint' => lang('Click a variable to insert it at the cursor in the header, layout or footer you last worked in.'),
                                )) . '
                            </div>
                        </div>
                        <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                                <div class="container">
                                    <div class="btn-group flex-wrap justify-content-center">
                                        <button type="submit" id="create_button" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><span class="material-icons me-3">save</span><span class="pg-btn-label">' . lang(array('string'=>'Save') ) . '</span></button>
                                    </div>
                                </div>
                            </nav>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    ' . pg_form_item_view_form_insert_script('pg_fiv_variables', array('layout', 'header_content', 'footer_content')) . '
    <script>
        // The list expands only a browse field: picking a field to expand by
        // default ticks its browse box, unticking that box clears the pick.
        (function () {
            var pick = document.getElementById(\'browse_show_by_default_form_field_id\');

            if (!pick) {
                return;
            }

            pick.addEventListener(\'change\', function () {
                var box = pick.value ? document.getElementById(\'browse_field_\' + pick.value) : null;

                if (box && !box.checked) {
                    box.click();
                }
            });

            document.addEventListener(\'change\', function (event) {
                var box = event.target;

                if (box && (box.id === \'browse_field_\' + pick.value) && !box.checked) {
                    pick.selectedIndex = 0;
                }
            });
        })();
    </script>
</main>' .
    output_footer();

    $form->remove();

// else form has been submitted
} else {
    validate_token_field();

    // Every order-by and filter field is checked before anything is written:
    // the standard field columns are plain text and hold whatever is posted.
    $form_field_ids = db_values("SELECT id FROM form_fields WHERE page_id = '" . e($custom_form_page_id) . "'");

    if (!is_array($form_field_ids)) {
        $form_field_ids = array();
    }

    $field_error = '';

    foreach (array(1, 2, 3) as $number) {
        if (!pg_form_list_view_order_allowed($_POST['order_by_' . $number] ?? '', $form_field_ids, $number == 1)) {
            $field_error = lang('An order by field is not one this view can sort by. Please choose another field.');
        }
    }

    // A stored filter whose field left the form keeps its row (the list stays
    // closed until another field is chosen), so saving something else on the
    // screen neither fails nor drops it.
    $filter_field_ids = array_merge($form_field_ids, db_values("SELECT form_field_id FROM form_list_view_filters WHERE (page_id = '" . e($page['id']) . "') AND (form_field_id != 0)"));

    // One filter count for the check and the write: compared raw in the write
    // loop, "3x" ran as text on PHP 8 (10 <= "3x") and wrote rows never checked.
    $last_filter_number = (int) ($_POST['last_filter_number'] ?? 0);

    for ($i = 1; $i <= $last_filter_number; $i++) {
        if ((($_POST['filter_' . $i . '_operator'] ?? '') != '')
            && !pg_form_list_view_field_allowed($_POST['filter_' . $i . '_field'] ?? '', $filter_field_ids)) {
            $field_error = lang('A filter field is not one this view can filter by. Please choose another field.');
        }

        // The day count of "Day(s) Ago" is stored only for a filter without a
        // typed value, as the save below does.
        if ((($_POST['filter_' . $i . '_operator'] ?? '') != '')
            && (($_POST['filter_' . $i . '_value'] ?? '') == '')
            && (($_POST['filter_' . $i . '_dynamic_value'] ?? '') == 'days ago')
            && (pg_form_list_view_days_ago($_POST['filter_' . $i . '_dynamic_value_attribute'] ?? '') === null)) {
            $field_error = lang('The number of days ago must be a whole number of 0 or more.');
        }
    }

    // The two result limits are whole numbers from 0, empty for no limit.
    $maximum_number_of_results = pg_form_list_view_result_limit($_POST['maximum_number_of_results'] ?? '');
    $maximum_number_of_results_per_page = pg_form_list_view_result_limit($_POST['maximum_number_of_results_per_page'] ?? '');

    if (($maximum_number_of_results === null) || ($maximum_number_of_results_per_page === null)) {
        $field_error = lang('The maximum number of results must be a whole number of 0 or more.');
    }

    if ($field_error != '') {
        $form = new liveform('edit_form_list_view');
        $form->mark_error('', $field_error);

        go(PATH . SOFTWARE_DIRECTORY . '/edit_form_list_view.php?page_id=' . urlencode((string) $page['id']) . '&send_to=' . urlencode((string) ($_POST['send_to'] ?? '')));
    }

    // if value of order by selection is numeric then a custom form field was selected (not a standard field)
    if (is_numeric($_POST['order_by_1']) == true) {
        $order_by_1_standard_field = '';
        $order_by_1_form_field_id = $_POST['order_by_1'];
    } else {
        $order_by_1_standard_field = $_POST['order_by_1'];
        $order_by_1_form_field_id = '';
    }

    // if value of order by selection is numeric then a custom form field was selected (not a standard field)
    if (is_numeric($_POST['order_by_2']) == true) {
        $order_by_2_standard_field = '';
        $order_by_2_form_field_id = $_POST['order_by_2'];
    } else {
        $order_by_2_standard_field = $_POST['order_by_2'];
        $order_by_2_form_field_id = '';
    }

    // if value of order by selection is numeric then a custom form field was selected (not a standard field)
    if (is_numeric($_POST['order_by_3']) == true) {
        $order_by_3_standard_field = '';
        $order_by_3_form_field_id = $_POST['order_by_3'];
    } else {
        $order_by_3_standard_field = $_POST['order_by_3'];
        $order_by_3_form_field_id = '';
    }

    // The browse fields ticked on the screen: the field expanded by default
    // is kept only when it is one of them.
    $browse_field_ids = array();

    foreach ($form_field_ids as $form_field_id) {
        if (($_POST['browse_field_' . $form_field_id] ?? '') == 1) {
            $browse_field_ids[] = $form_field_id;
        }
    }

    $browse_show_by_default_form_field_id = pg_form_list_view_browse_default($_POST['browse_show_by_default_form_field_id'] ?? '', $browse_field_ids);

    // Update non-collection fields.  We stick them in collection A.
    db(
        "UPDATE form_list_view_pages
        SET
            order_by_1_standard_field = '" . e($order_by_1_standard_field) . "',
            order_by_1_form_field_id = '" . e($order_by_1_form_field_id) . "',
            order_by_1_type = '" . e($_POST['order_by_1_type'] ?? '') . "',
            order_by_2_standard_field = '" . e($order_by_2_standard_field) . "',
            order_by_2_form_field_id = '" . e($order_by_2_form_field_id) . "',
            order_by_2_type = '" . e($_POST['order_by_2_type'] ?? '') . "',
            order_by_3_standard_field = '" . e($order_by_3_standard_field) . "',
            order_by_3_form_field_id = '" . e($order_by_3_form_field_id) . "',
            order_by_3_type = '" . e($_POST['order_by_3_type'] ?? '') . "',
            maximum_number_of_results = '" . e($maximum_number_of_results) . "',
            maximum_number_of_results_per_page = '" . e($maximum_number_of_results_per_page) . "',
            search = '" . e($_POST['search'] ?? '') . "',
            search_label = '" . e($_POST['search_label'] ?? '') . "',
            search_advanced = '" . e($_POST['search_advanced'] ?? '') . "',
            search_advanced_show_by_default = '" . e($_POST['search_advanced_show_by_default'] ?? '') . "',
            browse = '" . e($_POST['browse'] ?? '') . "',
            browse_show_by_default_form_field_id = '" . e($browse_show_by_default_form_field_id) . "',
            show_results_by_default = '" . e($_POST['show_results_by_default'] ?? '') . "'
        WHERE
            (page_id = '" . e($page['id']) . "')
            AND (collection = 'a')");

    // Update the collection fields for the collection that is set in the style.
    create_or_update_page_type_record('form list view', array(
        'page_id' => $page['id'],
        'collection' => $collection,
        'header' => $_POST['header_content'],
        'layout' => $_POST['layout'],
        'footer' => $_POST['footer_content'],
        'search_advanced_layout' => $_POST['search_advanced_layout']));

    // get standard fields in order to determine field type
    $standard_fields = pg_form_list_view_fields();

    // get custom fields in order to determine field type
    $query =
        "SELECT
            id,
            type
        FROM form_fields
        WHERE page_id = ?
        ORDER BY sort_order";
    $result = db_q($query, array((string) $custom_form_page_id)) or output_error('Query failed.');

    $custom_fields = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $custom_fields[] = $row;
    }

    $filters = array();

    // loop through all filters in order to prepare them for the database
    for ($i = 1; $i <= $last_filter_number; $i++) {
        // if filter exists and an operator was selected for this filter, then add filter
        if (($_POST['filter_' . $i . '_operator'] ?? '') != '') {
            // if field value is not numeric, then a standard field was selected
            if (is_numeric($_POST['filter_' . $i . '_field']) == false) {
                $standard_field_value = $_POST['filter_' . $i . '_field'];
                $form_field_id = 0;

                $field_type = '';

                // get field type by looping through standard fields, so that we know how to prepare data for the database
                foreach ($standard_fields as $standard_field) {
                    // if this is the standard field that was selected for this filter, then set field type and break out of loop
                    if ($standard_field['value'] == $_POST['filter_' . $i . '_field']) {
                        $field_type = $standard_field['type'];
                        break;
                    }
                }

            // else the field value is numberic, so it is a custom field
            } else {
                $standard_field_value = '';
                $form_field_id = $_POST['filter_' . $i . '_field'];

                $field_type = '';

                // get field type by looping through custom fields, so that we know how to prepare data for the database
                foreach ($custom_fields as $custom_field) {
                    // if this is the custom field that was selected for this filter, then set field type and break out of loop
                    if ($custom_field['id'] == $_POST['filter_' . $i . '_field']) {
                        $field_type = $custom_field['type'];
                        break;
                    }
                }
            }

            // if user entered a value, clear dynamic value, in order to prevent user from using two values
            if (($_POST['filter_' . $i . '_value'] ?? '') != '') {
                $dynamic_value = '';
                $dynamic_value_attribute = '';
            } else {
                $dynamic_value = $_POST['filter_' . $i . '_dynamic_value'];

                // if days ago was selected for dynamic value, then set dynamic value attribute
                if ($dynamic_value == 'days ago') {
                    $dynamic_value_attribute = pg_form_list_view_days_ago($_POST['filter_' . $i . '_dynamic_value_attribute'] ?? '');
                } else {
                    $dynamic_value_attribute = '';
                }
            }

            // An operator outside the list is kept as none: the filter cannot
            // be applied, so the list stays closed until one is chosen.
            $operator = (string) $_POST['filter_' . $i . '_operator'];

            if (!in_array($operator, pg_form_list_view_filter_operators(), true)) {
                $operator = '';
            }

            $filters[] = array(
                'standard_field' => (string) $standard_field_value,
                'form_field_id' => (string) $form_field_id,
                'operator' => $operator,
                'value' => (string) pg_form_list_view_filter_value_for_storage($_POST['filter_' . $i . '_value'] ?? '', $field_type),
                'dynamic_value' => (string) $dynamic_value,
                'dynamic_value_attribute' => (string) $dynamic_value_attribute);
        }
    }

    // Two saves of one view run one after the other: each would take the
    // browse fields of the other away.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/turn.php');
    $turn = pg_turn_take('form_list_view_browse_fields:' . (int) $page['id']);

    // The old filters go after the new ones are written: a list left without
    // its filters shows every submission.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_rows_replace.php');
    pg_list_rows_replace('form_list_view_filters', 'page_id', $page['id'], $filters) or output_error('Query failed.');

    $old_browse_fields = array_map('intval', (array) db_values("SELECT form_field_id FROM form_list_view_browse_fields WHERE page_id = '" . (int) $page['id'] . "'"));
    $browse_fields = array();

    // Loop through the custom fields in order to add active browse fields to database.
    foreach ($custom_fields as $field) {
        // If this field was checked, then add record in database.
        if (($_POST['browse_field_' . $field['id']] ?? '') == 1) {
            $number_of_columns = $_POST['browse_field_' . $field['id'] . '_number_of_columns'];

            // If the number of columns is not greater or equal to 1, then set it to the default.
            // This prevents a division-by-zero error on the form list view page.
            if ((is_numeric($number_of_columns) == false) || ($number_of_columns < 1)) {
                $number_of_columns = 3;
            }

            // The table has no row id, so a field that is there is changed.
            if (in_array((int) $field['id'], $old_browse_fields, true)) {
                $query =
                    "UPDATE form_list_view_browse_fields
                    SET
                        number_of_columns = ?,
                        sort_order = ?,
                        shortcut = ?,
                        date_format = ?
                    WHERE
                        (page_id = ?)
                        AND (form_field_id = ?)";
            } else {
                $query =
                    "INSERT INTO form_list_view_browse_fields (
                        number_of_columns,
                        sort_order,
                        shortcut,
                        date_format,
                        page_id,
                        form_field_id)
                    VALUES (
                        ?,
                        ?,
                        ?,
                        ?,
                        ?,
                        ?)";
            }

            $result = db_q($query, array((string) $number_of_columns, (string) ($_POST['browse_field_' . $field['id'] . '_sort_order'] ?? ''), (string) ($_POST['browse_field_' . $field['id'] . '_shortcut'] ?? ''), (string) ($_POST['browse_field_' . $field['id'] . '_date_format'] ?? ''), (string) $page['id'], (string) $field['id'])) or output_error('Query failed.');
            $browse_fields[] = (int) $field['id'];
        }
    }

    // The browse fields that are not active any more go last.
    $query = "DELETE FROM form_list_view_browse_fields WHERE (page_id = ?)" . ($browse_fields ? " AND (form_field_id NOT IN (" . implode(', ', $browse_fields) . "))" : '');
    $result = db_q($query, array((string) $page['id'])) or output_error('Query failed.');
    pg_turn_give($turn);

    // update last modified for page
    $query =
        "UPDATE page
        SET
            page_timestamp = UNIX_TIMESTAMP(),
            page_user = ?
        WHERE page_id = ?";
    $result = db_q($query, array((string) $user['id'], (string) $page['id'])) or output_error('Query failed.');
    log_activity(lang(array('string'=>'page ({var:1}) was modified','vars'=>$page['name'])), $_SESSION['sessionusername']);
    
    if ($_POST['send_to']) {
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path(($_POST['send_to'] ?? '')));
    } else {
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_page.php?id=' . urlencode((string) $page['id']));
    }
}

// $order_by lost its default: PHP 8 rejects an optional parameter sitting in
// front of required ones. All three call sites below pass every argument, so
// nothing relied on it.
function select_order_by($order_by, $standard_fields, $custom_fields, $include_random)
{
    $output_random_option = '';

    // if order by is random, then select option by default
    if ($order_by == 'random') {
        $random_option_selected = ' selected="selected"';
    } else {
        $random_option_selected = '';
    }

    $output_standard_fields = '';

    foreach ($standard_fields as $standard_field) {
        if ($standard_field['value'] == $order_by) {
            $selected = ' selected="selected"';
        } else {
            $selected = '';
        }

        $output_standard_fields .= '<option value="' . h($standard_field['value']) . '"' . $selected . '>' . h($standard_field['name']) . '</option>';
    }

    $output_custom_fields = '';

    foreach ($custom_fields as $custom_field) {
        if ($custom_field['id'] == $order_by) {
            $selected = ' selected="selected"';
        } else {
            $selected = '';
        }

        $output_custom_fields .= '<option value="' . h($custom_field['id']) . '"' . $selected . '>' . h($custom_field['name']) . '</option>';
    }
    
    // only include the random option for the first filter, otherwise it will cause problems with db queries
    if ($include_random) {
        $output_random_option = '<option value="random"' . $random_option_selected. '>' . lang('Random') . '</option>';
    }

    return
        '<option value=""></option>
        ' . $output_random_option . '
        <optgroup label="' . lang('System Fields') . '">
            ' . $output_standard_fields . '
        </optgroup>
        <optgroup label="' . lang('Form Fields') . '">
            ' . $output_custom_fields . '
        </optgroup>';
}

function select_order_by_type($type = '')
{
    $output_ascending_alphabetical_selected = '';
    $output_ascending_numerical_selected = '';
    $output_descending_alphabetical_selected = '';
    $output_descending_numercial_selected = '';

    switch ($type) {
        case 'ascending_alphabetical':
        default:
            $output_ascending_alphabetical_selected = ' selected="selected"';
            break;

        case 'ascending_numerical':
            $output_ascending_numerical_selected = ' selected="selected"';
            break;

        case 'descending_alphabetical':
            $output_descending_alphabetical_selected = ' selected="selected"';
            break;

        case 'descending_numercial':
            $output_descending_numercial_selected = ' selected="selected"';
            break;
    }

    return
        '<option value="ascending_alphabetical"' . $output_ascending_alphabetical_selected . '>' . lang('Ascending') . ' (' . lang('alphabetical') . ')</option>
        <option value="descending_alphabetical"' . $output_descending_alphabetical_selected . '>' . lang('Descending') . ' (' . lang('alphabetical') . ')</option>
        <option value="ascending_numerical"' . $output_ascending_numerical_selected . '>' . lang('Ascending') . ' (' . lang('numerical') . ')</option>
        <option value="descending_numercial"' . $output_descending_numercial_selected . '>' . lang('Descending') . ' (' . lang('numerical') . ')</option>';
}