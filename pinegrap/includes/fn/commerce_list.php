<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The columns of the commerce lists on the list table driver: orders
 * (view_orders.php), gift cards (view_gift_cards.php) and key codes
 * (view_key_codes.php), read a batch at a time, and shipping methods
 * (view_shipping_methods.php), printed whole; and the dates and amounts of
 * their cells as the server's search reads them.
 *
 * A column's key is the code the screen's sort menu and pg_list_state() use,
 * so a heading click in the browser and the toolbar's sort menu keep the
 * same sort; a column the screen does not sort by is not sortable here. A
 * column that changes in place is keyed by its quick edit field, so the
 * answer to an edit finds the cells it names.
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
 * Column specs finished for a list: a column the screen's sort menu
 * does not offer is not sortable, and a column with a quick edit field gets
 * that field's input, a whole number and a decimal alike a number's.
 *
 * @param array $specs        key => spec, as pg_list_table_printed() takes them
 * @param array $sort_columns the screen's sort codes => label
 * @param array $quick_edit   the screen's pg_list_edit columns (field => definition)
 * @return array key => spec
 */
function pg_commerce_list_specs(array $specs, array $sort_columns, array $quick_edit)
{
    foreach ($specs as $key => $spec) {
        if (!isset($sort_columns[$key])) {
            $specs[$key]['sortable'] = false;
        }

        $type = $quick_edit[$key]['type'] ?? '';
        $type = in_array($type, array('integer', 'decimal'), true) ? 'number' : $type;

        if (in_array($type, pg_list_table_edit_kinds(), true)) {
            $specs[$key]['editable'] = $type;
        }
    }

    return $specs;
}

/**
 * A row's name as the link that opens its record (the driver opens it on a
 * double-click or Enter).
 *
 * @param string $url  the record's screen, relative to the panel
 * @param string $html the name, already escaped
 * @return string
 */
function pg_commerce_list_open_link($url, $html)
{
    return '<a href="' . h($url) . '" data-pg-open>' . $html . '</a>';
}

/**
 * A cell's date as SQL, written as date($pattern) and the panel language's
 * short names write it, for the search of a list read from the server. Pure
 * but for the names.
 *
 * @param callable $part    a MySQL date format ('%e') => the SQL of that part
 *                          of the cell's date
 * @param string   $pattern pg_date_pattern()'s answer, of D, j, M and Y
 * @return string
 */
function pg_commerce_list_date_sql($part, $pattern)
{
    $quote = function ($text) {
        return "'" . escape($text) . "'";
    };
    $tokens = array(
        'D' => 'ELT(' . $part('%w') . ' + 1, ' . implode(', ', array_map($quote, pg_commerce_list_day_names())) . ')',
        'j' => $part('%e'),
        'M' => 'ELT(' . $part('%c') . ', ' . implode(', ', array_map($quote, pg_short_month_names())) . ')',
        'Y' => $part('%Y'),
    );
    $parts = array();

    foreach (preg_split('/([DjMY])/', (string) $pattern, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $piece) {
        $parts[] = $tokens[$piece] ?? $quote($piece);
    }

    return 'CONCAT(' . implode(', ', $parts) . ')';
}

/** The short day names in the panel language, Sunday first. */
function pg_commerce_list_day_names()
{
    return array(lang('Sun'), lang('Mon'), lang('Tue'), lang('Wed'), lang('Thu'), lang('Fri'), lang('Sat'));
}

/**
 * The searched word when a shown date can hold it, else '', so the dates are
 * written out for every record only when a date is looked for: each piece is
 * a number of at most four digits or a part of a short day or month name.
 *
 * @param mixed $term
 * @return string
 */
function pg_commerce_list_date_term($term)
{
    $term = (string) $term;
    $pieces = preg_split('/[\s.,]+/u', $term, -1, PREG_SPLIT_NO_EMPTY);

    foreach ($pieces ? $pieces : array() as $piece) {
        if (preg_match('/^[0-9]{1,4}$/', $piece)) {
            continue;
        }

        $known = false;

        foreach (array_merge(pg_commerce_list_day_names(), array_values(pg_short_month_names())) as $name) {
            $known = $known || (mb_stripos(pg_list_search_bare($name), pg_list_search_bare($piece), 0, 'UTF-8') !== false);
        }

        if (!$known) {
            return '';
        }
    }

    return $pieces ? $term : '';
}

/**
 * The search column of a day (a DATE), as get_absolute_time() shows it; a
 * day that is not set shows nothing.
 *
 * @param string $column SQL expression of the DATE
 * @return array a pg_list_search_where() column
 */
function pg_commerce_list_day_search($column)
{
    $date = pg_commerce_list_date_sql(function ($format) use ($column) {
        return 'DATE_FORMAT(' . $column . ", '" . $format . "')";
    }, pg_date_pattern('short', DATE_FORMAT));

    return array('expr' => 'IF(YEAR(' . $column . ") = 0, '', " . $date . ')', 'term' => 'pg_commerce_list_date_term');
}

/**
 * The search column of a moment (Unix seconds), as get_relative_time()
 * shows one older than a month: its date in the reader's time zone.
 *
 * @param string   $column SQL expression of the timestamp
 * @param int|null $now
 * @return array a pg_list_search_where() column
 */
function pg_commerce_list_moment_search($column, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $zone = pg_time_uses_user_zone(array()) ? (string) USER_TIMEZONE : null;

    // The clock changes of ten years; an older moment takes the first
    // year's, an hour off at the most.
    $date = pg_commerce_list_date_sql(function ($format) use ($column, $now, $zone) {
        return pg_site_time_sql($column, $format, $now - 315360000, $now, $zone);
    }, pg_date_pattern('plain', DATE_FORMAT));

    return array('expr' => 'IF(' . $column . " = 0, '', " . $date . ')', 'term' => 'pg_commerce_list_date_term');
}

/**
 * The search column of an amount (minor units), as pg_format_money() shows
 * it with the base currency's symbol.
 *
 * @param string $column SQL expression of the amount
 * @return array a pg_list_search_where() column
 */
function pg_commerce_list_amount_search($column)
{
    $separators = pg_number_separators();
    $symbol = defined('BASE_CURRENCY_SYMBOL') ? html_entity_decode((string) BASE_CURRENCY_SYMBOL, ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
    $amount = 'FORMAT(' . $column . ' / 100, 2)';

    return array(
        'expr' => ($separators['thousands'] === '') ? 'REPLACE(' . $amount . ", ',', '')" : $amount,
        'term' => function ($term) use ($separators, $symbol) {
            return pg_order_page_list_amount_term($term, $separators, $symbol);
        },
    );
}

/**
 * The columns that find a text whatever I, İ, ı or i it is typed with, as
 * the search of a list printed whole does on every panel: "yilmaz" finds
 * "Yılmaz". On a Turkish panel pg_list_search_where() adds the same itself.
 *
 * @param array $columns SQL expressions
 * @return array pg_list_search_where() columns
 */
function pg_commerce_list_letter_i_search(array $columns)
{
    if (pg_list_search_turkish_charset() !== '') {
        return array();
    }

    $charset = pg_list_search_connection_charset();
    $charset = ($charset === '') ? 'utf8mb4' : $charset;

    return array_map(function ($column) use ($charset) {
        return array(
            'expr' => 'REPLACE(REPLACE(CONVERT(' . $column . ' USING ' . $charset . "), 'İ', 'i'), 'ı', 'i')",
            'term' => 'pg_commerce_list_letter_i_term',
        );
    }, array_values($columns));
}

/** The word with its I letters as one, '' for a word without any. */
function pg_commerce_list_letter_i_term($term)
{
    return preg_match('/[iIıİ]/u', (string) $term) ? pg_list_search_fold($term) : '';
}

/**
 * What a text column sorts by, in the order the browser sorts a list printed
 * whole: a text that begins with a number by that number ("9 Oak Street"
 * before "10 Oak Street"), and on a Turkish panel by the Turkish alphabet
 * ("Çanta" after "Cam", not among the C's).
 *
 * @param string      $column  SQL expression of the text
 * @param string|null $turkish pg_list_search_turkish_charset(), null to ask it
 * @return string
 */
function pg_commerce_list_text_sort_sql($column, $turkish = null)
{
    $turkish = ($turkish === null) ? pg_list_search_turkish_charset() : (string) $turkish;
    $sql = 'IF(' . $column . " REGEXP '^[0-9]', CONCAT(LPAD(CAST(" . $column . " AS UNSIGNED), 20, '0'), ' ', " . $column . '), ' . $column . ')';

    return ($turkish === '') ? $sql : 'CONVERT(' . $sql . ' USING ' . $turkish . ') COLLATE ' . $turkish . '_turkish_ci';
}

/**
 * The name behind "by ..." in a Created or Last Modified cell.
 *
 * @param string $column SQL expression of the user id
 * @return string
 */
function pg_commerce_list_username_sql($column)
{
    return '(SELECT pg_u.user_username FROM user AS pg_u WHERE pg_u.user_id = ' . $column . ')';
}

/**
 * Whether the user may open the gift card and key code lists: the screens'
 * own gate (validate_ecommerce_access()).
 *
 * @param mixed $user validate_user()'s answer
 * @return bool
 */
function pg_commerce_list_allowed($user)
{
    return is_array($user) && (((int) ($user['role'] ?? 9) < 3) || !empty($user['manage_ecommerce']));
}

/**
 * The records of a batch in its order, read by the list's own row query. The
 * driver reads only the ids, so a sort never carries the notes along.
 *
 * @param array  $records the driver's records, each with 'id'
 * @param string $sql     the row query, without a condition
 * @param string $id      the id's column in it
 * @return array
 */
function pg_commerce_list_records(array $records, $sql, $id)
{
    $ids = array_map('intval', array_column($records, 'id'));

    if (!$ids) {
        return array();
    }

    $rows = array_column((array) db_items($sql . ' WHERE ' . $id . ' IN (' . implode(', ', $ids) . ')'), null, 'id');
    $ordered = array();

    foreach ($ids as $number) {
        if (isset($rows[$number])) {
            $ordered[] = $rows[$number];
        }
    }

    return $ordered;
}

/**
 * The orders list's columns: the order (its number, or the billing name of
 * a cart that has none), then the default set (Order Date, Customer,
 * Status, Payment, Shipping, Items, Total), the columns the list always had
 * off until the user shows them, and Action last. Affiliate Code only while
 * the affiliate program is on; Profit (the order's net profit) only for a
 * user who may see it (erp_order_profit_shown()).
 *
 * @param bool   $affiliate    whether the affiliate program is on
 * @param string $member_label the site's name for the member id
 * @param bool   $profit       whether the profit column is drawn
 * @return array key => spec
 */
function pg_order_list_columns($affiliate, $member_label, $profit = false)
{
    $specs = array(
        'order_number' => array('heading' => lang('Order Number'), 'kind' => 'link'),
        'order_date' => array('heading' => lang('Order Date'), 'kind' => 'date', 'card' => true),
        'customer' => array('heading' => lang('Customer'), 'card' => true),
        'status' => array('heading' => lang('Status'), 'kind' => 'badge', 'card' => true),
        'payment' => array('heading' => lang('Payment'), 'kind' => 'badge'),
        'shipping' => array('heading' => lang('Shipping'), 'kind' => 'badge'),
        'items' => array('heading' => lang('Products')),
        'total' => array('heading' => lang('Total'), 'kind' => 'money', 'card' => true),
        'first_name' => array('heading' => lang('First Name'), 'hidden' => true),
        'last_name' => array('heading' => lang('Last Name'), 'hidden' => true),
        'type' => array('heading' => lang('Type'), 'hidden' => true),
        'user' => array('heading' => lang('User'), 'hidden' => true),
        'tracking_code' => array('heading' => lang('Tracking Code'), 'hidden' => true),
        'member_id' => array('heading' => (string) $member_label, 'hidden' => true),
        'affiliate_code' => array('heading' => lang('Affiliate Code'), 'hidden' => true),
        'card_data' => array('heading' => lang('Card Data'), 'kind' => 'check', 'hidden' => true),
        'profit' => array('heading' => lang('Profit'), 'kind' => 'money', 'hidden' => true),
        'actions' => array('heading' => lang('Action'), 'kind' => 'actions'),
    );

    if (!$affiliate) {
        unset($specs['affiliate_code']);
    }

    if (!$profit) {
        unset($specs['profit']);
    }

    return $specs;
}

/**
 * The gift card list's columns.
 *
 * @return array key => spec
 */
function pg_gift_card_list_columns()
{
    return array(
        'code' => array('heading' => lang('Code'), 'kind' => 'link'),
        'balance' => array('heading' => lang('Balance'), 'kind' => 'money'),
        'original_amount' => array('heading' => lang('Original Amt'), 'kind' => 'money'),
        'expiration_date' => array('heading' => lang('Expiration Date'), 'kind' => 'date'),
        'notes' => array('heading' => lang('Notes')),
        'from' => array('heading' => lang('From')),
        'recipient' => array('heading' => lang('Recipient')),
        'delivery_date' => array('heading' => lang('Delivery Date'), 'kind' => 'date'),
        'created' => array('heading' => lang('Created'), 'kind' => 'date'),
        'last_modified' => array('heading' => lang('Last Modified'), 'kind' => 'date'),
    );
}

/**
 * The key code list's columns.
 *
 * @return array key => spec
 */
function pg_key_code_list_columns()
{
    return array(
        'code' => array('heading' => lang('Key Code'), 'kind' => 'link'),
        'offer_code' => array('heading' => lang('Offer Code')),
        'offer_message' => array('heading' => lang('Offer Message')),
        'enabled' => array('heading' => lang('Enabled'), 'kind' => 'check'),
        'expiration_date' => array('heading' => lang('Expiration Date'), 'kind' => 'date'),
        'notes' => array('heading' => lang('Notes')),
        'single_use' => array('heading' => lang('Single-Use'), 'kind' => 'check'),
        'report' => array('heading' => lang('Report'), 'kind' => 'badge'),
        'last_modified' => array('heading' => lang('Last Modified'), 'kind' => 'date'),
    );
}

/**
 * The shipping method list's columns. Service and Real-Time Rate only while
 * a method has a service, after the rates: most methods have neither, and a
 * phone's card shows the first four columns after the name.
 *
 * @param bool $has_service pg_shipping_method_list_has_service()
 * @return array key => spec
 */
function pg_shipping_method_list_columns($has_service)
{
    $specs = array(
        'name' => array('heading' => lang('Name'), 'kind' => 'link'),
        'message' => array('heading' => lang('Message')),
        'code' => array('heading' => lang('Code'), 'kind' => 'badge'),
        'base_rate' => array('heading' => lang('Base Rate'), 'kind' => 'money'),
        'primary_weight_rate' => array('heading' => lang('Primary Weight Rate'), 'kind' => 'money'),
        'secondary_weight_rate' => array('heading' => lang('Secondary Weight Rate'), 'kind' => 'money'),
        'item_rate' => array('heading' => lang('Item Rate'), 'kind' => 'money'),
        'service' => array('heading' => lang('Service')),
        'realtime_rate' => array('heading' => lang('Real-Time Rate'), 'kind' => 'check'),
        'handling' => array('heading' => lang('Handling'), 'kind' => 'number'),
        'transit' => array('heading' => lang('Transit'), 'kind' => 'number'),
        'street' => array('heading' => lang('Street'), 'kind' => 'check'),
        'po_box' => array('heading' => lang('PO Box'), 'kind' => 'check'),
        'zones' => array('heading' => lang('Shipping Zone')),
        'protected' => array('heading' => lang('Protected'), 'kind' => 'check'),
        'last_modified' => array('heading' => lang('Last Modified'), 'kind' => 'date'),
    );

    if (!$has_service) {
        unset($specs['service'], $specs['realtime_rate']);
    }

    return $specs;
}

/**
 * The product attribute columns that change in place: the name and the
 * label. The options are a list of their own and change on the attribute's
 * screen.
 *
 * @return array field => definition (pg_list_edit_parse())
 */
function pg_product_attribute_edit_columns()
{
    return array(
        'name' => array('type' => 'text', 'label' => lang('Name'), 'max' => 100, 'required' => true),
        'label' => array('type' => 'text', 'label' => lang('Label'), 'max' => 255),
    );
}

/**
 * The product attributes list's columns; kind and use on a site that has
 * them.
 *
 * @return array key => spec
 */
function pg_product_attribute_list_columns()
{
    $columns = array(
        'name' => array('heading' => lang('Name'), 'editable' => 'text'),
        'label' => array('heading' => lang('Label'), 'editable' => 'text'),
    );

    if (pg_product_attribute_kinds_ready()) {
        $columns['kind'] = array('heading' => lang('Kind'));
        $columns['role'] = array('heading' => lang('What for'));
    }

    return $columns + array(
        'options' => array('heading' => lang('Options')),
        'created' => array('heading' => lang('Created'), 'kind' => 'date'),
        'last_modified' => array('heading' => lang('Last Modified'), 'kind' => 'date'),
    );
}

/**
 * The product attributes read for the list, each with its option labels in
 * their order and, on a site that has kinds, its settings and what its
 * options are drawn from: every one, or the one asked for.
 *
 * @param int $id 0 for all
 * @return array
 */
function pg_product_attribute_list_rows($id = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

    $rows = db_items(
        "SELECT
            product_attributes.id, product_attributes.name, product_attributes.label,
            product_attributes.created_timestamp, product_attributes.last_modified_timestamp,
            created_user.user_username AS created_username,
            last_modified_user.user_username AS last_modified_username
        FROM product_attributes
        LEFT JOIN user AS created_user ON product_attributes.created_user_id = created_user.user_id
        LEFT JOIN user AS last_modified_user ON product_attributes.last_modified_user_id = last_modified_user.user_id
        " . ($id ? "WHERE product_attributes.id = '" . (int) $id . "'" : "") . "
        ORDER BY product_attributes.name") ?: array();
    $ready = pg_product_attribute_kinds_ready();
    $options = array();
    $all = array();

    foreach ((db_items("SELECT product_attribute_id, label, no_value" . ($ready ? ", color, color2, image_name" : "") . " FROM product_attribute_options" . ($id ? " WHERE product_attribute_id = '" . (int) $id . "'" : "") . " ORDER BY sort_order") ?: array()) as $option) {
        $option['label'] = (string) $option['label'] . ($option['no_value'] ? lang(' [\'No Thanks\' Option]') : '');
        $all[] = $option;
    }

    // A picture deleted in the File Manager is no picture; the files are
    // asked once for every option.
    foreach ($ready ? pg_product_rows_pictures_shown($all) : $all as $option) {
        $options[(int) $option['product_attribute_id']][] = $option;
    }

    foreach ($rows as $index => $row) {
        $own = $options[(int) $row['id']] ?? array();
        $rows[$index]['options'] = array_column($own, 'label');

        if ($ready) {
            $rows[$index]['setting'] = pg_product_attribute_setting($row['id']);
            $rows[$index]['drawn'] = $own;
        }
    }

    return $rows;
}

/**
 * A product attribute row's cells. An attribute without a label says so.
 *
 * @param array $row        pg_product_attribute_list_rows()
 * @param array $quick_edit field => definition, empty for none
 * @return array key => pg_list_cell()
 */
function pg_product_attribute_list_cells(array $row, array $quick_edit)
{
    $id = (int) $row['id'];
    $options = h(implode(', ', $row['options']));
    $kind_cells = array();

    if (isset($row['setting'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds_write.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_sample.php');

        $words = pg_product_attribute_words();
        $role = h($words[$row['setting']['role']]);
        $options = pg_product_attribute_samples($row['setting']['kind'], $row['drawn'], $row['setting']['unit']);
        $kind_cells = array(
            'kind' => pg_list_cell('<span class="pg-pill pg-tone-gray">' . h($words[$row['setting']['kind']]) . '</span>', 'align-middle'),
            'role' => pg_list_cell(($row['setting']['role'] === PG_ATTRIBUTE_ROLE_VIEW) ? '<span class="pg-pill pg-tone-teal">' . $role . '</span>' : $role, 'align-middle'),
        );
    }

    return array(
        'name' => pg_list_cell(pg_commerce_list_open_link('edit_product_attribute.php?id=' . $id, h($row['name'])), 'align-middle', pg_list_edit_cell_attributes($quick_edit, 'name', $id, $row['name'])),
        'label' => pg_list_cell((trim((string) $row['label']) !== '') ? h($row['label']) : '<span class="fg-danger">[' . h(lang('No Label')) . ']</span>', 'align-middle', pg_list_edit_cell_attributes($quick_edit, 'label', $id, $row['label'])),
    ) + $kind_cells + array(
        'options' => pg_list_cell($options, 'align-middle', array('data-pg-sort-value' => count($row['options']) . ' ' . implode(', ', $row['options']))),
        'created' => pg_list_table_when_cell($row['created_timestamp'], (string) ($row['created_username'] ?? '')),
        'last_modified' => pg_list_table_when_cell($row['last_modified_timestamp'], (string) ($row['last_modified_username'] ?? '')),
    );
}

/**
 * Writes a product attribute's name or label changed on the list: a name is
 * not used by another attribute, as on the attribute's screen.
 *
 * @param int    $id
 * @param string $field
 * @param mixed  $value pg_list_edit_parse()'s value
 * @param int    $user_id
 * @return array the answer pg_list_edit_reply() sends
 */
function pg_product_attribute_quick_update($id, $field, $value, $user_id)
{
    $quick_edit = pg_product_attribute_edit_columns();
    $rows = pg_product_attribute_list_rows((int) $id);

    if (!$rows || !isset($quick_edit[$field])) {
        return array('ok' => false, 'code' => 'invalid', 'message' => lang('Record not found.'));
    }

    $value = (string) $value;

    if (($field === 'name') && ((int) db_value("SELECT COUNT(*) FROM product_attributes WHERE name = '" . e($value) . "' AND id != '" . (int) $id . "'") > 0)) {
        return array('ok' => false, 'code' => 'invalid', 'message' => lang('Sorry, the name that you entered is already in use, so please enter a different name.'));
    }

    $audit_before = pg_audit_attribute((int) $id);
    db_q("UPDATE product_attributes SET `" . (($field === 'name') ? 'name' : 'label') . "` = ?, last_modified_user_id = ?, last_modified_timestamp = UNIX_TIMESTAMP() WHERE id = ?",
        array($value, (string) (int) $user_id, (string) (int) $id)) or output_error('Query failed.');
    pg_audit_attribute_record('update', (int) $id, $audit_before);

    log_activity(lang(array('string' => '{var:1} ({var:2}) was modified', 'vars' => array(lang('product attribute'), ($field === 'name') ? $value : $rows[0]['name']))), $_SESSION['sessionusername'] ?? '');

    $cells = pg_product_attribute_list_cells(pg_product_attribute_list_rows((int) $id)[0], $quick_edit);

    return array('ok' => true, 'value' => $value, 'html' => $cells[$field]['html'], 'class' => $cells[$field]['class'],
        'cells' => array('last_modified' => array('html' => $cells['last_modified']['html'], 'class' => $cells['last_modified']['class'])));
}
