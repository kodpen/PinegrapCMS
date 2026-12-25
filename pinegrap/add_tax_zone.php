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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/tax_zone_form.php');

$user = validate_user();
validate_ecommerce_access($user);

// A post with a blank name draws the form again with what was typed and
// the message under the name; nothing is written.
$values = null;
$errors = array();

if ($_POST) {
    validate_token_field();

    $values = pg_tax_zone_form_post_values($_POST);
    $name_error = pg_tax_zone_form_name_error($values['name']);

    if ($name_error !== '') {
        $errors['name'] = $name_error;
    }
}

if (!$_POST || $errors) {

    $choices = pg_tax_zone_form_choices(0, $values);

    $output =
        pg_page_shell([
            'title'=> lang('Create Tax Zone'),
            'extra classes'=>'products pg-measure-edit',
            'icon'=>'store',
            'heading'=>lang('Create Tax Zone'),
            'heading_description' => lang('Create a new tax zone that will be used to calculate tax during checkout based on the products and billing address.'),
            'cancel'=>array('enable'=>'true','url'=>'view_tax_zones.php')
        ,
            'breadcrumb' => array(array('label' => lang('All Tax Zones'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_tax_zones.php'), array('label' => lang('Create Tax Zone'))),
        ]) . '
<main id="content" class="container-fluid">
                    <div class="row">
                <div class="col-12">
                    
                    <form name="form" action="add_tax_zone.php" method="post">
                        ' . get_token_field() . '
                        ' . pg_tax_zone_form_layout(
                            pg_tax_zone_form_cards($values, $choices['countries'], $choices['states'], $errors),
                            '
                                        <button type="submit" id="create_button" name="submit_create" value="Create" class="btn my-1 btn-solid theme-success"><span class="bi bi-plus-circle me-3"></span><span class="pg-btn-label">' . lang('Create') . '</span></button>') . '
                    </form>
                </div>
            </div>
        
</main>' .
        output_footer();

    print $output;

} else {
    // tax_zones.tax_rate is NOT NULL: a blank or unreadable rate, or one over
    // 100, is refused,
    // never stored as 0, and "8,25" is read as 8.25, not 8. The form's own
    // reading is used: a rate sent as a list is blank there, not a warning.
    $tax_rate = parse_tax_rate($values['tax_rate']);
    if (($tax_rate === NULL) || (pg_tax_rate_problem($values['tax_rate']) !== '')) {
        output_error(lang('Enter a tax rate between 0 and 100.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    $tax_zone_id = pg_store_tax_zone_save(0, $values['name'], $tax_rate, $values['allowed_countries'], $values['allowed_states'], (int) $user['id']) or output_error('Query failed.');

    log_activity(lang(array('string' => 'tax zone ({var:1}) was created', 'vars' => $values['name'])), $_SESSION['sessionusername']);

    // The list says once that the zone was created, and warns when it taxes
    // no address or covers a place another zone covers on the same level.
    $liveform_view_tax_zones = new liveform('view_tax_zones');
    $liveform_view_tax_zones->add_notice(lang('The tax zone has been created.'));
    pg_tax_zone_form_saved_warnings($liveform_view_tax_zones, (int) $tax_zone_id, $values);

    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/view_tax_zones.php');
}
