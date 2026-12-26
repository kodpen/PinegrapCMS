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
validate_ecommerce_access($user);

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile, an id sent as an array): a
// "not found" screen instead of PHP notices from the unchecked row below or
// an error page.
$id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM ship_date_adjustments WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/ship_date_adjustment_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
$liveform = new liveform('edit_ship_date_adjustment');

$ship_date_adjustment = db_item(
    "SELECT
        zip_code_prefix,
        shipping_method_id,
        adjustment,
        last_modified_timestamp,
        user.user_username AS last_modified_username
    FROM ship_date_adjustments
    LEFT JOIN user ON user.user_id = ship_date_adjustments.last_modified_user_id
    WHERE ship_date_adjustments.id = '" . $id . "'");

// The days and their direction are one value.
$now = array('zip_code_prefix' => (string) $ship_date_adjustment['zip_code_prefix'], 'shipping_method_id' => (int) $ship_date_adjustment['shipping_method_id'])
    + array_map('strval', pg_ship_date_adjustment_form_fields($ship_date_adjustment['adjustment']));

// If the form has not been submitted, then output it.
if (!$_POST) {

    if ($liveform->field_in_session('id') == false) {
        $liveform->assign_field_value('zip_code_prefix', $ship_date_adjustment['zip_code_prefix']);
        $liveform->assign_field_value('shipping_method_id', $ship_date_adjustment['shipping_method_id']);

        foreach (pg_ship_date_adjustment_form_fields($ship_date_adjustment['adjustment']) as $name => $value) {
            $liveform->assign_field_value($name, $value);
        }
    }

    // The Summary's last change: relative time and user.
    $last_modified = get_relative_time(array('timestamp' => (int) $ship_date_adjustment['last_modified_timestamp']))
        . ((string) $ship_date_adjustment['last_modified_username'] !== '' ? ' ' . h($ship_date_adjustment['last_modified_username']) : '');

    echo
        pg_page_shell([
            'title'=> lang('Edit Ship Date Adjustment'),
            'extra classes'=>'products pg-measure-edit',
            'icon'=>'store',
            'heading'=>lang('Edit Ship Date Adjustment'),
            'heading_description' => lang('Update this adjustment for a specific zip code prefix and shipping method.'),
            'cancel'=>array('enable'=>'true','url'=>'view_ship_date_adjustments.php')
        ,
            'breadcrumb' => array(array('label' => lang('All Ship Date Adjustments'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_ship_date_adjustments.php'), array('label' => lang('Edit Ship Date Adjustment'))),
        ]) . '
<main id="content" class="container-fluid">
                    ' . $liveform->output_errors() . '
                    <form action="edit_ship_date_adjustment.php" method="post"' . pg_record_form_attributes('ship_date_adjustment', $id, (bool) $liveform->check_form_errors()) . '>
                        ' . get_token_field() . pg_form_opened_fields($now, array(), $liveform->get_field_value('opened_values')) . '
                        <input type="hidden" name="id" value="' . $id . '">
                        ' . pg_ship_date_adjustment_form_layout(
                            pg_ship_date_adjustment_form_card($liveform, pg_ship_date_adjustment_form_status_row(lang('Last Modified'), $last_modified)),
                            '
                                        ' . pg_save_bar_return_button() . '
                                        <button type="submit" name="submit_delete" value="Delete" formnovalidate class="btn my-1 btn-solid theme-danger" data-confirm-content="' . lang(array('string' => 'WARNING: This {var:1} will be permanently deleted.', 'vars' => array(lang('ship date adjustment')))) . '"><span class="material-icons me-3">delete</span><span class="pg-btn-label">' . lang('Delete') . '</span></button>
                                        <button type="submit" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><span class="material-icons me-3">save</span><span class="pg-btn-label">' . lang('Save') . '</span></button>'
                        ) . '
                    </form>
</main>' .
        output_footer();

    $liveform->remove_form();

// Otherwise the form has been submitted, so process it.
} else {
    validate_token_field();

    $_REQUEST = pg_form_opened_post($_POST, $now, array(), array(array('adjustment_days', 'adjustment_type'))) + array_diff_key($_REQUEST, $_POST);
    $liveform->add_fields_to_session();

    if ($liveform->get_field_value('submit_delete') == 'Delete') {
        pg_store_ship_date_adjustment_delete($id) or output_error('Query failed.');
        log_activity(lang(array('string' => 'ship date adjustment ({var:1}) was deleted', 'vars' => array($ship_date_adjustment['zip_code_prefix']))), $_SESSION['sessionusername']);
        $liveform->remove_form();
        $liveform_view = new liveform('view_ship_date_adjustments');
        $liveform_view->add_notice(lang('The ship date adjustment has been deleted.'));

        

        go(PATH . SOFTWARE_DIRECTORY . '/view_ship_date_adjustments.php');

    } else {
        pg_ship_date_adjustment_form_check($liveform, (string) $id);

        if ($liveform->check_form_errors() == true) {
            go($_SERVER['PHP_SELF'] . '?id=' . $id);
        }

        $adjustment = pg_ship_date_adjustment_form_adjustment($liveform->get_field_value('adjustment_days'), $liveform->get_field_value('adjustment_type'));

        pg_store_ship_date_adjustment_save($id, $liveform->get_field_value('zip_code_prefix'), $liveform->get_field_value('shipping_method_id'), $adjustment, USER_ID) or output_error('Query failed.');

        log_activity(lang(array('string' => 'ship date adjustment ({var:1}) was modified', 'vars' => array($ship_date_adjustment['zip_code_prefix']))), $_SESSION['sessionusername']);
        $liveform->remove_form();
        $liveform_view = new liveform('view_ship_date_adjustments');
        $liveform_view->add_notice(lang('The ship date adjustment has been saved.'));

        

        go(PATH . SOFTWARE_DIRECTORY . '/view_ship_date_adjustments.php');
    }
}
