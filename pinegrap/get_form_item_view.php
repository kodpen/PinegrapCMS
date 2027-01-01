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

function get_form_item_view($properties) {

    $page_id = $properties['page_id'];
    $form_id = $properties['form_id'];
    $editable = $properties['editable'];

    $properties = get_page_type_properties($page_id, 'form item view');

    $custom_form_page_id = $properties['custom_form_page_id'];
    $layout = $properties['layout'];
    $submitter_security = $properties['submitter_security'];
    $submitted_form_editable_by_registered_user = $properties['submitted_form_editable_by_registered_user'];
    $submitted_form_editable_by_submitter = $properties['submitted_form_editable_by_submitter'];

    // If the style is set to collection b, then get page type properties for that collection.
    if (pg_render_collection() == 'b') {

        $properties = get_page_type_properties($page_id, 'form item view', 'b');

        // We only currently support collections for the layout field,
        // so that is why we only override that property for collection B.
        $layout = $properties['layout'];
        
    }

    $layout_type = get_layout_type($page_id);

    // The reference code of the submitted form to show. A link can leave it out, and
    // anything but a string (an array from r[]=) cannot be a reference code.
    $reference_code = (isset($_GET['r']) && is_string($_GET['r'])) ? $_GET['r'] : '';

    // If we don't know which submitted form to show and user has edit access to page, then show
    // notice.
    if (
        !$form_id and empty($reference_code)
        and pg_page_edit_access($page_id, db_value("SELECT page_folder FROM page WHERE page_id = '" . e($page_id) . "'"))
    ) {

        $output =
            '<p class="software_notice">' . lang('This page will only show data if a reference code is passed to it via the link to this page (typically from a Form List View page).') . '</p>' .
            $layout;

    // else the user did not come from the control panel, so prepare output differently
    } else {

        $sql_field_selects = '';
        
        // get standard fields
        $standard_fields = get_standard_fields_for_view();
        
        // loop through all standard fields in order to prepare filters
        foreach ($standard_fields as $standard_field) {
            if ($sql_field_selects) {
                $separator = ",\n";
            } else {
                $separator = '';
            }
            
            $sql_field_selects .= $separator . $standard_field['sql_name'] . " as " . $standard_field['value'];
        }
        
        $where = '';
        
        // if there is a form id (e.g. the form item view is being used as a confirmation after a custom form has been submitted), then use that to get the submitted form
        if ($form_id != '') {
            $where = "forms.id = ?";
            $where_values = array((string) $form_id);
        
        // else get the submitted form by using the reference code
        } else {
            $where = "forms.reference_code = ?";
            $where_values = array((string) $reference_code);
        }
        
        // get submitted form
        $query =
        "SELECT
            forms.id,
            forms.user_id as submitter_id,
            forms.form_editor_user_id,
            forms.reference_code AS record_code,
            forms.complete AS record_complete,
            submitter.user_badge AS submitter_badge,
            submitter.user_badge_label AS submitter_badge_label,
            last_modifier.user_badge AS last_modifier_badge,
            last_modifier.user_badge_label AS last_modifier_badge_label,
            newest_comment_submitter.user_badge AS newest_comment_submitter_badge,
            newest_comment_submitter.user_badge_label AS newest_comment_submitter_badge_label,
            $sql_field_selects
        FROM forms
        LEFT JOIN user as submitter ON forms.user_id = submitter.user_id
        LEFT JOIN user as last_modifier ON forms.last_modified_user_id = last_modifier.user_id
        LEFT JOIN submitted_form_info ON ((forms.id = submitted_form_info.submitted_form_id) AND (submitted_form_info.page_id = ?))
        LEFT JOIN comments AS newest_comment ON submitted_form_info.newest_comment_id = newest_comment.id
        LEFT JOIN user AS newest_comment_submitter ON newest_comment.created_user_id = newest_comment_submitter.user_id
        WHERE
            (forms.page_id = ?)
            AND ($where)";
        $result = db_q($query, array_merge(array((string) $page_id, (string) $custom_form_page_id), $where_values)) or output_error('Query failed.');
        
        $submitted_form = mysqli_fetch_assoc($result);

        // A record that is not Complete is there for its sender and for
        // whoever this page lets edit it; for anybody else it is an unknown
        // one. An e-mail drawn for a record the server named goes to the
        // people it was made for.
        if ($submitted_form && !(($form_id != '') && !empty(pg_sw_render_context()['email']))) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_record_shown.php');

            if (!pg_classic_record_sees(
                array(
                    'submitter_security'                         => $submitter_security,
                    'submitted_form_editable_by_registered_user' => $submitted_form_editable_by_registered_user,
                ),
                array(
                    'complete'            => $submitted_form['record_complete'],
                    'reference_code'      => $submitted_form['record_code'],
                    'submitter_id'        => $submitted_form['submitter_id'],
                    'form_editor_user_id' => $submitted_form['form_editor_user_id'],
                    'form_page_id'        => $custom_form_page_id,
                    'form_folder_id'      => db_value("SELECT page_folder FROM page WHERE page_id = '" . e($custom_form_page_id) . "'"),
                ))) {
                $submitted_form = null;
            }
        }

        // if page is not being edited and a form was not found for reference code, then determine what to do.
        if (($editable == false) && !$submitted_form) {
            // If a form id was passed into this function, then that means a system is calling this like an API
            // (e.g. confirmation for a custom form, site search indexing), so just return an empty string.
            if ($form_id != '') {
                return '';

            // Otherwise if a pretty URL is being used to access this page, then output error for that.
            } else if (defined('PRETTY_URL_PATH') == true) {
                output_error(lang('The submitted form could not be found. Please check that you have entered the correct address. The address for the submitted form might have changed, or the submitted form might have been deleted.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);

            // Otherwise this page is being called through an ugly URL, so output error for that.
            } else {
                if ($reference_code) {
                    output_error(lang('The submitted form could not be found. The reference code might be invalid or the submitted form might have been deleted.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
                } else {
                    output_error(lang('There was no reference code passed to this page, so a submitted form could not be found. You may browse to a submitted form from a form list view page.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
                }
            }
        }
        
        // Tell visitor tracking which submitted form (blog article, listing,
        // directory entry) this request displayed. The page name reaching the
        // tracker is the form item view page, which is the same for every
        // article, so without this the hourly report cannot name the article.
        if (!empty($submitted_form['id'])) {
            pg_track_content('form', $submitted_form['id']);
        }

        global $user;
        
        // if the user is logged in, then get user information
        // we will use this in several places below
        if ((isset($_SESSION['sessionusername']) == true) && (pg_session_signed_in() == true)) {
            $user = validate_user();
        }

        // Get folder id that custom form is in, in order to check if user has edit access to custom form.
        // We will use this in several places below.
        // Whether the form is switched on decides who may still change a sent answer.
        $query =
            "SELECT page.page_folder, custom_form_pages.enabled
            FROM page
            LEFT JOIN custom_form_pages ON custom_form_pages.page_id = page.page_id
            WHERE page.page_id = ?";
        $result = db_q($query, array((string) $custom_form_page_id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        $folder_id = $row['page_folder'];
        $form_enabled = $row['enabled'] ?? null;

        // If submitter security is enabled, then determine if visitor has access to view this submitted form.
        // Edit Submitted Form asks the same rule before it saves an edit posted from this page.
        if ($submitter_security == 1) {
            require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

            $view_access = pg_submitted_form_item_view_sees_record(
                $page_id,
                $submitter_security,
                array(
                    'id'                  => $submitted_form['id'],
                    'reference_code'      => $submitted_form['reference_code'],
                    'user_id'             => $submitted_form['submitter_id'],
                    'form_editor_user_id' => $submitted_form['form_editor_user_id'],
                ),
                pg_page_judged_folder($custom_form_page_id, $folder_id));

            // If user does not have view access, then output error.
            if ($view_access == FALSE) {
                log_activity(pg_log_lang(array('string'=>'access denied to view submitted form ({var:1}) on form item view because submitter security is enabled and visitor does not have access','vars'=>$submitted_form['reference_code'])), $_SESSION['sessionusername']);
                output_error(lang('Sorry, you do not have access to view this submitted form.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
            }
        }
        
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_opening.php');
        $submitted_form = is_array($submitted_form) ? pg_account_opening_record_shown($submitted_form) : $submitted_form;

        // assume that the visitor does not have edit access until we find out otherwise
        $edit_access = false;
        
        // assume that the visitor does not have delete access until we find out otherwise
        $delete_access = false;
        
        // if submitted form is editable by registered user and the visitor is
        // signed in, the visitor has access to edit and delete submitted form.
        // The setting means any registered user, not any visitor: the edit
        // form below is filled with every stored value, and
        // edit_submitted_form.php requires a signed-in user anyway.
        if (($submitted_form_editable_by_registered_user == '1') && (USER_LOGGED_IN == true)) {
            $edit_access = true;
            $delete_access = true;
            
        // else if user is logged in, then check if user has access to edit submitted form
        } elseif (isset($user['id']) == TRUE) {
            // if the user is greater than a user role,
            // or if the user is the submitter and the form is incomplete,
            // or if the user is the submitter and the form item view page allows users to edit their submissions,
            // or if the user is the form editor
            // or if user has access to manage forms and can edit the folder the form is in,
            // then the user has access to edit and delete submitted form
            if (
                ($user['role'] < 3)
                || (($user['id'] == $submitted_form['submitter_id']) and !$submitted_form['complete'])
                || (($user['id'] == $submitted_form['submitter_id']) && ($submitted_form_editable_by_submitter == '1'))
                || ((pg_page_edit_access($custom_form_page_id, $folder_id) == true) && ($user['manage_forms'] == true))
            ) {
                $edit_access = true;
                $delete_access = true;
                
            // else if the user is the form editor, then the user has access to edit the submitted form, but not delete it
            } else if ($user['id'] == $submitted_form['form_editor_user_id']) {
                $edit_access = true;
            }
        }

        // A form that is switched off keeps its sent answers from everybody but
        // staff; Edit Submitted Form refuses the post by the same rule.
        $output_answers_closed = '';

        if (
            $edit_access
            && !(isset($user['id']) && (($user['role'] < 3) || ($user['manage_forms'] && pg_page_edit_access($custom_form_page_id, $folder_id))))
        ) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answers_closed.php');

            $answer = array(
                'complete'            => $submitted_form['complete'] ?? 0,
                'form_editor_user_id' => $submitted_form['form_editor_user_id'] ?? 0,
            );

            if (pg_form_answers_closed($form_enabled, $answer, $user['id'] ?? 0, true)) {
                $delete_access = false;
            }

            if (pg_form_answers_closed($form_enabled, $answer, $user['id'] ?? 0)) {
                $edit_access = false;
                $output_answers_closed = '<p class="software_answers_closed">' . h(pg_form_answers_closed_sentence()) . '</p>';
            }
        }
        
        // if user has access to edit submitted form and chose to edit submitted form, then output form
        if (($edit_access == true) && ((isset($_GET['edit_submitted_form'])) && ($_GET['edit_submitted_form'] == 'true'))) {
            require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

            // assume that the visitor does not have access to edit office use only fields until we find out otherwise
            // we will use this below is several areas
            $office_use_only_access = FALSE;
            
            // if the visitor has office use only access, then remember that
            if (
                (isset($user['role']) && ($user['role'] < 3))
                || ((pg_page_edit_access($custom_form_page_id, $folder_id) == true) && ($user['manage_forms'] == TRUE))
                || ($user['id'] == $submitted_form['form_editor_user_id'])
            ) {
                $office_use_only_access = TRUE;
            }
            
            // get label column width for custom form
            $query = "SELECT label_column_width FROM custom_form_pages WHERE page_id = ?";
            $result = db_q($query, array((string) $custom_form_page_id)) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);
            $label_column_width = $row['label_column_width'];
            
            // assume that we should not populate fields until we find out otherwise
            $populate_fields = FALSE;
            
            // if edit submitted form screen has not been submitted already, then get all submitted data in order to populate fields later
            if (isset($_SESSION['software']['liveforms']['edit_submitted_form'][$submitted_form['id']]) == FALSE) {
                $populate_fields = TRUE;
                
                $sql_office_use_only = "";
                
                // if the visitor does not have access to edit office use only fields, then prepare SQL so that we will not get those fields
                if ($office_use_only_access == FALSE) {
                    $sql_office_use_only = "AND (form_fields.office_use_only = '0')";
                }
                
                // get all submitted data for this form (other than possibly office use only fields)
                $query =
                    "SELECT
                        form_data.form_field_id,
                        form_data.data,
                        count(*) as number_of_values,
                        form_fields.office_use_only as office_use_only
                    FROM form_data
                    LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
                    WHERE
                        (form_data.form_id = ?)
                        $sql_office_use_only
                    GROUP BY form_data.form_field_id";
                $result = db_q($query, array((string) $submitted_form['id'])) or output_error('Query failed.');

                $fields = array();

                while ($row = mysqli_fetch_assoc($result)) {
                    $fields[] = $row;
                }
                
                // loop through all field data in order to add it to the array
                foreach ($fields as $field) {
                    // if there is more than one value, get all values
                    if ($field['number_of_values'] > 1) {
                        $query =
                            "SELECT data
                            FROM form_data
                            WHERE (form_id = ?) AND (form_field_id = ?)
                            ORDER BY id";
                        $result = db_q($query, array((string) $submitted_form['id'], (string) $field['form_field_id'])) or output_error('Query failed.');
                        
                        $field['data'] = array();
                        
                        while ($row = mysqli_fetch_assoc($result)) {
                            $field['data'][] = $row['data'];
                        }
                    }
                    
                    $submitted_form['field_' . $field['form_field_id']] = $field['data'];
                }
            }

            $office_use_only_target_options = array();

            // If office use only fields will not appear on form, then get triggers for them,
            // so we can limit the options that appear in target pick lists.
            if ($office_use_only_access == false) {
                // Get the number of trigger options, so we can determine
                // if we need to deal with triggers.
                $number_of_trigger_options = db_value(
                    "SELECT COUNT(*)
                    FROM form_field_options
                    WHERE
                        (page_id = '" . escape($custom_form_page_id) . "')
                        AND (target_form_field_id != '0')");

                // If there is at least one trigger option, then apply triggers.
                if ($number_of_trigger_options > 0) {
                    // Get all answered values for fields that are pick lists and office use only
                    // so that we can determine if we need to apply triggers
                    $form_data_items = db_items(
                        "SELECT
                            form_data.form_field_id AS field_id,
                            form_data.data
                        FROM form_data
                        LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
                        WHERE
                            (form_data.form_id = '" . escape($submitted_form['id']) . "')
                            AND (form_fields.type = 'pick list')
                            AND (form_fields.office_use_only = '1')");

                    // Loop through the form data items in order to check if we need to apply triggers.
                    foreach ($form_data_items as $form_data_item) {
                        // Check if there is an option that has a trigger for this selected value.
                        $option = db_item(
                            "SELECT
                                id,
                                target_form_field_id
                            FROM form_field_options
                            WHERE
                                (form_field_id = '" . $form_data_item['field_id'] . "')
                                AND (value = '" . escape($form_data_item['data']) . "')
                                AND (target_form_field_id != '0')");

                        // If an option with a trigger for the value was found, then add target options to array.
                        if ($option != '') {
                            $target_options = db_items("SELECT value FROM target_options WHERE trigger_option_id = '" . $option['id'] . "'");

                            $office_use_only_target_options[$option['target_form_field_id']] = array();

                            // Loop through target options in order to add them to array.
                            foreach ($target_options as $target_option) {
                                $office_use_only_target_options[$option['target_form_field_id']][] = mb_strtolower($target_option['value']);
                            }
                        }
                    }
                }
            }
            
            $sql_office_use_only = "";
            
            // if the visitor does not have access to edit office use only fields, then prepare SQL so that we will not get those fields
            if ($office_use_only_access == FALSE) {
                $sql_office_use_only = "AND (office_use_only = '0')";
            }
            
            // Get all fields for this form.
            $query =
                "SELECT
                    id,
                    name,
                    label,
                    type,
                    required,
                    information,
                    default_value,
                    size,
                    maxlength,
                    wysiwyg,
                    `rows`, # Backticks for reserved word.
                    cols,
                    multiple,
                    office_use_only" . (pg_schema_has('form_fields', 'rules') ? ', rules' : '') . "
                FROM form_fields
                WHERE
                    (page_id = ?)
                    $sql_office_use_only
                ORDER BY sort_order";
            $result = db_q($query, array((string) $custom_form_page_id)) or output_error('Query failed.');
            
            $fields = array();
            
            while ($row = mysqli_fetch_assoc($result)) {
                $fields[] = $row;
            }
            
            $label_column_width_added = FALSE;
            $wysiwyg_fields = array();

            // Prepare to keep track if whether there are file upload fields or not,
            // in order to know later if we need to output enctype for form.
            $file_upload_exists = false;
            
            $liveform = new liveform('edit_submitted_form', $submitted_form['id']);
            
            $output_fields = '';

            // The fields drawn below post what they opened with, for the save
            // (pg_submitted_form_keeps_stored()).
            $was_names = array();
            $field_kinds = pg_coll_field_kinds((int) $custom_form_page_id);

            // The signature its sender still owes a form saved for later.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');
            $to_sign = pg_form_finish_to_sign($submitted_form['id'], $fields, $submitted_form['complete'], $user['id'] ?? 0, $submitted_form['submitter_id']);
            $signature_drawn = false;
            
            // loop through the fields in order to determine if we should output them
            foreach ($fields as $field) {
                // if this field appears in this form item view's layout, then output field so it can be edited
                if (preg_match('/\^\^' . escape_regex($field['name'])  . '\^\^/i', $layout) != 0) {
                    // if we should populate the field and this field is not a file upload type, then populate field.
                    if (
                        ($populate_fields == TRUE)
                        && ($field['type'] != 'file upload')
                    ) {
                        $stored_answer = $submitted_form['field_' . $field['id']] ?? '';
                        $shown_answer = pg_submitted_form_shown_answer($field, $stored_answer);
                        $liveform->assign_field_value($field['id'], $shown_answer);
                        $liveform->assign_field_value($field['id'] . '_was', pg_submitted_form_was_value($shown_answer));
                    }

                    if (($populate_fields == TRUE) && ($field['type'] == 'file upload')) {
                        $liveform->assign_field_value($field['id'] . '_opened', pg_submitted_form_opened_mark(pg_submitted_form_stored_file($submitted_form['id'], $field['id'])['file_id']));
                    }

                    if (!in_array($field['type'], array('signature', 'information'), true)) {
                        $was_names[] = $field['id'];
                    }
                    
                    $output_label_column_width = '';
                    
                    // if the label column width is not blank and it has not been added, then add it to this field
                    if (($label_column_width != '') && ($label_column_width_added == FALSE)) {
                        $output_label_column_width = '; width: ' . $label_column_width . '%';
                        $label_column_width_added = TRUE;
                    }
                    
                    // if field is for office use only, then prepare to apply office use only style to row
                    if ($field['office_use_only'] == 1) {
                        $row_class = ' class="software_office_use_only"';
                        
                    // else field is not for office use only, so don't prepare any special styling
                    } else {
                        $row_class = '';
                    }
                    
                    if ($field['size'] == 0) {
                        $field['size'] = '';
                    }

                    if ($field['maxlength'] == 0) {
                        $field['maxlength'] = '';
                    }

                    if ($field['rows'] == 0) {
                        $field['rows'] = '';
                    }

                    if ($field['cols'] == 0) {
                        $field['cols'] = '';
                    }
                    
                    // The signature pad marks a required field itself.
                    if ($field['label'] && $field['required'] && ($field['type'] != 'signature')) {
                        $field['label'] .= '*';
                    }
                    
                    // if field has options, get options
                    if (($field['type'] == 'pick list') || ($field['type'] == 'radio button') || ($field['type'] == 'check box')) {
                        $query =
                            "SELECT
                                id,
                                label,
                                value,
                                default_selected
                            FROM form_field_options
                            WHERE form_field_id = ?
                            ORDER BY sort_order";
                        $result = db_q($query, array((string) $field['id'])) or output_error('Query failed.');
                        
                        $options = array();
                        
                        while ($row = mysqli_fetch_assoc($result)) {
                            // If there are not target options for this field,
                            // or this option is a target option, then include this option.
                            // Target options in this case are the only options that a different office use only field require to appear in pick list.
                            if (
                                (isset($office_use_only_target_options[$field['id']]) == false)
                                || (in_array(mb_strtolower($row['value']), $office_use_only_target_options[$field['id']]) == true)
                            ) {
                                $options[] = $row;
                            }
                        }

                        // A reference's choices are records: the ones the site
                        // shows this person, and what the answer holds.
                        $field_kind = $field_kinds[(int) $field['id']] ?? array('kind' => '', 'reference_page_id' => 0);

                        if (($field_kind['kind'] === 'reference') && ($field_kind['reference_page_id'] > 0)) {
                            $options = pg_reference_option_rows($field['id'], pg_reference_visitor_options(
                                $field_kind['reference_page_id'],
                                (array) ($submitted_form['field_' . $field['id']] ?? ''),
                                $liveform->get_field_value($field['id'])));
                        }

                        // A stored choice the list has lost (renamed or taken
                        // out) stays as an option of its own, and an empty
                        // answer stays empty, as on Edit Submitted Form: the
                        // save writes what this form posts.
                        $stored_value = $liveform->get_field_value($field['id']);
                        $options = pg_submitted_form_keep_stored_options($options, $stored_value, $field['id'], $field);
                        $options = pg_submitted_form_empty_choice($options, $stored_value, $field);
                    }
                    
                    switch ($field['type']) {
                        case 'text box':
                        case 'email address':
                            
                            $output_fields .=
                                '<tr' . $row_class . '>
                                    <td style="vertical-align: top' . $output_label_column_width . '">' . h($field['label']) . '</td>
                                    <td style="vertical-align: top">' . $liveform->output_field(array('type'=>'text', 'name'=>$field['id'], 'value'=>$field['default_value'], 'size'=>$field['size'], 'maxlength'=>$field['maxlength'], 'class'=>'software_input_text')) . '</td>
                                </tr>';
                            break;
                            
                        case 'text area':
                            // if field is wysiwyg, then prepare special values and output textarea so it takes up both columns
                            if ($field['wysiwyg'] == 1) {
                                // add field to wysiwyg fields array, so that we can prepare JavaScript later
                                $wysiwyg_fields[] = $field['id'];
                                
                                // if rows was not set, then set default rows so that WYSIWYG editor appears correctly
                                if (!$field['rows']) {
                                    $field['rows'] = 15;
                                }
                                
                                $style = '';
                                
                                // if cols was not set, then set default width so that WYSIWYG editor appears correctly
                                if (!$field['cols']) {
                                    $style = 'width: 95%';
                                }
                                
                                $output_fields .=
                                    '<tr' . $row_class . '>
                                        <td colspan="2">
                                            <div style="margin-bottom: .5em">' . h($field['label']) . '</div>
                                            <div>' . $liveform->output_field(array('type'=>'textarea', 'name'=>$field['id'], 'id'=>$field['id'], 'value'=>$field['default_value'], 'maxlength'=>$field['maxlength'], 'rows'=>$field['rows'], 'cols'=>$field['cols'], 'class'=>'software_textarea', 'style'=>$style)) . '</div>
                                        </td>
                                    </tr>';
                                
                            // else the field is not wysiwyg, so output two columns like normal
                            } else {
                                $output_fields .=
                                    '<tr' . $row_class . '>
                                        <td style="vertical-align: top' . $output_label_column_width . '">' . h($field['label']) . '</td>
                                        <td style="vertical-align: top">' . $liveform->output_field(array('type'=>'textarea', 'name'=>$field['id'], 'id'=>$field['id'], 'value'=>$field['default_value'], 'maxlength'=>$field['maxlength'], 'rows'=>$field['rows'], 'cols'=>$field['cols'], 'class'=>'software_textarea')) . '</td>
                                    </tr>';
                            }

                            break;
                            
                        case 'pick list':
                            if ($field['multiple'] == 1) {
                                $name = $field['id'] . '[]';
                                $multiple = 'multiple';
                            } else {
                                $name = $field['id'];
                                $multiple = '';
                            }
                            
                            $pick_list_options = pg_submitted_form_pick_list_options($options);
                            
                            $output_fields .=
                                '<tr' . $row_class . '>
                                    <td style="vertical-align: top' . $output_label_column_width . '">' . h($field['label']) . '</td>
                                    <td style="vertical-align: top">' . pg_submitted_form_group_hidden_field($field, true) . $liveform->output_field(array('type'=>'select', 'name'=>$name, 'value'=>$field['default_value'], 'options'=>$pick_list_options, 'size'=>$field['size'], 'multiple'=>$multiple, 'class'=>'software_select')) . '</td>
                                </tr>';
                            
                            break;
                            
                        case 'radio button':
                            $output_options = '';
                            
                            foreach ($options as $option) {
                                // if this radio button should be selected by default, prepare to select by default
                                if ($option['value'] == $field['default_value']) {
                                    $checked = 'checked';
                                } else {
                                    $checked = '';
                                }
                                
                                $output_options .= $liveform->output_field(array('type'=>'radio', 'name'=>$field['id'], 'id'=>'software_option_' . $option['id'], 'value'=>$option['value'], 'checked'=>$checked, 'class'=>'software_input_radio')) . '<label for="software_option_' . $option['id'] . '"> ' . h($option['label']) . '</label><br />';
                            }
                            
                            $output_fields .=
                                '<tr' . $row_class . '>
                                    <td style="vertical-align: top' . $output_label_column_width . '">' . h($field['label']) . '</td>
                                    <td style="vertical-align: top">' . $output_options . '</td>
                                </tr>';
                            
                            break;
                            
                        case 'check box':
                            $output_options = '';
                            
                            foreach ($options as $option) {
                                // if there is more than one option for this check box group
                                if (count($options) > 1) {
                                    $name = $field['id'] . '[]';
                                    
                                // else there is just one option for this check box group
                                } else {
                                    $name = $field['id'];
                                }
                                
                                // if this checkbox should be selected by default, prepare to select by default
                                if (($option['default_selected'] == 1) || ($option['value'] == $field['default_value'])) {
                                    $checked = 'checked';
                                } else {
                                    $checked = '';
                                }
                                
                                $output_options .= $liveform->output_field(array('type'=>'checkbox', 'name'=>$name, 'id'=>'software_option_' . $option['id'], 'value'=>$option['value'], 'checked'=>$checked, 'class'=>'software_input_checkbox')) . '<label for="software_option_' . $option['id'] . '"> ' . h($option['label']) . '</label><br />';
                            }
                            
                            // the hidden field is outputted so even if a check box is not checked, a field will be included in the post data
                            // this is important because we use the fields in the post data to determine which fields should be updated
                            
                            $output_fields .=
                                '<tr' . $row_class . '>
                                    <td style="vertical-align: top' . $output_label_column_width . '">' . h($field['label']) . '</td>
                                    <td style="vertical-align: top">' . pg_submitted_form_group_hidden_field($field, true) . $output_options . '</td>
                                </tr>';
                            
                            break;

                        case 'file upload':
                            // Get file name and size for file if a file exists.
                            $file = db_item(
                                "SELECT
                                    files.name,
                                    files.size
                                FROM form_data
                                LEFT JOIN files on form_data.file_id = files.id
                                WHERE
                                    (form_data.form_id = '" . escape($submitted_form['id']) . "')
                                    AND (form_data.form_field_id = '" . $field['id'] . "')");

                            // If there is an existing file for this field, then output info for that.
                            // A record can have no row for the field, and db_item() is then null.
                            if ($file && ($file['name'] != '')) {
                                $output_file_info = '<div class="software_attachment" style="margin-bottom: .7em"><a href="' . OUTPUT_PATH . h(encode_url_path($file['name'])) . '" target="_blank" style="background: none; padding: 0"><img src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/icon_attachment.png" width="16" height="16" alt="attachment" title="" border="0" style="padding-right: .5em; vertical-align: middle" /></a><a href="' . OUTPUT_PATH . h(encode_url_path($file['name'])) . '" target="_blank">' . h($file['name']) . '</a> (' . convert_bytes_to_string($file['size']) . ')</div>';
                                $output_upload_label = lang('Replace File') . ': ';

                                // If this field is optional, then output delete option.
                                if ($field['required'] == 0) {
                                    $output_delete_option = '&nbsp; &nbsp;<label for="' . $field['id'] . '_delete_file">' . lang('or Delete File') . ': </label>' . $liveform->output_field(array('type'=>'checkbox', 'name'=> $field['id'] . '_delete_file', 'id'=> $field['id'] . '_delete_file', 'value'=>'1', 'class'=>'software_input_checkbox'));
                                } else {
                                    $output_delete_option = '';
                                }

                            // Otherwise there is not an existing file for this field, so output info for that.
                            } else {
                                $output_file_info = '';
                                $output_upload_label = '';
                                $output_delete_option = '';
                            }

                            require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_box.php');
                            $file_takes = pg_file_box_for_field($custom_form_page_id, $field['id']);

                            $output_fields .=
                                '<tr' . $row_class . '>
                                    <td style="vertical-align: top' . $output_label_column_width . '">' . h($field['label']) . '</td>
                                    <td style="vertical-align: top">
                                        ' . $output_file_info . '
                                        <div>' . $output_upload_label . $liveform->output_field(array('type'=>'file', 'name'=>$field['id'], 'size'=>$field['size'], 'class'=>'software_input_file') + pg_file_box_attributes($file_takes, $field['id'])) . $output_delete_option . '</div>
                                        ' . pg_file_box_line_html($file_takes, $field['id']) . '
                                    </td>
                                </tr>';

                            $file_upload_exists = true;
                            
                            break;

                        case 'signature':
                            if (in_array((int) $field['id'], $to_sign, true)) {
                                $output_fields .=
                                    '<tr' . $row_class . '>
                                        <td colspan="2" style="vertical-align: top">' . pg_signature_field($field, $submitted_form['id']) . '</td>
                                    </tr>';

                                $signature_drawn = true;
                            }

                            break;
                            
                        case 'date':
                            $output_fields .=
                                '<tr' . $row_class . '>
                                    <td style="vertical-align: top' . $output_label_column_width . '">' . h($field['label']) . '</td>
                                    <td style="vertical-align: top">
                                        ' . $liveform->output_field(array('type'=>'text', 'id' => $field['id'], 'name'=>$field['id'], 'value'=>$field['default_value'], 'size'=>$field['size'], 'maxlength'=>'10', 'class'=>'software_input_text', 'data-pg-date' => '')) . '
                                    </td>
                                </tr>';
                            break;
                            
                        case 'date and time':
                            $output_fields .=
                                '<tr' . $row_class . '>
                                    <td style="vertical-align: top' . $output_label_column_width . '">' . h($field['label']) . '</td>
                                    <td style="vertical-align: top">
                                        ' . $liveform->output_field(array('type'=>'text', 'id' => $field['id'], 'name'=>$field['id'], 'value'=>$field['default_value'], 'size'=>$field['size'], 'maxlength'=>'22', 'class'=>'software_input_text', 'data-pg-datetime' => '')) . '
                                    </td>
                                </tr>';
                            break;

                        case 'information':

                            if ($editable) {
                                // add the edit button to images in content
                                $field['information'] = add_edit_button_for_images('form_field', $field['id'], $field['information']);
                            }
                            
                            $output_fields .=
                                '<tr' . $row_class. '>
                                    <td colspan="2" style="vertical-align: top">' . $field['information'] . '</td>
                                </tr>';

                            break;
                            
                        case 'time':
                            $output_fields .=
                                '<tr' . $row_class . '>
                                    <td style="vertical-align: top' . $output_label_column_width . '">' . h($field['label']) . '</td>
                                    <td style="vertical-align: top">' . $liveform->output_field(array('type'=>'text', 'name'=>$field['id'], 'value'=>$field['default_value'], 'size'=>$field['size'], 'maxlength'=>'11', 'class'=>'software_input_text', 'data-pg-time' => '')) . ' ' . ((pg_time_format_code() === 'H:i') ? lang('(Format: HH:mm)') : lang('(Format: h:mm AM/PM)')) . '</td>
                                </tr>';
                            break;
                    }
                }
            }
            
            $output_wysiwyg_javascript = '';
            
            // if there is at least one wysiwyg field, prepare wysiwyg fields
            if ($wysiwyg_fields) {
                $output_wysiwyg_javascript = get_wysiwyg_editor_code($wysiwyg_fields, true, 0, false, '', false) . pg_submitted_form_was_editor_script();
            }

            // Assume that we don't need to set enctype for HTML form until we find out otherwise.
            $output_enctype = '';
            
            // If a file upload field exists in the form, then prepare to set enctype for HTML form
            if ($file_upload_exists == true) {
                $output_enctype = ' enctype="multipart/form-data"';
            }

            // If the form is incomplete then show certain buttons.
            if (!$submitted_form['complete']) {
                $output_buttons =
                    '<button type="submit" name="save_for_later_button" value="Save for Later" class="software_input_submit_secondary">' . lang('Save for Later') . '</button>&nbsp;&nbsp;
                    <button type="submit" name="complete_button" value="Complete" class="software_input_submit_primary save_button">' . lang('Submit') . '</button>&nbsp;&nbsp;';

            // Otherwise the form is complete, so show different buttons.
            } else {
                $output_buttons =
                    '<button type="submit" name="save_button" value="Save" class="software_input_submit_primary save_button">' . lang('Save') . '</button>&nbsp;&nbsp;
                    <button type="submit" name="incomplete_button" value="Incomplete" class="software_input_submit_secondary">' . lang('Convert Incomplete') . '</button>&nbsp;&nbsp;';
            }
            
            $output_delete_button = '';

            // if the user has access to delete the submitted form, then output delete button
            if ($delete_access == TRUE) {
                // Example code desc.: Standardize confirmation via native browser confirm modal
                // Its unpaid fee order goes with it.
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_fee_delete.php');
                $delete_question = trim(lang(array('string'=>'WARNING: This {var:1} will be permanently deleted.','vars'=>array(lang('submitted form')))) . ' ' . pg_form_fee_delete_question(pg_form_fee_delete_read(array($submitted_form['id'])), false, false)['text']);
                $output_delete_button = '&nbsp;&nbsp;<button type="submit" name="delete_button" value="Delete" onclick="return confirm(\'' . h(addslashes($delete_question)) . '\');" class="software_input_submit_secondary delete_button">' . lang('Delete') . '</button>';
            }
            
            $output = 
                $output_wysiwyg_javascript . '
                ' . $liveform->get_messages() . '
                <form' . $output_enctype . ' action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_submitted_form.php?form_item_view_page_id=' . (int) $page_id . '" method="post" style="margin: 0px">
                    ' . get_token_field() . '
                    <input type="hidden" name="id" value="' . $submitted_form['id'] . '" />
                    <input type="hidden" name="form_item_view_page_id" value="' . $page_id . '" />
                    <input type="hidden" name="form_list_view_send_to" value="' . h(($_GET['send_to'] ?? '')) . '" />
                    <input type="hidden" name="send_to" value="' . h(get_request_uri()) . '" />
                    ' . pg_submitted_form_was_fields($liveform, $was_names) . '
                    <table style="margin-bottom: 1em">
                        ' . $output_fields . '
                    </table>
                    <div>
                        ' . $output_buttons . '
                        <button type="button" name="cancel" value="Cancel" onclick="javascript:history.go(-1);" class="software_input_submit_secondary cancel_button">' . lang('Cancel') . '</button>
                        ' . $output_delete_button . '
                    </div>
                </form>' . ($signature_drawn ? pg_signature_includes() : '');
            
            $liveform->remove_form();
            
        // else user has not chosen to edit submitted form, so just output layout with values
        } else {

            // A view is counted only for a GET from a person: crawlers, scripts,
            // uptime monitors and other Pinegrap installations are left out, the
            // rule designed record pages follow (pg_sw_should_count_record_view()).
            // Drawn for a short link that sends the visitor on, it is seen at
            // its own address.
            if (pg_sw_should_count_record_view(
                array('form_id' => $submitted_form['id'], 'page_id' => $page_id),
                isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : '',
                pg_request_is_automated())
                && !pg_short_link_answer_waits()
            ) {
                // Record the view so that the form view directory feature will know about it.
                //
                // pg_sfv_record_view() folds this into one row per article, page and
                // day. It returns false on an install that took the code without
                // running the database upgrade, and the legacy per-view insert below
                // keeps that install working until it does.
                if (!pg_sfv_record_view($submitted_form['id'], $page_id)) {
                    $query =
                        "INSERT INTO submitted_form_views (
                            submitted_form_id,
                            page_id,
                            timestamp)
                        VALUES (
                            ?,
                            ?,
                            UNIX_TIMESTAMP())";
                    $result = db_q($query, array((string) $submitted_form['id'], (string) $page_id)) or output_error('Query failed.');
                }

                // Sampled retention sweep, still six months.
                //
                // One in 500 rather than the old one in 100: the rollup holds a few
                // thousand rows where the legacy table held millions, so far fewer
                // passes keep it bounded.
                //
                // The legacy table is swept only while it is still the one being
                // written. Once the rollup is live it is left alone -- the backfill
                // is reading it, and deleting rows out from under a cursor that has
                // not reached them yet would silently lose that history.
                if (rand(1, 500) == 1) {
                    if (pg_sfv_stats_ready()) {
                        db("DELETE FROM submitted_form_view_stats WHERE view_date < DATE_SUB(CURDATE(), INTERVAL 6 MONTH)");
                    } else {
                        $six_months_ago_timestamp = time() - 15552000;

                        db("DELETE FROM submitted_form_views WHERE timestamp < $six_months_ago_timestamp");
                    }
                }

                // Also record the view in the submitted form info table which stores totals for performance reasons.

                // If a record does not already exist in the submitted form info table, then add one.
                if (db_value("SELECT COUNT(*) FROM submitted_form_info WHERE (submitted_form_id = '" . $submitted_form['id'] . "') AND (page_id = '" . $page_id . "')") == 0) {
                    db(
                        "INSERT INTO submitted_form_info (
                            submitted_form_id,
                            page_id,
                            number_of_views)
                        VALUES (
                            '" . $submitted_form['id'] . "',
                            '" . $page_id . "',
                            '1')");

                // Otherwise a record already exists in the submitted form info table, so just update it.
                } else {
                    db(
                        "UPDATE submitted_form_info
                        SET number_of_views = number_of_views + 1
                        WHERE
                            (submitted_form_id = '" . $submitted_form['id'] . "')
                            AND (page_id = '" . $page_id . "')");
                }
            }
            
            // get form data for all custom fields
            $query =
                "SELECT
                    form_data.form_field_id,
                    form_data.data,
                    count(*) as number_of_values,
                    form_fields.name,
                    form_fields.type,
                    form_fields.office_use_only as office_use_only,
                    form_data.file_id,
                    files.name as file_name
                FROM form_data
                LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
                LEFT JOIN files on form_data.file_id = files.id
                WHERE form_data.form_id = ?
                GROUP BY form_data.form_field_id";
            $result = db_q($query, array((string) $submitted_form['id'])) or output_error('Query failed.');

            // initialize array to remember which fields have data, for use with conditionals later
            $custom_fields_with_data = array();

            $fields = array();
            // Field id => the stored answers of a field with options.
            $choices = array();
            // Field id => the file of a signature's drawing.
            $signature_files = array();

            while ($row = mysqli_fetch_assoc($result)) {
                $fields[] = $row;
            }
            
            // loop through all field data
            foreach ($fields as $field) {
                // if there is more than one value, get all values
                if ($field['number_of_values'] > 1) {
                    $query =
                        "SELECT data
                        FROM form_data
                        WHERE (form_id = ?) AND (form_field_id = ?)
                        ORDER BY id";
                    $result = db_q($query, array((string) $submitted_form['id'], (string) $field['form_field_id'])) or output_error('Query failed.');
                    
                    $field['data'] = array();
                    
                    while ($row = mysqli_fetch_assoc($result)) {
                        $field['data'][] = $row['data'];
                    }
                }
                    
                $data = '';
                
                // if there are multiple data parts, prepare data string with commas for separation
                if (is_array($field['data']) == true) {
                    foreach ($field['data'] as $data_part) {
                        if ($data != '') {
                            $data .= ', ';
                        }
                        
                        $data .= $data_part;
                    }
                
                // else there are not multiple data parts
                } else {
                    // if there is a file name, use file name for data
                    if ($field['file_name']) {
                        $data = $field['file_name'];
                        
                    // else there is not a file name, so just use data
                    } else {
                        $data = $field['data'];
                    }
                }
                
                $submitted_form['field_' . $field['form_field_id']] = $data;
                if (pg_cf_type_has_options($field['type'])) {
                    $choices[(int) $field['form_field_id']] = $field['data'];
                }
                if ($field['type'] == 'signature') {
                    $signature_files[(int) $field['form_field_id']] = (int) $field['file_id'];
                }
               
                // if there is data for this field, remember that for conditionals later
                if ($data != '') {
                    $custom_fields_with_data[$field['name']] = TRUE;
                }
            }

            // get custom fields
            $query =
                "SELECT
                    id,
                    name,
                    type,
                    wysiwyg
                FROM form_fields
                WHERE page_id = ?";
            $result = db_q($query, array((string) $custom_form_page_id)) or output_error('Query failed.');
            
            $custom_fields = array();
            
            while ($row = mysqli_fetch_assoc($result)) {
                $custom_fields[] = $row;
            }

            // A form's own order_number or paid field is read before the
            // payment column of that name, whose value then stays out of the
            // [[...]] check below as well.
            $layout_standard_fields = pg_form_view_standard_fields($standard_fields, $custom_fields);
            foreach ($standard_fields as $standard_field) {
                if (!in_array($standard_field, $layout_standard_fields, true)) {
                    unset($submitted_form[$standard_field['value']]);
                }
            }
            
            // start the output off with just the layout
            $output = $layout;
            $rich_text_profile = '';

            // The signed links (^^email_preferences_url^^, ^^confirm_subscription_url^^)
            // are filled in only while the e-mail to the person who sent the form is
            // drawn (pg_cf_mail_links_context()); on the page and in every other copy
            // they are empty, so no signed link or bare token is ever shown here.
            $output = pg_cf_fill_mail_links($output, pg_cf_mail_link_values(), 'html');

            // get all Comparison Operators so they can be replaced with data
            preg_match_all('/\{if\s*(.*?\^\^(.*?)\^\^.*?)?(\s*(.*?)\s*)?(\'(.*?)\')?(\s*\}(.*?))?(\{\s*else\s*\}(.*?))?\{\s*endif\s*\}/si', $output, $operators, PREG_SET_ORDER);
            
            // loop through all conditional
            foreach ($operators as $operator) {
                $whole_string = $operator[0];
                // A block without {else} has no tenth group, and PREG_SET_ORDER
                // leaves trailing groups that did not take part out of the set.
                $operator_string = $operator[4] ?? '';
                $positive_string = $operator[8] ?? '';
                $negative_string = $operator[10] ?? '';
                $field_name = $operator[2];
                $secondary_field_val = $operator[6] ?? '';
                
                // assume that the field name is not valid, until we find out otherwise
                // we don't want to replace the conditional if the field name is not valid, so that a ^^name^^ conditional will be left alone if used with an e-mail campaign
                $field_name_valid = FALSE;
                
                // loop through the standard fields in order to determine if the field name is a valid standard field name
                foreach ($layout_standard_fields as $standard_field) {
                    // if this standard field value matches the field name, then the field name is valid, so remember that and break out of the loop
                    if ($standard_field['value'] == $field_name) {
                        $field_name_valid = TRUE;
                        $field_group = 'standard';
                        break;
                    }
                }
                
                // if we don't know if the field name is valid yet, then loop through the custom fields in order to check if the field name is a valid custom field
                if ($field_name_valid == FALSE) {
                    foreach ($custom_fields as $custom_field) {
                        // if this custom field name matches the field name, then the field name is valid, so remember that and break out of the loop
                        if ($custom_field['name'] == $field_name) {
                            $field_name_valid = TRUE;
                            $field_group = 'custom';
                            $field_id = $custom_field['id'];
                            break;
                        }
                    }
                }

                // if the field name is valid, then replace conditional
                if ($field_name_valid == TRUE) {
                    // if this field is a standard field, then set the select name in a certain way
                    if ($field_group == 'standard') {
                        $select_name = $field_name;

                    // else this field is a custom field, so set the select name in a different way
                    } else {
                        $select_name = 'field_' . $field_id;
                    }
                    
                    // A field left empty has no value here and compares as ''.
                    $holds = pg_form_item_view_if_holds($submitted_form[$select_name] ?? '', $operator_string, $secondary_field_val);
                    if ($holds === null) {
                        $output = str_replace($whole_string, '', $output);
                    } else {
                        $output = str_replace($whole_string, $holds ? $positive_string : $negative_string, $output);
                    }
                }   
            }

            // get all conditionals
            preg_match_all('/\[\[(.*?\^\^(.*?)\^\^.*?)(\|\|(.*?))?\]\]/si', $output, $conditionals, PREG_SET_ORDER);
            
            // loop through all conditionals
            foreach ($conditionals as $conditional) {
                $whole_string = $conditional[0];
                $positive_string = $conditional[1];
                // Optional capture group: absent when the conditional has no else part.
                $negative_string = $conditional[4] ?? '';
                $field_name = $conditional[2];
                
                // if field name is reference code and there is another field, use the other field,
                // because we don't want to use reference code for conditional checking
                if (($field_name == 'reference_code') && (preg_match('/\[\[(.*?\^\^reference_code\^\^.*?\^\^(.*?)\^\^.*?)(\|\|(.*?))?\]\]/si', $whole_string, $conditional))) {
                    $field_name = $conditional[2];
                }
                
                // assume that the field name is not valid, until we find out otherwise
                // we don't want to replace the conditional if the field name is not valid, so that a ^^name^^ conditional will be left alone if used with an e-mail campaign
                $field_name_valid = FALSE;
                
                // loop through the standard fields in order to determine if the field name is a valid standard field name
                foreach ($layout_standard_fields as $standard_field) {
                    // if this standard field value matches the field name, then the field name is valid, so remember that and break out of the loop
                    if ($standard_field['value'] == $field_name) {
                        $field_name_valid = TRUE;
                        break;
                    }
                }
                
                // if we don't know if the field name is valid yet, then loop through the custom fields in order to check if the field name is a valid custom field
                if ($field_name_valid == FALSE) {
                    foreach ($custom_fields as $custom_field) {
                        // if this custom field name matches the field name, then the field name is valid, so remember that and break out of the loop
                        if ($custom_field['name'] == $field_name) {
                            $field_name_valid = TRUE;
                            break;
                        }
                    }
                }
                
                // if the field name is valid, then replace conditional
                if ($field_name_valid == TRUE) {
                    // if there is data to output, use first part of conditional
                    // $field_name comes from the layout and refers to a form field that the site
                    // owner defined, so it can be any name at all.  Neither array is guaranteed to
                    // have a matching key.
                    if ((($submitted_form[$field_name] ?? '') != '') || (($custom_fields_with_data[$field_name] ?? false) == TRUE)) {
                        $output = str_replace($whole_string, $positive_string, $output);
                        
                    // else there is no data to output, so use second part of conditional
                    } else {
                        $output = str_replace($whole_string, $negative_string, $output);
                    }
                }
            }

            // get all variables so they can be replaced with data
            preg_match_all('/\^\^(.*?)\^\^(%%(.*?)%%)?/i', $output, $variables, PREG_SET_ORDER);

            // In an e-mail a chosen option prints its text where a reader
            // reads it; the page prints what is stored.
            $option_texts = array();
            $option_places = array();
            if ($choices && !empty(pg_sw_render_context()['email'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_mail_options.php');
                $option_texts = pg_form_mail_option_texts($custom_form_page_id);
                $option_places = $option_texts ? pg_form_mail_option_places($output, true) : array();
            }

            // loop through the variables in order to replace them with data
            foreach ($variables as $variable_index => $variable) {
                $whole_string = $variable[0];
                $field_name = $variable[1];

                $date_format = '';

                // if a date format was passed along with the variable, then store that
                // we have to use unhtmlspecialchars() because the date format was created
                // in the rich-text editor, so there might be HTML entities (e.g. &lt;)
                // and the date() function would convert those characters into date elements
                if (isset($variable[3]) == TRUE) {
                    $date_format = unhtmlspecialchars($variable[3]);
                }

                // assume that the field name is not valid, until we find out otherwise
                $field_name_valid = FALSE;

                $field_group = '';
                $field_type = '';
                $field_id = '';
                $field_wysiwyg = '';

                // loop through the standard fields in order to determine
                // if the field name is valid and to get field info
                foreach ($layout_standard_fields as $standard_field) {
                    // if this standard field value matches the field name, then the field name is valid,
                    // so remember that, store field info, and break out of the loop
                    if ($standard_field['value'] == $field_name) {
                        $field_name_valid = TRUE;
                        $field_group = 'standard';
                        $field_type = $standard_field['type'];

                        break;
                    }
                }

                // if we don't know if the field name is valid yet, then loop through the custom fields
                // in order to check if the field name is a valid custom field and to get field info
                if ($field_name_valid == FALSE) {
                    foreach ($custom_fields as $custom_field) {
                        // if this custom field name matches the field name, then the field name is valid,
                        // so remember that, store field info, and break out of loop
                        if ($custom_field['name'] == $field_name) {
                            $field_name_valid = TRUE;
                            $field_group = 'custom';
                            $field_id = $custom_field['id'];
                            $field_type = $custom_field['type'];
                            $field_wysiwyg = $custom_field['wysiwyg'];

                            break;
                        }
                    }
                }

                // if the field name is valid, then continue to replace variable with data
                if ($field_name_valid == TRUE) {
                    $data = '';

                    // assume that we should prepare field data for HTML until we find out otherwise
                    $prepare_for_html = TRUE;

                    // get values differently based on the field group
                    switch ($field_group) {
                        case 'standard':
                            $data = pg_form_standard_shown($field_name, $submitted_form[$field_name] ?? '');
                            // The newest comment is cut before it is escaped, so the cut
                            // never splits an entity or a line break's <br />.
                            if ($field_name == 'newest_comment') {
                                $data = pg_form_view_newest_comment($data);
                            }
                            break;
                        
                        case 'custom':
                            // A field the visitor left empty (an unticked box) has no form_data row.
                            $data = $submitted_form['field_' . $field_id] ?? '';

                            // if this field is a WYSIWYG field, then do not prepare for HTML;
                            // the markup is filtered instead, by who wrote the record
                            if ($field_wysiwyg == 1) {
                                $prepare_for_html = FALSE;

                                if ($rich_text_profile === '') {
                                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_record.php');
                                    $rich_text_profile = pg_record_rich_text_profile($submitted_form['id']);
                                }

                                require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_fit.php');
                                $data = pg_rich_text_fit(pg_sanitize_rich_text($data, $rich_text_profile));
                            }

                            break;
                    }

                    // ^^name^^%%Yes|No%% on a check box prints one of the two texts as
                    // written in the layout instead of the stored value.
                    $checkbox_text = ($field_type == 'check box') ? pg_cf_checkbox_format_text($data, $variable[3] ?? '') : null;

                    // A signature's picture that this reader cannot load is said in words.
                    $signature_text = null;
                    if ($field_type == 'signature') {
                        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_view_signature.php');
                        $signature_text = pg_form_view_signature_text($data, $signature_files[(int) $field_id] ?? 0);
                    }

                    if ($checkbox_text !== null) {
                        $data = $checkbox_text;
                    } else if ($signature_text !== null) {
                        $data = h($signature_text);
                    } else {
                        if (isset($option_texts[(int) $field_id], $choices[(int) $field_id]) && !empty($option_places[$variable_index])) {
                            $data = pg_form_mail_option_text($option_texts[(int) $field_id], $choices[(int) $field_id]) ?? $data;
                        }
                        $data = prepare_form_data_for_output($data, $field_type, $prepare_for_html, $date_format);
                    }

                    // if this is a standard field, then do some extra things for standard fields
                    if ($field_group == 'standard') {
                        // If this is the number of views or number of comments field then do some things for the numeric value.
                        if (
                            ($field_name == 'number_of_views')
                            || ($field_name == 'number_of_comments')
                        ) {
                            // If the value is blank, then set it to 0.
                            if ($data == '') {
                                $data = 0;

                            // Otherwise the value is not blank, so format the number,
                            // so that it has commas in the thousands place.
                            } else {
                                $data = pg_format_number($data, 0);
                            }
                        }
                        
                        
                        // The newest comment's name: no name, or the stored 'Anonymous', reads in the site language.
                        if (($field_name == 'newest_comment_name') && (($data == '') || ($data === 'Anonymous')) && ($submitted_form['newest_comment_id'] != '')) {
                            $data = lang('Anonymous');
                        }
                        
                        // If this is the submitter field and badge is enabled for the submitter,
                        // or if this is the last modifier field and badge is enabled for the last modifier,
                        // or if this is the newest comment name field and badge is enabled for the newest comment submitter,
                        // then add badge
                        if (
                            (($field_name == 'submitter') && ($submitted_form['submitter_badge'] == 1) && (($submitted_form['submitter_badge_label'] != '') || (BADGE_LABEL != '')))
                            || (($field_name == 'last_modifier') && ($submitted_form['last_modifier_badge'] == 1) && (($submitted_form['last_modifier_badge_label'] != '') || (BADGE_LABEL != '')))
                            || (($field_name == 'newest_comment_name') && ($submitted_form['newest_comment_submitter_badge'] == 1) && (($submitted_form['newest_comment_submitter_badge_label'] != '') || (BADGE_LABEL != '')))
                        ) {
                            $badge_label = '';

                            // Get the user's badge label differently based on the field.
                            switch ($field_name) {
                                case 'submitter':
                                    $badge_label = $submitted_form['submitter_badge_label'];
                                    break;

                                case 'last_modifier':
                                    $badge_label = $submitted_form['last_modifier_badge_label'];
                                    break;

                                case 'newest_comment_name':
                                    $badge_label = $submitted_form['newest_comment_submitter_badge_label'];
                                    break;
                            }

                            // If the user's badge label is blank, then use default label.
                            if ($badge_label == '') {
                                $badge_label = BADGE_LABEL;
                            }

                            $data .= ' <span class="software_badge ' . h(get_class_name($badge_label)) . '">' . h($badge_label) . '</span>';
                        }

                        // If this is the comment attachments field and the data is not blank,
                        // then output the comment attachments as links.
                        if (($field_name == 'comment_attachments') && ($data != '')) {
                            $comment_attachments = explode('||', $data);

                            $output_comment_attachments = '';

                            foreach ($comment_attachments as $comment_attachment) {
                                if ($output_comment_attachments != '') {
                                    $output_comment_attachments .= ', ';
                                }

                                $output_comment_attachments .= '<a href="' . OUTPUT_PATH . h(encode_url_path($comment_attachment)) . '" target="_blank">' . h($comment_attachment) . '</a>';
                            }

                            $data = $output_comment_attachments;
                        }
                    }

                    // replace the variable with the data
                    // we can't use str_replace() for this because we need to limit the number of replacements to 1
                    // in order to prevent bugs where it will replace variables further below that might have date formats
                    $output = preg_replace('/' . preg_quote($whole_string, '/') . '/', addcslashes($data, '\\$'), $output, 1);
                }
            }

            // An application programme's decision, to the submitter only and
            // once its e-mail went (includes/fn/application_decisions.php).
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_decisions.php');
            $output_application_result = pg_application_result_html($submitted_form);

            // If the layout type is system, then prepare system content.
            if ($layout_type == 'system') {

                // If a user account was created via the auto-registration feature,
                // then name it; the visitor also gets the link to set its password.
                $output_auto_registration = pg_cf_new_account_html(
                    pg_cf_new_account_email($submitted_form['id']),
                    pg_cf_new_account_link($submitted_form['id']),
                    pg_cf_new_account_for_submitter(),
                    pg_cf_new_account_link_mailed($submitted_form['id']));
                $output_auto_registration .= pg_account_opening_block(pg_account_opening_form_told($submitted_form['id']), true);
                
                $output_buttons = '';
                
                // if a form id was not passed then output the back and edit buttons
                if ($form_id == '') {
                    $output_back_button = '';
                    $output_edit_button = '';
                    
                    // if there is a send to, then output the back button.
                    if ((isset($_GET['send_to']) == TRUE) && (($_GET['send_to'] ?? '') != '')) {
                        $output_back_button = '<a href="' . h(pg_safe_redirect_path($_GET['send_to'] ?? '')) . '" class="software_button_primary back_button">' . lang('Back') . '</a>&nbsp;&nbsp;&nbsp;';
                    }
                    
                    // if visitor has access to edit submitted form, then output edit button
                    if ($edit_access == true) {
                        $edit_url = build_url(array(
                            'url' => get_request_uri(),
                            'parameters' => array('edit_submitted_form' => 'true')));

                        $output_edit_button = '<a href="' . h($edit_url) . '" class="software_button_primary">' . lang('Edit') . '</a>';
                    }
                    
                    $output_buttons = $output_answers_closed . '<div>' . $output_back_button . $output_edit_button . '<br />&nbsp;</div>';
                }
                
                $liveform = new liveform('form_item_view');
                
                $output = 
                    $liveform->output_errors() . '
                    ' . $liveform->get_warnings() . '
                    ' . $liveform->output_notices() . '
                    ' . $output_application_result . '
                    ' . $output . '
                    ' . $output_auto_registration . '
                    ' . $output_buttons;
                
                $liveform->remove_form();


            // Otherwise the layout type is custom, so prepare custom content.
            } else {

                $liveform = new liveform('form_item_view');

                $back_button_url = '';
                $edit_button_url = '';

                // If a form id was not passed then output the back and edit buttons.
                if (!$form_id) {
                    
                    // If there is a send to, then output the back button.
                    if (($_GET['send_to'] ?? '')) {
                        $back_button_url = pg_safe_redirect_path($_GET['send_to'] ?? '');
                    }
                    
                    // If visitor has access to edit submitted form, then output edit button.
                    if ($edit_access) {
                        $edit_button_url = build_url(array(
                            'url' => get_request_uri(),
                            'parameters' => array('edit_submitted_form' => 'true')));
                    }
                }

                // An account the form's auto-registration opened. No password is
                // handed out: $auto_registration_password, which layouts written
                // before print under a "Password" label, carries a sentence with
                // the set password link (see pg_cf_new_account_password_note()).
                $auto_registration_email_address = pg_cf_new_account_email($submitted_form['id']);
                $auto_registration = ($auto_registration_email_address !== '');
                $auto_registration_for_submitter = pg_cf_new_account_for_submitter();
                $auto_registration_set_password_url = $auto_registration ? pg_cf_new_account_link($submitted_form['id']) : '';
                $auto_registration_password = $auto_registration ? pg_cf_new_account_password_note($auto_registration_set_password_url, $auto_registration_for_submitter, pg_cf_new_account_link_mailed($submitted_form['id'])) : '';

                $output = $output_application_result . pg_account_opening_alert(pg_account_opening_form_told($submitted_form['id'])) . render_layout(array(
                    'page_id' => $page_id,
                    'messages' => $liveform->get_messages(),
                    'content' => $output,
                    'layout' => $layout,
                    'form' => $submitted_form,
                    'auto_registration' => $auto_registration,
                    'auto_registration_email_address' => $auto_registration_email_address,
                    'auto_registration_password' => $auto_registration_password,
                    'auto_registration_set_password_url' => $auto_registration_set_password_url,
                    'auto_registration_for_submitter' => $auto_registration_for_submitter,
                    'back_button_url' => $back_button_url,
                    'edit_button_url' => $edit_button_url));

                // Beside the layout, not through it: one written by hand prints
                // only what it knows.
                if (!$form_id) {
                    $output .= $output_answers_closed;
                }

                $liveform->remove_form();
            }
        }
    }
    
    if ($editable) {

        // if output is blank, give it one space in order to prevent region from collapsing
        if ($output == '') {
            $output = '&nbsp;';
        }
        
        $output =
            '<div class="edit_mode" style="position: relative; outline: 1px dashed #805FA7; margin: -1px;"><a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_form_item_view.php?page_id=' . $page_id . '&send_to=' . h(urlencode(REQUEST_URL)) . '" class="software_pinegrap_inline_edit_button forms" title="' . lang('Form Item View') . ': '. h(get_page_name($page_id)) .'"><i class="bi bi-pencil"></i></a>
            ' . $output . '
            </div>';
    }

    return
        '<div class="software_form_item_view">
            ' . $output . '
        </div>';
}