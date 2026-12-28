<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The list of Duplicate Products (duplicate_products.php), read from the
 * server a batch at a time by the list table driver
 * (includes/fn/list_table.php): its views, columns, sorts, search and rows,
 * and the products a posted selection stands for.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_list.php');
// pg_commerce_list_amount_search() reads a searched amount with it.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');

/**
 * The views that narrow the list. The view is the Products screen's, kept in
 * its session; one this list does not know shows every product.
 *
 * @return array view => array('heading', 'subheading', 'where')
 */
function pg_duplicate_product_list_views()
{
    return array(
        'all_products' => array(
            'heading' => lang('All Products'),
            'subheading' => lang('Merchandise, downloads, donations, recurring fees, memberships, and simple payments.'),
            'where' => '',
        ),
        'all_product_actions' => array(
            'heading' => lang('Actions After an Order'),
            'subheading' => lang('Actions triggered by each product when it is ordered.'),
            'where' => '',
        ),
        'shippable_products' => array(
            'heading' => lang('Shippable Products'),
            'subheading' => lang('All products that can be shipped to a recipient.'),
            'where' => "products.shippable = '1'",
        ),
        'recurring_products' => array(
            'heading' => lang('Recurring Products'),
            'subheading' => lang('All products that require a recurring payment.'),
            'where' => "products.recurring = '1'",
        ),
        'donation_products' => array(
            'heading' => lang('Donation Products'),
            'subheading' => lang('All products that allow donors to enter their own amount and optionally set their donation schedule.'),
            'where' => "products.selection_type = 'donation'",
        ),
        'grant_access_products' => array(
            'heading' => lang('Grant Access Products'),
            'subheading' => lang('All products that grant access a private folder\'s pages and files.'),
            'where' => "products.grant_private_access = '1' AND (products.private_folder != '0' OR products.send_to_page != '0')",
        ),
        'membership_products' => array(
            'heading' => lang('Membership Products'),
            'subheading' => lang('All products that grant access to all member folders, and set or extend their membership days.'),
            'where' => "products.membership_renewal != '0'",
        ),
        'out_of_stock_products' => array(
            'heading' => lang('All Out of Stock Products'),
            'subheading' => lang('Products that are out of stock, including those sold out by customer orders.'),
            'where' => "products.out_of_stock = '1'",
        ),
    );
}

/**
 * The view asked for as a name; a value that is not a name is the full list.
 *
 * @param mixed $filter
 * @return string
 */
function pg_duplicate_product_list_filter($filter)
{
    return (is_string($filter) && preg_match('/^[a-z_]{1,40}$/', $filter)) ? $filter : 'all_products';
}

/**
 * The columns a view shows, in the order they are shown.
 *
 * @param string $filter        pg_duplicate_product_list_filter()
 * @param bool   $tax           whether the site charges tax
 * @param array  $custom_labels the custom product fields' labels, 1 to 4: a
 *                              field without one has no column
 * @return array column key => spec
 */
function pg_duplicate_product_list_columns($filter, $tax, array $custom_labels)
{
    $columns = array(
        'image' => array('heading' => lang('Image'), 'kind' => 'image'),
        'id' => array('heading' => lang('ID')),
        'short_description' => array('heading' => lang('Product Name')),
        'enabled' => array('heading' => lang('Enabled'), 'kind' => 'check'),
        'price' => array('heading' => ($filter === 'donation_products') ? lang('Default Amount (Price)') : lang('Price'), 'kind' => 'money'),
    );

    if ($filter !== 'out_of_stock_products') {
        $columns['inventory_quantity'] = array('heading' => lang('Inventory Quantity'), 'kind' => 'number');
    }

    if ($tax && ($filter !== 'all_product_actions')) {
        $columns['taxable'] = array('heading' => lang('Taxable'), 'kind' => 'check');
    }

    if ($filter !== 'all_product_actions') {
        $columns['product_form'] = array('heading' => lang('Product Form'));
    }

    if (in_array($filter, array('all_products', 'out_of_stock_products'), true)) {
        $columns['selection_type'] = array('heading' => lang('Selection Type'));
        $columns['default_quantity'] = array('heading' => lang('Default Quantity'), 'kind' => 'number');
        $columns['shippable'] = array('heading' => lang('Shippable'), 'kind' => 'check');

        foreach (array(1, 2, 3, 4) as $number) {
            if ((string) ($custom_labels[$number] ?? '') !== '') {
                $columns['custom_field_' . $number] = array('heading' => (string) $custom_labels[$number]);
            }
        }
    }

    if ($filter === 'shippable_products') {
        $columns['weight'] = array('heading' => lang('Weight'), 'kind' => 'number');
        $columns['pwp'] = array('heading' => lang('PWP'), 'kind' => 'number');
        $columns['swp'] = array('heading' => lang('SWP'), 'kind' => 'number');
        $columns['dim'] = array('heading' => lang('Dim'));
        $columns['cont_req'] = array('heading' => lang('Cont Req'), 'kind' => 'check');
        $columns['prep'] = array('heading' => lang('Prep'), 'kind' => 'number');
        $columns['free_ship'] = array('heading' => lang('Free Ship'), 'kind' => 'check');
        $columns['extra_ship'] = array('heading' => lang('Extra Ship'), 'kind' => 'money');
        $columns['allowed_zones'] = array('heading' => lang('Allowed Zones'));
        $columns['disallowed_zones'] = array('heading' => lang('Disallowed Zones'));
    }

    if (in_array($filter, array('all_products', 'donation_products', 'membership_products'), true)) {
        $columns['recurring_payment'] = array('heading' => lang('Recurring Payment'), 'kind' => 'check');
    }

    if (in_array($filter, array('recurring_products', 'donation_products'), true)) {
        $columns['start'] = array('heading' => lang('Start'));
        $columns['number_of_payments'] = array('heading' => lang('Number of Payments'));
        $columns['payment_period'] = array('heading' => lang('Payment Period'));
    }

    if ($filter === 'donation_products') {
        $columns['allow_to_schedule'] = array('heading' => lang('Allow to Schedule'), 'kind' => 'check');
    }

    if (in_array($filter, array('grant_access_products', 'membership_products', 'all_product_actions'), true)) {
        $columns['set_start_page'] = array('heading' => lang('Set Start Page'));
    }

    if (in_array($filter, array('grant_access_products', 'all_product_actions'), true)) {
        $columns['grant_private_access'] = array('heading' => lang('Grant Private Access'));
    }

    if (in_array($filter, array('membership_products', 'all_product_actions'), true)) {
        $columns['membership_renewal'] = array('heading' => lang('Membership Renewal'));
    }

    if ($filter === 'all_product_actions') {
        $columns['order_receipt_message'] = array('heading' => lang('Order Receipt Message'), 'kind' => 'check');
        $columns['order_receipt_bcc'] = array('heading' => lang('Order Receipt BCC'));
        $columns['email_page'] = array('heading' => lang('E-mail Page'));
        $columns['email_page_bcc'] = array('heading' => lang('E-mail Page BCC'));
        $columns['contact_group'] = array('heading' => lang('Contact Group'));
    }

    $columns['last_modified'] = array('heading' => lang('Last Modified'), 'kind' => 'date');

    if ($filter === 'out_of_stock_products') {
        $columns['out_of_stock_date'] = array('heading' => lang('Out of Stock Date'), 'kind' => 'date');
    }

    foreach (pg_duplicate_product_list_sort_sql() as $code => $sql) {
        if (isset($columns[$code])) {
            $columns[$code]['sort'] = $sql;
        }
    }

    return $columns;
}

/** The selection types as the list shows them. */
function pg_duplicate_product_list_selection_types()
{
    return array(
        'checkbox' => lang('Checkbox'),
        'quantity' => lang('Quantity'),
        'donation' => lang('Donation'),
        'autoselect' => lang('Auto-Select'),
    );
}

/**
 * What each column sorts by: the value its cell shows. The zones do not sort.
 *
 * @return array column key => SQL
 */
function pg_duplicate_product_list_sort_sql()
{
    return array(
        'id' => pg_commerce_list_text_sort_sql('products.name'),
        'short_description' => pg_commerce_list_text_sort_sql('products.short_description'),
        'enabled' => 'products.enabled',
        'price' => 'products.price',
        // Untracked stock shows a dash, and comes before 0.
        'inventory_quantity' => 'IF(products.inventory = 1, CAST(products.inventory_quantity AS SIGNED), -1)',
        'taxable' => 'products.taxable',
        'product_form' => pg_commerce_list_text_sort_sql('products.form_name'),
        'selection_type' => pg_list_label_order('products.selection_type', pg_duplicate_product_list_selection_types()),
        'default_quantity' => 'products.default_quantity',
        'shippable' => 'products.shippable',
        'custom_field_1' => pg_commerce_list_text_sort_sql('products.custom_field_1'),
        'custom_field_2' => pg_commerce_list_text_sort_sql('products.custom_field_2'),
        'custom_field_3' => pg_commerce_list_text_sort_sql('products.custom_field_3'),
        'custom_field_4' => pg_commerce_list_text_sort_sql('products.custom_field_4'),
        'weight' => 'products.weight',
        'pwp' => 'products.primary_weight_points',
        'swp' => 'products.secondary_weight_points',
        'dim' => 'products.length',
        'cont_req' => 'products.container_required',
        'prep' => 'products.preparation_time',
        'free_ship' => 'products.free_shipping',
        'extra_ship' => 'products.extra_shipping_cost',
        'recurring_payment' => 'COALESCE(products.recurring, 0)',
        'start' => 'COALESCE(products.start, 0)',
        'number_of_payments' => 'COALESCE(products.number_of_payments, 0)',
        // As text: an enum is ordered by its place in the list but compared
        // as a word, so the next batch would not start where this one ends.
        'payment_period' => 'CAST(products.payment_period AS CHAR)',
        'allow_to_schedule' => 'products.recurring_schedule_editable_by_customer',
        'set_start_page' => pg_commerce_list_text_sort_sql("IF(products.grant_private_access = 1, COALESCE(page.page_name, ''), '')"),
        'grant_private_access' => pg_commerce_list_text_sort_sql("IF(products.grant_private_access = 1, COALESCE(folder.folder_name, ''), '')"),
        'membership_renewal' => 'COALESCE(products.membership_renewal, 0)',
        'order_receipt_message' => "IF(products.order_receipt_message <> '', 1, 0)",
        'order_receipt_bcc' => pg_commerce_list_text_sort_sql('products.order_receipt_bcc_email_address'),
        'email_page' => pg_commerce_list_text_sort_sql("COALESCE(email_page.page_name, '')"),
        'email_page_bcc' => pg_commerce_list_text_sort_sql("COALESCE(products.email_bcc, '')"),
        'contact_group' => pg_commerce_list_text_sort_sql("COALESCE(contact_groups.name, '')"),
        'last_modified' => 'products.timestamp',
        'out_of_stock_date' => 'products.out_of_stock_timestamp',
    );
}

/**
 * The sort a view opens with.
 *
 * @param string $filter pg_duplicate_product_list_filter()
 * @return array array('sort', 'order')
 */
function pg_duplicate_product_list_sort_default($filter)
{
    return array('sort' => ($filter === 'out_of_stock_products') ? 'out_of_stock_date' : 'last_modified', 'order' => 'desc');
}

/**
 * What the search reads: the cells of the view's columns as they are shown,
 * hidden columns too.
 *
 * @param array $columns pg_duplicate_product_list_columns()
 * @param bool  $metric  pg_site_metric_units()
 * @return array pg_list_table_source()'s 'search'
 */
function pg_duplicate_product_list_search(array $columns, $metric)
{
    $sorts = pg_duplicate_product_list_sort_sql();
    // A measure without the zeros at its end, in the site's Units choice
    // (pg_measure_weight_text(), pg_measure_dimensions_text()).
    $measure = function ($column, $factor, $places) use ($metric) {
        return "TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM CAST(" . ($metric ? 'ROUND(' . $column . ' * ' . $factor . ', ' . $places . ')' : $column) . ' AS CHAR)))';
    };
    $days = function ($column) {
        return 'CONCAT(' . $column . ', IF(' . $column . " = 1, ' Day', ' Days'))";
    };
    $texts = array(
        'id' => 'products.name',
        'short_description' => 'products.short_description',
        'inventory_quantity' => "IF(products.inventory = 1, products.inventory_quantity, '-')",
        'product_form' => 'products.form_name',
        'default_quantity' => 'products.default_quantity',
        'custom_field_1' => 'products.custom_field_1',
        'custom_field_2' => 'products.custom_field_2',
        'custom_field_3' => 'products.custom_field_3',
        'custom_field_4' => 'products.custom_field_4',
        'weight' => 'IF(products.weight > 0, CONCAT(' . $measure('products.weight', '0.45359237', 4) . ", ' " . ($metric ? 'kg' : escape(str_replace('?', '', lang('lb')))) . "'), '')",
        'pwp' => 'products.primary_weight_points',
        'swp' => 'products.secondary_weight_points',
        'dim' => "IF(GREATEST(products.length, products.width, products.height) > 0, CONCAT_WS(' x ', " . implode(', ', array_map(function ($column) use ($measure, $metric) {
            return 'CONCAT(' . $measure('products.' . $column, '2.54', 3) . ", '" . ($metric ? '' : '″') . "')";
        }, array('length', 'width', 'height'))) . ($metric ? ", 'cm'" : '') . "), '')",
        'prep' => 'products.preparation_time',
        'start' => 'IF(' . $sorts['start'] . " = 0, 'Immediately', " . $days('products.start') . ')',
        'number_of_payments' => 'IF(' . $sorts['number_of_payments'] . " = 0, 'Unlimited', products.number_of_payments)",
        'payment_period' => 'products.payment_period',
        'set_start_page' => "IF(products.grant_private_access = 1, page.page_name, '')",
        'grant_private_access' => "IF(products.grant_private_access = 1, folder.folder_name, '')",
        'membership_renewal' => 'IF(' . $sorts['membership_renewal'] . " = 0, '', " . $days('products.membership_renewal') . ')',
        'order_receipt_bcc' => 'products.order_receipt_bcc_email_address',
        'email_page' => 'email_page.page_name',
        'email_page_bcc' => 'products.email_bcc',
        'contact_group' => 'contact_groups.name',
    );
    $texts = array_values(array_intersect_key($texts, $columns));
    $search = array_merge($texts, array(pg_commerce_list_amount_search('products.price'), 'user.user_username', pg_commerce_list_moment_search('products.timestamp')));
    $labels = array();
    $checked = array();

    if (isset($columns['extra_ship'])) {
        $search[] = pg_commerce_list_amount_search('products.extra_shipping_cost');
    }

    if (isset($columns['out_of_stock_date'])) {
        $search[] = pg_commerce_list_moment_search('products.out_of_stock_timestamp');
    }

    // Every zone is in one of the two cells of every product.
    if (isset($columns['allowed_zones'])) {
        $search[] = array('expr' => 'search_zone.name', 'in' => 'EXISTS (SELECT 1 FROM zones AS search_zone WHERE 1 = 1');
    }

    if (isset($columns['selection_type'])) {
        $labels[] = array('expr' => 'products.selection_type', 'labels' => pg_duplicate_product_list_selection_types());
    }

    foreach ($columns as $code => $column) {
        if (($column['kind'] ?? '') === 'check') {
            $checked[] = $sorts[$code] . ' = 1';
        }
    }

    $labels[] = array('expr' => 'IF(' . implode(' OR ', $checked) . ', 1, 0)', 'labels' => array('1' => lang('Yes')));

    return array('columns' => array_merge($search, pg_commerce_list_letter_i_search($texts)), 'labels' => $labels);
}

/**
 * The tables a row's names come from beside products. Every join finds one
 * row at most, so the driver reads each only where the SQL names it.
 *
 * @return array alias => LEFT JOIN
 */
function pg_duplicate_product_list_joins()
{
    return array(
        'user' => 'LEFT JOIN user ON products.user = user.user_id',
        'contact_groups' => 'LEFT JOIN contact_groups ON contact_groups.id = products.contact_group_id',
        'email_page' => 'LEFT JOIN page AS email_page ON email_page.page_id = products.email_page',
        'page' => 'LEFT JOIN page ON page.page_id = products.send_to_page',
        'folder' => 'LEFT JOIN folder ON folder.folder_id = products.private_folder',
    );
}

/** The SELECT list of a row. */
function pg_duplicate_product_list_select()
{
    return 'products.id, products.name, products.enabled, products.image_name, products.inventory, products.inventory_quantity,
        products.short_description, products.price, products.taxable, products.form_name,
        products.shippable, products.selection_type, products.default_quantity,
        products.custom_field_1, products.custom_field_2, products.custom_field_3, products.custom_field_4,
        products.weight, products.primary_weight_points, products.secondary_weight_points,
        products.length, products.width, products.height, products.container_required,
        products.preparation_time, products.free_shipping, products.extra_shipping_cost,
        products.recurring, products.start AS recurring_start, products.number_of_payments, products.payment_period,
        products.recurring_schedule_editable_by_customer, products.grant_private_access, products.membership_renewal,
        products.order_receipt_message, products.order_receipt_bcc_email_address, products.email_bcc,
        email_page.page_name AS email_page, contact_groups.name AS contact_group_name,
        page.page_name AS start_page, folder.folder_name AS private_folder,
        user.user_username AS user, products.out_of_stock_timestamp, products.timestamp';
}

/**
 * The rows of a batch.
 *
 * @param array $rows    records of pg_duplicate_product_list_source()'s read
 * @param array $columns pg_duplicate_product_list_columns()
 * @return array rows for the list table driver
 */
function pg_duplicate_product_list_rows(array $rows, array $columns)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

    $list_rows = array();
    $zones = array();

    if (isset($columns['allowed_zones'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
        $zones = pg_product_list_zones(array_column($rows, 'id'));
    }

    foreach (pg_product_rows_pictures_shown($rows) as $row) {
        $list_rows[] = pg_duplicate_product_list_row($row, $columns, $zones[(int) $row['id']] ?? array('allowed' => array(), 'disallowed' => array()));
    }

    return $list_rows;
}

/**
 * One row of the list.
 *
 * @param array $row           a record, its picture settled
 * @param array $columns       pg_duplicate_product_list_columns()
 * @param array $product_zones 'allowed', 'disallowed': zone names
 * @return array array('id', 'cells')
 */
function pg_duplicate_product_list_row(array $row, array $columns, array $product_zones)
{
    $selection_types = pg_duplicate_product_list_selection_types();
    $product_id = $row['id'];

    // An enabled product's name and short description are green, a
    // disabled one's red.
    $color_class = ($row['enabled'] == 1) ? 'fg-success' : 'fg-danger';

    // Untracked inventory shows a dash; a tracked one is green from
    // 10 up, amber below and red at 0.
    if ($row['inventory'] == 1) {
        $quantity = (int) $row['inventory_quantity'];
        $inventory_class = ($quantity == 0) ? 'fg-danger' : (($quantity >= 10) ? 'fg-success' : 'fg-warning');
        $inventory_cell = pg_list_cell((string) $quantity, 'align-middle h5 fw-bolder ' . $inventory_class, array('data-pg-sort-value' => $quantity));
    } else {
        $inventory_cell = pg_list_cell('<span title="' . h(lang('Inventory tracking is not active for this product/service')) . '">-</span>', 'align-middle h5 fw-bolder fg-success', array('data-pg-sort-value' => -1));
    }

    $cells = array(
        'image' => pg_list_cell(pg_product_image_cell_content('product-' . (int) $product_id, $row['image_name'], $row['name'], $row['short_description']), 'align-middle text-start'),
        'id' => pg_list_cell(h($row['name']), 'align-middle ' . $color_class),
        'short_description' => pg_list_cell(h($row['short_description']), 'align-middle ' . $color_class),
        'enabled' => pg_list_table_check_cell($row['enabled'] == 1),
        'price' => pg_list_cell(prepare_amount($row['price'] / 100), 'align-middle text-end', array('data-pg-sort-value' => (int) $row['price'])),
        'inventory_quantity' => $inventory_cell,
        'taxable' => pg_list_table_check_cell($row['taxable'] == 1),
        'product_form' => pg_list_cell(h($row['form_name'])),
        'selection_type' => pg_list_cell($selection_types[$row['selection_type'] ?? ''] ?? ''),
        'default_quantity' => pg_list_cell(h($row['default_quantity'] ?? '')),
        'shippable' => pg_list_table_check_cell(($row['shippable'] ?? '') == 1),
        'custom_field_1' => pg_list_cell(h($row['custom_field_1'] ?? '')),
        'custom_field_2' => pg_list_cell(h($row['custom_field_2'] ?? '')),
        'custom_field_3' => pg_list_cell(h($row['custom_field_3'] ?? '')),
        'custom_field_4' => pg_list_cell(h($row['custom_field_4'] ?? '')),
        'recurring_payment' => pg_list_table_check_cell(($row['recurring'] ?? '') == 1),
        'allow_to_schedule' => pg_list_table_check_cell(($row['recurring_schedule_editable_by_customer'] ?? '') == 1),
        // A start page and a private folder count only while the
        // product grants private access.
        'set_start_page' => pg_list_cell((($row['grant_private_access'] ?? '') == '1') ? h($row['start_page'] ?? '') : ''),
        'grant_private_access' => pg_list_cell((($row['grant_private_access'] ?? '') == '1') ? h($row['private_folder'] ?? '') : ''),
        'order_receipt_message' => pg_list_table_check_cell(($row['order_receipt_message'] ?? '') != ''),
        'order_receipt_bcc' => pg_list_cell(h($row['order_receipt_bcc_email_address'] ?? '')),
        'email_page' => pg_list_cell(h($row['email_page'] ?? '')),
        'email_page_bcc' => pg_list_cell(h($row['email_bcc'] ?? '')),
        'contact_group' => pg_list_cell(h($row['contact_group_name'] ?? '')),
        'last_modified' => pg_list_table_when_cell($row['timestamp'], (string) ($row['user'] ?? '')),
        'out_of_stock_date' => pg_list_cell(get_relative_time(array('timestamp' => $row['out_of_stock_timestamp'])), 'align-middle', array('data-pg-sort-value' => (int) $row['out_of_stock_timestamp'])),
    );

    if (isset($columns['start'])) {
        $recurring_start = (int) ($row['recurring_start'] ?? 0);
        $number_of_payments = (int) ($row['number_of_payments'] ?? 0);

        $cells['start'] = pg_list_cell(h(($recurring_start != 0) ? $recurring_start . (($recurring_start == 1) ? ' Day' : ' Days') : 'Immediately'), 'align-middle', array('data-pg-sort-value' => $recurring_start));
        $cells['number_of_payments'] = pg_list_cell(h(($number_of_payments != 0) ? (string) $number_of_payments : 'Unlimited'), 'align-middle text-center', array('data-pg-sort-value' => $number_of_payments));
        $cells['payment_period'] = pg_list_cell(h($row['payment_period'] ?? ''));
    }

    if (isset($columns['membership_renewal'])) {
        $membership_renewal = (int) ($row['membership_renewal'] ?? 0);

        $cells['membership_renewal'] = pg_list_cell(h(($membership_renewal != 0) ? $membership_renewal . (($membership_renewal == 1) ? ' Day' : ' Days') : ''), 'align-middle', array('data-pg-sort-value' => $membership_renewal));
    }

    if (isset($columns['weight'])) {
        // Weight and sizes in the site's Units choice.
        $dimensions = pg_measure_dimensions_text($row['length'], $row['width'], $row['height'], pg_site_metric_units());

        $cells['weight'] = pg_list_cell(h(pg_measure_weight_text($row['weight'], pg_site_metric_units())), 'align-middle text-center', array('data-pg-sort-value' => $row['weight']+0));
        $cells['pwp'] = pg_list_cell(h($row['primary_weight_points']), 'align-middle text-center');
        $cells['swp'] = pg_list_cell(h($row['secondary_weight_points']), 'align-middle text-center');
        $cells['dim'] = pg_list_cell($dimensions, 'align-middle', array('data-pg-sort-value' => $row['length']+0));
        $cells['cont_req'] = pg_list_table_check_cell((bool) $row['container_required']);
        $cells['prep'] = pg_list_cell(h($row['preparation_time']), 'align-middle text-center');
        $cells['free_ship'] = pg_list_table_check_cell($row['free_shipping'] == 1);
        $cells['extra_ship'] = pg_list_cell(pg_format_money($row['extra_shipping_cost'] / 100, BASE_CURRENCY_SYMBOL), 'align-middle text-end', array('data-pg-sort-value' => (int) $row['extra_shipping_cost']));
        $cells['allowed_zones'] = pg_list_cell(implode(',<br />', array_map('h', $product_zones['allowed'])));
        $cells['disallowed_zones'] = pg_list_cell(implode(',<br />', array_map('h', $product_zones['disallowed'])));
    }

    // What "Export this view to Excel" writes: the product's own
    // figures and moment; a word with no figure keeps its text.
    $cells = pg_list_cells_export($cells, array(
        'price' => array('money', (int) $row['price']),
        'inventory_quantity' => array('number', ($row['inventory'] == 1) ? (int) $row['inventory_quantity'] : false),
        'default_quantity' => array('number', $row['default_quantity'] ?? null),
        'pwp' => array('number', $row['primary_weight_points'] ?? null),
        'swp' => array('number', $row['secondary_weight_points'] ?? null),
        'prep' => array('number', $row['preparation_time'] ?? null),
        'extra_ship' => array('money', (int) ($row['extra_shipping_cost'] ?? 0)),
        'out_of_stock_date' => array('datetime', pg_list_export_time($row['out_of_stock_timestamp'] ?? null)),
    ));

    return array('id' => (int) $product_id, 'cells' => array_intersect_key($cells, $columns));
}

/**
 * The list as the driver's source, for the screen, the rows action, the
 * export and the copy alike. It is the screen's gate too: a manager or above,
 * or a user with the e-commerce right (validate_ecommerce_access()).
 *
 * @param mixed $user   the signed-in user
 * @param mixed $params the list's parameters: 'filter' (the view)
 * @return array|null pg_list_table_source(), or null when the user may not
 *                    open the list
 */
function pg_duplicate_product_list_source($user, $params)
{
    if (!pg_commerce_list_allowed($user)) {
        return null;
    }

    $filter = pg_duplicate_product_list_filter(is_array($params) ? ($params['filter'] ?? '') : '');
    $views = pg_duplicate_product_list_views();
    $columns = pg_duplicate_product_list_columns($filter, (ECOMMERCE_TAX == true), array(
        1 => ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL,
        2 => ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL,
        3 => ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL,
        4 => ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL,
    ));
    $state = pg_list_state('duplicate_products', pg_list_table_sort_columns(pg_list_table_columns($columns)), pg_duplicate_product_list_sort_default($filter));

    // A product in the Recycle Bin is not listed, as on the Products screen:
    // copying one would put a deleted product back on sale.
    $where = array_filter(array($views[$filter]['where'] ?? '', pg_catalog_bin_ready() ? "(products.recycled = '0')" : ''), 'strlen');

    return pg_list_table_source(array(
        'list' => 'duplicate_products',
        'records' => 'product',
        'columns' => $columns,
        'from' => 'products',
        'joins' => pg_duplicate_product_list_joins(),
        'where' => implode(' AND ', $where),
        'id' => 'products.id',
        'select' => pg_duplicate_product_list_select(),
        'search' => pg_duplicate_product_list_search($columns, pg_site_metric_units()),
        'levels' => $state['sorts'],
        'rows' => function ($records) use ($columns) {
            return pg_duplicate_product_list_rows($records, $columns);
        },
        'params_out' => array('filter' => $filter),
    ));
}

/**
 * The products a posted selection stands for. Picked one by one they are the
 * ids themselves, wherever the list has scrolled, searched or sorted since;
 * the whole list is its view and search, read again with the list's own
 * query, less the rows left out and the products made after it was counted.
 *
 * @param mixed $user      the signed-in user
 * @param mixed $selection the posted selection, JSON
 *                         (pg_list_table_selection_parse())
 * @return array|false|null product ids, lowest first (empty when nothing was
 *                          selected), false when the query failed, null when
 *                          the selection holds more than PG_LIST_SELECTION_MAX
 *                          products
 */
function pg_duplicate_product_list_selected_ids($user, $selection)
{
    $selection = pg_list_table_selection_parse(is_string($selection) ? json_decode($selection, true) : null, time());

    if (($selection === null) || !pg_commerce_list_allowed($user)) {
        return array();
    }

    if ($selection['mode'] === 'ids') {
        sort($selection['ids']);

        return $selection['ids'];
    }

    $selected = pg_list_table_selected_ids(pg_duplicate_product_list_source($user, $selection['params']), $selection);

    if ($selected === false) {
        return false;
    }

    return $selected['more'] ? null : $selected['ids'];
}
