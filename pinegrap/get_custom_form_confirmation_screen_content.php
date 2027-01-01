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

function get_custom_form_confirmation_screen_content($properties)
{
    $current_page_id = $properties['current_page_id'];
    $continue_button_label = $properties['continue_button_label'];
    $next_page_id = $properties['next_page_id'];
    $next_page_name = get_page_name($next_page_id);
    $form_id = $properties['form_id'];
    
    // if the user came from the control panel, then return placeholder content
    if ((isset($_GET['from']) == true) && (($_GET['from'] ?? '') == 'control_panel')) {
        return '<p class="software_notice">' . lang('The submitted data for the Custom Form will be displayed here when this page is linked from a Custom Form Page Type.') . '</p>';
    }

    $where = "";
    $where_values = array();

    // If a form id has been passed like an API (e.g. for getting the page content
    // for an email where there won't be a reference code in the query string)
    // then use that to get the submitted form.
    if ($form_id != '') {
        $where = "forms.id = ?";
        $where_values = array((string) $form_id);
    
    // Otherwise, a reference code should have been passed in the query string
    // so deal with that.
    } else {
        // An array (?r[]=x) reads as no reference code: trim() would throw.
        $_GET['r'] = is_string($_GET['r'] ?? null) ? trim($_GET['r']) : '';

        // If there is no reference code, then output error.
        if ($_GET['r'] == '') {
            output_error(lang('Sorry, it appears that a reference code was not included in the website address, so we don\'t know which confirmation to show you.'));
        }

        // If the visitor has not submitted the form they requested in the current session,
        // then output error.
        if (
            (!isset($_SESSION['software']['submitted_form_reference_codes']))
            || (is_array($_SESSION['software']['submitted_form_reference_codes']) == false)
            || (in_array($_GET['r'], $_SESSION['software']['submitted_form_reference_codes']) == false)
        ) {
            output_error(lang('Sorry, we can\'t show you the confirmation for that form, because it does not appear that you submitted the form, or your session might have expired.'));
        }

        $where = "forms.reference_code = ?";
        $where_values = array((string) $_GET['r']);
    }
    
    // get form information
    $query = "SELECT
                custom_form_pages.form_name,
                forms.id,
                forms.reference_code,
                forms.submitted_timestamp
             FROM forms
             LEFT JOIN custom_form_pages on forms.page_id = custom_form_pages.page_id
             WHERE $where";
    $result = db_q($query, $where_values) or output_error('Query failed.');

    // if a submitted form could not be found for this confirmation, output error
    if (mysqli_num_rows($result) == 0) {
        output_error(lang('Sorry, we can\'t show you the confirmation because we can\'t find the form. The form might have recently been deleted.'));
    }

    $row = mysqli_fetch_assoc($result);

    $form_name = $row['form_name'];
    $form_id = $row['id'];
    $reference_code = $row['reference_code'];
    $submitted_timestamp = $row['submitted_timestamp'];
    
    // get form data
    $query = "SELECT
                form_data.form_field_id,
                form_fields.label,
                form_fields.type,
                form_fields.wysiwyg,
                form_data.file_id,
                form_data.data,
                count(*) as number_of_values
             FROM form_data
             LEFT JOIN form_fields on form_data.form_field_id = form_fields.id
             WHERE (form_data.form_id = ?) AND (form_fields.office_use_only = 0)
             GROUP BY form_data.form_field_id
             ORDER BY form_fields.sort_order";
    $result = db_q($query, array((string) $form_id)) or output_error('Query failed.');

    $fields = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $fields[] = $row;
    }

    $output_data = '';
    $rich_text_profile = null;

    foreach ($fields as $field) {
        // if field has file upload type
        if ($field['type'] == 'file upload') {
            // The stored file's name; none when the field was sent without a
            // file or the file was deleted since.
            $result = db_q("SELECT name FROM files WHERE id = ?", array((string) $field['file_id'])) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);
            $file_name = $row ? $row['name'] : '';

            $data = pg_cf_confirmation_file_link_html($file_name, OUTPUT_PATH);
            
        // else field does not have file upload type
        } else {
            // if there is more than one value, get all values
            if ($field['number_of_values'] > 1) {
                $query = "SELECT data
                         FROM form_data
                         WHERE (form_id = ?) AND (form_field_id = ?)
                         ORDER BY id";
                $result = db_q($query, array((string) $form_id, (string) $field['form_field_id'])) or output_error('Query failed.');
                
                $field['data'] = '';
                
                while ($row = mysqli_fetch_assoc($result)) {
                    $field['data'] .= $row['data'] . ', ';
                }
                
                // remove last comma and space
                $field['data'] = mb_substr($field['data'], 0, -2);
            }
            
            // Markup from a WYSIWYG field is printed unescaped, so it is filtered first.
            if ($field['wysiwyg'] == 1) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_record.php');
                $rich_text_profile = $rich_text_profile ?? pg_record_rich_text_profile($form_id);
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_fit.php');
                $data = prepare_form_data_for_output(pg_rich_text_fit(pg_sanitize_rich_text($field['data'], $rich_text_profile)), $field['type'], $prepare_for_html = false);
            } else {
                $data = prepare_form_data_for_output($field['data'], $field['type'], $prepare_for_html = true);
            }
        }
        
        $output_data .=
            '<tr>
                <td style="vertical-align: top">' . h($field['label']) . '</td>
                <td style="vertical-align: top">' . $data . '</td>
             </tr>';
    }

    // If a user account was created via the auto-registration feature,
    // then name it and give the visitor the link to set its password.
    $output_auto_registration = pg_cf_new_account_html(
        pg_cf_new_account_email($form_id),
        pg_cf_new_account_link($form_id),
        pg_cf_new_account_for_submitter(),
        pg_cf_new_account_link_mailed($form_id));
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_opening.php');
    $output_auto_registration .= pg_account_opening_block(pg_account_opening_form_told($form_id), true);
    
    // The Continue button to the next page; a page in the Recycle Bin is
    // one the visitor cannot open, so it gets no button.
    if (($next_page_name != '') && pg_recycle_page_binned($next_page_id)) {
        $next_page_name = '';
    }

    $output_continue_button = pg_cf_confirmation_continue_html($next_page_name, $continue_button_label, OUTPUT_PATH);
    
    $output =
        '<table style="margin-bottom: 15px">
            <tr>
                <td>' . lang('Form') . ':</td>
                <td>' . h($form_name) . '</td>
            </tr>
            <tr>
                <td>' . lang('Reference Code') . ':</td>
                <td>' . $reference_code . '</td>
            </tr>
            <tr>
                <td>' . lang('Date Submitted') . ':</td>
                <td>' . get_absolute_time(array('timestamp' => $submitted_timestamp, 'size' => 'long')) . '</td>
            </tr>
        </table>
        <table style="margin-bottom: 15px">
            ' . $output_data . '
        </table>
        ' . $output_auto_registration . '
        ' . $output_continue_button;
    
    return $output;
}
?>