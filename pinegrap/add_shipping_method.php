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

require_once(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');

// A save that cannot be kept draws the form again with what was typed and
// each message under its field; nothing is written.
$values = pg_shipping_method_form_new_values();
$zones = null;
$errors = array();

if ($_POST) {
    validate_token_field();
    $errors = pg_shipping_method_form_errors($_POST);

    if ($errors) {
        $values = pg_shipping_method_form_post_values($_POST, $values, pg_shipping_method_label_link_decide($_POST['label_link'] ?? '', $_POST['label_service_code'] ?? '', pg_shipping_method_label_drivers(), array_keys(pg_label_drivers())));
        $zones = (array) ($_POST['allowed_zones'] ?? array());
    }
}

if (!$_POST || $errors) {

    $output =
    pg_page_shell([
        'title'=> lang('Create Shipping Method'),
        'extra classes'=>'products pg-measure-edit',
        'icon'=>'store',
        'heading'=>lang('Create Shipping Method'),
        'heading_description' => lang('Create a new shipping method that will be made available during checkout based on the products and destination address.'),
        'cancel'=>array('enable'=>'true','url'=>'view_shipping_methods.php')
    ,
            'breadcrumb' => array(array('label' => lang('All Shipping Methods'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_shipping_methods.php'), array('label' => lang('Create Shipping Method'))),
        ]) . '
<main id="content" class="container-fluid">
    ' . get_date_picker_format() . get_date_time_picker_format() . get_time_picker_format() . pg_fields_script() . '
    <form name="form" action="add_shipping_method.php" method="post">
        ' . get_token_field() . '
        <div class="row">
            ' . pg_shipping_method_form_cards($values, pg_shipping_method_zone_options_for(0, $zones), pg_settings_calendar_line($user), $errors) . '
            <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                    <div class="container">
                        <div class="btn-group flex-wrap justify-content-center">
                            <button type="submit" id="create_button" name="submit_create" value="Create" class="btn my-1 btn-solid theme-success"><span class="bi bi-plus-circle me-3"></span><span class="pg-btn-label">' . lang(array('string'=>'Create') ) . '</span></button>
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

    $columns = pg_shipping_method_form_columns($_POST);

    $saved_id = pg_shipping_method_save(0, $columns, (array) ($_POST['allowed_zones'] ?? array()), pg_shipping_method_excluded_dates($_POST['excluded_transit_dates'] ?? ''), (int) $user['id']) or output_error('Query failed.');

    log_activity(lang(array('string'=>'shipping method ({var:1}) was created','vars'=>$columns['name'])), $_SESSION['sessionusername']);

    (new liveform('view_shipping_methods'))->add_notice(lang('The shipping method has been created.'));

    // A method saved with no zone is offered to no address: the list says so.
    $no_zone_notice = pg_shipping_method_no_zone_notice(pg_shipping_method_stored_zone_ids($saved_id));

    if ($no_zone_notice !== '') {
        (new liveform('view_shipping_methods'))->add_warning(h($columns['name']) . ': ' . h($no_zone_notice));
    }

    // forward user to view shipping methods screen
    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/view_shipping_methods.php');
}
