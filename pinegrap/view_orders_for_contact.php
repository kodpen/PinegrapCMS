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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_order_list.php');

$user = validate_user();
validate_contacts_access($user);

// The orders are commerce data: a User without the commerce right is
// refused, as on the orders list (Edit Contact hides View Orders from them).
validate_ecommerce_access($user);

// An id sent as an array (?id[]=x) counts as not given: kept in the session,
// it gave every later visit an error page.
if (isset($_GET['id']) && !is_string($_GET['id'])) {
    unset($_GET['id']);
}

// if user does not have access to contact, then output error
if (validate_contact_access($user, ($_GET['id'] ?? '')) == false) {
    log_activity(lang('access denied to view orders for contact because user does not have access to a contact group that the contact is in'), $_SESSION['sessionusername']);
    output_error(lang('Access denied.'));
}

// if id was set, update session
if (isset($_GET['id'])) {
    // store id in session
    $_SESSION['software']['ecommerce']['view_orders_for_contact']['id'] = $_GET['id'];
}

$id = ($_SESSION['software']['ecommerce']['view_orders_for_contact']['id'] ?? '');

if (!is_scalar($id)) {
    $id = '';
}

// The contact's name for the title
$query = "SELECT first_name, last_name, company, email_address, business_country FROM contacts WHERE id = ?";
$result = db_q($query, array((string) $id)) or output_error('Query failed.');
$row = mysqli_fetch_assoc($result);

// Stop when there is no such contact (no id given, stale link, contact deleted
// meanwhile): a "not found" screen instead of an empty heading, PHP notices
// and an order list matched on a blank contact.
if (!$row) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

$contact_name = pg_contact_heading_name($row);

// pg_list_state() keeps the sort in the session as a code, so it survives a
// language change, and falls back to the default for anything else.
$sort_columns = pg_contact_order_list_sort_columns();
$sort_default = pg_contact_order_list_sort_default();
$sort_levels = pg_list_state('view_orders_for_contact', $sort_columns, $sort_default)['sorts'];

// The sort menu's links keep the contact in the address, so the access
// check at the top sees the same contact the list shows.
$sort_query = array('id' => $id);

// The list table driver prints the first rows; the next ones come from its
// list_table_rows action (includes/panel/lists.php) as the list scrolls. The
// source asks for the rights again on each of them, and for the contact the
// session kept when the address names none.
$list_source = pg_contact_order_list_source($user, array('id' => $id));

if ($list_source === null) {
    output_error(lang('Access denied.'));
}

$list_page = pg_list_table_page($list_source, array(), null);

if ($list_page === false) {
    output_error(lang('Query failed.'));
}

echo
pg_page_shell(
    array(
        'title'=> lang('All Orders for Contact') . (($contact_name !== '') ? ' : ' . h($contact_name) : ''),
        'extra classes'=>'contact pg-measure-list',
        'icon'=>'contact',
        'heading'=>lang('All Orders for Contact'),
        'heading_description' => lang('All orders for this contact.'),
        'cancel'=>array('enable'=>'true','url'=>'edit_contact.php?id=' . (int) $id),
        'breadcrumb' => array(
            array('label' => lang('All My Contacts'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_contacts.php'),
            array('label' => lang('Edit Contact'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_contact.php?id=' . $id),
            array('label' => lang('All Orders for Contact')),
        ),
    )
) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . pg_screen_toolbar(array(
                'search' => array(pg_list_table_search_box('view_orders_for_contact'), pg_list_sort_menu('view_orders_for_contact.php', $sort_columns, $sort_levels, $sort_default, $sort_query)),
            )) . '
            ' . pg_list_table_html($list_source, $list_page, lang('All Orders for Contact')) . '
        </div>
    </div>
</main>
' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') . '
' .
    output_footer();