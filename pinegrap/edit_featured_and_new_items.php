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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');
$user = validate_user();
validate_ecommerce_access($user);

include_once('liveform.class.php');
$liveform = new liveform('edit_featured_and_new_items');

// if the form has not been submitted, then prepare to output form
if (!$_POST) {
    // get items for table
    $items = get_items_that_can_be_featured_and_new();

    // The view, search and page come from the address and are drawn on the
    // server: only one page of rows is drawn and posted, so a store with
    // thousands of products opens fast and a save never posts more fields
    // than max_input_vars takes (the save changes only the rows posted).
    $view = pg_featured_new_view_params($_GET);
    $visible_rows = pg_featured_new_visible_rows($items, $view['show'], $view['query']);
    // A product chosen in the product field (the picker's product kind) is
    // shown alone: its row in each of its groups, with the groups above.
    $product_id = pg_featured_new_product_id($_GET);
    if ($product_id > 0) {
        $visible_rows = pg_featured_new_product_rows($items, $product_id);
    }
    // The Featured view with no search lists the featured items flat, in
    // their places, each with its groups in a line: a grip moves an item by
    // dragging or by the arrow keys and the places are numbered anew.
    $place_mode = ($view['show'] === 'featured') && ($view['query'] === '') && ($product_id === 0);
    if ($place_mode) {
        $visible_rows = pg_featured_new_place_rows($items);
    }
    $group_names = $place_mode ? pg_featured_new_row_group_names($items) : array();
    $view_page = pg_featured_new_page($items, $visible_rows, $view['page'], 100, !$place_mode);
    $view['page'] = $view_page['page'];
    $view_url = 'edit_featured_and_new_items.php';

    // Fill the boxes from the database unless the form came back with an
    // error: after a save they show what was stored, not what was typed. An
    // error that came with no typed values (a list refused before the fields
    // were kept) leaves the stored ones, or the next save would clear them.
    $prefill = !$liveform->check_form_errors() || !$liveform->field_in_session('max_input_vars_test');
    
    $output_item_rows = '';

    // On a phone a row stacks (name over its two boxes) and the table head
    // is hidden, so each box carries its column's name; the boxes already
    // have their own aria-label.
    $output_phone_label_order = '<span class="pg-field-label sm:d-none" aria-hidden="true">' . h(lang('Featured Order')) . '</span>';
    $output_phone_label_date = '<span class="pg-field-label sm:d-none" aria-hidden="true">' . h(lang('New on Date')) . '</span>';

    // loop through the page's rows in order to output them
    foreach ($view_page['rows'] as $item_index) {
        $item = $items[$item_index];

        // If this item is enabled, then use green color for name and short description.
        if ($item['enabled'] == 1) {
            $status_class = 'status_enabled';
            $output_status = '';
        
        // Otherwise this item is disabled, so use red color for name and short description,
        // and say it in words for those who cannot see the color.
        } else {
            $status_class = 'status_disabled';
            $output_status = ' <span class="visually-hidden">' . h(lang('Disabled')) . '</span>';
        }

        // if this item is a product group, then prepare data in a certain way
        if ($item['type'] == 'product group') {
            $item_label = $item['name'];
            $output_name = '<strong>' . h($item['name']) . '</strong>';
            
        // else this item is a product, so prepare data in a different way
        } else {
            $item_label = pg_product_pair_name($item['name'], $item['short_description']);
            $output_name = h(pg_product_pair_name($item['name'], $item['short_description']));
        }

        // The two boxes' names, the ones the save reads (the root group has none).
        list($featured_sort_order_field_name, $new_date_field_name) = pg_featured_new_field_names($item);
        
        $output_padding = '';
        
        // A place row shows the groups it sits in under its name.
        if ($place_mode && !empty($group_names[$item_index])) {
            $output_name .= '<span class="d-block pg-text-meta">' . h(implode(' › ', $group_names[$item_index])) . '</span>';
        }

        // if this is not the root level, then output padding (not in the flat places list)
        if (($item['level'] != 0) && !$place_mode) {
            $output_padding = ' style="padding-left: ' . $item['level'] * 2 . 'em"';
        }

        // if this is not the root product group and we should prefill the fields, then do that
        if (($item['parent_product_group_id'] != 0) && ($prefill == true)) {
            $liveform->assign_field_value($featured_sort_order_field_name, ($item['featured'] == 1) ? $item['featured_sort_order'] : '');
            $liveform->assign_field_value($new_date_field_name, ($item['new_date'] != '0000-00-00') ? prepare_form_data_for_output($item['new_date'], 'date') : '');
        }
        
        // assume that we should not output the fields until we find out otherwise
        $output_featured_sort_order_field = '';
        $output_new_date_field = '';
        
        // if this item is not the root product group, then output fields
        if ($item['parent_product_group_id'] != 0) {
            $output_featured_sort_order_field = $liveform->output_field(array('type'=>'text', 'class'=>'pg-input pg-input-sm text-end pg-fn-order', 'name'=>$featured_sort_order_field_name, 'aria-label' => lang(array('string' => 'Featured Order of {var:1}', 'vars' => $item_label)), 'size'=>'5', 'maxlength'=>'5', 'inputmode'=>'numeric','data-inputmask-alias'=>'integer','data-inputmask-placeholder'=>'0', 'data-pg-fn-order' => ''));
            $output_new_date_field =
                $liveform->output_field(array('type'=>'text', 'id' => $new_date_field_name, 'name'=>$new_date_field_name, 'aria-label' => lang(array('string' => 'New on Date of {var:1}', 'vars' => $item_label)), 'size'=>'10', 'maxlength'=>'10','class'=>'pg-input pg-input-sm pg-fn-date', 'data-pg-date' => '', 'data-pg-fn-new' => ''));
        }

        // In the places list the order box has a grip before it.
        if ($place_mode && ($output_featured_sort_order_field !== '')) {
            $move_label = lang(array('string' => 'Move {var:1}', 'vars' => array($item_label)));
            $output_featured_sort_order_field = '<span class="pg-order-cell"><button type="button" class="pg-icon-button pg-icon-button-sm pg-order-move" aria-label="' . h($move_label) . '" title="' . h($move_label) . '" aria-describedby="pg_order_hint"><i class="bi bi-grip-vertical" aria-hidden="true"></i></button>' . $output_featured_sort_order_field . '</span>';
        }

        $output_item_rows .=
            '<tr' . ($place_mode ? ' class="pg-order-row"' : '') . '>
                <td' . $output_padding . ' class="align-middle text-break ' . $status_class . '">' . $output_name . $output_status . '</td>
                <td class="align-middle">' . (($output_featured_sort_order_field !== '') ? $output_phone_label_order : '') . $output_featured_sort_order_field . '</td>
                <td class="align-middle">' . (($output_new_date_field !== '') ? $output_phone_label_date : '') . $output_new_date_field . '</td>
            </tr>';
    }

    // The status column: what the stored rows hold, read before any change.
    $counts = pg_featured_new_summary_counts($items);
    $summary_rows = array(
        lang('Product Groups') => pg_format_number($counts['product_groups'], 0),
        lang('Products') => pg_format_number($counts['products'], 0),
        lang('Featured') => pg_format_number($counts['featured'], 0),
        lang('New on Date') => pg_format_number($counts['new'], 0),
        lang('Disabled') => pg_format_number($counts['disabled'], 0),
    );
    $output_summary_rows = '';
    $number = 0;
    foreach ($summary_rows as $label => $value) {
        $number++;
        $output_summary_rows .= '
                                            <div class="d-flex justify-content-between gap-3 py-2' . (($number < count($summary_rows)) ? ' border-bottom' : '') . '">
                                                <dt class="fw-normal">' . h($label) . '</dt>
                                                <dd class="mb-0 fw-bold text-end">' . $value . '</dd>
                                            </div>';
    }
    $output_summary = '
                                <div class="card mb-7">
                                    <h2 class="card-header bg-reset border-0 pg-title-section">
                                        ' . lang('Summary') . '
                                    </h2>
                                    <div class="card-body pt-0">
                                        <dl class="mb-0">' . $output_summary_rows . '
                                        </dl>
                                        <p class="form-text mb-0 mt-3">' . lang('An item with a Featured Order appears among the featured items; one with a New on Date appears among the new items from that date on. Disabled items are shown in red.') . '</p>
                                    </div>
                                </div>';

    // The All / Featured / New segments are links: each keeps the search
    // and opens the view's first page. The counts are the stored rows.
    $output_segments = '';
    foreach (array(
        'all' => array(lang('All'), ''),
        'featured' => array(lang('Featured'), pg_format_number($counts['featured'], 0)),
        'new' => array(lang('New'), pg_format_number($counts['new'], 0)),
    ) as $segment_show => $segment) {
        // A segment leaves the product view.
        $segment_on = ($segment_show === $view['show']) && ($product_id === 0);
        $output_segments .= '<a class="pg-seg-item' . ($segment_on ? ' is-active' : '') . '" href="' . h($view_url . pg_featured_new_view_query(array('show' => $segment_show, 'query' => $view['query']), 1)) . '"' . ($segment_on ? ' aria-current="page"' : '') . ' data-pg-fn-leave>'
            . h($segment[0]) . (($segment[1] !== '') ? ' <span class="pg-seg-count">' . $segment[1] . '</span>' : '') . '</a>';
    }

    // With no product or group yet, every view says so; otherwise an empty
    // view or search says what to do.
    $output_empty = '';
    if ($counts['product_groups'] + $counts['products'] === 0) {
        $output_empty = lang('No product or group yet. Add products in Products, then feature them here.');
    } elseif (!$view_page['rows']) {
        if ($product_id > 0) {
            // A product that is only a choice of a select-type group has no
            // row of its own: name the group to feature instead.
            $choice_group_ids = array();
            $choice_result = db_q("SELECT product_group FROM products_groups_xref WHERE product = ?", array((string) $product_id));
            if ($choice_result) {
                while ($choice_row = mysqli_fetch_assoc($choice_result)) {
                    $choice_group_ids[] = $choice_row['product_group'];
                }
            }
            $choice_groups = pg_featured_new_product_choice_groups($items, $choice_group_ids);
            $output_empty = $choice_groups
                ? lang(array('string' => 'This product is a choice of {var:1}. Feature that product group to show it.', 'vars' => array(implode(', ', $choice_groups))))
                : lang('This product is in no product group yet. Add it to a group to feature it.');
        } elseif ($view['query'] !== '') {
            $output_empty = lang('No items match your search.');
        } elseif ($view['show'] === 'featured') {
            $output_empty = lang('No item is featured yet. Choose All and type a number in Featured Order.');
        } else {
            $output_empty = lang('No item has a New on Date yet.');
        }
    }

    // Rows "1–100 of 5,000" and Previous / Next, when there is more than a page.
    $output_pager = '';
    if ($view_page['pages'] > 1) {
        $pager_link = function ($page, $label, $icon, $enabled) use ($view, $view_url, $product_id) {
            if (!$enabled) {
                return '<span class="pg-icon-button pg-icon-button-sm disabled" aria-hidden="true"><i class="bi ' . $icon . '"></i></span>';
            }
            return '<a class="pg-icon-button pg-icon-button-sm" href="' . h($view_url . pg_featured_new_product_query(pg_featured_new_view_query($view, $page), $product_id)) . '" aria-label="' . h($label) . '" title="' . h($label) . '" data-pg-fn-leave><i class="bi ' . $icon . '" aria-hidden="true"></i></a>';
        };
        $output_pager = '
                                <nav class="card-body d-flex align-items-center justify-content-end gap-2 py-3" aria-label="' . h(lang('Pages')) . '">
                                    <span class="pg-text-meta me-1">' . h(lang(array('string' => '{var:1}–{var:2} of {var:3}', 'vars' => array(pg_format_number($view_page['first'], 0), pg_format_number($view_page['last'], 0), pg_format_number($view_page['total'], 0))))) . '</span>
                                    ' . $pager_link($view_page['page'] - 1, lang('Previous page'), 'bi-chevron-left', $view_page['page'] > 1) . '
                                    ' . $pager_link($view_page['page'] + 1, lang('Next page'), 'bi-chevron-right', $view_page['page'] < $view_page['pages']) . '
                                </nav>';
    }

    if ($output_empty !== '') {
        $output_rows_part = '';
        $output_empty = '
                                    <div class="pg-card-inner mt-4"><div class="ws-empty py-5" role="status"><i class="bi bi-stars" aria-hidden="true"></i>' . h($output_empty) . '</div></div>';
    } else {
        $output_rows_part = '
                                <div class="card-body p-0 position-relative">
                                    <div class="table-responsive">
                                    <table class="table table-hover pg-fn-table">
                                        <thead>
                                            <tr>
                                                <th>' . lang('Item') . '</th>
                                                <th>' . lang('Featured Order') . '</th>
                                                <th>' . lang('New on Date') . '</th>
                                            </tr>
                                        </thead>
                                        <tbody id="pg_fn_rows"' . ($place_mode ? ' data-pg-order="' . h(lang('Position {position} of {total}')) . '"' : '') . '>' . $output_item_rows . '</tbody>
                                    </table>
                                    </div>
                                </div>' . $output_pager . pg_fields_script();
    }

    // output product group tree screen; the rows are a plain table, not a
    // list on the list table driver: its search and column visibility take
    // the rows and columns they hide out of the form. The view, search and
    // page are drawn on the server, and the save changes only the rows whose
    // boxes were posted, so the rows of other pages keep what they have.
    echo
    pg_page_shell([
        'title'=> lang('Edit Featured & New Items'),
        'extra classes'=>'products pg-measure-edit',
        'icon'=>'store',
        'heading'=>lang('Edit Featured & New Items'),
        'heading_description' => lang('Update the featured and new product groups and products that should appear on catalog pages.'),
        'cancel' => array('enable' => 'true', 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_product_groups.php'),
        'breadcrumb' => array(
            array('label' => lang('Product Groups'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_product_groups.php'),
            array('label' => lang('Edit Featured & New Items')),
        ),
    ]) . '<main id="content" class="container-fluid">' . get_date_picker_format() . '
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . '
                <form id="pg_fn_filter" action="edit_featured_and_new_items.php" method="get" role="search" data-pg-fn-leave><input type="hidden" form="pg_fn_filter" name="show" value="' . h($view['show']) . '"></form>
                <form id="pg_fn_product_form" action="edit_featured_and_new_items.php" method="get" data-pg-fn-leave></form>
                <form name="form"  action="' . h($view_url . pg_featured_new_product_query(pg_featured_new_view_query($view), $product_id)) . '" method="post" id="pg_fn_form" data-pg-fn-confirm="' . h(lang('Leave without saving the boxes you changed?')) . '">
                    ' . get_token_field() . '
                    <div class="row">
                        <div class="col-12 lg:col-8 2xl:col-9 order-1">
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . h(lang('Products and groups')) . '
                                </h2>
                                <div class="card-body pt-0 pb-4">
                                    <p class="form-text mt-0 mb-4" id="pg_fn_help">' . h($place_mode
                                        ? lang('The featured items in their places. Drag an item by its handle, or use the arrow keys on it, to move it; clear its box to take it off the list.')
                                        : lang('To feature an item, type its place in Featured Order: 1 comes first. Clear the box to take it off the list.')) . '</p>
                                    <span class="visually-hidden" id="pg_order_hint">' . h(lang('Use the arrow keys to change the order.')) . '</span>
                                    <div class="pg-fn-product mb-4">
                                        <label for="pg_fn_product" class="form-label">' . h(lang('Feature a product')) . '</label>
                                        ' . pg_picker_field('product', 'product', $product_id ?: '', array(
                                            'id' => 'pg_fn_product',
                                            'title' => lang('Choose a product'),
                                            'placeholder' => lang('Type a product name…'),
                                            'describedby' => 'pg_fn_product_help',
                                            'browse' => false,
                                            // The pick opens the product's own view: its value
                                            // belongs to a GET form, never to the save.
                                            'value_attributes' => array('form' => 'pg_fn_product_form'),
                                        )) . pg_picker_script() . '
                                        <div class="form-text" id="pg_fn_product_help">' . h(lang('Shows the product in each of its groups, ready for a place or a New on Date.')) . '</div>
                                    </div>
                                    <div class="d-flex flex-wrap align-items-center gap-3">
                                        <label class="pg-input pg-input-sm pg-fn-search"><i class="bi bi-search" aria-hidden="true"></i><input type="search" form="pg_fn_filter" name="query" id="pg_fn_search" value="' . h($view['query']) . '" placeholder="' . h(lang('Find a product or group')) . '" aria-label="' . h(lang('Find a product or group')) . '" autocomplete="off"></label>
                                        <span class="pg-seg" role="group" aria-label="' . h(lang('Show')) . '">' . $output_segments . '</span>
                                    </div>' . $output_empty . '
                                </div>' . $output_rows_part . '
                            </div>
                        </div>
                        <div class="col-12 lg:col-4 2xl:col-3 order-2">
                            <!-- 3.3rem: the fixed control panel header covers the top of the window. -->
                            <div class="position-sticky" style="top:3.3rem;">' . $output_summary . '
                            </div>
                        </div>
                        <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                                <div class="container">
                                    <div class="d-flex flex-wrap justify-content-center gap-3">
                                        <button type="submit" id="save_button" name="submit_save" value="Save" class="pg-button pg-button-fill my-1"><i class="bi bi-check2" aria-hidden="true"></i>' . h(lang('Save')) . '</button>
                                    </div>
                                </div>
                            </nav>
                        </div>
                    </div>
                    <input type="hidden" name="max_input_vars_test" value="true">
                </form>
</main>
<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/sortablejs/Sortable.min.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/lib/sortablejs/Sortable.min.js') . '"></script>
<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_order_list.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_order_list.js') . '"></script>
<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/featured_new_items.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/featured_new_items.js') . '"></script>' .
    output_footer();
        
    $liveform->remove_form('edit_featured_and_new_items');
    
// else the form has been submitted, so process form
} else {
    validate_token_field();
    
    // If the max_input_vars_test hidden field is not in the post data then that means the post data was truncated,
    // so output error. This can happen because of max_input_vars (i.e. php.ini
    // setting added in PHP v5.3.9 and often backported to earlier versions).
    // The screen posts one page of rows (100), so this should not happen
    // any more; the guard stays for a server with a very low limit.
    // The default value for max_input_vars is 1,000.
    if (isset($_POST['max_input_vars_test']) == FALSE) {
        output_error(lang('Sorry, the server did not accept the form that you submitted. We recommend that you ask the server administrator to check the max_input_vars PHP setting in the php.ini file.  We recommend that it be set to a number that is at least double the number of Products that the site will contain.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }
    
    // The view, search, page and product the form was posted from, to go back to.
    $view_query = pg_featured_new_product_query(pg_featured_new_view_query(pg_featured_new_view_params($_GET)), pg_featured_new_product_id($_GET));

    pg_request_refuse_lists($liveform, 'edit_featured_and_new_items.php' . $view_query);

    $liveform->add_fields_to_session();
    
    // get all items that can be featured and new
    $items = get_items_that_can_be_featured_and_new();
    
    // loop through all items in order to validate new date field for each item
    foreach ($items as $item) {
        // if this item is not the root product group, then continue
        if ($item['parent_product_group_id'] != 0) {
            // if this item is a product group, then prepare new date field name in a certain way
            if ($item['type'] == 'product group') {
                $new_date_field_name = 'new_date_product_group_' . $item['id'];
                
            // else this item is a product, so prepare new date field name in a different way
            } else {
                $new_date_field_name = 'new_date_product_group_' . $item['parent_product_group_id'] . '_product_' . $item['id'];
            }
            
            // if this item is a product group, then prepare name for error message in a certain way
            if ($item['type'] == 'product group') {
                $output_name = h($item['name']);
                $featured_sort_order_field_name = 'featured_sort_order_product_group_' . $item['id'];

            // else this item is a product, so prepare name for error message in a different way
            } else {
                $output_name = h(pg_product_pair_name($item['name'], $item['short_description']));
                $featured_sort_order_field_name = 'featured_sort_order_product_group_' . $item['parent_product_group_id'] . '_product_' . $item['id'];
            }

            // The order is a whole number from 0 to 65535 or nothing.
            if (pg_featured_sort_order_value($liveform->get_field_value($featured_sort_order_field_name)) === false) {
                $liveform->mark_error($featured_sort_order_field_name, lang(array('string' => 'Please enter a whole number from 0 to 65535 as the featured order of {var:1}.', 'vars' => $output_name)));
            }

            // if a new date was entered for this item and the date is invalid, prepare error
            if (($liveform->get_field_value($new_date_field_name) != '') && (validate_date($liveform->get_field_value($new_date_field_name)) == false)) {
                $liveform->mark_error($new_date_field_name, lang(array('string'=>'Please enter a valid new date for {var:1}.','vars'=>$output_name)));
            }
        }
    }
    
    // if there is an error, forward user back to the form
    if ($liveform->check_form_errors() == true) {
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_featured_and_new_items.php' . $view_query);
        exit();
    }
    
    // loop through all items in order to update featured and new data for items
    foreach ($items as $item) {
        // An item the screen did not show has no boxes in the post: an empty
        // value would clear its featured mark and new date.
        if (!pg_featured_new_item_posted($_POST, $item)) {
            continue;
        }

        // if this item is not the root product group, then continue
        if ($item['parent_product_group_id'] != 0) {
            // if this item is a product group, then prepare field names in a certain way
            if ($item['type'] == 'product group') {
                $featured_sort_order_field_name = 'featured_sort_order_product_group_' . $item['id'];
                $new_date_field_name = 'new_date_product_group_' . $item['id'];
                
            // else this item is a product, so prepare field names in a different way
            } else {
                $featured_sort_order_field_name = 'featured_sort_order_product_group_' . $item['parent_product_group_id'] . '_product_' . $item['id'];
                $new_date_field_name = 'new_date_product_group_' . $item['parent_product_group_id'] . '_product_' . $item['id'];
            }
            
            // if the data for the item has changed (see details below),
            // if the item was not featured and is now featured,
            // or if the item was featured and is now not featured,
            // or if the item is now featured and the featured sort order is different,
            // or if the item did not have a new date and it has a new date now,
            // or if the item did have a new date and it does not have a new date now,
            // or if the item now has a new date and the new date is different,
            // then update the item
            $posted_sort_order = pg_featured_sort_order_value($liveform->get_field_value($featured_sort_order_field_name));

            if (
                (($item['featured'] == 0) && ($posted_sort_order !== ''))
                || (($item['featured'] == 1) && ($posted_sort_order === ''))
                || (($posted_sort_order !== '') && ((int) $item['featured_sort_order'] !== $posted_sort_order))
                || (($item['new_date'] == '0000-00-00') && ($liveform->get_field_value($new_date_field_name) != ''))
                || (($item['new_date'] != '0000-00-00') && ($liveform->get_field_value($new_date_field_name) == ''))
                || (($liveform->get_field_value($new_date_field_name) != '') && ($item['new_date'] != prepare_form_data_for_input($liveform->get_field_value($new_date_field_name), 'date')))
            ) {
                // if this item is a product group, then prepare sql in a certain way
                if ($item['type'] == 'product group') {
                    $table_name = 'product_groups';
                    $sql_where = "id = ?";
                    $where_values = array((string) $item['id']);
                    
                // else this item is a product, so prepare sql in a different way
                } else {
                    $table_name = 'products_groups_xref';
                    $sql_where = "(product = ?) AND (product_group = ?)";
                    $where_values = array((string) $item['id'], (string) $item['parent_product_group_id']);
                }
                
                // assume that the item should not be featured until we find out otherwise
                $featured = '0';
                $featured_sort_order = '0';
                
                // if a featured sort order was entered for this item, then prepare to turn featured on
                if ($posted_sort_order !== '') {
                    $featured = 1;
                    $featured_sort_order = $posted_sort_order;
                }
                
                // Update featured and new data for the item; an empty New on
                // Date is stored as the zero date, as strict mode refuses ''.
                $query =
                    "UPDATE $table_name
                    SET
                        featured = ?,
                        featured_sort_order = ?,
                        new_date = ?
                    WHERE $sql_where";
                $result = db_q($query, array_merge(array((string) $featured, (string) $featured_sort_order, pg_featured_new_date_value($liveform->get_field_value($new_date_field_name))), $where_values)) or output_error('Query failed.');
            }
        }
    }
    
    log_activity(lang('featured and new items were modified'), $_SESSION['sessionusername']);
    
    $confirmation_message = lang('The featured and new items have been saved.');
    $liveform->add_notice($confirmation_message);

    // forward user to send to
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_featured_and_new_items.php' . $view_query);
}

// The rows of the screen, the tree under a product group from the top down:
// each group followed by what is in it. The groups are read in one query and
// the products of the groups the walk opens in another, however many groups
// there are.
function get_items_that_can_be_featured_and_new($parent_product_group_id = 0, $level = 0)
{
    $groups = array();

    // get all product groups, by the group they are in
    $query =
        "SELECT
            id,
            name,
            enabled,
            parent_id,
            sort_order,
            display_type,
            featured,
            featured_sort_order,
            new_date
        FROM product_groups
        WHERE 1 = 1" . pg_catalog_bin_live_sql('product_groups') . "
        ORDER BY id";
    $result = db_q($query) or output_error('Query failed.');

    while ($row = mysqli_fetch_assoc($result)) {
        $groups[(int) $row['parent_id']][] = $row;
    }

    // The groups the walk opens: this one and the browse groups under it. A
    // group is opened once, so a loop in the parents ends.
    $opened = array((int) $parent_product_group_id => true);
    $waiting = array((int) $parent_product_group_id);

    while (count($waiting) > 0) {
        $group_id = array_pop($waiting);

        foreach ($groups[$group_id] ?? array() as $row) {
            if (($row['display_type'] == 'browse') && !isset($opened[(int) $row['id']])) {
                $opened[(int) $row['id']] = true;
                $waiting[] = (int) $row['id'];
            }
        }
    }

    $products = array();

    // get the products of the opened groups, by group
    $query =
        "SELECT
            products.id,
            products.name,
            products.enabled,
            products.short_description,
            products_groups_xref.product_group,
            products_groups_xref.sort_order,
            products_groups_xref.featured,
            products_groups_xref.featured_sort_order,
            products_groups_xref.new_date
        FROM products_groups_xref
        LEFT JOIN products ON products_groups_xref.product = products.id
        WHERE products_groups_xref.product_group IN (" . implode(',', array_keys($opened)) . ")" . pg_catalog_bin_live_sql('products') . "
        ORDER BY products.name, products.id";
    $result = db_q($query) or output_error('Query failed.');

    while ($row = mysqli_fetch_assoc($result)) {
        $products[(int) $row['product_group']][] = $row;
    }

    $items = array();
    add_items_that_can_be_featured_and_new($items, $groups, $products, (int) $parent_product_group_id, $level);

    return $items;
}

// Adds what is in one product group to $items_for_returning, and under each
// browse group what is in that one. $groups and $products are the rows by the
// id of the group they are in; the rows of an opened group are taken out
// of both, so a loop in the parents ends.
function add_items_that_can_be_featured_and_new(&$items_for_returning, &$groups, &$products, $parent_product_group_id, $level)
{
    $items = array();

    foreach ($groups[$parent_product_group_id] ?? array() as $row) {
        // add product_group to items array
        $items[] =
            array (
                'type' => 'product group',
                'id' => $row['id'],
                'name' => $row['name'],
                'enabled' => $row['enabled'],
                'parent_product_group_id' => $row['parent_id'],
                'sort_order' => $row['sort_order'],
                'display_type' => $row['display_type'],
                'featured' => $row['featured'],
                'featured_sort_order' => $row['featured_sort_order'],
                'new_date' => $row['new_date'],
                'level' => $level
            );
    }

    unset($groups[$parent_product_group_id]);

    foreach ($products[$parent_product_group_id] ?? array() as $row) {
        // add product to items array
        $items[] =
            array (
                'type' => 'product',
                'id' => $row['id'],
                'name' => $row['name'],
                'enabled' => $row['enabled'],
                'short_description' => $row['short_description'],
                'parent_product_group_id' => $row['product_group'],
                'sort_order' => $row['sort_order'],
                'featured' => $row['featured'],
                'featured_sort_order' => $row['featured_sort_order'],
                'new_date' => $row['new_date'],
                'level' => $level
            );
    }

    unset($products[$parent_product_group_id]);

    // sort the items by sort order and then by name
    $items = pg_list_sort_by_order_and_name($items);

    // loop through the items in order to return them
    foreach ($items as $item) {
        $items_for_returning[] = $item;

        // if this item is a product group and the product group is a browse product group, then get items under this product group
        if (($item['type'] == 'product group') && ($item['display_type'] == 'browse')) {
            add_items_that_can_be_featured_and_new($items_for_returning, $groups, $products, (int) $item['id'], $level + 1);
        }
    }
}
?>