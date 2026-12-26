<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The products list (view_products.php), shared by the screen, its export,
 * its bulk actions (edit_products.php) and the list table driver's rows
 * action (list_table_rows, includes/panel/lists.php).
 *
 * A view is one of the filter menu's choices: its condition, the columns it
 * shows (in order) and the columns it sorts by. The screen draws the
 * headings from the same column list the rows are built from, so a header
 * row and a body row cannot disagree about which cells there are. A
 * product in the Recycle Bin is on no view.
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

/**
 * Which of the two lists view_products.php draws: the products or the
 * variant sets. The mode in the address decides; else an address naming a
 * product view (the dashboard's "Add stock", the main menu's "All Products"
 * and "Out of stock") opens the products, since a view is the products
 * list's alone; else the mode kept in the session, the products by default.
 * Pure.
 *
 * @param mixed $get_mode     $_GET['mode'], null when absent
 * @param mixed $get_filter   $_GET['filter'], null when absent
 * @param mixed $session_mode the mode kept in the session, null when none
 * @return string 'products' or 'variant_sets'
 */
function pg_product_list_screen_mode($get_mode, $get_filter, $session_mode)
{
    if ($get_mode !== null) {
        return ($get_mode === 'variant_sets') ? 'variant_sets' : 'products';
    }

    if (is_string($get_filter) && ($get_filter !== '')) {
        return 'products';
    }

    return ($session_mode === 'variant_sets') ? 'variant_sets' : 'products';
}

/**
 * The condition of the "All Out of Stock Products" view, which the main
 * menu's count reads on every panel page without building the other views
 * (and so without loading seo.php), and the dashboards' figures read too.
 *
 * Not filtered on inventory: a product can be marked out of stock without
 * inventory tracking. A product off sale is left out: a season that sold out
 * and closed asks nobody for stock.
 *
 * @return string SQL condition on products
 */
function pg_product_out_of_stock_where()
{
    return "(products.out_of_stock = '1' AND products.enabled = '1')";
}

/**
 * Whether the store ships: its Shipping switch.
 *
 * @return bool
 */
function pg_product_list_ships()
{
    return defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING;
}

/**
 * The query of the shipping zones that can match an address. The checkout
 * finds an address's zones through their countries (pg_zone_address_zone_ids()),
 * so a zone without a country matches none, whatever states it lists.
 *
 * @return string a SELECT of zone ids
 */
function pg_product_zones_reaching_sql()
{
    return 'SELECT zones_countries_xref.zone_id FROM zones_countries_xref'
        . ' INNER JOIN countries ON countries.id = zones_countries_xref.country_id'
        . ' INNER JOIN zones ON zones.id = zones_countries_xref.zone_id';
}

/**
 * The condition of the "Shippable Without a Zone" view: a shippable product
 * whose allowed zones hold none that can match an address
 * (pg_product_zones_reaching_sql()). The checkout ships such a product to no
 * address.
 *
 * @param int[] $ids the products asked about, when they are known: only
 *                   their zones are then read
 * @return string SQL condition on products
 */
function pg_product_no_zone_where($ids = array())
{
    return "products.shippable = '1' AND products.id NOT IN (SELECT products_zones_xref.product_id FROM products_zones_xref"
        . ' WHERE products_zones_xref.zone_id IN (' . pg_product_zones_reaching_sql() . ')'
        . ($ids ? ' AND products_zones_xref.product_id IN (' . implode(', ', array_map('intval', $ids)) . ')' : '') . ')';
}

/**
 * The query that counts the products on sale that ship nowhere
 * (pg_product_no_zone_where()) and says whether the store has a zone that can
 * match an address, and whether it has any zone at all.
 *
 * @param string $live_sql pg_catalog_bin_live_sql('products')
 * @return string
 */
function pg_product_no_zone_on_sale_sql($live_sql)
{
    return "SELECT COUNT(*) AS products, EXISTS(" . pg_product_zones_reaching_sql() . ") AS has_zone,"
        . " EXISTS(SELECT 1 FROM zones) AS any_zone FROM products WHERE products.enabled = '1'"
        . $live_sql . ' AND ' . pg_product_no_zone_where();
}

/**
 * How many products on sale ship nowhere, for the dashboard's greeting line
 * and the set-up card.
 *
 * @return array|null products (their number), has_zone (the store has a
 *                    shipping zone with a country), any_zone (it has a zone,
 *                    with a country or not); null while the store does not
 *                    ship or when the products cannot be read
 */
function pg_product_no_zone_on_sale()
{
    if (!pg_product_list_ships()) {
        return null;
    }

    $row = db_item(pg_product_no_zone_on_sale_sql(pg_catalog_bin_live_sql('products')));

    if (!is_array($row) || !isset($row['products'])) {
        return null;
    }

    return array('products' => (int) $row['products'], 'has_zone' => !empty($row['has_zone']), 'any_zone' => !empty($row['any_zone']));
}

/**
 * What the "No zone" pill of a product means, in its title.
 *
 * @return string not escaped
 */
function pg_product_no_zone_text()
{
    return lang('No shipping zone is allowed: this product is shipped to no address.') . ' ' . lang('A zone without a country counts as none.');
}

/**
 * The views the filter menu offers, with their conditions. The SEO views are
 * offered only once the columns they read exist, the one about shipping
 * zones only while the store ships.
 *
 * @param bool|null $ships whether the store ships; null reads its switch
 * @return array filter => array('label', 'description', 'where' => SQL or '')
 */
function pg_product_list_filters($ships = null)
{
    if ($ships === null) {
        $ships = pg_product_list_ships();
    }

    $filters = array(
        'all_products' => array(
            'label' => lang('All Products'),
            'description' => lang('Merchandise, downloads, donations, recurring fees, memberships, and simple payments.'),
            'where' => ''),
        'all_product_actions' => array(
            'label' => lang('Actions After an Order'),
            'description' => lang('What each product does once it is ordered: e-mails, memberships, access and forms.'),
            'where' => ''),
        'shippable_products' => array(
            'label' => lang('Shippable Products'),
            'description' => lang('All products that can be shipped to a recipient.'),
            'where' => "products.shippable = '1'"),
        'recurring_products' => array(
            'label' => lang('Recurring Products'),
            'description' => lang('All products that require a recurring payment.'),
            'where' => "products.recurring = '1'"),
        'donation_products' => array(
            'label' => lang('Donation Products'),
            'description' => lang('All products that allow donors to enter their own amount and optionally set their donation schedule.'),
            'where' => "products.selection_type = 'donation'"),
        'grant_access_products' => array(
            'label' => lang('Grant Access Products'),
            'description' => lang('All products that grant access a private folder\'s pages and files.'),
            'where' => "products.grant_private_access = '1' AND (products.private_folder != '0' OR products.send_to_page != '0')"),
        'membership_products' => array(
            'label' => lang('Membership Products'),
            'description' => lang('All products that grant access to all member folders, and set or extend their membership days.'),
            'where' => "products.membership_renewal != '0'"),
        'out_of_stock_products' => array(
            'label' => lang('All Out of Stock Products'),
            'description' => lang('Products on sale that are out of stock, including those sold out by customer orders.'),
            'where' => pg_product_out_of_stock_where()),
    );

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

    // Always a view, so a page left open keeps its own condition once the
    // last picture is copied; the menu offers it while it holds a product.
    $filters['outside_picture_products'] = array(
        'label' => lang('Picture on another site'),
        'description' => lang('Products that show a picture from another site, where it can be changed or taken away.') . ' '
            . lang(array('string' => 'Select them and press "{var:1}".', 'vars' => array(lang('Copy into Files')))),
        'where' => pg_product_outside_picture_where(),
        'offered' => 'while_any');

    $filters['no_picture_products'] = array(
        'label' => lang('On Sale Without a Picture'),
        'description' => lang('Products on sale that have no picture of their own, or only a placeholder.') . ' ' . lang('A picture whose file was deleted counts as none.'),
        'where' => pg_product_on_sale_no_picture_where());

    if ($ships) {
        $filters['no_zone_products'] = array(
            'label' => lang('Shippable Without a Zone'),
            'description' => lang('Shippable products that no shipping zone is allowed for. They are shipped to no address.') . ' ' . lang('A zone without a country counts as none.') . ' '
                . lang(array('string' => 'Select them and choose the zones with "{var:1}".', 'vars' => array(lang('Modify Selected')))),
            'where' => pg_product_no_zone_where());
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_shown_in.php');

    $filters['no_group_products'] = array(
        'label' => lang('On sale, in no group'),
        'description' => lang('Products on sale in no product group: the shop\'s lists and its search do not show them.') . ' '
            . lang(array('string' => 'Select them and choose a group with "{var:1}".', 'vars' => array(lang('Modify Selected')))),
        'where' => pg_product_on_sale_no_group_where());

    if (pg_bundles_ready()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_off_sale.php');

        $filters['off_sale_part_bundles'] = array(
            'label' => lang('Bundles With a Product Off Sale'),
            'description' => lang('Bundles on sale that hold a product switched off. They go on selling it.'),
            'where' => pg_product_off_sale_part_bundles_where());
    }

    // Offered only while the site has a threshold or a product with a minimum
    // of its own: with neither, nothing runs low (the dashboard's "Running
    // low" reads the same condition).
    $low_where = pg_product_low_stock_site_where();

    if ($low_where !== '') {
        $filters['low_stock_products'] = array(
            'label' => lang('Running low'),
            'description' => pg_product_list_low_description(pg_product_stock_threshold(), pg_product_stock_minimums_used()),
            'where' => $low_where);
    }

    // seo.php is not loaded by functions.php.
    require_once(PG_FUNCTIONS_DIR . '/seo.php');

    if (pg_seo_schema_ready()) {
        // Uncalculated rows are excluded: their stored 0 means unknown.
        $filters['seo_weak_products'] = array(
            'label' => lang('Products With a Weak SEO Score'),
            'description' => lang('Products scoring under 55 out of 100 on title, description, keywords and content.'),
            'where' => '(products.seo_score < 55) AND (products.seo_analysis_current = 1)');

        if (pg_seo_structure_schema_ready()) {
            // Bit 32768 marks at least one error-level structure finding.
            $filters['seo_struct_error_products'] = array(
                'label' => lang('Products With HTML Structure Errors'),
                'description' => lang('Products whose description markup has a serious fault, such as invalid nesting or images with no alt text.'),
                'where' => '((products.seo_flags & 32768) != 0)');
        }
    }

    return $filters;
}

/**
 * The SELECT that counts the products of every view in one read of the
 * table: a query for each view read all the products once a view.
 *
 * @param array  $filters  pg_product_list_filters()
 * @param string $live_sql ' AND …' that leaves out the Recycle Bin, or ''
 * @return string its columns are named after the views
 */
function pg_product_list_counts_sql($filters, $live_sql)
{
    $counts = array();

    foreach ($filters as $option => $view) {
        $counts[] = (($view['where'] !== '') ? 'COUNT(CASE WHEN ' . $view['where'] . ' THEN 1 END)' : 'COUNT(*)') . ' AS ' . $option;
    }

    return 'SELECT ' . implode(', ', $counts) . ' FROM products WHERE 1 = 1' . $live_sql;
}

/**
 * Is a view drawn in the filter menu: one offered 'while_any' only while it
 * holds a product or is the one shown. Pure.
 *
 * @param array $view  a view of pg_product_list_filters()
 * @param int   $count its products
 * @param bool  $shown whether it is the view shown
 * @return bool
 */
function pg_product_list_filter_offered($view, $count, $shown)
{
    return (($view['offered'] ?? '') !== 'while_any') || ($count > 0) || $shown;
}

/**
 * The price change methods of the Mass Change window (edit_products.php),
 * label => value. Each label shows a sample written the way the panel writes
 * an amount (pg_money_text()) and a percent ("{var:1}%"), so the sample
 * follows the site's separators and currency symbol. The labels are plain
 * text: whoever prints them escapes them.
 *
 * @param string $symbol The base currency symbol as stored (an entity such
 *                       as &#8378; comes out as its character)
 * @return array label => '' (prompt), '2' increase, '1' decrease,
 *               '4' increase by percent, '3' decrease by percent
 */
function pg_product_mass_price_method_options($symbol)
{
    $amount = pg_money_text(30, (string) $symbol);
    $percent = lang(array('string' => '{var:1}%', 'vars' => array(pg_format_number(30, 0))));

    return array(
        lang(array('string' => 'Select a {var:1}', 'vars' => array(lang('Price Change Method')))) => '',
        lang(array('string' => 'Increase by an amount (e.g. {var:1})', 'vars' => array('+ ' . $amount))) => '2',
        lang(array('string' => 'Decrease by an amount (e.g. {var:1})', 'vars' => array('- ' . $amount))) => '1',
        lang(array('string' => 'Increase by a percentage (e.g. {var:1})', 'vars' => array('+ ' . $percent))) => '4',
        lang(array('string' => 'Decrease by a percentage (e.g. {var:1})', 'vars' => array('- ' . $percent))) => '3',
    );
}

/**
 * The view a request or the session names: all_products when the name is
 * not a view on this site (an SEO view before its upgrade, a stale value).
 *
 * @param mixed $filter
 * @return string
 */
function pg_product_list_filter_name($filter)
{
    if (!is_string($filter) || !array_key_exists($filter, pg_product_list_filters())) {
        return 'all_products';
    }

    return $filter;
}

/**
 * The columns a view shows after the check box, the action buttons and the
 * picture, in order.
 *
 * @param string $filter         pg_product_list_filter_name()'s answer
 * @param bool   $tax            whether the site charges tax (ECOMMERCE_TAX)
 * @param bool   $compare_at     whether the list draws the "was" price
 * @param array  $custom_labels  the custom product fields' labels, 1 to 4
 * @return array list of column codes
 */
function pg_product_list_column_codes($filter, $tax, $compare_at, $custom_labels)
{
    $in = function ($filters) use ($filter) {
        return in_array($filter, $filters, true);
    };

    $codes = array('id', 'short_description', 'enabled', 'price');

    if ($compare_at) {
        $codes[] = 'compare_at_price';
    }

    $codes[] = 'inventory_quantity';

    if ($tax && ($filter != 'all_product_actions')) {
        $codes[] = 'taxable';
    }

    if ($filter != 'all_product_actions') {
        $codes[] = 'product_form';
    }

    if ($in(array('all_products', 'out_of_stock_products', 'low_stock_products', 'no_picture_products', 'outside_picture_products', 'no_zone_products', 'no_group_products', 'off_sale_part_bundles', 'seo_weak_products', 'seo_struct_error_products'))) {
        $codes = array_merge($codes, array('selection_type', 'default_quantity', 'shippable'));

        // Beside Shippable, where quick edit chooses them.
        if ($filter == 'no_zone_products') {
            $codes[] = 'allowed_zones';
        }

        // A custom field with no label has no column.
        foreach (array(1, 2, 3, 4) as $number) {
            if ((string) ($custom_labels[$number] ?? '') !== '') {
                $codes[] = 'custom_field_' . $number;
            }
        }
    }

    if ($filter == 'shippable_products') {
        $codes = array_merge($codes, array('weight', 'pwp', 'swp', 'dim', 'cont_req', 'prep', 'free_ship', 'extra_ship', 'allowed_zones', 'disallowed_zones'));
    }

    if ($in(array('all_products', 'donation_products', 'membership_products', 'no_picture_products', 'outside_picture_products', 'no_zone_products', 'no_group_products', 'seo_weak_products', 'seo_struct_error_products'))) {
        $codes[] = 'recurring_payment';
    }

    if ($in(array('recurring_products', 'donation_products'))) {
        $codes = array_merge($codes, array('start', 'number_of_payments', 'payment_period'));
    }

    if ($filter == 'donation_products') {
        $codes[] = 'allow_to_schedule';
    }

    if ($in(array('grant_access_products', 'membership_products', 'all_product_actions'))) {
        $codes[] = 'set_start_page';
    }

    if ($in(array('grant_access_products', 'all_product_actions'))) {
        $codes[] = 'grant_private_access';
    }

    if ($in(array('membership_products', 'all_product_actions'))) {
        $codes[] = 'membership_renewal';
    }

    if ($filter == 'all_product_actions') {
        $codes = array_merge($codes, array('order_receipt_message', 'order_receipt_bcc', 'email_page', 'email_page_bcc', 'contact_group'));
    }

    $codes[] = 'impact';
    $codes[] = 'last_modified';

    if ($filter == 'out_of_stock_products') {
        $codes[] = 'out_of_stock_date';
    }

    return $codes;
}

/**
 * The columns a view can be sorted by, as the sort menu and the headings'
 * links offer them.
 *
 * @param string $filter
 * @param bool   $compare_at whether the list draws the "was" price
 * @return array list of sort codes
 */
function pg_product_list_sort_codes($filter, $compare_at)
{
    switch ($filter) {
        case 'all_product_actions':
            $codes = array('id', 'short_description', 'enabled', 'price', 'set_start_page', 'grant_private_access', 'membership_renewal', 'order_receipt_message', 'order_receipt_bcc', 'email_page', 'email_page_bcc', 'contact_group', 'seo', 'impact', 'inventory_quantity', 'last_modified');
            break;

        case 'shippable_products':
            $codes = array('id', 'short_description', 'enabled', 'price', 'taxable', 'product_form', 'weight', 'pwp', 'swp', 'dim', 'cont_req', 'prep', 'free_ship', 'extra_ship', 'seo', 'impact', 'inventory_quantity', 'last_modified');
            break;

        case 'recurring_products':
            $codes = array('id', 'short_description', 'enabled', 'price', 'taxable', 'product_form', 'start', 'number_of_payments', 'payment_period', 'seo', 'impact', 'inventory_quantity', 'last_modified');
            break;

        case 'donation_products':
            $codes = array('id', 'short_description', 'enabled', 'price', 'taxable', 'product_form', 'recurring_payment', 'start', 'number_of_payments', 'payment_period', 'allow_to_schedule', 'seo', 'impact', 'inventory_quantity', 'last_modified');
            break;

        case 'grant_access_products':
            $codes = array('id', 'short_description', 'enabled', 'price', 'taxable', 'product_form', 'set_start_page', 'grant_private_access', 'seo', 'impact', 'inventory_quantity', 'last_modified');
            break;

        case 'membership_products':
            $codes = array('id', 'short_description', 'enabled', 'price', 'taxable', 'product_form', 'recurring_payment', 'set_start_page', 'membership_renewal', 'seo', 'impact', 'inventory_quantity', 'last_modified');
            break;

        case 'out_of_stock_products':
            $codes = array('id', 'short_description', 'enabled', 'price', 'inventory_quantity', 'taxable', 'product_form', 'selection_type', 'default_quantity', 'shippable', 'seo', 'impact', 'last_modified', 'custom_field_1', 'custom_field_2', 'custom_field_3', 'custom_field_4', 'out_of_stock_date');
            break;

        default:
            $codes = array('id', 'short_description', 'enabled', 'price', 'taxable', 'product_form', 'selection_type', 'default_quantity', 'shippable', 'recurring_payment', 'seo', 'impact', 'inventory_quantity', 'last_modified', 'custom_field_1', 'custom_field_2', 'custom_field_3', 'custom_field_4');
    }

    // The "was" price sorts like the price beside it, while the list draws it.
    if ($compare_at) {
        $codes[] = 'compare_at_price';
    }

    return $codes;
}

/**
 * The headings of the list's columns, keyed by column code.
 *
 * @param string $filter
 * @param array  $custom_labels the custom product fields' labels, 1 to 4
 * @return array code => heading
 */
function pg_product_list_labels($filter, $custom_labels)
{
    return array(
        'id'                    => lang('ID'),
        'short_description'     => lang('Product Name'),
        'enabled'               => lang('Enabled'),
        'price'                 => ($filter == 'donation_products') ? lang('Default Amount (Price)') : pg_typed_price_label(lang('Price'), lang('Price (with tax)')),
        'compare_at_price'      => lang('Compare-at Price'),
        'taxable'               => lang('Taxable'),
        'product_form'          => lang('Product Form'),
        'selection_type'        => lang('Selection Type'),
        'default_quantity'      => lang('Default Quantity'),
        'shippable'             => lang('Shippable'),
        'weight'                => lang('Weight'),
        'pwp'                   => lang('PWP'),
        'swp'                   => lang('SWP'),
        'dim'                   => lang('Dim'),
        'cont_req'              => lang('Cont Req'),
        'prep'                  => lang('Prep'),
        'free_ship'             => lang('Free Ship'),
        'extra_ship'            => lang('Extra Ship'),
        'allowed_zones'         => lang('Allowed Zones'),
        'disallowed_zones'      => lang('Disallowed Zones'),
        'recurring_payment'     => lang('Recurring Payment'),
        'seo'                   => lang('SEO'),
        'impact'                => lang('Impact'),
        'allow_to_schedule'     => lang('Allow to Schedule'),
        'order_receipt_message' => lang('Order Receipt Message'),
        'order_receipt_bcc'     => lang('Order Receipt BCC'),
        'email_page'            => lang('E-mail Page'),
        'email_page_bcc'        => lang('E-mail Page BCC'),
        'contact_group'         => lang('Contact Group'),
        'start'                 => lang('Start'),
        'number_of_payments'    => lang('Number of Payments'),
        'payment_period'        => lang('Payment Period'),
        'set_start_page'        => lang('Set Start Page'),
        'grant_private_access'  => lang('Grant Private Access'),
        'membership_renewal'    => lang('Membership Renewal'),
        'custom_field_1'        => (string) ($custom_labels[1] ?? ''),
        'custom_field_2'        => (string) ($custom_labels[2] ?? ''),
        'custom_field_3'        => (string) ($custom_labels[3] ?? ''),
        'custom_field_4'        => (string) ($custom_labels[4] ?? ''),
        'inventory_quantity'    => lang('Inventory Quantity'),
        'last_modified'         => lang('Last Modified'),
        'out_of_stock_date'     => lang('Out of Stock Date'),
    );
}

/**
 * What each sort code orders by. Only codes pg_list_state() let through
 * reach pg_list_order_by(), and it writes nothing but these. The export
 * reads products without the list's joins, so a name shown from another
 * table is a correlated subquery, never a join or SELECT alias. Stock sorts
 * as the cell shows it: an untracked product (a dash) has none.
 *
 * @return array code => SQL
 */
function pg_product_list_sort_sql()
{
    return array(
        'id'                    => 'products.name',
        'short_description'     => 'products.short_description',
        'enabled'               => 'products.enabled',
        'price'                 => 'products.price',
        'compare_at_price'      => 'products.compare_at_price',
        'taxable'               => 'products.taxable',
        'product_form'          => 'products.form_name',
        'selection_type'        => pg_list_label_order('products.selection_type', pg_product_list_selection_types()),
        'default_quantity'      => 'products.default_quantity',
        'shippable'             => 'products.shippable',
        'weight'                => 'products.weight',
        'pwp'                   => 'products.primary_weight_points',
        'swp'                   => 'products.secondary_weight_points',
        'dim'                   => 'products.length',
        'cont_req'              => 'products.container_required',
        'prep'                  => 'products.preparation_time',
        'free_ship'             => 'products.free_shipping',
        'extra_ship'            => 'products.extra_shipping_cost',
        'recurring_payment'     => 'products.recurring',
        'seo'                   => 'products.seo_score',
        'impact'                => 'seo_impact',
        'allow_to_schedule'     => 'products.recurring_schedule_editable_by_customer',
        'order_receipt_message' => 'products.order_receipt_message',
        'order_receipt_bcc'     => 'products.order_receipt_bcc_email_address',
        'email_page'            => '(SELECT page_name FROM page WHERE page.page_id = products.email_page)',
        'email_page_bcc'        => 'products.email_bcc',
        'contact_group'         => '(SELECT name FROM contact_groups WHERE contact_groups.id = products.contact_group_id)',
        'start'                 => 'products.start',
        'number_of_payments'    => 'products.number_of_payments',
        'payment_period'        => 'products.payment_period',
        'set_start_page'        => '(SELECT page_name FROM page WHERE page.page_id = products.send_to_page)',
        'grant_private_access'  => '(SELECT folder_name FROM folder WHERE folder.folder_id = products.private_folder)',
        'membership_renewal'    => 'products.membership_renewal',
        'custom_field_1'        => 'products.custom_field_1',
        'custom_field_2'        => 'products.custom_field_2',
        'custom_field_3'        => 'products.custom_field_3',
        'custom_field_4'        => 'products.custom_field_4',
        'inventory_quantity'    => "IF(products.inventory = '1', products.inventory_quantity, NULL)",
        'last_modified'         => 'products.timestamp',
        'out_of_stock_date'     => 'products.out_of_stock_timestamp',
    );
}

/**
 * Everything the screen, the export and the action need to know about a
 * view. The sort comes from the session (pg_list_state()), where the screen
 * keeps what its headings and sort menu asked for.
 *
 * @param string $filter        pg_product_list_filter_name()'s answer
 * @param bool   $tax           whether the site charges tax
 * @param bool   $compare_at    whether the list draws the "was" price
 * @param bool   $show_image    whether the list draws the pictures
 * @param array  $custom_labels the custom product fields' labels, 1 to 4
 * @param bool   $catalog_bin   whether products can be in the Recycle Bin
 * @return array
 */
function pg_product_list_view($filter, $tax, $compare_at, $show_image, $custom_labels, $catalog_bin)
{
    $filters = pg_product_list_filters();
    $conditions = array();

    if ($filters[$filter]['where'] !== '') {
        $conditions[] = $filters[$filter]['where'];
    }

    if ($catalog_bin) {
        $conditions[] = "(products.recycled = '0')";
    }

    $labels = pg_product_list_labels($filter, $custom_labels);
    $sort_columns = array();

    foreach (pg_product_list_sort_codes($filter, $compare_at) as $code) {
        if ($labels[$code] !== '') {
            $sort_columns[$code] = $labels[$code];
        }
    }

    $sort_default = pg_product_list_sort_default($filter);
    $state = pg_list_state('view_products', $sort_columns, $sort_default);

    return array(
        'filter' => $filter,
        'heading' => $filters[$filter]['label'],
        'subheading' => $filters[$filter]['description'],
        'where' => $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '',
        'condition' => $conditions ? implode(' AND ', $conditions) : '',
        'columns' => pg_product_list_column_codes($filter, $tax, $compare_at, $custom_labels),
        'labels' => $labels,
        'sort_columns' => $sort_columns,
        'sort_default' => $sort_default,
        'sort_levels' => $state['sorts'],
        'order' => $state['order'],
        // The id last keeps the pages from overlapping.
        'order_by' => pg_list_order_by($state['sorts'], pg_product_list_sort_sql()) . ', products.id asc',
        'compare_at' => (bool) $compare_at,
        'show_image' => (bool) $show_image,
    );
}

/**
 * The sort a view opens on: out of stock on the latest to run out, running
 * low on the fewest left, as the dashboard lists them; every other view on
 * the last change. Pure.
 *
 * @param string $filter pg_product_list_filter_name()'s answer
 * @return array array('sort' => code, 'order' => 'asc'|'desc')
 */
function pg_product_list_sort_default($filter)
{
    if ($filter === 'out_of_stock_products') {
        return array('sort' => 'out_of_stock_date', 'order' => 'desc');
    }

    if ($filter === 'low_stock_products') {
        return array('sort' => 'inventory_quantity', 'order' => 'asc');
    }

    return array('sort' => 'last_modified', 'order' => 'desc');
}

/**
 * Called when the list moves from one view to another. The sort is kept
 * per screen (pg_list_state()), so a view with a sort of its own would
 * otherwise open on the one kept from the view before it: "Add stock" on
 * the dashboard opened out of stock by the last change once All Products
 * had been seen. Moving between views that open on different sorts starts
 * the new one on its own; views sharing a default keep the user's choice.
 *
 * @param string $was the view shown before
 * @param string $now the view shown now
 */
function pg_product_list_view_switched($was, $now)
{
    if (($was !== $now) && (pg_product_list_sort_default($was) !== pg_product_list_sort_default($now))) {
        unset($_SESSION['software']['list_state']['view_products']);
    }
}

/**
 * A view of the running site, with its settings.
 *
 * @param string $filter pg_product_list_filter_name()'s answer
 * @return array pg_product_list_view()'s answer
 */
function pg_product_list_site_view($filter)
{
    return pg_product_list_view(
        $filter,
        (ECOMMERCE_TAX == true),
        pg_pb_list_shows_compare_at_price(),
        (bool) ECOMMERCE_SHOW_PRODUCT_IMAGES,
        array(
            1 => ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL,
            2 => ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL,
            3 => ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL,
            4 => ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL,
        ),
        pg_catalog_bin_ready());
}

/**
 * The list's columns for the list table driver, in the order the table
 * shows them: the name (the editor link), the picture, the SEO score bar,
 * the view's columns and the row's buttons. A column sorts when
 * the view sorts by its code, so a sort kept in the session still names
 * its column. A column whose key is a quick edit field changes in place.
 *
 * @param array $view       pg_product_list_view()'s answer
 * @param array $quick_edit pg_pb_quick_edit_columns(), or an empty array
 *                          when nothing may change in place
 * @return array key => spec, as pg_list_table_columns() takes them
 */
function pg_product_list_columns($view, $quick_edit)
{
    $sql = pg_product_list_sort_sql();
    $sql['impact'] = pg_seo_impact_sql('products.seo_score', 'products.seo_checked_at');
    $sql['seo'] = 'products.seo_score';

    $kinds = array(
        'enabled' => 'check', 'price' => 'money', 'compare_at_price' => 'money', 'inventory_quantity' => 'number',
        'taxable' => 'check', 'default_quantity' => 'number', 'shippable' => 'check', 'pwp' => 'number', 'swp' => 'number',
        'cont_req' => 'check', 'prep' => 'number', 'free_ship' => 'check', 'extra_ship' => 'money',
        'recurring_payment' => 'check', 'number_of_payments' => 'number', 'allow_to_schedule' => 'check',
        'order_receipt_message' => 'check', 'seo' => 'badge', 'impact' => 'number', 'last_modified' => 'date',
        'out_of_stock_date' => 'date',
    );
    $widths = array(
        'id' => '12rem', 'short_description' => '16rem', 'price' => '8rem', 'compare_at_price' => '8rem',
        'inventory_quantity' => '7rem', 'allowed_zones' => '12rem', 'disallowed_zones' => '12rem',
        'last_modified' => '10rem', 'out_of_stock_date' => '10rem',
    );
    // The input each quick edit field type opens as.
    $inputs = array('text' => 'text', 'select' => 'select', 'multiselect' => 'multiselect', 'money' => 'money', 'integer' => 'number', 'decimal' => 'number');

    $spec = function ($code, $heading) use ($view, $sql, $kinds, $widths, $quick_edit, $inputs) {
        $column = array('heading' => $heading, 'kind' => $kinds[$code] ?? 'text');

        if (isset($widths[$code])) {
            $column['width'] = $widths[$code];
        }

        if (isset($view['sort_columns'][$code], $sql[$code])) {
            $column['sort'] = $sql[$code];
        }

        // The ID column changes the product code (pg_pb_quick_edit_field_of()).
        $field = $quick_edit ? pg_pb_quick_edit_field_of($code) : $code;

        if (isset($quick_edit[$field]['type'], $inputs[$quick_edit[$field]['type']])) {
            $column['editable'] = $inputs[$quick_edit[$field]['type']];
        }

        return $column;
    };

    $columns = array('id' => $spec('id', $view['labels']['id']));
    $columns['id']['kind'] = 'link';

    if ($view['show_image']) {
        $columns['image'] = array('heading' => lang('Image'), 'width' => '6rem', 'kind' => 'image');
    }

    // The score bar in a narrow column of its own beside the name; it sorts
    // where the view sorts by the score.
    $columns['seo'] = pg_list_table_seo_column(isset($view['sort_columns']['seo']) ? $sql['seo'] : '');

    foreach ($view['columns'] as $code) {
        if ($code === 'id') {
            continue;
        }

        $columns[$code] = $spec($code, $view['labels'][$code]);
    }

    $columns['actions'] = array('heading' => lang('Action'), 'width' => '7rem', 'kind' => 'actions');

    // The phone card names the product and its price; the score is behind "Details".
    foreach (array('image', 'short_description', 'price', 'enabled') as $code) {
        if (isset($columns[$code])) {
            $columns[$code]['card'] = true;
        }
    }

    return $columns;
}

/**
 * The selection types as the list shows them.
 *
 * @return array stored value => label
 */
function pg_product_list_selection_types()
{
    return array(
        'checkbox' => lang('Checkbox'),
        'quantity' => lang('Quantity'),
        'donation' => lang('Donation'),
        'autoselect' => lang('Auto-Select'),
    );
}

/**
 * What the "Running low" view lists, in words. Pure but for lang().
 *
 * @param int  $threshold the shop's threshold, 0 for none
 * @param bool $minimums  whether products have a minimum of their own
 * @return string
 */
function pg_product_list_low_description($threshold, $minimums)
{
    $left = pg_format_number((int) $threshold, 0);

    if (!$minimums) {
        return lang(array('string' => 'Products on sale that track stock and have {var:1} or fewer left.', 'vars' => $left));
    }

    return ((int) $threshold > 0)
        ? lang(array('string' => 'Products on sale at or under their minimum in the ERP, and those without a minimum that have {var:1} or fewer left.', 'vars' => $left))
        : lang('Products on sale at or under their minimum in the ERP.');
}

/**
 * A search word as the digits of a stored amount: an amount is shown with
 * two decimals and stored in minor units, so the shown digits are the stored
 * ones. '' for a word that is not an amount.
 *
 * @param string $term
 * @return string
 */
function pg_product_list_amount_term($term)
{
    if (!preg_match('/^[0-9][0-9.,]*$/', (string) $term)) {
        return '';
    }

    return preg_replace('/[^0-9]/', '', (string) $term);
}

/**
 * The search box's columns: the product's codes and name
 * (pg_product_search_columns()) and the text the view's row shows.
 *
 * @param array $view pg_product_list_view()'s answer
 * @return array array('columns', 'labels') for pg_list_search_where()
 */
function pg_product_list_search_columns($view)
{
    $amount = 'pg_product_list_amount_term';
    $columns = array_merge(pg_product_search_columns(), array('user.user_username', array('expr' => 'products.price', 'term' => $amount)));
    $labels = array();

    foreach ($view['columns'] as $code) {
        switch ($code) {
            case 'compare_at_price':
                $columns[] = array('expr' => 'products.compare_at_price', 'term' => $amount);
                break;

            case 'inventory_quantity':
                $columns[] = "IF(products.inventory = '1', products.inventory_quantity, NULL)";
                break;

            case 'product_form':
                $columns[] = 'products.form_name';
                break;

            case 'selection_type':
                $labels[] = array('expr' => 'products.selection_type', 'labels' => pg_product_list_selection_types());
                break;

            case 'default_quantity':
                $columns[] = 'products.default_quantity';
                break;

            case 'custom_field_1':
            case 'custom_field_2':
            case 'custom_field_3':
            case 'custom_field_4':
                $columns[] = 'products.' . $code;
                break;

            case 'allowed_zones':
                $columns[] = '(SELECT GROUP_CONCAT(search_zone.name) FROM products_zones_xref AS search_xref'
                    . ' LEFT JOIN zones AS search_zone ON search_zone.id = search_xref.zone_id'
                    . ' WHERE search_xref.product_id = products.id)';
                break;

            case 'payment_period':
                $columns[] = 'products.payment_period';
                break;

            case 'set_start_page':
                $columns[] = "IF(products.grant_private_access = '1', page.page_name, NULL)";
                break;

            case 'grant_private_access':
                $columns[] = "IF(products.grant_private_access = '1', folder.folder_name, NULL)";
                break;

            case 'order_receipt_bcc':
                $columns[] = 'products.order_receipt_bcc_email_address';
                break;

            case 'email_page':
                $columns[] = 'email_page.page_name';
                break;

            case 'email_page_bcc':
                $columns[] = 'products.email_bcc';
                break;

            case 'contact_group':
                $columns[] = 'contact_groups.name';
                break;
        }
    }

    return array('columns' => $columns, 'labels' => $labels);
}

/**
 * The tables a list row's names come from beside products, and the traffic
 * the impact figure sorts by. Every join finds one row at most and picks
 * none, so the list table driver reads each only where the SQL names it.
 *
 * The traffic is a sum over every product's visits: read for the sort alone.
 * What a row prints is read for the rows of the batch
 * (pg_product_list_impacts()).
 *
 * @return array alias => LEFT JOIN
 */
function pg_product_list_joins()
{
    $traffic = pg_seo_traffic_join('product', 'products.id');

    return array(
        'user' => 'LEFT JOIN user ON products.user = user.user_id',
        'contact_groups' => 'LEFT JOIN contact_groups ON contact_groups.id = products.contact_group_id',
        'email_page' => 'LEFT JOIN page AS email_page ON email_page.page_id = products.email_page',
        'page' => 'LEFT JOIN page ON page.page_id = products.send_to_page',
        'folder' => 'LEFT JOIN folder ON folder.folder_id = products.private_folder',
    ) + (($traffic !== '') ? array('seo_traffic' => $traffic) : array());
}

/**
 * The SELECT list of a list row.
 *
 * @param array $view pg_product_list_view()'s answer
 * @return string
 */
function pg_product_list_select($view)
{
    $barcodes = (defined('BARCODE_ENABLED') && BARCODE_ENABLED)
        ? '(SELECT COUNT(*) FROM product_barcodes WHERE product_barcodes.product_id = products.id)'
        : '0';

    return 'products.id, products.name, products.enabled, products.image_name, products.inventory, products.inventory_quantity,
        ' . pg_product_stock_minimum_sql() . ' AS min_quantity,
        products.short_description, products.price, ' . ($view['compare_at'] ? 'products.compare_at_price, ' : '') . '
        products.taxable, products.form_name, products.seo_score,
        ' . (pg_seo_schema_ready() ? 'products.seo_flags, products.seo_checked_at,' : "'0' AS seo_flags, '0' AS seo_checked_at,") . '
        products.seo_analysis_current,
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
        products.send_to_page, products.private_folder AS private_folder_id,
        products.email_page AS email_page_id, products.contact_group_id,
        ' . $barcodes . ' AS barcode_count,
        user.user_username AS user,
        products.out_of_stock, products.out_of_stock_timestamp, products.timestamp';
}

/**
 * The products of a page with what the impact column prints: the recent
 * visits of each, read for these products alone, and the figure they make
 * with the score (pg_seo_impact_sql() is the same figure for the sort).
 *
 * @param array $products rows of pg_product_list_select()
 * @return array the rows with seo_views and seo_impact
 */
function pg_product_list_impacts($products)
{
    $views = pg_seo_traffic_views('product', array_column($products, 'id'));

    foreach ($products as $key => $product) {
        $seen = $views[(int) $product['id']] ?? 0;
        $products[$key]['seo_views'] = $seen;
        // A score never worked out is stored as 0, which is no figure.
        $products[$key]['seo_impact'] = ((int) $product['seo_checked_at'] > 0) ? pg_seo_impact_value($product['seo_score'], $seen) : null;
    }

    return $products;
}

/**
 * The zones a product may and may not be shipped to, for the products of a
 * page: one query for the page's zones and one for all of them.
 *
 * @param array $product_ids
 * @return array product id => array('allowed' => zone id => name, 'disallowed' => zone id => name)
 */
function pg_product_list_zones($product_ids)
{
    $product_ids = array_values(array_unique(array_filter(array_map('intval', $product_ids))));

    if (!$product_ids) {
        return array();
    }

    $zones = array();

    foreach (db_items('SELECT id, name FROM zones ORDER BY name ASC') as $zone) {
        $zones[(int) $zone['id']] = (string) $zone['name'];
    }

    $allowed = array();
    $result = db_q('SELECT product_id, zone_id FROM products_zones_xref WHERE product_id IN (' . implode(', ', array_fill(0, count($product_ids), '?')) . ')', $product_ids);

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $allowed[(int) $row['product_id']][(int) $row['zone_id']] = true;
    }

    $answer = array();

    foreach ($product_ids as $product_id) {
        $answer[$product_id] = array('allowed' => array(), 'disallowed' => array());

        // By name, as the zones were read.
        foreach ($zones as $zone_id => $name) {
            $answer[$product_id][isset($allowed[$product_id][$zone_id]) ? 'allowed' : 'disallowed'][$zone_id] = $name;
        }
    }

    return $answer;
}

/**
 * The products among these that the "No zone" pill marks
 * (pg_product_no_zone_where()): one query for the rows of a page. None while
 * no zone of the store has a country, which is said once over the list.
 *
 * @param array $products rows of pg_product_list_select()
 * @return array product id => true
 */
function pg_product_list_no_zone_ids($products)
{
    $ids = array();

    foreach ($products as $product) {
        if (($product['shippable'] ?? 0) == 1) {
            $ids[] = (int) $product['id'];
        }
    }

    if (!$ids || !pg_product_list_ships()) {
        return array();
    }

    $result = db_q(
        'SELECT products.id FROM products WHERE products.id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')'
            . ' AND ' . pg_product_no_zone_where($ids) . ' AND EXISTS (' . pg_product_zones_reaching_sql() . ')',
        $ids);
    $marked = array();

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $marked[(int) $row['id']] = true;
    }

    return $marked;
}

/**
 * The sentence over the list of a store that ships and has no shipping zone
 * with a country: its checkout finds no address any shippable product goes
 * to. It stands in place of a pill on every row. The first zone made is given
 * to the shippable products without one (pg_store_zone_first_products_sql());
 * a store whose zones have no country is sent to them instead.
 *
 * @param bool $ships     whether the store ships
 * @param bool $has_zone  whether it has a shipping zone with a country
 * @param int  $shippable the number of its shippable products
 * @param bool $any_zone  whether it has a zone, with a country or not
 * @return string HTML, '' when there is nothing to say
 */
function pg_product_list_store_no_zone_html($ships, $has_zone, $shippable, $any_zone = false)
{
    if (!$ships || $has_zone || ((int) $shippable < 1)) {
        return '';
    }

    $text = $any_zone
        ? lang('No shipping zone has a country, so no shippable product can be sent to any address.')
        : lang('The store has no shipping zone, so no shippable product can be sent to any address. The first zone you create is given to all of them.');

    return '<div class="alert theme-warning d-flex flex-wrap align-items-center gap-3 mb-5" role="status">
        <span><i class="bi bi-exclamation-triangle me-3" aria-hidden="true"></i>' . h($text) . '</span>
        <a class="alert-link" href="' . ($any_zone ? 'view_zones.php' : 'add_zone.php') . '">' . h($any_zone ? lang('All Shipping Zones') : lang('Create a zone')) . '</a>
    </div>';
}

/**
 * pg_product_list_store_no_zone_html() of this store.
 *
 * @return string
 */
function pg_product_list_store_no_zone_notice()
{
    if (!pg_product_list_ships() || db_value(pg_product_zones_reaching_sql() . ' LIMIT 1')) {
        return '';
    }

    return pg_product_list_store_no_zone_html(true, false, db_value("SELECT COUNT(*) FROM products WHERE products.shippable = '1'" . pg_catalog_bin_live_sql('products')), (bool) db_value('SELECT id FROM zones LIMIT 1'));
}

/**
 * The answer to a quick edit with the "No zone" pill drawn again, for the
 * three values that decide it. The edited cell is filled in too when the
 * answer has none: a product just given a zone has left the view of those
 * without one, so the view's own row is gone. Pure.
 *
 * @param array      $saved pg_pb_quick_update()'s answer
 * @param string     $field the field that was edited
 * @param array|null $row   the product's row read again, null when it cannot be
 * @return array the answer for pg_list_edit_reply()
 */
function pg_product_list_edit_redrawn($saved, $field, $row)
{
    if (empty($saved['ok']) || !isset($row['cells']['id']) || !in_array($field, array('shippable', 'allowed_zones', 'disallowed_zones'), true)) {
        return $saved;
    }

    if (!isset($saved['html'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table_edit.php');

        $also = array('allowed_zones' => array('last_modified', 'disallowed_zones'), 'disallowed_zones' => array('last_modified', 'allowed_zones'));
        $saved += pg_list_table_edit_answer($row, $field, $also[$field] ?? array('last_modified'));
    }

    // The ID cell answers to the product code's name (data-pg-cell).
    $saved['cells']['name'] = array('html' => $row['cells']['id']['html'], 'class' => $row['cells']['id']['class']);

    return $saved;
}

/**
 * pg_product_list_edit_redrawn() with the row read as the view draws it,
 * whether or not the edit took the product out of the view.
 *
 * @param array  $saved      pg_pb_quick_update()'s answer
 * @param string $field      the field that was edited
 * @param int    $product_id
 * @param array  $user       the signed-in user
 * @param mixed  $filter     the list's view
 * @return array the answer for pg_list_edit_reply()
 */
function pg_product_list_edit_answer($saved, $field, $product_id, $user, $filter)
{
    if (empty($saved['ok']) || !in_array($field, array('shippable', 'allowed_zones', 'disallowed_zones'), true)) {
        return $saved;
    }

    $source = pg_product_list_source($user, array('filter' => $filter));

    if (!$source) {
        return $saved;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table_edit.php');

    $source['where'] = '1 = 1' . pg_catalog_bin_live_sql('products');

    return pg_product_list_edit_redrawn($saved, $field, pg_list_table_record_row($source, $product_id));
}

/**
 * The rows of a page: the pictures behind each cover and the zones of all
 * of them in one query each.
 *
 * @param array      $view     pg_product_list_view()'s answer
 * @param array      $products rows of pg_product_list_select()
 * @param array|null $choices  pg_pb_quick_edit_choices() of the user, for
 *                             a view that shows a column picked from them
 * @return array rows for the list table driver (pg_product_list_row())
 */
function pg_product_list_rows($view, $products, $choices = null)
{
    $ids = array_map('intval', array_column($products, 'id'));
    $barcodes = array();

    // Only a product with a barcode has a label to print.
    if (defined('BARCODE_ENABLED') && BARCODE_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_label.php');
        $barcodes = array_column(array_filter($products, function ($product) {
            return !empty($product['barcode_count']);
        }), 'id');
    }

    $products = pg_product_list_impacts($products);
    $more_images = ($view['show_image'] && $ids) ? pg_product_more_images($ids) : array();

    if ($view['show_image']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
        $products = pg_product_rows_pictures_shown($products, 'image_name', $more_images);
    }

    $context = array(
        'quick_edit' => pg_pb_quick_edit_columns($choices),
        'fields' => pg_pb_quick_edit_fields($choices),
        'more_images' => $more_images,
        // Read in the one view that is about it: it goes through the gallery.
        'picture_missing' => ($ids && ($view['filter'] === 'no_picture_products')) ? pg_products_picture_missing($ids) : array(),
        'no_zone' => pg_product_list_no_zone_ids($products),
        'labels' => $barcodes ? pg_product_label_data($barcodes) : array(),
        'zones' => array_intersect(array('allowed_zones', 'disallowed_zones'), $view['columns']) ? pg_product_list_zones($ids) : array(),
    );

    $rows = array();

    foreach ($products as $product) {
        $rows[] = pg_product_list_row($product, $view, $context);
    }

    return $rows;
}

/**
 * A day count as the list shows it: '1 day', '30 days' (in Turkish '30 gün':
 * the count and the word are one key, so a language puts the noun the way it
 * follows a number). No count (NULL, empty or 0) shows nothing.
 *
 * @param mixed $days
 * @return string not escaped
 */
function pg_product_list_days($days)
{
    $days = trim((string) $days);

    if (($days === '') || ($days === '0')) {
        return '';
    }

    return lang(array('string' => ($days === '1') ? '{var:1} day' : '{var:1} days', 'vars' => array($days)));
}

/**
 * One row of the products list.
 *
 * @param array $product a row of pg_product_list_select()
 * @param array $view    pg_product_list_view()'s answer
 * @param array $context array('quick_edit' => pg_pb_quick_edit_columns(),
 *                       'fields' => pg_pb_quick_edit_fields() (the ones
 *                       without choices when left out),
 *                       'more_images' => pg_product_more_images(),
 *                       'picture_missing' => pg_products_picture_missing(),
 *                       'no_zone' => pg_product_list_no_zone_ids(),
 *                       'labels' => pg_product_label_data(),
 *                       'zones' => pg_product_list_zones())
 * @return array array('id', 'class', 'cells' => column key => pg_list_cell(),
 *               'ref' => pg_list_table_ref())
 */
function pg_product_list_row($product, $view, $context)
{
    $id = (int) $product['id'];
    $quick_edit = $context['quick_edit'];
    // The icon's letters are not read out: its name is.
    $check = '<span class="material-icons" role="img" aria-label="' . h(lang('Yes')) . '">task_alt</span>';
    $barcodes = defined('BARCODE_ENABLED') && BARCODE_ENABLED && !empty($product['barcode_count']);

    // The cells a quick edit can change, drawn by the same function that
    // draws them again in the answer to an edit.
    $list_cells = pg_pb_list_cells($product);

    $edit = function ($field, $html, $class) use ($quick_edit, $id, $product) {
        return pg_list_cell($html, $class, pg_list_edit_cell_attributes($quick_edit, $field, $id, pg_pb_quick_edit_value($field, $product)));
    };

    $buttons = '<a class="pg-icon-button pg-icon-button-sm" href="edit_product.php?id=' . $id . '" title="' . h(lang('Edit')) . '" aria-label="' . h(lang('Edit')) . '"><i class="bi bi-pencil" aria-hidden="true"></i></a>';
    $menu = '';

    if ($barcodes) {
        // What the label prints beside the barcode (pgPrintProductBarcode()).
        $label = $context['labels'][$id] ?? array();

        $menu .= '<li><button type="button" class="menu-item" data-pg-barcode-product="' . h(encode_json($label)) . '" onclick="pgPrintProductBarcode(' . $id . ', this)"><i class="bi bi-printer me-3" aria-hidden="true"></i>' . h(lang('Print Barcode')) . '</button></li>';
    }

    // Print Barcode and "Ask the assistant" (the row's tag, below).
    $buttons .= ' ' . pg_list_row_ask_menu($menu);

    // Told in the view of products without a picture alone.
    $picture_gone = (($context['picture_missing'][$id] ?? '') === 'gone');

    // The name opens the product, from a click or a double-click or Enter
    // on the row (data-pg-open); the SEO column's bar opens the analysis.
    $cells = array(
        'id' => pg_list_cell(
            '<a class="pg-link-body-emphasis text-decoration-none" data-pg-open href="edit_product.php?id=' . $id . '">' . h($product['name']) . '</a>'
                . ($picture_gone ? '<div class="small fg-danger">' . h(lang('The picture\'s file was deleted')) . '</div>' : '')
                . (isset($context['no_zone'][$id]) ? '<div class="mt-1"><span class="pg-pill pg-tone-amber" title="' . h(pg_product_no_zone_text()) . '">' . h(lang('No zone')) . '</span></div>' : ''),
            $list_cells['name']['class'],
            array('data-pg-cell' => 'name')),
    );

    if ($view['show_image']) {
        $cells['image'] = pg_list_cell(pg_product_image_cell_content('product-' . $id, $product['image_name'], $product['name'], $product['short_description'], $context['more_images'][$id] ?? array()), 'align-middle');
    }

    $cells['seo'] = pg_list_table_seo_cell('product', $id, $product);

    foreach ($view['columns'] as $code) {
        switch ($code) {
            case 'short_description':
            case 'enabled':
            case 'price':
            case 'compare_at_price':
                $cells[$code] = $edit($code, $list_cells[$code]['html'], $list_cells[$code]['class']);
                break;

            case 'inventory_quantity':
                // Only a product that tracks stock has a count to change here.
                $stock = $list_cells['inventory_quantity'];
                $cells[$code] = ((string) $product['inventory'] === '1')
                    ? $edit('inventory_quantity', $stock['html'], $stock['class'])
                    : pg_list_cell($stock['html'], $stock['class'], array('title' => $stock['title']));
                break;

            case 'taxable':
                $cells[$code] = pg_list_cell(($product['taxable'] == 1) ? $check : '', 'align-middle text-center');
                break;

            case 'product_form':
                $cells[$code] = pg_list_cell(h($product['form_name']));
                break;

            case 'selection_type':
                $cells[$code] = pg_list_cell(pg_product_list_selection_types()[$product['selection_type']] ?? '');
                break;

            case 'default_quantity':
                $cells[$code] = pg_list_cell(h($product['default_quantity']), 'align-middle');
                break;

            case 'shippable':
                $cells[$code] = pg_list_cell(($product['shippable'] == 1) ? $check : '', 'align-middle text-center');
                break;

            case 'custom_field_1':
            case 'custom_field_2':
            case 'custom_field_3':
            case 'custom_field_4':
                $cells[$code] = pg_list_cell(h($product[$code]));
                break;

            case 'weight':
                // In the site's Units choice, as the product screen shows it.
                $cells[$code] = pg_list_cell(h(pg_measure_weight_text($product['weight'], pg_site_metric_units())), 'align-middle text-center');
                break;

            case 'pwp':
                $cells[$code] = pg_list_cell(h($product['primary_weight_points']), 'align-middle');
                break;

            case 'swp':
                $cells[$code] = pg_list_cell(h($product['secondary_weight_points']), 'align-middle');
                break;

            case 'dim':
                $cells[$code] = pg_list_cell(pg_measure_dimensions_text($product['length'], $product['width'], $product['height'], pg_site_metric_units()));
                break;

            case 'cont_req':
                $cells[$code] = pg_list_cell($product['container_required'] ? $check : '', 'align-middle text-center');
                break;

            case 'prep':
                $cells[$code] = pg_list_cell(h($product['preparation_time']), 'align-middle');
                break;

            case 'free_ship':
                $cells[$code] = pg_list_cell(($product['free_shipping'] == 1) ? $check : '', 'align-middle text-center');
                break;

            case 'extra_ship':
                $cells[$code] = pg_list_cell(pg_format_money($product['extra_shipping_cost'] / 100, BASE_CURRENCY_SYMBOL), 'align-middle text-end');
                break;

            case 'allowed_zones':
            case 'disallowed_zones':
                $names = $context['zones'][$id][($code == 'allowed_zones') ? 'allowed' : 'disallowed'] ?? array();
                $cells[$code] = pg_list_cell(implode(',<br />', array_map('h', $names)));
                break;

            case 'recurring_payment':
                $cells[$code] = pg_list_cell(($product['recurring'] == 1) ? $check : '', 'align-middle text-center');
                break;

            case 'start':
                $cells[$code] = pg_list_cell(h(((string) $product['recurring_start'] !== '0') ? pg_product_list_days($product['recurring_start']) : lang('Immediately')));
                break;

            case 'number_of_payments':
                $cells[$code] = pg_list_cell(h(((string) $product['number_of_payments'] !== '0') ? $product['number_of_payments'] : lang('Unlimited')), 'align-middle');
                break;

            case 'payment_period':
                $cells[$code] = pg_list_cell(h($product['payment_period']));
                break;

            case 'allow_to_schedule':
                $cells[$code] = pg_list_cell(($product['recurring_schedule_editable_by_customer'] == 1) ? $check : '', 'align-middle text-center');
                break;

            case 'set_start_page':
                $cells[$code] = pg_list_cell(((string) $product['grant_private_access'] === '1') ? h(pg_row_own_name((string) $product['start_page'], $product['send_to_page'])) : '');
                break;

            case 'grant_private_access':
                $cells[$code] = pg_list_cell(((string) $product['grant_private_access'] === '1') ? h(pg_row_own_name((string) $product['private_folder'], $product['private_folder_id'])) : '', 'align-middle ');
                break;

            case 'membership_renewal':
                $cells[$code] = pg_list_cell(h(pg_product_list_days($product['membership_renewal'])));
                break;

            case 'order_receipt_message':
                $cells[$code] = pg_list_cell(((string) $product['order_receipt_message'] !== '') ? $check : '', 'align-middle text-center');
                break;

            case 'order_receipt_bcc':
                $cells[$code] = pg_list_cell(h($product['order_receipt_bcc_email_address']));
                break;

            case 'email_page':
                $cells[$code] = pg_list_cell(h(pg_row_own_name((string) $product['email_page'], $product['email_page_id'])));
                break;

            case 'email_page_bcc':
                $cells[$code] = pg_list_cell(h($product['email_bcc']));
                break;

            case 'contact_group':
                $cells[$code] = pg_list_cell(h($product['contact_group_name']));
                break;

            case 'impact':
                $cells[$code] = pg_list_cell(pg_seo_render_impact($product), 'align-middle');
                break;

            case 'last_modified':
                $cells[$code] = pg_list_cell(pg_list_when($product['timestamp'], $product['user'] ?? ''));
                break;

            case 'out_of_stock_date':
                $cells[$code] = pg_list_cell(get_relative_time(array('timestamp' => $product['out_of_stock_timestamp'])));
                break;
        }
    }

    // What "Export this view to Excel" writes: the record's own figures and
    // moments, never the shown text read back. A cell with no figure (stock
    // not tracked, unlimited payments, no impact measured) keeps its text.
    $figures = array(
        // The code alone, without the words drawn under it.
        'id' => array('text', (string) $product['name']),
        'price' => array('money', (int) $product['price']),
        'compare_at_price' => array('money', pg_compare_at_price_value($product['compare_at_price'] ?? null)),
        'extra_ship' => array('money', $product['extra_shipping_cost'] ?? null),
        'inventory_quantity' => array('number', ((string) $product['inventory'] === '1') ? (int) $product['inventory_quantity'] : false),
        'default_quantity' => array('number', $product['default_quantity'] ?? null),
        'pwp' => array('number', $product['primary_weight_points'] ?? null),
        'swp' => array('number', $product['secondary_weight_points'] ?? null),
        'prep' => array('number', $product['preparation_time'] ?? null),
        'number_of_payments' => array('number', ((string) ($product['number_of_payments'] ?? '0') !== '0') ? $product['number_of_payments'] : false),
        'impact' => array('number', (isset($product['seo_impact']) && ($product['seo_impact'] !== null)) ? (int) $product['seo_impact'] : false),
        'last_modified' => array('datetime', (int) ($product['timestamp'] ?? 0) ?: null),
        'out_of_stock_date' => array('datetime', (int) ($product['out_of_stock_timestamp'] ?? 0) ?: null),
    );

    // A check column's icon has no text: "Yes" when ticked, else an empty
    // cell, as pg_list_table_check_cell() gives on the other lists.
    $ticked = array(
        'enabled' => (string) ($product['enabled'] ?? '') === '1',
        'taxable' => ($product['taxable'] ?? 0) == 1,
        'shippable' => ($product['shippable'] ?? 0) == 1,
        'cont_req' => !empty($product['container_required']),
        'free_ship' => ($product['free_shipping'] ?? 0) == 1,
        'recurring_payment' => ($product['recurring'] ?? 0) == 1,
        'allow_to_schedule' => ($product['recurring_schedule_editable_by_customer'] ?? 0) == 1,
        'order_receipt_message' => (string) ($product['order_receipt_message'] ?? '') !== '',
    );

    foreach ($ticked as $code => $on) {
        $figures[$code] = array('text', $on ? lang('Yes') : '');
    }

    foreach ($figures as $code => $figure) {
        if (isset($cells[$code]) && ($figure[1] !== false)) {
            $cells[$code] = pg_list_cell_export($cells[$code], $figure[0], $figure[1]);
        }
    }

    // Every other value the product screen changes opens as a field in
    // quick edit (pg_pb_quick_edit_fields()), where the product screen
    // would show it (pg_pb_quick_cell_editable()).
    $more = isset($context['fields']) ? $context['fields'] : pg_pb_quick_edit_more_fields();

    // The zone cells open with the product's allowed zones, read for the page.
    if (isset($context['zones'][$id])) {
        $product['allowed_zone_ids'] = implode(',', array_keys($context['zones'][$id]['allowed']));
    }

    foreach (array_keys($cells) as $code) {
        $field = pg_pb_quick_edit_field_of($code);

        if (isset($more[$field], $quick_edit[$field]) && pg_pb_quick_cell_editable($field, $product, $more)) {
            $attributes = pg_list_edit_cell_attributes($quick_edit, $field, $id, pg_pb_quick_edit_value($field, $product, $more));

            if ($attributes) {
                $cells[$code]['attributes'] = array_merge($cells[$code]['attributes'] ?? array(), array_map('strval', $attributes));
            }
        }
    }

    $cells['actions'] = pg_list_cell($buttons, 'align-middle action-buttons');

    // The row drags into the Assistant column's field as the product's tag.
    return array('id' => $id, 'class' => '', 'cells' => $cells, 'ref' => pg_list_table_ref('product', $id, (string) $product['name'], 'bi-box-seam'));
}

/**
 * The products list as the list table driver's source
 * (includes/fn/list_table.php), for the screen, the rows action and the
 * bulk actions (edit_products.php) alike. It is the screen's gate too: a
 * manager or above, or a user with the e-commerce right
 * (validate_ecommerce_access()); the same users change cells in place, on
 * the screen's own pg_list_edit_request() endpoint.
 *
 * @param array $user   the signed-in user
 * @param array $params the list's parameters: 'filter' (the view)
 * @return array|null pg_list_table_source(), or null when the user may not
 *                    open the list
 */
function pg_product_list_source($user, $params)
{
    if (!is_array($user) || (((int) ($user['role'] ?? 9) > 2) && empty($user['manage_ecommerce']))) {
        return null;
    }

    // The cells a quick edit changes are the product screen's (pg_pb_list_cells()).
    require_once(PG_FUNCTIONS_DIR . '/seo.php');
    require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    $view = pg_product_list_site_view(pg_product_list_filter_name((is_array($params) && isset($params['filter'])) ? $params['filter'] : ''));
    // The pages, folders and contact groups the user may pick, read only
    // for a view that shows a column chosen from them.
    $choices = array_intersect($view['columns'], pg_pb_quick_edit_choice_codes()) ? pg_pb_quick_edit_choices($user) : null;
    $quick_edit = pg_pb_quick_edit_columns($choices);

    return pg_list_table_source(array(
        'list' => 'view_products',
        'columns' => pg_product_list_columns($view, $quick_edit),
        'from' => 'products',
        'joins' => pg_product_list_joins(),
        'where' => $view['condition'],
        'id' => 'products.id',
        'id_order' => 'asc',
        'select' => pg_product_list_select($view),
        'search' => pg_product_list_search_columns($view),
        'levels' => $view['sort_levels'],
        'rows' => function ($records) use ($view, $choices) {
            return pg_product_list_rows($view, $records, $choices);
        },
        'params_out' => array('filter' => $view['filter']),
        'edit' => array('url' => 'view_products.php?filter=' . rawurlencode($view['filter']), 'columns' => $quick_edit),
        'edit_on' => (is_array($params) && !empty($params['quick'])),
    ));
}

/**
 * The products a bulk action of the list acts on (Modify Selected, Assign
 * Barcodes, Delete Selected): the selection the list table driver posted
 * (JSON), read with the list's own query and rights. A selection of ids is
 * read in the view the list showed, sent beside it; a condition carries
 * its view itself. A product in the Recycle Bin is on no view, so it is
 * never among them.
 *
 * @param array $user        the signed-in user
 * @param mixed $selection   the posted selection, JSON
 *                           (pg_list_table_selection_parse())
 * @param mixed $list_params the posted list parameters, JSON ('filter')
 * @return array|false|null product ids (empty when nothing or nothing
 *                          reachable was selected), false when the query
 *                          failed, null when the selection holds more than
 *                          10,000 products
 */
function pg_product_list_selected_ids($user, $selection, $list_params)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    $selection = pg_list_table_selection_parse(is_string($selection) ? json_decode($selection, true) : null, time());

    if ($selection === null) {
        return array();
    }

    $params = ($selection['mode'] === 'condition') ? $selection['params'] : json_decode(is_string($list_params) ? $list_params : '', true);
    $source = pg_product_list_source($user, is_array($params) ? $params : array());

    if ($source === null) {
        return array();
    }

    $selected = pg_list_table_selected_ids($source, $selection);

    if ($selected === false) {
        return false;
    }

    return $selected['more'] ? null : $selected['ids'];
}

/**
 * The Modify Selected dialog of the products list and the product group
 * screen (includes/templates/edit_products.php). Its fields belong to the
 * page's form by their form attribute, so Save posts them with that form's
 * selection to edit_products.php; the form carries the token, the action and
 * the selection fields. An empty pick list leaves its property alone.
 *
 * @param string $form_id the id of the page's form that posts the change
 * @param string $warning a warning shown above the fields (plain text), or ''
 * @return string HTML
 */
function pg_product_modify_dialog($form_id, $warning = '')
{
    $enabled_options = array(
        lang(array('string'=>'Select to change {var:1}','vars'=>array(lang('Status')) )) => '',
        lang('Enable') => '1',
        lang('Disable') => '0'
    );
    $price_change_method_options = pg_product_mass_price_method_options(BASE_CURRENCY_SYMBOL);
    $inventory_options = array(
        lang(array('string'=>'Select a {var:1}','vars'=>array(lang('Option for Track Inventory')) ))=>'',
        lang('Enable Track Inventory')=>'1',
        lang('Disable Track Inventory')=>'0',
    );
    $inventory_quantity_process_options = array(
        lang(array('string'=>'Select a {var:1}','vars'=>array(lang('Process')) ))=>'',
        lang('Enter an Inventory Quantity instead of the Current Inventory Quantity.')=>'value',
        lang('Increase Current Inventory Quantity (+)')=>'increase',
        lang('Decrease Current Inventory Quantity (-)')=>'decrease',
    );
    $tax_rate_method_options = array(
        lang(array('string'=>'Select a {var:1}','vars'=>array(lang('Process')) ))=>'',
        lang('Set the tax rate to the value below')=>'set',
        lang('Follow the tax zone (clear the product rate)')=>'zone',
    );

    // The zone lists only on a site that ships.
    $zones = ECOMMERCE_SHIPPING ? db_items("SELECT id, name FROM zones ORDER BY name") : null;

    // The locations a quantity change can go to, default first; none on a
    // site without stock locations.
    $stock_locations = pg_stock_screen_locations();

    // The shelf address, once the upgrade has added product_bins: set at
    // one location (the default without a choice) or cleared there.
    $shelf_options = pg_bins_ready() ? array(
        lang(array('string' => 'Select to change {var:1}', 'vars' => array(lang('Shelf address')))) => '',
        lang('Set to the value below') => 'set',
        lang('Clear the shelf address') => 'clear',
    ) : null;

    ob_start();
    require(PG_FUNCTIONS_DIR . '/includes/templates/edit_products.php');

    return (string) ob_get_clean();
}

/**
 * The query behind the main menu's Products count: the products the list's
 * "All Out of Stock Products" view shows (its own condition, never a copy),
 * one row a product as the list counts them, variants included, none in the
 * Recycle Bin.
 *
 * @param bool $catalog_bin whether products can be in the Recycle Bin
 * @return string
 */
function pg_product_out_of_stock_menu_sql($catalog_bin)
{
    return 'SELECT COUNT(products.id) FROM products WHERE ' . pg_product_out_of_stock_where()
        . ($catalog_bin ? " AND (products.recycled = '0')" : '');
}

/**
 * The main menu's Products count: the products out of stock, read once a
 * page and kept in the session for a minute, as the Orders count is, since
 * the menu is drawn on every panel page.
 *
 * @return int
 */
function pg_product_out_of_stock_menu_count()
{
    static $result = null;

    if ($result !== null) {
        return $result;
    }

    $kept = $_SESSION['software']['menu_counts']['out_of_stock'] ?? null;

    if (is_array($kept) && (($kept['at'] ?? 0) > (time() - 60)) && (($kept['at'] ?? 0) <= time())) {
        $result = (int) ($kept['count'] ?? 0);
        return $result;
    }

    $result = (int) db_value(pg_product_out_of_stock_menu_sql(pg_catalog_bin_ready()));

    if (isset($_SESSION)) {
        $_SESSION['software']['menu_counts']['out_of_stock'] = array('count' => $result, 'at' => time());
    }

    return $result;
}

/**
 * The notice a saved or a new product leaves on the next screen: the name
 * the operator typed (the short description), the SKU when it has none.
 * The Site Log keeps its own line.
 *
 * @param mixed $short_description  products.short_description
 * @param mixed $sku                products.name
 * @return string  HTML, for liveform->add_notice()
 */
function pg_product_saved_text($short_description, $sku)
{
    $name = trim((string) $short_description);

    return lang(array('string' => 'Product saved: {var:1}', 'vars' => array(h(($name !== '') ? $name : trim((string) $sku)))));
}

/**
 * pg_product_saved_text() of a stored product, and whether it is on sale
 * where no visitor finds it (product_shown_in.php).
 *
 * @param int $product_id
 * @return string HTML
 */
function pg_product_saved_notice($product_id)
{
    $product = db_item("SELECT name, short_description FROM products WHERE id = '" . (int) $product_id . "'");

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_shown_in.php');

    $no_group = pg_product_no_group_message($product_id);

    return pg_product_saved_text($product['short_description'] ?? '', $product['name'] ?? '') . (($no_group !== '') ? '. ' . $no_group : '');
}
