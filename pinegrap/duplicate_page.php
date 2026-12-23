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

validate_area_access($user, 'user');

validate_token_field();

// Stop on "not found" when the id is missing, unknown or sent as an array
// (?id[]=x): escape() fails on an array with an error page.
$id = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM page WHERE page_id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// The second press of a double click opens the copy already made.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/duplicate_once.php');
pg_duplicate_open_repeat('page', $id);

require_once(dirname(__FILE__) . '/duplicate_page_f.php');

$page['id'] = $_GET['id'];

$response = duplicate_page(array('page' => $page));

if ($response['status'] == 'error') {
    output_error(h($response['message']));
}

$new_page = $response['page'];

// Where the copy is edited, which for a visual design is the editor and not
// the properties form: that is where its body lives, and it is what the
// operator was looking at when they asked for a copy.
$edit_row = pg_page_edit_row($new_page['id']);
$edit_url = is_array($edit_row) ? pg_page_edit_url($edit_row) : ('edit_page.php?id=' . (int) $new_page['id']);

// The notice has to be filed under the form of the screen that will draw it,
// or it sits unread in the session and comes back on some later visit.
if (is_array($edit_row) && pg_page_is_visual_design($edit_row)) {
    $liveform_duplicate = new liveform('edit_system_style', (int) $edit_row['page_style']);
} else {
    $liveform_duplicate = new liveform('edit_page');
}

$liveform_duplicate->add_notice(lang('The page has been duplicated. You are now editing the duplicate.'));

$copy_url = PATH . SOFTWARE_DIRECTORY . '/' . $edit_url
    . (strpos($edit_url, '?') === false ? '?' : '&') . 'from=' . urlencode($_GET['from'] ?? '');
pg_duplicate_remember('page', $id, $new_page['id'], $copy_url, $liveform_duplicate);

header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . $copy_url);