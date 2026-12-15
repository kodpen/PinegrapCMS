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

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile, an id sent as an array): a
// "not found" screen instead of PHP notices from the unchecked row below or
// an error page. The id is the one the handlers below act on: POST on a
// submit, GET on the form.
$requested_login_region_id = $_POST ? ($_POST['id'] ?? '') : ($_GET['id'] ?? '');
$id = is_scalar($requested_login_region_id) ? (int) $requested_login_region_id : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM login_regions WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/login_region_form.php');
$liveform = new liveform('edit_login_region', $id);

if (!$_POST) {
    // get login name, header and footer information to use for later
    $query =
        "SELECT
            login_regions.name,
            login_regions.not_logged_in_header,
            login_regions.login_form,
            login_regions.not_logged_in_footer,
            login_regions.logged_in_header,
            login_regions.logged_in_footer,
            login_regions.last_modified_timestamp,
            user.user_username
        FROM login_regions
        LEFT JOIN user ON login_regions.last_modified_user_id = user.user_id
        WHERE login_regions.id = ?";
    $result = db_q($query, array((string) $id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    // If the login region does not exist, then output error.
    if ($row === null) {
        output_error(lang('Invalid request.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // if edit login region screen has not been submitted already, pre-populate fields with data
    if (isset($_SESSION['software']['liveforms']['edit_login_region'][$id]) == false) {
        // Assign the values to the fields.
        $liveform->assign_field_value('name', $row['name']);
        $liveform->assign_field_value('not_logged_in_header', $row['not_logged_in_header']);
        $liveform->assign_field_value('login_form', $row['login_form']);
        $liveform->assign_field_value('not_logged_in_footer', $row['not_logged_in_footer']);
        $liveform->assign_field_value('logged_in_header', $row['logged_in_header']);
        $liveform->assign_field_value('logged_in_footer', $row['logged_in_footer']);
    }

    // A region stored before the column was written has no time: show a dash.
    $last_modified = ((int) $row['last_modified_timestamp'] > 0)
        ? get_relative_time(array('timestamp' => (int) $row['last_modified_timestamp'])) . ((string) $row['user_username'] !== '' ? ' ' . h($row['user_username']) : '')
        : '&mdash;';

    print 
    pg_page_shell([
        'title'=> lang('Edit Login Region'),
        'extra classes'=>'page pg-measure-edit',
        'icon'=>'page',
        'heading'=>lang('Edit Login Region'),
        'heading_description' => lang('Update the messages displayed in the login region before and after users log in.'),
        'cancel'=>array('enable'=>'true','url'=>'view_regions.php?filter=all_login_regions')
    ,
            'breadcrumb' => array(array('label' => lang('All Login Regions'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_regions.php?filter=all_login_regions'), array('label' => lang('Edit Login Region'))),
        ]) . '
<main id="content" class="container-fluid">
            <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->output_notices() . '
                <form name="form" action="edit_login_region.php" method="post">
                    ' . get_token_field() . '
                    <input type="hidden" name="id" value="' . h($id) . '" />
                    ' . pg_login_region_form_layout(
                        pg_login_region_form_card($liveform)
                        . pg_login_region_form_status($liveform, false, pg_login_region_form_status_row(lang('Last Modified'), $last_modified)),
                        '
                                        ' . pg_save_bar_return_button() . '
                                        <button type="submit" name="submit_delete" value="Delete" formnovalidate class="btn my-1  btn-solid theme-danger " data-confirm-content="' . lang(array('string'=>'WARNING: This {var:1} will be permanently deleted.','vars'=>array(lang('login region')))) . '"><span class="material-icons me-3">delete</span><span class="pg-btn-label" >' . lang(array('string'=>'Delete') ) . '</span></button>
                                        <button type="submit" id="submit_save" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><span class="material-icons me-3">save</span><span class="pg-btn-label">' . lang(array('string'=>'Save') ) . '</span></button>'
                    ) . '
                </form>
            </div>
        </div>
    
</main>' .
    output_footer();
    
    $liveform->remove_form();

} else {
    validate_token_field();

    // The form draws no list: a field posted as one is refused before it
    // reaches the session.
    pg_request_refuse_lists($liveform, 'edit_login_region.php?id=' . $id);
    
    // if login region was selected for deletion
    if (($_POST['submit_delete'] ?? '') == 'Delete') {
        // The log names the region removed, read before it goes: the name
        // box may hold an edit that was never saved.
        $deleted_name = (string) db_value("SELECT name FROM login_regions WHERE id = '" . $id . "'");

        // delete login region
        $query = "DELETE FROM login_regions WHERE id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');
        log_activity(lang(array('string'=>'{var:1} ({var:2}) was deleted','vars'=>array(lang('login region'), $deleted_name) )), $_SESSION['sessionusername']);
        
        $liveform->remove_form();
        $liveform_view_regions = new liveform('view_regions');
        $liveform_view_regions->add_notice(lang(array('string'=>'{var:1} was deleted successfully','vars'=>lang('Login Region') )));
    
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_regions.php?filter=all_login_regions');
        exit();
        
    // else login region was not selected for deletion
    } else {
        $liveform->add_fields_to_session();
        
        pg_login_region_form_validate_name($liveform, (string) $id);
        
        // if there is an error, forward user back to edit login region screen
        if ($liveform->check_form_errors() == true) {
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_login_region.php?id=' . $id);
            exit();
        }
        
        // update region
        $query = 
            "UPDATE login_regions SET
                name = ?,
                not_logged_in_header = ?,
                login_form = ?,
                not_logged_in_footer = ?,
                logged_in_header = ?,
                logged_in_footer = ?,
                last_modified_user_id = ?,
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = ?";
        $result = db_q($query, array_merge(pg_login_region_form_values($liveform), array((string) $user['id'], (string) $id))) or output_error('Query failed');

        log_activity(lang(array('string'=>'{var:1} ({var:2}) was modified','vars'=>array(lang('login region'), $_POST['name']) )), $_SESSION['sessionusername']);
     
        $liveform->remove_form();
        $liveform_view_regions = new liveform('view_regions');
        $liveform_view_regions->add_notice(lang(array('string'=>'{var:1} was edited successfully','vars'=>lang('Login Region') )));
        
        
        
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_regions.php?filter=all_login_regions');
    }
}
?>