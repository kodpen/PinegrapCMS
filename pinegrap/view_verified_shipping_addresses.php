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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/verified_shipping_address_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/verified_shipping_address_list_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/verified_shipping_address_list.php');

// The states, for the filter and the quick edit's pick list, and whether one
// belongs to another country than the default.
$list_states = pg_verified_address_list_states();
$states = $list_states['states'];
$foreign_states = $list_states['foreign'];

$quick_edit = pg_verified_address_quick_edit_columns(pg_verified_address_state_options($states, $foreign_states));

// A value changed in place on the list (pg_list_edit_request() in
// includes/fn/output.php), answered in JSON before the screen is drawn, with
// the address screen's rights (validate_ecommerce_access()) and checks
// (pg_verified_address_quick_update()).
if (pg_list_edit_requested()) {
    $edit = pg_list_edit_request($quick_edit, function ($user) {
        return ($user['role'] < 3) || !empty($user['manage_ecommerce']);
    });

    $saved = pg_verified_address_quick_update($edit['id'], $edit['field'], $edit['value'], $edit['user'], $quick_edit);

    pg_list_edit_reply($saved, $saved['ok'] ? 200 : 422);
}

$user = validate_user();
validate_ecommerce_access($user);

include_once('liveform.class.php');
$liveform = new liveform('view_verified_shipping_addresses');

// The state filter is kept in the session, so the list opens on the state
// picked last. The sort is kept by pg_list_state() below.
if (isset($_REQUEST['state_id']) && is_string($_REQUEST['state_id'])) {
    $_SESSION['software']['ecommerce']['view_verified_shipping_addresses']['state_id'] = trim($_REQUEST['state_id']);
}

// if state is not set yet, set default to [All]
if (isset($_SESSION['software']['ecommerce']['view_verified_shipping_addresses']['state_id']) == false) {
    $_SESSION['software']['ecommerce']['view_verified_shipping_addresses']['state_id'] = '[All]';
}

// A remembered state that is gone goes back to [All].
$_SESSION['software']['ecommerce']['view_verified_shipping_addresses']['state_id'] = pg_list_filter_known(
    $_SESSION['software']['ecommerce']['view_verified_shipping_addresses']['state_id'],
    array_column($states, 'id'));

$output_state_options = '';

// How many addresses each state has, counted once for every state.
$state_counts = array();

foreach ((array) db_items("SELECT state_id, COUNT(*) AS addresses FROM verified_shipping_addresses GROUP BY state_id") as $row) {
    $state_counts[(int) $row['state_id']] = (int) $row['addresses'];
}

foreach (pg_geo_state_option_labels($states, $foreign_states) as $state) {
    $selected = ($state['id'] == ($_SESSION['software']['ecommerce']['view_verified_shipping_addresses']['state_id'] ?? '')) ? ' selected="selected"' : '';

    $output_state_label = h($state['label']);

    $count = $state_counts[(int) $state['id']] ?? 0;

    $output_state_options .= '<option value="' . $state['id'] . '"' . $selected . '>' . $output_state_label . ' (' . pg_format_number($count, 0) . ')</option>';
}

// The columns this list sorts by, in the order the table shows them.
// pg_list_state() keeps the choice in the session as a code, so it survives
// a language change, and falls back to the default for anything else.
$sort_columns = pg_verified_address_list_sort_columns();
$sort_default = pg_verified_address_list_sort_default();

$list_state = pg_list_state('view_verified_shipping_addresses', $sort_columns, $sort_default);
$sort_levels = $list_state['sorts'];

$all_verified_shipping_addresses = (int) db_value("SELECT COUNT(*) FROM verified_shipping_addresses");

// The list table driver prints the first rows; the next ones come from its
// list_table_rows action (includes/panel/lists.php) as the list scrolls.
$list_source = pg_verified_address_list_source($user, array('state_id' => $_SESSION['software']['ecommerce']['view_verified_shipping_addresses']['state_id'] ?? ''));
$list_page = ($list_source === null) ? false : pg_list_table_page($list_source, array(), null);

if ($list_page === false) {
    output_error(lang('Query failed.'));
}

// The state filter sits in the toolbar beside the search box. As a
// pg-toolbar-filter form it shrinks to the bar: the select is otherwise as
// wide as its longest state name and runs off a phone screen.
$output_state_filter = '<form id="state_filter" action="view_verified_shipping_addresses.php" method="get" class="pg-toolbar-filter d-inline-flex align-items-center gap-3">
        <label for="state_id" class="small fg-secondary text-nowrap">' . lang('State') . '</label>
        <select id="state_id" name="state_id" class="form-control form-control-sm w-auto" onchange="document.getElementById(\'state_filter\').submit()">
            <option value="[All]"' . (($_SESSION['software']['ecommerce']['view_verified_shipping_addresses']['state_id'] ?? '') == '[All]' ? ' selected="selected"' : '') . '>[' . lang('All') . '] (' . pg_format_number($all_verified_shipping_addresses, 0) . ')</option>
            ' . $output_state_options . '
        </select>
    </form>';

echo
    pg_page_shell([
        'title'=> lang('All Verified Shipping Addresses'),
        'extra classes'=>'products pg-measure-list',
        'icon'=>'store',
        'heading'=>lang('All Verified Shipping Addresses'),
        'heading_description' => lang('All optional shipping addresses that can be selected on Shipping Address & Arrival Pages.'),
    ]) . '
<main id="content" class="container-fluid">
            <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . '

                ' . pg_screen_toolbar(array(
                    'primary' => array('label' => lang('Create'), 'url' => 'add_verified_shipping_address.php?state_id=' . urlencode($_SESSION['software']['ecommerce']['view_verified_shipping_addresses']['state_id'] ?? ''), 'icon' => 'bi-plus-circle'),
                    'search'  => array($output_state_filter, pg_list_table_search_box('view_verified_shipping_addresses'), pg_list_sort_menu('view_verified_shipping_addresses.php', $sort_columns, $sort_levels, $sort_default)),
                )) . '
                ' . pg_list_table_html($list_source, $list_page, lang('All Verified Shipping Addresses')) . '
            </div>
        </div>
    
</main>
' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') .
    output_footer();

$liveform->remove_form();
