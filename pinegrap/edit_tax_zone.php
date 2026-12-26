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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/country_states_add.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');

$user = validate_user();
validate_ecommerce_access($user);

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile): a "not found" screen instead
// of a half-empty form and PHP notices from the unchecked row below.
$id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM tax_zones WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// A save with a blank name or a tax that cannot be read draws the form again
// with what was typed and the message under its box; nothing is written.
// Delete is never held back by it.
$values = null;
$errors = array();
$now = pg_tax_zone_form_now($id);
$ordered = array('tax_names' => 'rows', 'tax_rates' => 'rows');

if ($_POST) {
    validate_token_field();
    $_POST = pg_form_opened_post($_POST, $now, $ordered, array(array('tax_names', 'tax_rates')));

    if (($_POST['submit_delete'] ?? '') != 'Delete') {
        $values = pg_tax_zone_form_post_values($_POST);
        $name_error = pg_tax_zone_form_name_error($values['name']);

        if ($name_error !== '') {
            $errors['name'] = $name_error;
        }

        // tax_zones.tax_rate is NOT NULL: a blank or unreadable rate, or one
        // over 100, is refused before the zone's countries and states are
        // dropped, and "8,25" is read as 8.25, not 8.
        $typed = pg_zone_taxes_typed($values['taxes']);

        if ($typed['errors']) {
            $errors['taxes'] = $typed['errors'];
        }
    }
}

if (!$_POST || $errors) {

    if ($errors) {
        $choices = pg_tax_zone_form_choices($id, $values);
    } else {
        $tax_zone = db_item("SELECT name, tax_rate FROM tax_zones WHERE id = '" . $id . "'");
        $values = array('name' => $tax_zone['name'], 'tax_rate' => $tax_zone['tax_rate'], 'taxes' => pg_zone_taxes($id));
        $choices = pg_tax_zone_form_choices($id);
    }

    // The last change, under the Summary.
    $last_change = db_item(
        "SELECT tax_zones.timestamp, user.user_username
        FROM tax_zones
        LEFT JOIN user ON user.user_id = tax_zones.user
        WHERE tax_zones.id = '" . $id . "'");
    // Places another tax zone covers on the same level: a warning, never a
    // refusal.
    $overlap_box = pg_tax_zone_form_overlap_box($errors
        ? pg_tax_zone_form_overlap_notices($id, $values['allowed_countries'], $values['allowed_states'])
        : pg_tax_zone_form_overlap_notices($id, db_values("SELECT country_id FROM tax_zones_countries_xref WHERE tax_zone_id = '" . $id . "'"), db_values("SELECT state_id FROM tax_zones_states_xref WHERE tax_zone_id = '" . $id . "'")));

    $status_rows = pg_tax_zone_form_status_row(lang('Last Modified'), pg_list_when((int) ($last_change['timestamp'] ?? 0), (string) ($last_change['user_username'] ?? '')));

    $output =
        pg_page_shell([
            'title'=> lang('Edit Tax Zone'),
            'extra classes'=>'products pg-measure-edit',
            'icon'=>'store',
            'heading'=>lang('Edit Tax Zone'),
            'heading_description' => lang('Edit a tax zone that will be used to calculate tax during checkout based on the products and billing address.'),
            'cancel'=>array('enable'=>'true','url'=>'view_tax_zones.php')
        ,
            'breadcrumb' => array(array('label' => lang('All Tax Zones'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_tax_zones.php'), array('label' => lang('Edit Tax Zone'))),
        ]) . '
<main id="content" class="container-fluid">
                    <div class="row">
                <div class="col-12">
                    
                    ' . $overlap_box . '
                    <form name="form" action="edit_tax_zone.php" method="post"' . pg_record_form_attributes('tax_zone', $id, (bool) $errors) . '>
                        ' . get_token_field() . pg_form_opened_fields($now, $ordered, $_POST['opened_values'] ?? '') . '
                        <input type="hidden" name="id" value="' . $id . '">
                        ' . pg_tax_zone_form_layout(
                            pg_tax_zone_form_cards($values, $choices['countries'], $choices['states'], $errors, $status_rows, pg_country_states_zone_hint('tax', (int) $id)),
                            '
                                        ' . pg_save_bar_return_button() . '
                                        <button type="submit" name="submit_delete" value="Delete" class="btn my-1 btn-solid theme-danger" formnovalidate data-confirm-content="' . lang(array('string' => 'WARNING: This {var:1} will be permanently deleted.', 'vars' => array(lang('tax zone')))) . '"><i class="bi bi-trash me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Delete') . '</span></button>
                                        <button type="submit" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><i class="bi bi-floppy me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Save') . '</span></button>') . '
                    </form>
                </div>
            </div>
        
</main>' .
        output_footer();

    print $output;

} else {
    if (($_POST['submit_delete'] ?? '') == 'Delete') {
        // The log line and the tax_zone.deleted event name the zone as
        // stored: Delete skips the form's checks, so the name box may have
        // been emptied or changed before it was pressed.
        $deleted_name = (string) db_value("SELECT name FROM tax_zones WHERE id = '" . $id . "'");

        pg_store_tax_zone_delete($id, $deleted_name) or output_error('Query failed.');

        log_activity(lang(array('string' => 'tax zone ({var:1}) was deleted', 'vars' => $deleted_name)), $_SESSION['sessionusername']);

        (new liveform('view_tax_zones'))->add_notice(lang('The tax zone has been deleted.'));

    } else {
        pg_store_tax_zone_save($id, $values['name'], $typed['rate'], $values['allowed_countries'], $values['allowed_states'], (int) $user['id'], $typed['taxes']) or output_error('Query failed.');

        log_activity(lang(array('string' => 'tax zone ({var:1}) was modified', 'vars' => $values['name'])), $_SESSION['sessionusername']);

        // The list says once that the zone was saved, and warns when it taxes
        // no address or covers a place another zone covers on the same level.
        $liveform_view_tax_zones = new liveform('view_tax_zones');
        $liveform_view_tax_zones->add_notice(lang('The tax zone has been saved.'));
        pg_tax_zone_form_saved_warnings($liveform_view_tax_zones, $id, $values);
    }

    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/view_tax_zones.php');
}
