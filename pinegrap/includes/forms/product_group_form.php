<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The product group form, shared by the create and the edit screens
 * (add_product_group.php, edit_product_group.php): the information,
 * display, image and SEO cards, the products card with its "load more"
 * script and the rows of products not in the group yet; on a save, the
 * address name, the cover image, the search results pages whose tag cloud
 * the group feeds and the product links. The screens keep what differs:
 * the edit screen loads the record, lists the group's own products and
 * sub-groups, offers attributes, the SEO checklist, delete and the bin;
 * the create screen saves the image code template.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The Details and web browser keywords folds; a module loaded on demand.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');

/**
 * The order the products offered for the group are paged in, first batch
 * and Load More alike. Imports and bulk edits stamp many rows with the same
 * second, and MySQL may return tied rows in a different order when the LIMIT
 * differs, so the id breaks the tie and batches never overlap or skip a row.
 *
 * @return string
 */
function pg_product_group_form_unselected_order_sql()
{
    return 'ORDER BY timestamp DESC, id DESC';
}

/**
 * The products the "Products to Include" card asks rows for
 * (get_unselected_products with ids): what the picker's product kind found
 * for the search. Positive ids, each once, at most 100; '' for none. Pure.
 *
 * @param mixed $ids
 * @return string an SQL condition starting with " AND", or ''
 */
function pg_product_group_form_ids_sql($ids)
{
    if (!is_array($ids)) {
        return '';
    }

    $kept = array();

    foreach ($ids as $id) {
        if ((is_int($id) || (is_string($id) && ctype_digit($id))) && ((int) $id > 0) && !in_array((int) $id, $kept, true)) {
            $kept[] = (int) $id;
        }

        if (count($kept) >= 100) {
            break;
        }
    }

    return $kept ? ' AND id IN (' . implode(',', $kept) . ')' : '';
}

/**
 * The table rows of products offered for the group (not in it yet): ticked
 * off, no sort order.
 *
 * @param array $products  Rows with id, name, enabled, short_description,
 *                         image_name, price (minor units)
 * @param bool $show_image
 * @return string
 */
function pg_product_group_form_unselected_rows($products, $show_image)
{
    // The pictures behind each product's cover, for the image viewer.
    $more_images = $show_image ? pg_product_more_images(array_column($products, 'id')) : array();
    $output_rows = '';

    if ($show_image) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
        $products = pg_product_rows_pictures_shown($products, 'image_name', $more_images);
    }

    foreach ($products as $urow) {
        $urow['price'] = $urow['price'] / 100;
        $urow['type'] = 'product';
        $urow['sort_order'] = '';
        $image_cell = '';
        if ($show_image) {
            $image_cell = pg_product_image_cell('product-' . (int) $urow['id'], $urow['image_name'], $urow['name'], $urow['short_description'],
                isset($more_images[(int) $urow['id']]) ? $more_images[(int) $urow['id']] : array());
        }
        $output_rows .= pg_product_group_form_row($urow, false, $image_cell);
    }

    return $output_rows;
}

/**
 * One row of the products table (pg_product_group_form_products_card()):
 * the tick box, Edit, the image cell, name, short description, price and
 * the sort order field. A child product group is in the group by being a
 * child, so its tick box is a fixed mark.
 *
 * @param array  $item       'id', 'type' (product or product_group), 'name',
 *                           'enabled', 'short_description', 'price' (major
 *                           units), 'sort_order' ('' when not in the group)
 * @param bool   $in_group   The product is in the group (ticked)
 * @param string $image_cell The image cell's markup, '' without images
 * @return string
 */
function pg_product_group_form_row($item, $in_group, $image_cell)
{
    $id = (int) $item['id'];
    $is_product = ($item['type'] === 'product');
    $status_class = ($item['enabled'] == 1) ? 'fg-success' : 'fg-danger';

    if ($is_product) {
        $checkbox = '<input class="check pg-checkbox" type="checkbox" name="products[]"' . ($in_group ? ' checked="checked"' : '') . ' value="' . $id . '" data-name="' . h($item['name']) . '" aria-label="' . h(lang(array('string' => 'Select {var:1}', 'vars' => array($item['name'])))) . '" />';
        $edit_url = 'edit_product.php?id=' . $id;
        $price = '<td class="text-end pg-tabular" data-sort="' . h((string) $item['price']) . '">' . prepare_amount($item['price']) . '</td>';
    } else {
        $checkbox = '<span class="material-icons disabled-checkbox">check_box</span>';
        $edit_url = 'edit_product_group.php?id=' . $id;
        $price = '<td class="text-end" data-sort=""></td>';
    }

    // The place in the group is set by dragging the grip or by the arrow
    // keys on it (pgOrderList, Chosen view); the order box is hidden and
    // posted as before, renumbered by the script on a move.
    $move_label = lang(array('string' => 'Move {var:1}', 'vars' => array($item['name'])));

    return '<tr id="' . $id . '"' . ($is_product ? '' : ' class="unselectable selected"') . ' data-pg-order-name="' . h($item['name']) . '">' .
        // The grip leads the row, so it is in view on a phone, where the
        // table scrolls sideways.
        '<td class="select-all text-start pg-embedded-table-tight"><span class="pg-order-cell">' . $checkbox .
            '<button type="button" class="pg-icon-button pg-icon-button-sm pg-order-move" aria-label="' . h($move_label) . '" title="' . h($move_label) . '" aria-describedby="pg_order_hint" hidden><i class="bi bi-grip-vertical" aria-hidden="true"></i></button>' .
        '</span></td>' .
        '<td class="text-start pg-embedded-table-tight"><a class="pg-icon-button pg-icon-button-sm" href="' . h($edit_url) . '" title="' . h(lang('Edit')) . '" aria-label="' . h(lang('Edit') . ': ' . $item['name']) . '"><i class="bi bi-pencil" aria-hidden="true"></i></a></td>' .
        $image_cell .
        // A long word (an ID / SKU code) breaks, so it does not widen the
        // table past its card and push the other columns out of view.
        '<td class="chart_label pg-embedded-table-text text-break ' . $status_class . '">' . h($item['name']) . (($item['enabled'] == 1) ? '' : pg_list_status_word(lang('Disabled'))) . '</td>' .
        '<td class="pg-embedded-table-text text-break ' . $status_class . '">' . h($item['short_description']) . '</td>' .
        $price .
        '<td class="pg-embedded-table-tight"><span class="pg-order-cell">' .
            '<span class="pg-order-place pg-tabular" data-pg-order-place></span>' .
            '<input type="hidden" name="sort_order_' . h($item['type']) . '_' . $id . '" value="' . h((string) $item['sort_order']) . '" data-pg-order-box />' .
        '</span></td>' .
        '<td></td>' .
        '</tr>';
}

/**
 * The help under Catalog Name: where the group's page answers and, for a
 * group that exists, what a new name does to its old address. A renamed
 * group keeps no old address; a short link named like it can redirect it.
 *
 * @param bool $is_new
 * @return string
 */
function pg_product_group_form_address_help($is_new)
{
    return '<div class="form-text" id="address_name_hint">' . h(lang('The address of the group\'s page, made from the short description or the name when left blank.')) . ' <code>' . h(URL_SCHEME . HOSTNAME . OUTPUT_PATH . '{' . lang('Catalog Page') . '}/{' . lang('Catalog Name') . '}') . '</code></div>'
        . ($is_new ? '' : '
                                            <div class="form-text" id="address_name_change">' . h(lang('A new name breaks the old address of this product group: links to it in search engines, advertisements and sent e-mails give a 404. To keep an old address working, create a short link with that address as its name and a 301 redirect to this product group.')) . '</div>');
}

/**
 * The form column cards: information (name, short and full description),
 * catalog display, image and SEO. The Enabled switch and the parent group
 * sit in the status column (pg_product_group_form_status_card()).
 *
 * @param liveform $liveform  Draws the name and marks it when refused
 * @param array $values  The stored row (raw), array() on create; 'images'
 *                       the picker's file names, cover first
 * @param array $form    'is_new', 'attributes' (edit: the attributes block),
 *                       'seo_badge', 'seo_checklist' (edit), 'is_root'
 *                       (edit of the top group: its display type is not
 *                       saved, so the choice is shown disabled)
 * @return string
 */
function pg_product_group_form_cards($liveform, $values, $form)
{
    $v = array_merge(array(
        'name' => '', 'short_description' => '', 'full_description' => '', 'details' => '',
        'code' => '', 'keywords' => '', 'display_type' => 'browse', 'address_name' => '', 'title' => '',
        'meta_description' => '', 'meta_keywords' => '', 'images' => array()), $values);
    $form = array_merge(array('is_new' => false, 'attributes' => '', 'seo_badge' => '', 'seo_checklist' => '', 'is_root' => false), $form);

    // The name is a liveform field on both screens, so a refused save keeps
    // what was typed and marks the field with its message under it; Edit
    // removes the form once drawn, so an open shows the stored name.
    $output_name = $liveform->output_field(array('type'=>'text','id'=>'name','name'=>'name', 'class'=>'form-control ', 'maxlength'=>'100', 'required'=>'required', 'value'=>(string) $v['name']));

    $display_type_browse_checked = ($v['display_type'] == 'browse') ? ' checked="checked"' : '';
    $display_type_select_checked = ($v['display_type'] == 'browse') ? '' : ' checked="checked"';

    // Details and the web browser keywords are rarely filled: each folds,
    // and a stored value opens its fold so it is never hidden.
    // Pictures and embeds count: a Details holding only an image is filled.
    $details_filled = trim(str_replace('&nbsp;', '', strip_tags((string) $v['details'], '<img><iframe><video><embed><object>'))) !== '';
    $meta_keywords_filled = trim(str_replace(',', '', (string) $v['meta_keywords'])) !== '';

    return '
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Name and description') . '
                                </h2>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-12 my-3">
                                            <label for="name" class="form-label">' . lang('Product Group Name') . '</label>
                                            ' . $output_name . '
                                        </div>
                                        <div class="col-12 my-3">
                                            <label for="short_description" class="form-label">' . lang('Short Description') . '</label>
                                            <input type="text" name="short_description" id="short_description" aria-describedby="short_description_hint" maxlength="100" class="form-control" value="' . h($v['short_description']) . '" />
                                            <div class="form-text" id="short_description_hint">' . h(lang('Shown under the name in catalog lists.')) . '</div>
                                        </div>
                                        <div class="col-12 mt-1 mb-3">
                                            <label for="full_description" class="form-label">' . lang('Full Description') . '</label>
                                            <div class="form-text mt-0 mb-2">' . h(lang('What customers read on the group\'s catalog page.')) . '</div>
                                            <textarea id="full_description" name="full_description">' . h(prepare_rich_text_editor_content_for_output($v['full_description'])) . '</textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('How the group shows in the catalog') . '
                                </h2>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-12 my-3">
                                            <fieldset' . ($form['is_root'] ? ' disabled aria-describedby="display_type_root_note"' : '') . '>
                                                <legend class="form-label fs-md">' . lang('Display Type') . '</legend>
                                                <div class="pg-group-display-choice">
                                                    <div class="form-field">
                                                        <input class="radio collapse-switcher" type="radio" id="browse" name="display_type" value="browse" aria-describedby="display_type_browse_help"' . $display_type_browse_checked . '/>
                                                        <label for="browse">' . lang('Browse') . '</label>
                                                    </div>
                                                    <div class="form-text" id="display_type_browse_help">' . h(lang('Display contents for browsing on catalog page')) . '</div>
                                                </div>
                                                <div class="pg-group-display-choice">
                                                    <div class="form-field">
                                                        <input class="radio collapse-switcher" type="radio" id="select" name="display_type" value="select" aria-describedby="display_type_select_help"' . $display_type_select_checked . ' data-bs-target="#display_type_select_row"/>
                                                        <label for="select">' . lang('Select') . '</label>
                                                    </div>
                                                    <div class="form-text" id="display_type_select_help">' . h(lang('Product group behaves like a product and provides the ability to select options in product detail page.')) . '</div>
                                                </div>
                                            </fieldset>
                                            ' . ($form['is_root'] ? '<div class="form-text" id="display_type_root_note">' . h(lang('The top product group is always shown for browsing.')) . '</div>' : '') . '
                                        </div>
                                        <div class="col-12 collapse" id="display_type_select_row">
                                            <div class="row">
                                                <div class="col-12 my-3">
                                                    ' . pg_sub_fold(lang('Details'), $details_filled ? lang('Filled') : lang('Empty'), '
                                                    <label for="details" class="visually-hidden">' . lang('Details') . '</label>
                                                    <textarea id="details" name="details">' . h(prepare_rich_text_editor_content_for_output($v['details'])) . '</textarea>', 'display_type_details_fold', $details_filled) . '
                                                </div>
                                                <div class="col-12 my-3">
                                                    <label for="keywords" class="form-label">' . lang('Search Keywords') . '</label>
                                                    <input type="text" name="keywords" id="keywords" aria-describedby="keywords_hint" class="form-control tagin min-height-tagin" data-pg-chips data-placeholder="' . lang('Add tags') . '"  maxlength="255" value="' . h($v['keywords']) . '"/>' . pg_fields_script() . '
                                                    <div class="form-text" id="keywords_hint">' . h(lang('Shown on the detail page as tags that open a site search.')) . '</div>
                                                </div>
                                                ' . $form['attributes'] . '
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="mb-7">
                                ' . pg_pb_render_image_picker(
                                        $v['images'],
                                        array('tags_dialog' => 'image_code', 'user' => isset($GLOBALS['user']) ? $GLOBALS['user'] : null)) . '

                                            <dialog class="dialog dialog-lg" id="image_code" aria-labelledby="image_code_title">
                                                        <div class="dialog-header">
                                                            <h5 class="dialog-title" id="image_code_title">' . lang('Code') . '</h5>
                                                            <button type="button" title="' . lang('Close') . '" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
                                                        </div>
                                                        <div class="dialog-body ">
                                                            <div class="row">
                                                                <div class="col-12 my-3">
                                                                <div class="alert theme-primary">' . lang('Tags') . ':<span title="' . lang('Loop start') . '">^^image_loop_start^^</span>, <span title="' . lang('Short Description') . '">^^image_alt^^</span>, <span title="' . lang('Image Url') . '">^^image_url^^</span>, <span title="' . lang('Loop End') . '">^^image_loop_end^^</span></div>
                                                                </div>
                                                                <div class="col-12 my-3">
                                                                    <textarea id="code" name="code">' . h($v['code']) . '</textarea>
                                                                    ' . pg_code_editor_attach(array('id' => 'code', 'code_type' => 'mixed')) . '
                                                                </div>
                                                            </div>
                                                        </div>
                                            </dialog>
                            </div>

                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Address and search engines') . $form['seo_badge'] . '
                                </h2>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-12 mt-1 mb-3">
                                            <label for="address_name" class="form-label">' . lang('Catalog Name') . '</label>
                                            <div class="input-group ">
                                                <label class="input-group-text material-icons" aria-hidden="true">public</label>
                                                <input type="text" name="address_name" id="address_name" aria-describedby="address_name_hint' . ($form['is_new'] ? '' : ' address_name_change') . '" class="form-control" value="' . h($v['address_name']) . '" />
                                            </div>
                                            ' . pg_product_group_form_address_help($form['is_new']) . '
                                        </div>
                                        <div class="col-12 mt-1 mb-3">
                                            <label for="title" class="form-label">' . lang('Web Browser Title') . '</label>
                                            <input type="text" name="title" id="title" aria-describedby="title_hint" class="form-control" maxlength="255" value="' . h($v['title']) . '" />
                                            <div class="form-text" id="title_hint">' . h(lang('Shown on the browser tab and as the link in search results.')) . '</div>
                                        </div>
                                        <div class="col-12 mt-1 mb-3">
                                            <label for="meta_description" class="form-label">' . lang('Web Browser Description') . '</label>
                                            <textarea name="meta_description" id="meta_description" aria-describedby="meta_description_hint" class="form-control" maxlength="255" >' . h($v['meta_description']) . '</textarea>
                                            <div class="form-text" id="meta_description_hint">' . h(lang('The text search engines may show under that link.')) . '</div>
                                        </div>
                                        <div class="col-12 mt-1 mb-3">
                                            ' . pg_sub_fold(lang('Web Browser Keywords'), $meta_keywords_filled ? lang('Filled') : lang('Empty'), '
                                            <label for="meta_keywords" class="visually-hidden">' . lang('Web Browser Keywords') . '</label>
                                            <input type="text" name="meta_keywords" id="meta_keywords" class="form-control tagin min-height-tagin" data-pg-chips data-placeholder="' . lang('Add tags') . '"  maxlength="255" value="' . h($v['meta_keywords']) . '"/>' . pg_fields_script(), 'meta_keywords_fold', $meta_keywords_filled) . '
                                        </div>
                                        ' . $form['seo_checklist'] . '
                                    </div>
                                </div>
                            </div>';
}

/**
 * The status column card: the Enabled switch and the parent group picker,
 * what decides whether and where the group shows in the catalog.
 *
 * @param array $values      The stored row (raw), array() on create
 * @param string $parent_row The parent picker markup (a col-12 cell or a
 *                           hidden field), '' when there is no group to pick
 * @return string
 */
function pg_product_group_form_status_card($values, $parent_row)
{
    $enabled = array_key_exists('enabled', $values) ? (bool) $values['enabled'] : true;

    return '
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Status') . '
                                </h2>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-12 my-3">
                                            <div class="form-field">
                                                <div class="switch"><input class="" type="checkbox" id="enabled" name="enabled" value="1"' . ($enabled ? ' checked="checked"' : '') . ' /></div>
                                                <label class="" for="enabled">' . lang('Enabled') . '</label>
                                            </div>
                                        </div>
                                        ' . $parent_row . '
                                    </div>
                                </div>
                            </div>';
}

/**
 * The edit screen layout (ui/edit-screen-wide-layout.md): the form column,
 * the status column with a sticky box, then the products table across the
 * full width (eight columns with pictures do not fit the form column), and
 * the sticky save bar last. The cards stand straight in their columns and
 * the bar's column is order-3 like the table's, after it in the source, so
 * both take look A's card and floating bar.
 *
 * @param array $parts  'form', 'status', 'wide' (the products card),
 *                      'buttons' (inside the bar's button group),
 *                      'bar_extra' (after the group), 'row_class'
 * @return string
 */
function pg_product_group_form_layout($parts)
{
    $parts = array_merge(array('form' => '', 'status' => '', 'wide' => '', 'buttons' => '', 'bar_extra' => '', 'row_class' => ''), $parts);

    return '
                    <div class="row' . ($parts['row_class'] !== '' ? ' ' . $parts['row_class'] : '') . '">
                        <div class="col-12 lg:col-8 2xl:col-9 order-1">' . $parts['form'] . '
                        </div>
                        <div class="col-12 lg:col-4 2xl:col-3 order-2">
                            <!-- 3.3rem: the fixed control panel header covers the top of the window. -->
                            <div class="position-sticky" style="top:3.3rem;">' . $parts['status'] . '
                            </div>
                        </div>
                        <div class="col-12 order-3"><div class="row">' . $parts['wide'] . '
                        </div></div>
                        <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                                <div class="container">
                                    <div class="btn-group flex-wrap justify-content-center">' . $parts['buttons'] . '
                                    </div>' . $parts['bar_extra'] . '
                                </div>
                            </nav>
                        </div>
                    </div>';
}

/**
 * The products card: the table, the "Load More Products" button while more
 * products are left, and the script that loads them.
 *
 * @param array $form  'table_id', 'title', 'card_class', 'image_header',
 *                     'rows', 'total_unselected', 'loaded' (unselected
 *                     rows already in the table), 'product_group_id'
 *                     (0 on create); for a group with more members than are
 *                     drawn 'members', the script's list of them all
 *                     (pg_product_group_members_script_list()), and
 *                     'members_text', how many of them have a row
 * @return string
 */
function pg_product_group_form_products_card($form)
{
    $search_id = $form['table_id'] . '_search';
    $form += array('members' => '', 'members_text' => '');

    // What the search line and the chosen tags say; {n}, {q} and {name} are
    // filled in by the script.
    $words = array(
        'shown' => lang(array('string' => '{var:1} products shown', 'vars' => array('{n}'))),
        'none' => lang(array('string' => 'No product matches “{var:1}”.', 'vars' => array('{q}'))),
        'none_chosen' => lang('No product is chosen yet. Tick a product in All to include it.'),
        'remove' => lang(array('string' => 'Remove {var:1} from the group', 'vars' => array('{name}'))),
        'more' => lang(array('string' => '{var:1} more', 'vars' => array('{n}'))),
        'searching' => lang('Searching…'),
        'members' => lang(array('string' => '{var:1} of the {var:2} products of this group are listed.', 'vars' => array('{n}', '{total}'))),
    );

    return '
                        <div class="col-12">
                            <div class="card pg-card mb-7' . $form['card_class'] . '">
                                <div class="card-header bg-reset border-0 pg-group-pick-head">
                                    <h2 class="pg-title-section mb-0">' . $form['title'] . '</h2>
                                    <p class="pg-text-2 mb-0">' . h(lang('Tick the products this group holds. Search finds a product by its name or any of its codes; Chosen shows only the ticked ones.')) . ' ' . h(lang('In Chosen, drag a product by its handle, or use the arrow keys on it, to set its place in the group.')) . '</p>
                                    <span class="visually-hidden" id="pg_order_hint">' . h(lang('Use the arrow keys to change the order.')) . '</span>
                                    <div class="pg-group-pick-bar">
                                        <label class="pg-input pg-input-sm pg-group-pick-search"><i class="bi bi-search" aria-hidden="true"></i><input type="search" id="' . $search_id . '" placeholder="' . h(lang('Search products by name')) . '" aria-label="' . h(lang('Search products by name')) . '" aria-controls="' . $form['table_id'] . '" autocomplete="off" /></label>
                                        <div class="pg-seg" role="group" aria-label="' . h(lang('Which products to show')) . '">
                                            <button type="button" class="pg-seg-item" aria-pressed="true" data-pg-group-pick-view="all">' . h(lang('All')) . '</button>
                                            <button type="button" class="pg-seg-item" aria-pressed="false" data-pg-group-pick-view="chosen">' . h(lang('Chosen')) . ' <em class="pg-seg-count" data-pg-group-pick-count>0</em></button>
                                        </div>
                                    </div>
                                    <div class="ws-bar-tags pg-group-pick-tags" role="list" aria-label="' . h(lang('Chosen products')) . '" data-pg-group-pick-tags hidden></div>
                                    <p class="visually-hidden" role="status" aria-live="polite" data-pg-group-pick-status></p>
                                </div>
                                <div class="card-body p-0 position-relative">
                                    <div class="table-responsive">
                                    <table id="' . $form['table_id'] . '" class="table table-hover mb-0 pg-embedded-table" data-pg-sort>
                                        <thead>
                                            <tr>
                                                <th data-pg-sort="none" class="pg-embedded-table-tight"><input class="pg-checkbox no-popover" data-bs-toggle="tooltip" title="' . h(lang('Select/Deselect All')) . '" aria-label="' . h(lang('Select/Deselect All')) . '" type="checkbox" id="select_all"></th>
                                                <th data-pg-sort="none" class="pg-embedded-table-tight">' . lang('Action') . '</th>
                                                ' . $form['image_header'] . '
                                                <th>' . lang('Name') . '</th>
                                                <th>' . lang('Short Description') . '</th>
                                                <th class="text-end">' . lang('Price') . '</th>
                                                <th data-pg-sort="none">' . lang('Sorting') . '</th>
                                                <th data-pg-sort="none"></th>
                                            </tr>
                                        </thead>
                                        <tbody>' . $form['rows'] . '</tbody>
                                    </table>
                                    </div>
                                    <p class="pg-text-2 px-5 py-4 mb-0" data-pg-group-pick-empty hidden></p>
                                </div>
                                ' . ((($form['total_unselected'] > $form['loaded']) || ($form['members'] !== '')) ? '
                                <div class="pg-embedded-table-foot">' . (($form['members'] !== '') ? '
                                    <div class="d-flex flex-wrap align-items-center gap-5">
                                    <span class="pg-text-2" data-pg-group-members-shown>' . h($form['members_text']) . '</span>
                                    <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-group-members-more>
                                        <i class="bi bi-arrow-down-circle" aria-hidden="true"></i>' . h(lang('Load More of This Group')) . '
                                    </button>' : '') . ($form['total_unselected'] > $form['loaded'] ? '
                                    <button id="btn_load_more_products" type="button" class="pg-button pg-button-quiet pg-button-sm">
                                        <i class="bi bi-arrow-down-circle" aria-hidden="true"></i>' . lang('Load More Products') . '
                                    </button>' : '') . (($form['members'] !== '') ? '
                                    </div>' : '') . '
                                </div>' : '') . '
                            </div>
                        </div>
                        <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/sortablejs/Sortable.min.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/lib/sortablejs/Sortable.min.js') . '"></script>
                        <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_order_list.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_order_list.js') . '"></script>' . (($form['members'] !== '') ? '
                        <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/product_group_members.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/product_group_members.js') . '"></script>
                        <script type="application/json" id="' . $form['table_id'] . '_members">' . $form['members'] . '</script>' : '') . '
                        <script>
                        (function() {
                            var loadedOffset = ' . (int) $form['loaded'] . ';
                            var words = ' . json_encode($words) . ';
                            var $productsTable = $("#' . $form['table_id'] . '");
                            var $card = $productsTable.closest(".card");
                            var $search = $("#' . $search_id . '");
                            var $tags = $card.find("[data-pg-group-pick-tags]");
                            var $count = $card.find("[data-pg-group-pick-count]");
                            var $status = $card.find("[data-pg-group-pick-status]");
                            var $empty = $card.find("[data-pg-group-pick-empty]");
                            var view = "all";
                            var query = "";
                            // The products the server found, and for which text.
                            var foundIds = {};
                            var foundFor = "";
                            var tagLimit = 12;
                            var $tbody = $productsTable.children("tbody");

                            // A row is in the group when its product is ticked; a child
                            // group row has no tick box and always is.
                            function isChosen(row) {
                                var box = $(row).find("input[name=\"products[]\"]")[0];
                                return box ? box.checked : true;
                            }

                            function orderBox(row) {
                                return $(row).find("[data-pg-order-box]")[0];
                            }

                            // A group with more members than have a row: the place and
                            // tick of every one (product_group_members.js). null when
                            // every member has its row.
                            var membersData = document.getElementById("' . $form['table_id'] . '_members");
                            var members = (membersData && window.pgGroupMembers && window.pgOrderList)
                                ? window.pgGroupMembers.create(JSON.parse(membersData.textContent), window.pgOrderList.places) : null;

                            // "product_7" or "product_group_9", from the order box.
                            function rowKey(row) {
                                return orderBox(row).name.replace("sort_order_", "");
                            }

                            // Reads what the rows hold now.
                            function readRows() {
                                $tbody.children("tr").each(function() {
                                    var key = rowKey(this);
                                    var place = orderBox(this).value;
                                    var chosen = isChosen(this);
                                    var isGroup = key.indexOf("product_group_") === 0;
                                    members.add(key, parseInt(this.id, 10), String($(this).attr("data-pg-order-name") || ""), isGroup ? parseInt(place, 10) || 0 : null, place, chosen).drawn = true;
                                    members.read(key, place, chosen);
                                });
                            }

                            // The members without a row that the view and the search
                            // would show, by name; the rest a search finds on the server.
                            function waitingMembers() {
                                var q = fold(query);
                                return members.waiting(function(entry) {
                                    return ((view === "all") || entry.chosen) && (!q || (fold(entry.name).indexOf(q) !== -1));
                                });
                            }

                            // The chosen rows in the order the catalog lists them: by the
                            // order value (empty reads 0), then by name.
                            function rankedRows() {
                                if (members) {
                                    readRows();
                                    var byKey = {};
                                    $tbody.children("tr").each(function() { byKey[rowKey(this)] = this; });
                                    return members.ranked().filter(function(entry) { return byKey[entry.key]; }).map(function(entry) { return byKey[entry.key]; });
                                }
                                var rows = $tbody.children("tr").filter(function() { return isChosen(this); }).get();
                                var keyed = rows.map(function(row, index) {
                                    var value = parseInt(orderBox(row) ? orderBox(row).value : "", 10);
                                    return { row: row, value: isNaN(value) ? 0 : value, name: String($(row).attr("data-pg-order-name") || ""), index: index };
                                });
                                keyed.sort(function(a, b) {
                                    if (a.value !== b.value) {
                                        return a.value - b.value;
                                    }
                                    if (a.name !== b.name) {
                                        return (a.name < b.name) ? -1 : 1;
                                    }
                                    return a.index - b.index;
                                });
                                return keyed.map(function(entry) { return entry.row; });
                            }

                            // Each chosen row shows its place; the grips show in Chosen
                            // with no search, where the whole chosen list is in view.
                            function renderPlaces() {
                                var canMove = (view === "chosen") && (query === "");
                                $tbody.children("tr").each(function() {
                                    var chosen = isChosen(this);
                                    $(this).toggleClass("pg-order-row", chosen);
                                    $(this).find(".pg-order-move").prop("hidden", !(canMove && chosen));
                                    $(this).find("[data-pg-order-place]").text("");
                                });
                                var rows = rankedRows();
                                var places = {};
                                if (members) {
                                    members.ranked().forEach(function(entry, index) { places[entry.key] = index + 1; });
                                }
                                $.each(rows, function(index, row) {
                                    $(row).find("[data-pg-order-place]").text(members ? places[rowKey(row)] : index + 1);
                                });
                            }

                            if (window.pgOrderList) {
                                window.pgOrderList.attach({
                                    list: $tbody[0],
                                    // Among all members, not the rows alone.
                                    renumber: members ? function(row) {
                                        var rows = $tbody.children("tr.pg-order-row").not(".d-none").get();
                                        var index = rows.indexOf(row);
                                        readRows();
                                        members.move(rowKey(row), rows[index - 1] ? rowKey(rows[index - 1]) : null, rows[index + 1] ? rowKey(rows[index + 1]) : null);
                                        $tbody.children("tr").each(function() {
                                            var box = orderBox(this);
                                            var entry = members.get(rowKey(this));
                                            if (entry.chosen && (box.value !== entry.place)) {
                                                box.value = entry.place;
                                                box.dispatchEvent(new Event("input", { bubbles: true }));
                                            }
                                        });
                                    } : null,
                                    position: members ? function(row) {
                                        var ranked = members.ranked();
                                        return { position: ranked.indexOf(members.get(rowKey(row))) + 1, total: ranked.length };
                                    } : null,
                                    rows: function() {
                                        return $tbody.children("tr.pg-order-row").not(".d-none").get();
                                    },
                                    box: orderBox,
                                    words: { position: ' . json_encode(lang('Position {position} of {total}')) . ' },
                                    changed: renderPlaces
                                });
                            }

                            function productBoxes() {
                                return $productsTable.find("tbody input[name=\"products[]\"]");
                            }

                            // Case, the Turkish i and accents do not matter, as in the
                            // picker\'s match: "isik" shows the "Işık" row it brought.
                            function fold(text) {
                                text = String(text).replace(/[İIı]/g, "i").toLowerCase();
                                return text.normalize ? text.normalize("NFD").replace(/[\u0300-\u036f]/g, "") : text;
                            }

                            // What a search looks in: the ID / SKU and the name the
                            // Product screen shows (the short description cell).
                            function rowText(row) {
                                return fold($(row).children("td.chart_label").text() + " " + $(row).children("td.chart_label").next("td").text());
                            }

                            // Shows the rows the search and All / Chosen leave; a child
                            // group (no tick box) counts as chosen. Load More only makes
                            // sense on All with no search: the search asks the server.
                            // A row the server found for this text stays, though the
                            // table does not show what found it (an MPN, a barcode).
                            function applyFilter() {
                                var q = fold(query);
                                var byServer = (foundFor === query) ? foundIds : {};
                                var shown = 0;
                                $productsTable.children("tbody").children("tr").each(function() {
                                    var box = $(this).find("input[name=\"products[]\"]")[0];
                                    var chosen = box ? box.checked : true;
                                    var visible = ((view === "all") || chosen) && (!q || (rowText(this).indexOf(q) !== -1) || !!(box && byServer[box.value]));
                                    $(this).toggleClass("d-none", !visible);
                                    if (visible) {
                                        shown++;
                                    }
                                });
                                syncFoot();
                                var emptyText = q ? words.none.replace("{q}", function() { return query; }) : ((view === "chosen") ? words.none_chosen : "");
                                $empty.text(emptyText).prop("hidden", (shown > 0) || !emptyText);
                                $status.text(shown ? words.shown.replace("{n}", shown) : emptyText);
                            }

                            // Load More only on All with no search; Load More of This
                            // Group wherever members without a row would be shown.
                            var productsLeft = $("#btn_load_more_products").length > 0;
                            function syncFoot() {
                                var products = productsLeft && (view === "all") && (query === "");
                                var waiting = 0;
                                if (members) {
                                    readRows();
                                    waiting = waitingMembers().length;
                                    var total = members.ranked().filter(function(entry) { return entry.key.indexOf("product_group_") !== 0; });
                                    $card.find("[data-pg-group-members-more]").toggleClass("d-none", waiting === 0);
                                    $card.find("[data-pg-group-members-shown]").toggleClass("d-none", waiting === 0).text(words.members
                                        .replace("{n}", total.filter(function(entry) { return entry.drawn; }).length)
                                        .replace("{total}", total.length));
                                }
                                $("#btn_load_more_products").toggleClass("d-none", !products);
                                $card.find(".pg-embedded-table-foot").toggleClass("d-none", !products && (waiting === 0));
                            }

                            // The chosen products as tags under the search, the first
                            // twelve with an "x" each; "n more" opens Chosen.
                            function renderChosen() {
                                var $ticked = productBoxes().filter(":checked");
                                if (members) {
                                    readRows();
                                }
                                var unseen = members ? members.waiting(function(entry) { return entry.chosen; }).length : 0;
                                // Child groups are chosen rows as well; the tags list products only.
                                $count.text($tbody.children("tr").filter(function() { return isChosen(this); }).length + unseen);
                                $tags.empty().prop("hidden", $ticked.length === 0);
                                $ticked.slice(0, tagLimit).each(function() {
                                    var name = $(this).attr("data-name") || "";
                                    var label = words.remove.replace("{name}", function() { return name; });
                                    $("<span class=\"ws-bar-tag\" role=\"listitem\"></span>").append($("<span class=\"pg-group-pick-tag-name\"></span>").attr("title", name).text(name)).append(
                                        $("<button type=\"button\" class=\"ws-bar-tag-remove\"><i class=\"bi bi-x\" aria-hidden=\"true\"></i></button>")
                                            .attr({ "title": label, "aria-label": label, "data-pg-group-pick-remove": this.value })
                                    ).appendTo($tags);
                                });
                                if ($ticked.length + unseen > tagLimit) {
                                    $("<button type=\"button\" class=\"pg-button pg-button-ghost pg-button-sm\" data-pg-group-pick-more></button>")
                                        .text(words.more.replace("{n}", $ticked.length + unseen - tagLimit)).appendTo($tags);
                                }
                            }

                            function setView(next) {
                                view = next;
                                // Chosen lists the group in its order, ready to drag.
                                if (view === "chosen") {
                                    $tbody.prepend(rankedRows());
                                }
                                $card.find("[data-pg-group-pick-view]").each(function() {
                                    $(this).attr("aria-pressed", ($(this).attr("data-pg-group-pick-view") === view) ? "true" : "false");
                                });
                                applyFilter();
                                syncSelectAll();
                            }

                            // The rows hold form fields, so the table is a plain one
                            // (every row stays in the form); Select All ticks every
                            // product box shown, rows loaded later included, and shows a
                            // mixed state while only some are ticked.
                            function syncSelectAll() {
                                var $boxes = $productsTable.find("tbody tr:not(.d-none) .select-all input[type=checkbox]").not(":disabled");
                                var ticked = $boxes.filter(":checked").length;
                                $("#select_all")
                                    .prop("indeterminate", (ticked > 0) && (ticked < $boxes.length))
                                    .prop("checked", (ticked > 0) && (ticked === $boxes.length));
                                productBoxes().each(function() { $(this).closest("tr").toggleClass("selected", this.checked); });
                                // Modify Selected in the bar shows only while a product is
                                // ticked; the property as well, so it is not reached by Tab.
                                var anyTicked = productBoxes().filter(":checked").length > 0;
                                $(".enable-on-selected button").toggleClass("disabled", !anyTicked).prop("disabled", !anyTicked);
                                renderChosen();
                                renderPlaces();
                            }
                            $productsTable.on("change", "#select_all", function() {
                                $productsTable.find("tbody tr:not(.d-none) .select-all input[type=checkbox]").not(":disabled").prop("checked", this.checked);
                                syncSelectAll();
                            });
                            $productsTable.on("change", "tbody .select-all input[type=checkbox]", syncSelectAll);

                            $card.on("click", "[data-pg-group-pick-view]", function() {
                                setView($(this).attr("data-pg-group-pick-view"));
                            });
                            $card.on("click", "[data-pg-group-pick-more]", function() {
                                setView("chosen");
                                $card.find("[data-pg-group-pick-view=\"chosen\"]").trigger("focus");
                            });
                            // An "x" unticks its product; focus goes to the next tag, else
                            // to the search.
                            $card.on("click", "[data-pg-group-pick-remove]", function() {
                                var index = $tags.find("[data-pg-group-pick-remove]").index(this);
                                productBoxes().filter("[value=\"" + $(this).attr("data-pg-group-pick-remove") + "\"]").prop("checked", false);
                                syncSelectAll();
                                applyFilter();
                                var $next = $tags.find("[data-pg-group-pick-remove]").eq(index);
                                ($next.length ? $next : $search).trigger("focus");
                            });

                            // Adds rows a Load More page or a search brought; a product
                            // already in the table is not added again. The tick box is the
                            // key: a selected child group row uses its group id as the row
                            // id, which can equal a product id.
                            function appendRows(html, isMembers) {
                                var $rows = html ? $(html).filter("tr") : $();
                                $rows = $rows.filter(function() {
                                    var id = $(this).find("input[name=\"products[]\"]").val();
                                    return !id || !productBoxes().filter("[value=\"" + id + "\"]").length;
                                });
                                if ($rows.length) {
                                    if (isMembers) {
                                        addMemberRows($rows);
                                    } else {
                                        $productsTable.children("tbody").append($rows);
                                    }

                                    // Immediately resolve lazy images in loaded rows (they are on-demand anyway).
                                    $rows.find("img.lazy").each(function() {
                                        var src = $(this).data("src");
                                        if (src) {
                                            $(this).attr("src", src).removeClass("lazy");
                                        }
                                    });

                                    if (typeof pgInitInjected === "function") {
                                        pgInitInjected($rows);
                                    }
                                }
                                applyFilter();
                                syncSelectAll();
                                return $rows;
                            }

                            // Member rows come as the server draws a product that is
                            // not in the group: their tick and place are those kept
                            // here. They stand after the last member drawn; in Chosen
                            // all stand in their order.
                            function addMemberRows($rows) {
                                $rows.each(function() {
                                    var entry = members.get(rowKey(this));
                                    $(this).find("input[name=\"products[]\"]").prop("checked", entry.chosen);
                                    orderBox(this).value = entry.place;
                                });
                                var $last = $tbody.children("tr").filter(function() {
                                    var entry = members.get(rowKey(this));
                                    return !!entry && (entry.opened !== null);
                                }).last();
                                if ($last.length) {
                                    $last.after($rows);
                                } else {
                                    $tbody.prepend($rows);
                                }
                                if (view === "chosen") {
                                    $tbody.prepend(rankedRows());
                                }
                            }

                            // Asks the rows of up to 100 members. One the server has no
                            // row for was deleted or binned since: it is not asked again.
                            function fetchMembers(entries, done, failed) {
                                $.ajax({
                                    url: "api.php",
                                    type: "POST",
                                    contentType: "application/json",
                                    dataType: "json",
                                    data: JSON.stringify({
                                        action: "get_unselected_products",
                                        product_group_id: ' . (int) $form['product_group_id'] . ',
                                        member_ids: entries.map(function(entry) { return entry.id; })
                                    }),
                                    success: function(response) {
                                        if (!(response && response.status === "success")) {
                                            failed(response && response.message);
                                            return;
                                        }
                                        entries.forEach(function(entry) { entry.drawn = true; });
                                        done(appendRows(response.rows, true));
                                    },
                                    error: function() { failed(); }
                                });
                            }

                            // Typing filters the rows in the table at once; the picker\'s
                            // product kind is searched after a pause (its folded match:
                            // "isik" finds "Işık", and the codes), the rows of the products
                            // found that the table lacks are asked for by id, and a stale
                            // answer is dropped.
                            var searchTimer = null;
                            var searchSeq = 0;
                            function serverSearch() {
                                var seq = ++searchSeq;
                                var q = query;
                                if (q.length < 2) {
                                    return;
                                }
                                $status.text(words.searching);
                                function searchDone() {
                                    if (seq === searchSeq) {
                                        applyFilter();
                                    }
                                }
                                $.ajax({
                                    url: "picker.php",
                                    type: "GET",
                                    dataType: "json",
                                    data: {
                                        kind: "product",
                                        request: "search",
                                        q: q,
                                        per_page: 100
                                    },
                                    success: function(found) {
                                        if (seq !== searchSeq) {
                                            return;
                                        }
                                        foundFor = q;
                                        foundIds = {};
                                        var foundMembers = {};
                                        var ids = $.map((found && found.items) || [], function(item) {
                                            var id = String(item.id);
                                            foundIds[id] = true;
                                            var entry = members && members.get("product_" + id);
                                            if (entry && !entry.drawn) {
                                                foundMembers[id] = true;
                                                return null;
                                            }
                                            return productBoxes().filter("[value=\"" + id + "\"]").length ? null : id;
                                        });
                                        if (members) {
                                            var found100 = members.waiting(function(entry) { return !!foundMembers[entry.id]; });
                                            waitingMembers().forEach(function(entry) {
                                                if ((found100.length < 100) && !foundMembers[entry.id]) {
                                                    found100.push(entry);
                                                }
                                            });
                                            if (found100.length) {
                                                fetchMembers(found100, searchDone, searchDone);
                                            }
                                        }
                                        if (!ids.length) {
                                            applyFilter();
                                            return;
                                        }
                                        $.ajax({
                                            url: "api.php",
                                            type: "POST",
                                            contentType: "application/json",
                                            dataType: "json",
                                            data: JSON.stringify({
                                                action: "get_unselected_products",
                                                product_group_id: ' . (int) $form['product_group_id'] . ',
                                                ids: ids
                                            }),
                                            success: function(response) {
                                                if ((seq !== searchSeq) || !(response && response.status === "success")) {
                                                    searchDone();
                                                    return;
                                                }
                                                appendRows(response.rows);
                                            },
                                            error: searchDone
                                        });
                                    },
                                    error: searchDone
                                });
                            }
                            $search.on("input", function() {
                                query = $.trim(this.value);
                                applyFilter();
                                syncSelectAll();
                                clearTimeout(searchTimer);
                                searchTimer = setTimeout(serverSearch, 300);
                            });
                            // Enter searches at once and never submits the form; Escape
                            // empties the search.
                            $search.on("keydown", function(event) {
                                if (event.key === "Enter") {
                                    event.preventDefault();
                                    clearTimeout(searchTimer);
                                    serverSearch();
                                } else if ((event.key === "Escape") && this.value) {
                                    event.preventDefault();
                                    event.stopPropagation();
                                    $(this).val("").trigger("input");
                                }
                            });

                            syncSelectAll();
                            if (members) {
                                syncFoot();
                            }

                            // Load More of This Group: the next members by place.
                            $card.on("click", "[data-pg-group-members-more]", function() {
                                var $btn = $(this);
                                var next = waitingMembers().slice(0, 100);
                                if ($btn.prop("disabled") || !next.length) {
                                    return;
                                }
                                $btn.prop("disabled", true).find("i").removeClass("bi-arrow-down-circle").addClass("bi-hourglass-split");
                                fetchMembers(next, function($rows) {
                                    loadMoreRestore($btn);
                                    var $first = $rows.find("input.check").first();
                                    ($first.is(":visible") ? $first : $("#select_all")).trigger("focus");
                                }, function(message) {
                                    loadMoreRestore($btn);
                                    if (typeof window.pgToast === "function") {
                                        window.pgToast({ variant: "danger", message: message || ' . json_encode(lang('Query failed.')) . ' });
                                    }
                                });
                            });

                            // What was changed goes in one field, for the rows and the
                            // members without one alike; the rows\' own fields stay out
                            // of the post.
                            if (members) {
                                var form = $card.closest("form")[0];
                                var writeChanges = function() {
                                    readRows();
                                    form.elements.member_changes.value = JSON.stringify(members.changes());
                                };
                                form.addEventListener("submit", writeChanges);
                                form.addEventListener("formdata", function(event) {
                                    writeChanges();
                                    event.formData.set("member_changes", form.elements.member_changes.value);
                                    Array.from(event.formData.keys()).forEach(function(name) {
                                        if ((name === "products[]") || /^sort_order_product_[0-9]+$/.test(name)) {
                                            event.formData.delete(name);
                                        }
                                    });
                                });
                            }

                            var loadMoreBusy = false;

                            // The button is enabled again or hidden on every answer: a batch
                            // can come back empty when products were binned, deleted or added
                            // to the group elsewhere since the screen opened.
                            function loadMoreRestore($btn) {
                                $btn.prop("disabled", false).find("i").removeClass("bi-hourglass-split").addClass("bi-arrow-down-circle");
                            }

                            $("#btn_load_more_products").on("click", function() {
                                if (loadMoreBusy) return;
                                loadMoreBusy = true;
                                var $btn = $(this);
                                $btn.prop("disabled", true).find("i").removeClass("bi-arrow-down-circle").addClass("bi-hourglass-split");

                                // A network failure, an expired session (the sign-in page is
                                // not JSON) and refused commerce access all end here.
                                function loadMoreFailed(message) {
                                    loadMoreBusy = false;
                                    loadMoreRestore($btn);
                                    if (typeof window.pgToast === "function") {
                                        window.pgToast({ variant: "danger", message: message || ' . json_encode(lang('Query failed.')) . ' });
                                    }
                                }

                                $.ajax({
                                    url: "api.php",
                                    type: "POST",
                                    contentType: "application/json",
                                    dataType: "json",
                                    data: JSON.stringify({
                                        action: "get_unselected_products",
                                        product_group_id: ' . (int) $form['product_group_id'] . ',
                                        offset: loadedOffset
                                    }),
                                    success: function(response) {
                                        if (!(response && response.status === "success")) {
                                            loadMoreFailed(response && response.message);
                                            return;
                                        }

                                        var $rows = appendRows(response.rows);

                                        loadedOffset += parseInt(response.loaded, 10) || 0;
                                        loadMoreBusy = false;
                                        if (!response.has_more) {
                                            productsLeft = false;
                                            syncFoot();
                                        } else {
                                            loadMoreRestore($btn);
                                        }

                                        // Focus goes to the first row the batch brought; when none came
                                        // and the strip holding the button is gone, to Select All.
                                        var $first = $rows.find("input.check").first();
                                        if ($first.length && $first.is(":visible")) {
                                            $first.trigger("focus");
                                        } else if (!response.has_more) {
                                            $("#select_all").trigger("focus");
                                        }
                                    },
                                    error: function() {
                                        loadMoreFailed();
                                    }
                                });
                            });
                        })();
                        </script>';
}

/**
 * The text a group's catalog address is made from: the address name typed,
 * else the short description, else the name. prepare_catalog_item_address_name()
 * then makes it an address.
 *
 * @param array $post
 * @return string
 */
function pg_product_group_form_address_source($post)
{
    foreach (array('address_name', 'short_description', 'name') as $field) {
        $value = (isset($post[$field]) && is_scalar($post[$field])) ? (string) $post[$field] : '';

        if (($value !== '') || ($field === 'name')) {
            return $value;
        }
    }

    return '';
}

/**
 * Whether a group may be saved under the parent its form posts. The list on
 * the screen leaves the group and its sub-groups out, but it was drawn when
 * the screen opened: a group moved under this one meanwhile would close the
 * tree into a ring, and both would drop out of the catalogue. The parent must
 * be a live group (or the one it already has) outside the group's own
 * subtree; 0 is the root's own "no parent". Pure.
 *
 * @param array $map               live groups, id => row with parent_id (pg_catalog_group_map())
 * @param int   $group_id          the group being saved
 * @param mixed $parent_id         the posted parent
 * @param int   $current_parent_id the parent stored now
 * @return bool
 */
function pg_product_group_form_parent_ok($map, $group_id, $parent_id, $current_parent_id)
{
    if (!is_scalar($parent_id)) {
        return false;
    }

    $parent_id = (int) $parent_id;

    if ($parent_id === 0) {
        return true;
    }

    if (!isset($map[$parent_id]) && ($parent_id !== (int) $current_parent_id)) {
        return false;
    }

    return !pg_catalog_group_is_within($map, $parent_id, (int) $group_id);
}

/**
 * Splits the picked images into the cover (stored in image_name) and the
 * rest (product_groups_images_xref), in the order picked.
 *
 * @param array $images  pg_pb_selected_images()
 * @return array  array(cover, rest); cover '' when none was picked
 */
function pg_product_group_form_images($images)
{
    $images = array_values($images);

    if (!$images) {
        return array('', array());
    }

    return array((string) $images[0], array_slice($images, 1));
}

/**
 * The search results pages that search catalog items and whose product
 * group tree holds the group, or its parent: their tag clouds are cleared
 * and rebuilt around a change.
 *
 * @param mixed $product_group_id
 * @param mixed $parent_id  null when only the group itself is asked
 * @return array  'current' and 'parent' lists of page_id, product_group_id
 */
function pg_product_group_form_search_results_pages($product_group_id, $parent_id = null)
{
    $pages = array('current' => array(), 'parent' => array());

    // get data from all search result pages that have "search products" enabled
    $query = "SELECT page_id, product_group_id FROM search_results_pages WHERE search_catalog_items = '1'";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
    $search_results_pages = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $search_results_pages[] = $row;
    }

    // A page is listed once for each group of its tree that matches.
    foreach ($search_results_pages as $search_results_page) {
        foreach (get_product_groups_in_product_group_tree($search_results_page['product_group_id']) as $product_group) {
            if ($product_group['id'] == $product_group_id) {
                $pages['current'][] = $search_results_page;

            } elseif (($parent_id !== null) && ($product_group['id'] == $parent_id)) {
                $pages['parent'][] = $search_results_page;
            }
        }
    }

    return $pages;
}

/**
 * The product ids to link from the posted products[] values: each once, in
 * the order posted, without values that are no product id.
 * products_groups_xref has no unique key, so a doubled value would link the
 * product twice.
 *
 * @param array $posted
 * @return int[]
 */
function pg_product_group_form_link_ids($posted)
{
    $ids = array();
    foreach ($posted as $value) {
        if (!is_scalar($value) || !ctype_digit((string) $value)) {
            continue;
        }
        $id = (int) $value;
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }
    return array_values($ids);
}

/**
 * Splits the group's stored member rows into those the save rewrites and
 * those it leaves alone.
 *
 * Edit posts the ids of the members it listed when it was opened. Only their
 * rows are written (pg_product_group_form_member_changes());
 * a product linked to the group after the screen was opened (Create or Edit
 * Product, Catalog Manager, API) is not on the form and keeps its row. A
 * form posted without the list rewrites every row, as before.
 *
 * @param mixed $listed      Comma-separated ids from listed_product_ids,
 *                           null when the field was not posted
 * @param array $stored_ids  Products linked to the group now
 * @return array             'delete' => int[], 'keep' => int[]
 */
function pg_product_group_form_member_rows($listed, $stored_ids)
{
    $stored = pg_product_group_form_link_ids(array_map('strval', array_filter((array) $stored_ids, 'is_scalar')));

    if ($listed === null) {
        return array('delete' => $stored, 'keep' => array());
    }

    $listed_ids = is_string($listed) ? pg_product_group_form_link_ids(explode(',', $listed)) : array();

    $listed_ids = array_flip($listed_ids);
    $rows = array('delete' => array(), 'keep' => array());
    foreach ($stored as $id) {
        $rows[isset($listed_ids[$id]) ? 'delete' : 'keep'][] = $id;
    }
    return $rows;
}

/**
 * Splits the listed member rows into those the save takes out and those
 * that stay. A row that stays is updated in place: it also holds the
 * product's featured mark, featured order and New on Date in this group.
 * Pure.
 *
 * @param int[] $listed_ids  'delete' of pg_product_group_form_member_rows()
 * @param mixed $ticked      The posted products field
 * @return array  'remove' => int[], 'stay' => int[]
 */
function pg_product_group_form_member_changes($listed_ids, $ticked)
{
    $ticked_ids = is_array($ticked) ? array_map('intval', pg_product_group_form_link_ids($ticked)) : array();
    $listed_ids = array_map('intval', (array) $listed_ids);

    return array(
        'remove' => array_values(array_diff($listed_ids, $ticked_ids)),
        'stay' => array_values(array_intersect($listed_ids, $ticked_ids)),
    );
}

/**
 * The group's members once an Edit save is written: the rows the save
 * leaves alone, the rows it would delete but keeps because the product is
 * in the Recycle Bin, and the ticked products. Pure; follows
 * pg_product_group_form_member_rows() and
 * pg_product_group_form_link_products().
 *
 * @param array $stored_ids    Products linked to the group now
 * @param mixed $listed        listed_product_ids as posted, null when not posted
 * @param mixed $ticked        The posted products field
 * @param array $recycled_ids  Products in the Recycle Bin (empty when the bin is off)
 * @return int[]  Sorted product ids
 */
function pg_product_group_form_members_after($stored_ids, $listed, $ticked, $recycled_ids)
{
    $rows = pg_product_group_form_member_rows($listed, $stored_ids);
    $recycled = array_map('intval', (array) $recycled_ids);
    $after = $rows['keep'];

    foreach ($rows['delete'] as $id) {
        if (in_array((int) $id, $recycled, true)) {
            $after[] = (int) $id;
        }
    }

    if (!empty($ticked) && is_array($ticked)) {
        foreach (pg_product_group_form_link_ids($ticked) as $id) {
            $after[] = (int) $id;
        }
    }

    $after = array_values(array_unique(array_map('intval', $after)));
    sort($after);

    return $after;
}

/**
 * The attribute ids a posted group form stores as the set's attributes
 * (the attributes field the form posts as JSON); none when not posted.
 *
 * @param mixed $posted
 * @return int[]
 */
function pg_product_group_form_posted_attribute_ids($posted)
{
    if (!is_string($posted) || ($posted === '')) {
        return array();
    }

    $ids = array();

    foreach ((array) json_decode($posted, true) as $attribute) {
        if (is_array($attribute) && isset($attribute['id']) && is_scalar($attribute['id']) && ((int) $attribute['id'] > 0)) {
            $ids[] = (int) $attribute['id'];
        }
    }

    return array_values(array_unique($ids));
}

/**
 * Why a group save may not make or keep the group a variant set, '' when it
 * may: after the save its members are held against each other and against
 * the set's attributes (pg_variant_set_switch_problems()), but only when the
 * group turns into a set in this save, its members change or its set
 * attributes change. Reads the members' stored options; writes nothing.
 *
 * @param string     $type_before        display_type stored before the save ('' for a new group)
 * @param string     $type_after         display_type after the save
 * @param array      $ids_before         Member product ids before the save
 * @param array      $ids_after          Member product ids after the save
 * @param array      $set_attributes     The set's attribute ids after the save
 * @param array|null $attributes_before  The set's attribute ids stored before the save (null: not compared)
 * @param callable   $read               db_items
 * @param callable   $value              db_value
 * @return string  Plain text
 */
function pg_product_group_form_variant_set_refusal($type_before, $type_after, $ids_before, $ids_after, $set_attributes, $attributes_before = null, $read = 'db_items', $value = 'db_value')
{
    if (!pg_variant_set_switch_checked($type_before, $type_after, $ids_before, $ids_after, $attributes_before, $set_attributes)) {
        return '';
    }

    $options = pg_variant_set_product_options($ids_after, $read);
    $members = array();

    foreach (array_map('intval', $ids_after) as $product_id) {
        $members[$product_id] = isset($options[$product_id]) ? $options[$product_id] : array();
    }

    $problems = pg_variant_set_switch_problems($set_attributes, $members);

    if (!$problems) {
        $refusal = ((string) $type_before !== 'select') ? pg_product_attribute_several_switch_refusal($members, $read) : '';

        return ($refusal !== '') ? lang('This product group cannot be a variant set while its products do not fit together.') . ' ' . $refusal : '';
    }

    // A set that stays a set says its attributes changed; the members named
    // are the switch's.
    $lead = (((string) $type_before === 'select') && ($attributes_before !== null) && pg_variant_set_attributes_changed($attributes_before, $set_attributes))
        ? lang('The attributes of this variant set cannot change while its products do not fit them.')
        : '';

    return pg_variant_set_switch_sentence($problems, $value, $lead);
}

/**
 * The posted value of a sort order box as the number stored: an empty box
 * is 0, and false when the value is no whole number from 0 to 65535. The
 * sort_order columns are smallint unsigned, so a negative or decimal value
 * would otherwise be stored as 0 without a word.
 *
 * @param mixed $value
 * @return int|false
 */
function pg_product_group_form_sort_order($value)
{
    if (($value !== null) && !is_scalar($value)) {
        return false;
    }

    $value = pg_featured_sort_order_value((string) $value);

    return ($value === '') ? 0 : $value;
}

/**
 * What a posted create or edit form has wrong before it is saved, as
 * field name => 'required', 'too_long' or 'sort_order'. The name is
 * required once trimmed; the name and the short description are refused
 * past the column length instead of being cut. The sort order boxes checked
 * are those of the ticked products and of the child groups.
 *
 * @param array $post
 * @return array
 */
function pg_product_group_form_post_problems($post)
{
    $problems = array();

    $name = is_scalar($post['name'] ?? null) ? trim((string) $post['name']) : '';

    if ($name === '') {
        $problems['name'] = 'required';
    } elseif (pg_name_too_long($name)) {
        $problems['name'] = 'too_long';
    }

    if (is_scalar($post['short_description'] ?? null) && pg_name_too_long((string) $post['short_description'])) {
        $problems['short_description'] = 'too_long';
    }

    $fields = array();

    if (!empty($post['products']) && is_array($post['products'])) {
        foreach (pg_product_group_form_link_ids($post['products']) as $product_id) {
            $fields[] = 'sort_order_product_' . $product_id;
        }
    }

    foreach (array_keys($post) as $key) {
        if (preg_match('/^sort_order_product_group_[0-9]+$/', (string) $key)) {
            $fields[] = (string) $key;
        }
    }

    foreach ($fields as $field) {
        if (array_key_exists($field, $post) && (pg_product_group_form_sort_order($post[$field]) === false)) {
            $problems[$field] = 'sort_order';
        }
    }

    return $problems;
}

/**
 * Marks the problems of pg_product_group_form_post_problems() on the form;
 * the sort order message is given once, however many boxes are wrong.
 *
 * @param liveform $liveform
 * @param array    $problems
 * @param string   $required_message  The screen's own "name is required"
 * @return bool    Whether anything was marked
 */
function pg_product_group_form_mark_problems($liveform, $problems, $required_message)
{
    $sort_order_marked = false;

    foreach ($problems as $field => $problem) {
        if ($problem === 'required') {
            $liveform->mark_error($field, $required_message);
        } elseif ($problem === 'too_long') {
            $liveform->mark_error($field, ($field === 'name')
                ? lang(array('string' => 'The name can be at most {var:1} characters long.', 'vars' => array(pg_name_max_length())))
                : lang(array('string' => 'The short description can be at most {var:1} characters long.', 'vars' => array(pg_name_max_length()))));
        } else {
            $liveform->mark_error($field, $sort_order_marked ? '' : lang('Please enter a whole number from 0 to 65535 as the sort order.'));
            $sort_order_marked = true;
        }
    }

    return !empty($problems);
}

/**
 * What a save does to the group's status: 'enabled' or 'disabled' when the
 * Enabled switch differs from the stored flag, '' when it is as stored. The
 * switch posts '1' when on and nothing when off. Pure.
 *
 * @param mixed $posted  The posted enabled value, null when not posted
 * @param mixed $stored  product_groups.enabled as read
 * @return string
 */
function pg_product_group_form_status_change($posted, $stored)
{
    $on = is_scalar($posted) && ((string) $posted !== '') && ((string) $posted !== '0');

    if ($on === ((int) $stored === 1)) {
        return '';
    }

    return $on ? 'enabled' : 'disabled';
}

/**
 * Links the ticked products to the group with their sort orders.
 *
 * @param mixed $product_group_id
 * @param array $post
 * @param array $kept_product_ids  Products whose link was left in place
 *                                 (edit: products in the Recycle Bin and
 *                                 products the form did not list)
 */
function pg_product_group_form_link_products($product_group_id, $post, $kept_product_ids = array())
{
    if (empty($post['products']) || !is_array($post['products'])) {
        return;
    }

    $kept = array_flip(array_map('intval', $kept_product_ids));

    foreach (pg_product_group_form_link_ids($post['products']) as $product_id) {
        // A form opened before the product went to the bin still posts it;
        // its row is the one kept.
        if (isset($kept[$product_id])) {
            continue;
        }

        $query = "INSERT INTO products_groups_xref (product, product_group, sort_order) VALUES (?, ?, ?)";
        db_q($query, array((string) $product_id, (string) $product_group_id, (string) (int) pg_product_group_form_sort_order($post['sort_order_product_' . $product_id] ?? ''))) or output_error('Query failed');
    }
}

/**
 * The post a refused save stored (add_fields_to_session()), field => value;
 * empty when the form is drawn fresh, and on Edit when the copy belongs to
 * another group.
 *
 * @param liveform $liveform
 * @param int|null $group_id  Edit: the group drawn; null on Create
 * @return array
 */
function pg_product_group_form_posted($liveform, $group_id = null)
{
    if ($liveform->prefill()) {
        return array();
    }

    $posted = array();

    foreach (($_SESSION['software']['liveforms'][$liveform->form][$liveform->index] ?? array()) as $field => $entry) {
        if (is_array($entry) && array_key_exists('value', $entry)) {
            $posted[$field] = $entry['value'];
        }
    }

    if (($group_id !== null) && ((string) ($posted['id'] ?? '') !== (string) $group_id)) {
        return array();
    }

    return $posted;
}

/**
 * The values the cards and the status card draw after a refused save: each
 * field the form posts as typed. A field missing from the post was sent
 * empty (the Enabled switch: off). Pure.
 *
 * @param array $values  The stored values
 * @param array $posted  pg_product_group_form_posted()
 * @return array
 */
function pg_product_group_form_redraw_values($values, $posted)
{
    if (!$posted) {
        return $values;
    }

    $fields = array('name', 'short_description', 'full_description', 'details', 'code', 'keywords', 'display_type',
        'address_name', 'title', 'meta_description', 'meta_keywords', 'parent_id');

    foreach ($fields as $field) {
        // A group at the top posts no display type (its fieldset is
        // disabled): the stored one stays.
        if (($field === 'display_type') && empty($posted[$field])) {
            continue;
        }
        $values[$field] = (isset($posted[$field]) && is_scalar($posted[$field])) ? (string) $posted[$field] : '';
    }

    $values['enabled'] = (isset($posted['enabled']) && ((string) $posted['enabled'] === '1')) ? '1' : '0';

    return $values;
}

/**
 * What the products card draws after a refused save: the ticked product ids
 * and the order box of each row as posted; null when nothing was stored.
 * Pure.
 *
 * @param array $posted  pg_product_group_form_posted()
 * @return array|null  'ticked' => int[], 'orders' => array('product_7' => '2', ...)
 */
function pg_product_group_form_redraw_members($posted)
{
    if (!$posted) {
        return null;
    }

    $orders = array();

    foreach ($posted as $field => $value) {
        if (is_scalar($value) && preg_match('/^sort_order_(product(?:_group)?_[0-9]+)$/', (string) $field, $match)) {
            $orders[$match[1]] = (string) $value;
        }
    }

    return array(
        'ticked' => pg_product_group_form_link_ids(isset($posted['products']) && is_array($posted['products']) ? $posted['products'] : array()),
        'orders' => $orders,
    );
}

/**
 * A row of the products card with the order it was posted with
 * (pg_product_group_form_redraw_members()). Pure.
 *
 * @param array $item     'id', 'type', 'sort_order'
 * @param array $members  pg_product_group_form_redraw_members()
 * @return array
 */
function pg_product_group_form_redraw_item($item, $members)
{
    $key = $item['type'] . '_' . (int) $item['id'];

    if (isset($members['orders'][$key])) {
        $item['sort_order'] = $members['orders'][$key];
    }

    return $item;
}

/**
 * What is stored for the fields Edit Product Group posts, each as the form
 * holds it: the texts as the editor is given them, the pictures cover first,
 * the attributes in their order and the place of every member and child
 * group. The screen opens with it (pg_product_group_form_opened_values()) and
 * a save reads it again (pg_product_group_form_keep_unmoved()).
 *
 * @param int $product_group_id
 * @return array
 */
function pg_product_group_form_stored($product_group_id)
{
    $id = (int) $product_group_id;

    $stored = (array) db_item(
        "SELECT name, short_description, full_description, details, code, keywords, display_type, address_name,
            title, meta_description, meta_keywords, enabled, parent_id, image_name, attributes AS enable_attributes
        FROM product_groups
        WHERE id = '" . $id . "'");

    foreach (array('full_description', 'details') as $field) {
        $stored[$field] = prepare_rich_text_editor_content_for_output((string) ($stored[$field] ?? ''));
    }

    $stored['selected_images'] = array_values(array_filter(array_merge(
        array((string) ($stored['image_name'] ?? '')),
        (array) db_values("SELECT file_name FROM product_groups_images_xref WHERE product_group = '" . $id . "'")), 'strlen'));
    unset($stored['image_name']);

    $stored['attributes'] = (array) db_items(
        "SELECT attribute_id AS id, default_option_id
        FROM product_groups_attributes_xref
        WHERE product_group_id = '" . $id . "'
        ORDER BY sort_order");

    $stored['members'] = array();
    $stored['orders'] = array();

    foreach ((array) db_items("SELECT product, sort_order FROM products_groups_xref WHERE product_group = '" . $id . "'") as $row) {
        $stored['members'][] = (int) $row['product'];
        $stored['orders']['product_' . (int) $row['product']] = (int) $row['sort_order'];
    }

    foreach ((array) db_items("SELECT id, sort_order FROM product_groups WHERE parent_id = '" . $id . "'") as $row) {
        $stored['orders']['product_group_' . (int) $row['id']] = (int) $row['sort_order'];
    }

    return $stored;
}

/**
 * The fields of Edit Product Group a save compares with what the screen
 * opened with. The members, their places and the attributes have rules of
 * their own in pg_product_group_form_keep_unmoved().
 *
 * @return array
 */
function pg_product_group_form_opened_fields()
{
    return array('name', 'short_description', 'full_description', 'details', 'code', 'keywords', 'display_type',
        'address_name', 'title', 'meta_description', 'meta_keywords', 'enabled', 'parent_id', 'selected_images', 'enable_attributes');
}

/**
 * A rich text without what the editor writes anew in a text nobody touched:
 * the space between tags, the order of the attributes, the slash of an empty
 * tag, the table body, entities of plain characters and the paragraph round a
 * text without tags. Only for comparing two texts, never to be stored. Pure.
 *
 * @param string $html
 * @return string
 */
function pg_product_group_form_rich_text_plain($html)
{
    $html = trim((string) $html);

    if (($html !== '') && (strpos($html, '<') === false)) {
        $html = '<p>' . $html . '</p>';
    }

    // The entities that stand for markup stay, so "&lt;b&gt;" is not a tag.
    $html = (string) preg_replace_callback('/&(?!(?:lt|gt|amp|quot|#0*(?:34|38|60|62)|#x0*(?:22|26|3c|3e));)#?[a-z0-9]+;/i', function ($match) {
        return html_entity_decode($match[0], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }, $html);

    $html = (string) preg_replace('~</?tbody\b[^>]*>~i', '', $html);

    $html = (string) preg_replace_callback('~<([a-z][a-z0-9:-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>~i', function ($match) {
        preg_match_all('~([^\s=/"\']+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\']+))?~', $match[2], $found, PREG_SET_ORDER);
        $attributes = array();

        foreach ($found as $attribute) {
            $name = strtolower($attribute[1]);
            $value = trim($attribute[2] ?? '', '"\'');

            if ($name === 'style') {
                $value = rtrim((string) preg_replace('/\s*([:;])\s*/', '$1', trim($value)), ';');
            }

            $attributes[] = $name . '="' . $value . '"';
        }

        sort($attributes);

        return '<' . strtolower($match[1]) . ($attributes ? ' ' . implode(' ', $attributes) : '') . '>';
    }, $html);

    // A line break beside a tag is layout; a space there was typed.
    return trim((string) preg_replace(
        array('/>\s+</', '/>[^\S\n]*\n\s*/', '/\s*\n[^\S\n]*</', '/\s+/'),
        array('><', '>', '<', ' '),
        $html));
}

/**
 * A short fingerprint of a field's value, the same for a value nobody
 * touched and the one the browser posts for it: line breaks come back as
 * CRLF, the rich text editor lays out its text anew, the chip
 * boxes write their commas without a space and a switch that is off posts
 * nothing. '' for a value of the wrong kind, which matches none. Pure.
 *
 * @param string $field
 * @param mixed  $value
 * @return string
 */
function pg_product_group_form_value_digest($field, $value)
{
    if ($field === 'selected_images') {
        $images = array();

        foreach (is_array($value) ? $value : array() as $image) {
            if (is_scalar($image) && (trim((string) $image) !== '')) {
                $images[] = trim((string) $image);
            }
        }

        $value = implode("\n", $images);
    } elseif ($field === 'attributes') {
        // The form posts the list as JSON, in the order it is shown.
        $rows = is_string($value) ? json_decode($value, true) : $value;
        $pairs = array();

        foreach (is_array($rows) ? $rows : array() as $row) {
            if (is_array($row) && isset($row['id']) && is_scalar($row['id'])) {
                $default = $row['default_option_id'] ?? 0;
                $pairs[] = (int) $row['id'] . ':' . (is_scalar($default) ? (int) $default : 0);
            }
        }

        $value = implode(',', $pairs);
    } elseif (($value !== null) && !is_scalar($value)) {
        return '';
    } elseif (in_array($field, array('enabled', 'enable_attributes', 'parent_id'), true)) {
        $value = (string) (int) $value;
    } else {
        $value = trim(str_replace(array("\r\n", "\r"), "\n", (string) $value));

        if (in_array($field, array('full_description', 'details'), true)) {
            $value = pg_product_group_form_rich_text_plain($value);
        } elseif (in_array($field, array('keywords', 'meta_keywords'), true)) {
            $value = implode(',', array_filter(array_map('trim', explode(',', $value)), 'strlen'));
        }
    }

    return substr(md5((string) $value), 0, 12);
}

/**
 * The value of the form's opened_values field: a fingerprint of every field
 * and the place of every row, as the screen opened with them. One field
 * holds them all, because max_input_vars counts fields and a large group is
 * near its limit already. Pure.
 *
 * @param array $stored            pg_product_group_form_stored()
 * @param array $drawn_attributes  The attributes the form draws, in order:
 *                                 those of the members, stored ones or not
 * @return string JSON
 */
function pg_product_group_form_opened_values($stored, $drawn_attributes = array())
{
    $fields = array();

    foreach (pg_product_group_form_opened_fields() as $field) {
        $fields[$field] = pg_product_group_form_value_digest($field, $stored[$field] ?? null);
    }

    $fields['attributes'] = pg_product_group_form_value_digest('attributes', $drawn_attributes);
    $fields['attributes_stored'] = pg_product_group_form_value_digest('attributes', $stored['attributes'] ?? array());

    return (string) json_encode(array('fields' => $fields, 'orders' => (object) ($stored['orders'] ?? array())));
}

/**
 * The posted Edit Product Group form with everything nobody changed on the
 * screen set to what is stored now. The form posts all it was opened with,
 * so a save of a new description put a group moved meanwhile back under its
 * old parent.
 *
 * A field changed on the screen stays as posted. A product linked meanwhile
 * is ticked, one taken out meanwhile is not linked again, and a row nobody
 * moved keeps its stored place. The post carries what is stored now as its
 * opened values, so the form drawn after a refused save, and the save after
 * it, start from there. A form without opened_values is left alone. Pure.
 *
 * @param array $post
 * @param array $stored pg_product_group_form_stored()
 * @return array 'post' => the post to save, 'parent_moved' => whether the
 *               parent was changed on the screen and, to another one, meanwhile
 */
function pg_product_group_form_keep_unmoved($post, $stored)
{
    $opened = is_string($post['opened_values'] ?? null) ? json_decode($post['opened_values'], true) : null;

    if (!is_array($opened) || !is_array($opened['fields'] ?? null)) {
        return array('post' => $post, 'parent_moved' => false);
    }

    $was = $opened['fields'];
    $was_orders = is_array($opened['orders'] ?? null) ? $opened['orders'] : array();
    $parent_moved = false;

    foreach (pg_product_group_form_opened_fields() as $field) {
        // Not on the form when the site has no attributes.
        if (($field === 'enable_attributes') && (($post['enable_attributes_exists'] ?? '') !== 'true')) {
            continue;
        }

        $value = $stored[$field] ?? '';
        $posted_digest = pg_product_group_form_value_digest($field, $post[$field] ?? null);
        $stored_digest = pg_product_group_form_value_digest($field, $value);
        $opened_digest = $was[$field] ?? null;

        // The top group's disabled fieldset posts no display type.
        $unmoved = ($posted_digest === $opened_digest) || (($field === 'display_type') && !isset($post[$field]));

        if ($unmoved && ($posted_digest !== $stored_digest)) {
            $post[$field] = $value;
        } elseif (($field === 'parent_id') && !$unmoved && ($posted_digest !== $stored_digest) && ($opened_digest !== $stored_digest)) {
            $parent_moved = true;
        }

        $was[$field] = $stored_digest;
    }

    $attributes_now = pg_product_group_form_value_digest('attributes', $stored['attributes'] ?? array());

    // The form draws the attributes of the members, stored or not, so the
    // stored list is only a change when it is not the one stored at opening.
    if (($attributes_now !== ($was['attributes_stored'] ?? null))
        && (pg_product_group_form_value_digest('attributes', $post['attributes'] ?? '') === ($was['attributes'] ?? null))) {
        $post['attributes'] = (string) json_encode(array_values($stored['attributes'] ?? array()));
        $was['attributes'] = $attributes_now;
    }

    $was['attributes_stored'] = $attributes_now;

    $members = array_map('intval', $stored['members'] ?? array());
    $listed = is_string($post['listed_product_ids'] ?? null)
        ? pg_product_group_form_link_ids(explode(',', $post['listed_product_ids']))
        : $members;
    $ticked = is_array($post['products'] ?? null) ? pg_product_group_form_link_ids($post['products']) : array();
    $taken_out = array_diff($listed, $members);
    $linked = array_diff($members, $listed);

    $post['products'] = array_values(array_unique(array_map('strval', array_merge(array_diff($ticked, $taken_out), $linked))));

    // The screen drew a product linked meanwhile among those not in the
    // group, with no place.
    foreach ($linked as $product_id) {
        if (isset($stored['orders']['product_' . $product_id])) {
            $post['sort_order_product_' . $product_id] = (string) $stored['orders']['product_' . $product_id];
        }
    }

    foreach ($stored['orders'] ?? array() as $key => $order) {
        $box = 'sort_order_' . $key;

        if (isset($post[$box], $was_orders[$key]) && (pg_product_group_form_sort_order($post[$box]) === (int) $was_orders[$key])) {
            $post[$box] = (string) (int) $order;
        }
    }

    $post['opened_values'] = (string) json_encode(array('fields' => $was, 'orders' => (object) ($stored['orders'] ?? array())));

    return array('post' => $post, 'parent_moved' => $parent_moved);
}

/**
 * The attributes a form drawn again after a refused save shows: those posted,
 * in the posted order and with the posted defaults. Pure.
 *
 * @param array $attributes The attributes of the members, as the form draws them
 * @param array $posted     pg_product_group_form_posted()
 * @return array
 */
function pg_product_group_form_redraw_attributes($attributes, $posted)
{
    $rows = is_string($posted['attributes'] ?? null) ? json_decode($posted['attributes'], true) : null;

    if (!is_array($rows)) {
        return $attributes;
    }

    $by_id = array();

    foreach ($attributes as $attribute) {
        $by_id[(int) $attribute['id']] = $attribute;
    }

    $drawn = array();

    foreach ($rows as $row) {
        $id = (is_array($row) && isset($row['id']) && is_scalar($row['id'])) ? (int) $row['id'] : 0;

        if (isset($by_id[$id])) {
            $default = $row['default_option_id'] ?? 0;
            $by_id[$id]['default_option_id'] = is_scalar($default) ? (int) $default : 0;
            $drawn[$id] = $by_id[$id];
        }
    }

    return array_values($drawn);
}

/**
 * The attributes as the form posts them back untouched: a default option no
 * member has is not in its list, so the box falls to None. Pure.
 *
 * @param array $attributes The attributes the form draws
 * @return array of array('id' => int, 'default_option_id' => int)
 */
function pg_product_group_form_drawn_attributes($attributes)
{
    $drawn = array();

    foreach ($attributes as $attribute) {
        $options = array_map('intval', array_column((array) ($attribute['options'] ?? array()), 'id'));
        $default = (int) ($attribute['default_option_id'] ?? 0);
        $drawn[] = array('id' => (int) $attribute['id'], 'default_option_id' => in_array($default, $options, true) ? $default : 0);
    }

    return $drawn;
}
