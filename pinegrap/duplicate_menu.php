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

// Stop on "not found" when the id is missing, unknown or sent as an array
// (?id[]=x): escape() fails on an array with an error page.
$id = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM menus WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// The second press of a double click opens the copy already made.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/duplicate_once.php');
pg_duplicate_open_repeat('menu', $id);

$old_name = (string) db_value("SELECT name FROM menus WHERE id = '" . $id . "'");

$new_name = get_unique_name(array(
    'name' => $old_name,
    'type' => 'menu'));

// The menu and every item it prints, each under the copy of its parent; a
// failed insert takes the half-made copy back (includes/fn/menu_duplicate.php).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/menu_duplicate.php');

$menu = array('id' => pg_menu_duplicate($id, $new_name, USER_ID), 'name' => $new_name);

if ($menu['id'] < 1) {
    output_error(lang('The operation failed.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

log_activity(lang(array('string'=>'menu was duplicated ({var:1} -> {var:2})','vars'=>array($old_name,$menu['name']))) );

$form = new liveform('edit_menu', $menu['id']);
$form->add_notice(lang('The menu and all of its items have been duplicated. You are now editing the duplicate.'));

$copy_url = PATH . SOFTWARE_DIRECTORY . '/edit_menu.php?id=' . $menu['id'] . '&from=' . urlencode(($_GET['from'] ?? '')) . '&send_to=' . urlencode(($_GET['send_to'] ?? ''));
pg_duplicate_remember('menu', $id, $menu['id'], $copy_url, $form);

go($copy_url);
