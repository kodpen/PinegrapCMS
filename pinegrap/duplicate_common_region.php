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

validate_token_field();

// A copy needs an existing common region. An id that is missing, unknown or
// sent as an array (?id[]=x) stops on "not found": the copy was made from an
// empty row, or escape() failed on the array with an error page.
$id = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM cregion WHERE cregion_id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// The second press of a double click opens the copy already made.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/duplicate_once.php');
pg_duplicate_open_repeat('region', $id);

// A designer region (a stale link, a type changed meanwhile, a hand-typed id)
// is copied by its own screen, which keeps the type; here it became a common
// region holding the designer region's code, edited as page content.
if (db_value("SELECT cregion_designer_type FROM cregion WHERE cregion_id = '" . $id . "'") === 'yes') {
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/duplicate_designer_region.php?id=' . $id . '&token=' . urlencode((string) ($_SESSION['software']['token'] ?? '')));
    exit();
}

$common_region = db_item(
    "SELECT
        cregion_name AS name,
        cregion_content AS content
    FROM cregion
    WHERE cregion_id = '" . $id . "'");

$original_name = $common_region['name'];

$common_region['name'] = get_unique_name(array(
    'name' => $common_region['name'],
    'type' => 'common_region'));

// A region made a shared component is drawn by its component; its row's
// content is the one kept from before the conversion (the undo). The copy is
// converted too: a new row keeping that content as its own undo, and a copy
// of the component, so it shows what the site shows now.
$component_id = 0;

if (pg_schema_has('shared_components')) {
    $components = pg_common_region_components(array($id));
    $component_id = $components[$id];
}

$new_id = pg_cregion_save(0, $common_region['name'], $common_region['content'], 'no', USER_ID);

if ($new_id < 1) {
    output_error(lang('The operation failed.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// Both rows or neither: without the component's copy the new region would
// show the old content, so it is taken back.
if (($component_id > 0)
    && (pg_common_region_duplicate_component($component_id, $new_id, $common_region['name'], USER_ID) === null)) {
    pg_cregion_delete($new_id);
    output_error(lang('The common region was not duplicated: its shared component could not be copied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

log_activity(lang(array('string'=>'{var:1} ({var:2}) was duplicated','vars'=>array(lang('common region'), $original_name) )), $_SESSION['sessionusername']);

include_once('liveform.class.php');
$liveform = new liveform('edit_common_region');

$liveform->add_notice(lang(array('string'=>'The {var:1} has been duplicated, and you are now editing the duplicate.','vars'=>lang('common region') )) );

$copy_url = PATH . SOFTWARE_DIRECTORY . '/edit_common_region.php?id=' . $new_id;
pg_duplicate_remember('region', $id, $new_id, $copy_url, $liveform);

header('Location: ' . URL_SCHEME . HOSTNAME . $copy_url);
?>