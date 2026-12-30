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
// link, hand-typed URL, row deleted meanwhile): a "not found" screen instead
// of a half-empty form and PHP notices from the unchecked row below.
$id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM shipping_methods WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/zone_without_method.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');

$result = db_q("SELECT * FROM shipping_methods WHERE id = ?", array($id)) or output_error('Query failed.');
$shipping_method = (array) mysqli_fetch_assoc($result);

// The excluded dates as the form shows them, comma separated.
$excluded_transit_dates = array_map(function ($date) {
    return prepare_form_data_for_output($date, 'date');
}, array_column((array) db_q_rows("SELECT date FROM excluded_transit_dates WHERE shipping_method_id = ? ORDER BY date", array($id)), 'date'));
$values = pg_shipping_method_form_row_values($shipping_method, implode(',', $excluded_transit_dates));
$now = pg_shipping_method_form_now($values, pg_shipping_method_stored_zone_ids($id), pg_shipping_method_label_drivers());
$money = pg_shipping_method_form_money();

// A save that cannot be kept draws the form again with what was typed and
// each message under its field; nothing is written. A delete is never held
// back by it.
$zones = null;
$errors = array();

if ($_POST) {
    validate_token_field();

    if (($_POST['submit_delete'] ?? '') != 'Delete') {
        $_POST = pg_form_opened_post($_POST, $now, $money, array(
            // The rates by subtotal are one table; a carrier and its service one choice.
            array_merge(array('variable_base_rate'), preg_grep('/^base_rate_/', array_keys($now))),
            array('label_link', 'label_service_code'),
        ));
        $errors = pg_shipping_method_form_errors($_POST, $shipping_method);
    }

    if ($errors) {
        $values = pg_shipping_method_form_post_values($_POST, $values, pg_shipping_method_label_link_decide($_POST['label_link'] ?? '', $_POST['label_service_code'] ?? '', pg_shipping_method_label_drivers(), array_keys(pg_label_drivers())));
        $zones = (array) ($_POST['allowed_zones'] ?? array());
    }
}

if (!$_POST || $errors) {
    // Another name shows on the orders that used the method: the name says so.
    $values['has_orders'] = pg_shipping_method_has_orders($id);
    $values['stored_name'] = (string) $shipping_method['name'];

    // The line under the transit days when the carrier's measured days
    // differ from them by a day or more.
    $summary = pg_delivery_tower_summary();
    $transit_check = $summary ? pg_delivery_tower_arrival_check(array_merge($shipping_method, array('carrier' => pg_delivery_tower_method_carrier($shipping_method))), $summary['figures']) : null;
    $values['transit_check'] = $transit_check ? pg_delivery_tower_arrival_sentence($shipping_method['name'], $transit_check) : '';

    // The zones that only this method serves, for the Delete confirmation.
    $delete_leaves = pg_zone_left_text(pg_zone_left_names(pg_zone_unserved(), pg_zone_unserved($id)));

    $output =
    pg_page_shell([
        'title'=> lang('Edit Shipping Method'),
        'extra classes'=>'products pg-measure-edit',
        'icon'=>'store',
        'heading'=>lang('Edit Shipping Method'),
        'heading_description' => lang('Edit a shipping method that will be made available during checkout based on the products and destination address.'),
        'cancel'=>array('enable'=>'true','url'=>'view_shipping_methods.php')
    ,
            'breadcrumb' => array(array('label' => lang('All Shipping Methods'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_shipping_methods.php'), array('label' => lang('Edit Shipping Method'))),
        ]) . '
<main id="content" class="container-fluid">
    ' . get_date_picker_format() . get_date_time_picker_format() . get_time_picker_format() . pg_fields_script() . '
    <form name="form" action="edit_shipping_method.php" method="post"' . pg_record_form_attributes('shipping_method', $id, (bool) $errors) . '>
        ' . get_token_field() . pg_form_opened_fields($now, $money, $_POST['opened_values'] ?? '') . '
        <input type="hidden" name="id" value="' . $id . '">
        <div class="row">
            ' . pg_shipping_method_form_cards($values, pg_shipping_method_zone_options_for($id, $zones), pg_settings_calendar_line($user), $errors) . '
            <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                    <div class="container">
                        <div class="btn-group flex-wrap justify-content-center">
                            ' . pg_save_bar_return_button() . '
                            <button type="submit" name="submit_delete" value="Delete" class="btn my-1 btn-solid theme-danger" formnovalidate data-confirm-content="' . h(implode(' ', array_map('lang', pg_shipping_method_form_delete_confirm(...pg_shipping_method_form_delete_counts($id)))) . (($delete_leaves !== '') ? ' ' . $delete_leaves : '')) . '"><span class="material-icons me-3">delete</span><span class="pg-btn-label">' . lang(array('string'=>'Delete') ) . '</span></button>
                            <button type="submit" id="save_button" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><span class="material-icons me-3">save</span><span class="pg-btn-label">' . lang(array('string'=>'Save') ) . '</span></button>
                        </div>
                    </div>
                </nav>
            </div>
        </div>
    </form>
</main>' .
    output_footer();

    print $output;

} else {

    $unserved = pg_zone_unserved();

    // if shipping method was selected for delete
    if (($_POST['submit_delete'] ?? '') == 'Delete') {
        pg_shipping_method_delete($id, (string) ($_POST['name'] ?? '')) or output_error('Query failed.');

        log_activity(lang(array('string'=>'shipping method ({var:1}) was deleted','vars'=>$_POST['name'])), $_SESSION['sessionusername']);

        (new liveform('view_shipping_methods'))->add_notice(lang('The shipping method has been deleted.'));

    // else shipping method was not selected for delete
    } else {
        $stored = $shipping_method;
        $columns = pg_shipping_method_form_columns($_POST, $stored);

        $saved_id = pg_shipping_method_save($id, $columns, (array) ($_POST['allowed_zones'] ?? array()), pg_shipping_method_excluded_dates($_POST['excluded_transit_dates'] ?? ''), (int) $user['id']) or output_error('Query failed.');

        log_activity(lang(array('string'=>'shipping method ({var:1}) was modified','vars'=>$columns['name'])), $_SESSION['sessionusername']);

        (new liveform('view_shipping_methods'))->add_notice(lang('The shipping method has been saved.'));

        // A browser without scripts could not say on the form what another name does.
        if (pg_shipping_method_rename_unsaid($_POST, $stored['name'] ?? '', $columns['name']) && pg_shipping_method_has_orders($saved_id)) {
            (new liveform('view_shipping_methods'))->add_notice(h($columns['name']) . ': ' . h(pg_shipping_method_rename_text()) . ' <a href="add_shipping_method.php">' . h(lang('Create Shipping Method')) . '</a>');
        }

        // A method saved with no zone is offered to no address: the list says so.
        $no_zone_notice = pg_shipping_method_no_zone_notice(pg_shipping_method_stored_zone_ids($saved_id));

        if ($no_zone_notice !== '') {
            (new liveform('view_shipping_methods'))->add_warning(h($columns['name']) . ': ' . h($no_zone_notice));
        }
    }

    // The zones the save or the delete left with no method: the list says so.
    $left_text = pg_zone_left_text(pg_zone_left_names($unserved, pg_zone_unserved()), !empty($columns['protected']));

    if ($left_text !== '') {
        (new liveform('view_shipping_methods'))->add_warning(h($left_text));
    }

    // forward user to view shipping methods screen
    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/view_shipping_methods.php');
}
