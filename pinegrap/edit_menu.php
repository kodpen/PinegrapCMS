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
$requested_menu_id = $_POST ? ($_POST['id'] ?? '') : ($_GET['id'] ?? '');
$id = is_scalar($requested_menu_id) ? (int) $requested_menu_id : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM menus WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/menu_form.php');
$liveform = new liveform('edit_menu', $id);

// if the form has not been submitted
if (!$_POST) {
    // get menu information
    $query =
        "SELECT
            name,
            effect,
            first_level_popup_position,
            second_level_popup_position,
            class,
            active_item_class
        FROM menus
        WHERE id = ?";
    $result = db_q($query, array((string) $id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    // If the menu does not exist, then output error.
    if ($row === null) {
        output_error(lang('Invalid request.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    $menu_name = $row['name'];
    $item_count = (int) db_value("SELECT COUNT(*) FROM menu_items WHERE menu_id = '" . $id . "'");
    $items_url = 'view_menu_items.php?id=' . $id . '&from=' . urlencode((string) ($_GET['from'] ?? '')) . '&send_to=' . urlencode((string) ($_GET['send_to'] ?? ''));

    // if edit menu screen has not been submitted already, pre-populate fields with data
    if (!$liveform->field_in_session('name')) {
        // Assign the values to the fields.
        $liveform->assign_field_value('name', $row['name']);
        $liveform->assign_field_value('effect', $row['effect']);
        $liveform->assign_field_value('first_level_popup_position', $row['first_level_popup_position']);
        $liveform->assign_field_value('second_level_popup_position', $row['second_level_popup_position']);
        $liveform->set('class', $row['class']);
        $liveform->set('active_item_class', $row['active_item_class']);
    }
    
    echo
    pg_page_shell([
        'title'=> lang('Edit Menu Properties'),
        'extra classes'=>'design pg-measure-edit',
        'icon'=>'design',
        'heading'=>lang('Edit Menu Properties'),
        'heading_description' => lang('Edit shared menu that can be added to any page style and managed by any site manager.'),
        // Cancel returns where Save does: the menu's items screen.
        'cancel'=>array('enable'=>'true','url'=>$items_url)
    ,
            'breadcrumb' => array(array('label' => lang('All Menus'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_menus.php'), array('label' => lang('Edit Menu'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $items_url), array('label' => lang('Edit Menu Properties'))),
        ]) . '
<main id="content" class="container-fluid">
    ' . pg_screen_toolbar(array(
        'secondary' => array(
            '<a class="btn btn-sm btn-text theme-secondary" href="duplicate_menu.php?id=' . h(urlencode($id)) . '&from=' . h(urlencode(($_GET['from'] ?? ''))) . '&send_to=' . h(urlencode(($_GET['send_to'] ?? ''))) . get_token_query_string_field() . '"><i class="bi bi-copy me-1" aria-hidden="true"></i>' . lang('Duplicate') . '</a>',
        ),
    )) . '
            <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . '
                <form name="form" action="edit_menu.php" method="post">
                    ' . get_token_field() . '
                    <input type="hidden" name="from" value="' . h(($_GET['from'] ?? '')) . '" />
                    <input type="hidden" name="send_to" value="' . h(($_GET['send_to'] ?? '')) . '" />
                    <input type="hidden" name="id" value="' . h($id) . '" />
                    ' . pg_menu_form_layout(
                        pg_menu_form_cards($liveform, array(
                            'stored_name' => (string) $menu_name,
                            'status' => pg_menu_form_items_status($item_count, h($items_url)),
                        )),
                        '
                                ' . pg_save_bar_return_button() . '
                                <button type="submit" name="submit_delete" value="Delete" formnovalidate class="btn my-1  btn-solid theme-danger " data-confirm-content="' . lang(array('string'=>'WARNING: This {var:1} will be permanently deleted.','vars'=>array(lang('menu')))) . '"><i class="bi bi-trash me-3" aria-hidden="true"></i><span class="pg-btn-label" >' . lang(array('string'=>'Delete') ) . '</span></button>
                                <button type="submit" id="save_button" name="submit_save" value="Save" class="btn my-1  btn-solid theme-success "><i class="bi bi-floppy me-3" aria-hidden="true"></i><span class="pg-btn-label" >' . lang(array('string'=>'Save') ) . '</span></button>'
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
    pg_request_refuse_lists($liveform, 'edit_menu.php?id=' . $id . '&from=' . urlencode((string) ($_POST['from'] ?? '')) . '&send_to=' . urlencode((string) ($_POST['send_to'] ?? '')));
    
    // if menu was selected for delete
    if (($_POST['submit_delete'] ?? '') == 'Delete') {
        // get menu name for the log
        $query = "SELECT name FROM menus WHERE id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        $menu_name = $row['name'];
        
        // delete menu
        $audit_before = pg_audit_fetch('menus', $id);
        $query = "DELETE FROM menus WHERE id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');
        pg_audit_record('delete', 'menus', (int) $id, $audit_before);
        
        // delete menu items
        $audit_before = pg_audit_fetch_by('menu_items', 'menu_id', (int) $id);
        $query = "DELETE FROM menu_items WHERE menu_id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');
        pg_audit_record_many('delete', 'menu_items', $audit_before);
        
        // delete users_menus_xref records
        $query = "DELETE FROM users_menus_xref WHERE menu_id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');
        
        log_activity(lang(array('string'=>'menu ({var:1}) was deleted','vars'=>$menu_name)), $_SESSION['sessionusername']);
        
        // if the user came from the pages tab, then forward user back to page
        if (($_POST['from'] ?? '') == 'pages') {
            header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path(($_POST['send_to'] ?? '')));
            $liveform->remove_form();
        // else the user came from the design tab, so prepare notice and forward user to view menus screen
        } else {
            $liveform->remove_form();
            $liveform_view_menus = new liveform('view_menus');
            $liveform_view_menus->add_notice(lang('The menu has been deleted.'));
            
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_menus.php');
        }
        
        
        
    // else the menu was not selected for delete
    } else {
        $liveform->add_fields_to_session();
        
        pg_menu_form_validate_name($liveform, (string) $id);
        pg_menu_form_validate_classes($liveform);
        
        // if there is an error, forward user back to edit menu screen
        if ($liveform->check_form_errors() == true) {
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_menu.php?id=' . $id . '&from=' . urlencode($_POST['from'] ?? '') . '&send_to=' . urlencode($_POST['send_to'] ?? ''));
            exit();
        }
        
        // update menu
        pg_menu_form_save($liveform, $id, (int) $user['id']) or output_error('Query failed.');

        log_activity(lang(array('string'=>'menu ({var:1}) was modified','vars'=>$liveform->get_field_value('name'))), $_SESSION['sessionusername']);
        $liveform->remove_form();
        $liveform_view_menu_items = new liveform('view_menu_items');
        $liveform_view_menu_items->add_notice(lang('The menu has been saved.'));
        
        // forward user to view menu items screen
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_menu_items.php?id=' . $id . '&from=' . urlencode($_POST['from'] ?? '') . '&send_to=' . urlencode($_POST['send_to'] ?? ''));
        
        
    }
}