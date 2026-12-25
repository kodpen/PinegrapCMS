<?php

/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: what a template's preview draws where the site
// draws its records (pg_design_template_preview_html(), includes/fn/designer.php).
//
// Loaded by design_previews.php through require_once, never on its own.
//
// Nothing here reads a database: the installer draws the same preview before
// a site exists. A list's rows come from the samples the template ships: the
// products of its catalog's group for a product list, a form's
// sample_records for a record list. A list never has more rows than there
// are samples, so no two rows are the same record.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The page key a setting names ('{{tab:<key>}}'), '' for anything else.
function _pg_tpl_preview_tab_key($value)
{
    return (is_string($value) && preg_match('/^\{\{tab:([a-z0-9_-]+)\}\}$/', $value, $m)) ? $m[1] : '';
}

// The page of a template with this key, null when it has none.
function _pg_tpl_preview_page($tpl, $key)
{
    foreach ((isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $p) {
        if ((string)$p['key'] === (string)$key) return $p;
    }
    return null;
}

// The fields of the form on a template's page: lowercased name => field type
// ('date', 'date and time', 'time' or ''), from the controls the page and
// its widgets draw.
function _pg_tpl_preview_form_fields($tpl, $page_key)
{
    $types = array('date' => 'date', 'datetime-local' => 'date and time', 'time' => 'time');
    $fields = array();
    $walk = function ($node) use (&$walk, &$fields, $types) {
        if (!is_array($node)) return;
        if (isset($node['props']['tag']) && in_array($node['props']['tag'], array('input', 'select', 'textarea'), true)) {
            $attrs = array();
            foreach ((isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array() as $a) {
                if (isset($a['name'])) $attrs[(string)$a['name']] = isset($a['value']) ? (string)$a['value'] : '';
            }
            $name = isset($attrs['name']) ? mb_strtolower(preg_replace('/\[\]$/', '', $attrs['name']), 'UTF-8') : '';
            $type = isset($attrs['type']) ? $attrs['type'] : '';
            if ($name !== '' && !isset($fields[$name])) $fields[$name] = isset($types[$type]) ? $types[$type] : '';
        }
        foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) $walk($child);
    };
    $page = _pg_tpl_preview_page($tpl, $page_key);
    if ($page && isset($page['tree'])) $walk($page['tree']);
    foreach ((isset($tpl['widgets']) && is_array($tpl['widgets'])) ? $tpl['widgets'] : array() as $w) {
        if (isset($w['page'], $w['tree']) && (string)$w['page'] === (string)$page_key) $walk($w['tree']);
    }
    return $fields;
}

// The sample records of the form on a template's page, as Publish would make
// them (_pg_cf_seed_given_records()): each a map of lowercased field name =>
// value, a list of values joined by ', ', with the date it is made on. An
// empty array when the template ships none.
function _pg_tpl_preview_records($tpl, $page_key)
{
    $page = _pg_tpl_preview_page($tpl, $page_key);
    $source = ($page && isset($page['form']['sample_records'])) ? $page['form']['sample_records'] : null;
    if (!is_array($source)) return array();
    $out = array();
    foreach (array_slice(array_values($source), 0, 24) as $i => $record) {
        if (!is_array($record)) continue;
        $row = array();
        foreach ($record as $name => $value) {
            $list = array_filter(is_array($value) ? $value : array($value), 'is_scalar');
            $row[mb_strtolower((string)$name, 'UTF-8')] = trim(implode(', ', $list));
        }
        $made = date('Y-m-d H:i:s', pg_design_template_now() - ($i * 4 + 1) * 86400);
        foreach (array('submitted_date_and_time', 'last_modified_date_and_time', 'newest_activity_date_and_time') as $name) $row[$name] = $made;
        $out[] = $row;
    }
    return $out;
}

// Whether a sample record passes one filter of a record list. A filter on
// what the visit brings (an address value, the record shown) lets every
// record through, as a list page opened without one does; so does one on a
// value the site counts itself (views, comments), which no sample carries.
function _pg_tpl_preview_filter($record, $filter)
{
    $field = isset($filter['field']) ? mb_strtolower((string)$filter['field'], 'UTF-8') : '';
    $dynamic = isset($filter['dynamic_value']) ? (string)$filter['dynamic_value'] : '';
    $want = isset($filter['value']) && is_scalar($filter['value']) ? trim((string)$filter['value']) : '';
    if (!isset($record[$field])) return true;
    $have = $record[$field];
    $now = pg_design_template_now();
    if ($dynamic === 'current date') $want = date('Y-m-d', $now);
    elseif ($dynamic === 'current date and time') $want = date('Y-m-d H:i:s', $now);
    elseif ($dynamic === 'days ago') $want = date('Y-m-d', $now - (int)(isset($filter['dynamic_value_attribute']) ? $filter['dynamic_value_attribute'] : 0) * 86400);
    elseif ($dynamic !== '') return true;

    if (is_numeric($have) && is_numeric($want)) {
        $order = ((float)$have < (float)$want) ? -1 : (((float)$have > (float)$want) ? 1 : 0);
    } else {
        // A date against a moment is compared by its day.
        $a = str_replace('T', ' ', $have);
        $b = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $a) && strlen($want) > 10) ? substr($want, 0, 10) : $want;
        $order = strcmp(mb_strtolower($a, 'UTF-8'), mb_strtolower($b, 'UTF-8'));
    }
    $listed = in_array(mb_strtolower($want, 'UTF-8'), explode(', ', mb_strtolower($have, 'UTF-8')), true);
    switch (isset($filter['operator']) ? (string)$filter['operator'] : '') {
        case 'is equal to':                 return $order === 0 || $listed;
        case 'is not equal to':             return $order !== 0 && !$listed;
        case 'is less than':                return $have !== '' && $order < 0;
        case 'is less than or equal to':    return $have !== '' && $order <= 0;
        case 'is greater than':             return $have !== '' && $order > 0;
        case 'is greater than or equal to': return $have !== '' && $order >= 0;
        case 'contains':                    return $want === '' || mb_stripos($have, $want, 0, 'UTF-8') !== false;
        case 'does not contain':            return $want === '' || mb_stripos($have, $want, 0, 'UTF-8') === false;
    }
    return true;
}

// $rows sorted by the value $of reads from each, the template's own order
// where two are equal.
function _pg_tpl_preview_sort($rows, $of, $descending)
{
    $keyed = array();
    foreach (array_values($rows) as $i => $row) $keyed[] = array($of($row), $i, $row);
    usort($keyed, function ($a, $b) use ($descending) {
        $order = strnatcasecmp((string)$a[0], (string)$b[0]);
        if ($descending) $order = -$order;
        return $order !== 0 ? $order : $a[1] - $b[1];
    });
    return array_column($keyed, 2);
}

// A picture shipped beside a template (includes/design_templates/<id>/), as
// a data: address: the files there are served by no address, and the preview
// puts nothing in the file manager. '' when there is no such picture.
function _pg_tpl_preview_picture($tpl_id, $source)
{
    $source = basename((string)$source);
    if (!preg_match('/^[a-z0-9-]{1,64}$/', (string)$tpl_id) || !preg_match('/^[a-z0-9_-]+\.(jpg|jpeg|png|webp)$/', $source, $m)) return '';
    $path = PG_FUNCTIONS_DIR . '/includes/design_templates/' . $tpl_id . '/' . $source;
    if (!is_file($path)) return '';
    return 'data:image/' . ($m[1] === 'jpg' ? 'jpeg' : $m[1]) . ';base64,' . base64_encode((string)file_get_contents($path));
}

// The rows a product list shows: the products of its group in the template's
// catalog, in the list's order.
function _pg_tpl_preview_products($tpl, $config)
{
    $group = (isset($config['product_group_id']) && preg_match('/^\{\{product_group:([a-z0-9_-]+)\}\}$/', (string)$config['product_group_id'], $m)) ? $m[1] : '';
    $def = isset($tpl['catalog']['groups'][$group]) ? $tpl['catalog']['groups'][$group] : null;
    $products = (isset($def['products']) && is_array($def['products'])) ? array_values($def['products']) : array();
    $currency = defined('BASE_CURRENCY_CODE') ? strtoupper((string)BASE_CURRENCY_CODE) : 'USD';
    $price = function ($p) use ($currency) {
        $prices = (isset($p['price']) && is_array($p['price'])) ? $p['price'] : array();
        return (float)(isset($prices[$currency]) ? $prices[$currency] : (isset($prices['USD']) ? $prices['USD'] : 0));
    };
    $title = function ($p) {
        return isset($p['title']) ? (string)$p['title'] : (isset($p['sku']) ? (string)$p['sku'] : '');
    };
    $by = isset($config['order_by_field']) ? (string)$config['order_by_field'] : '';
    $descending = isset($config['order_by_direction']) && strtoupper((string)$config['order_by_direction']) === 'DESC';
    if ($by === 'price') $products = _pg_tpl_preview_sort($products, $price, $descending);
    elseif ($by === 'name' || $by === 'short_description') $products = _pg_tpl_preview_sort($products, $title, $descending);
    elseif ($descending) $products = array_reverse($products);

    $symbol = defined('BASE_CURRENCY_SYMBOL') ? (string)BASE_CURRENCY_SYMBOL : '$';
    $rows = array();
    foreach ($products as $p) {
        $rows[] = array(
            'values' => array(
                '__name'              => isset($p['sku']) ? (string)$p['sku'] : '',
                '__short_description' => $title($p),
                '__description'       => isset($p['description']) ? (string)$p['description'] : '',
                '__price'             => number_format($price($p), 2, '.', ''),
                '__price_formatted'   => pg_money_text($price($p), $symbol),
                '__reference_label'   => '',
                '__reference_price'   => '',
                '__out_of_stock_label' => '',
                '__preorder_label'    => '',
                '__category_name'     => isset($def['title']) ? (string)$def['title'] : '',
            ),
            'image' => isset($p['image']) ? (string)$p['image'] : '',
            'types' => array(),
            'flags' => array('catalog_item_is_featured' => !empty($p['featured'])),
        );
    }
    return $rows;
}

// The rows a record list shows: the sample records of its form that pass its
// filters, in its order. A field the form has and a record leaves out is
// empty, as on the site.
function _pg_tpl_preview_record_rows($tpl, $config)
{
    $form = _pg_tpl_preview_tab_key(isset($config['custom_form_page_id']) ? $config['custom_form_page_id'] : '');
    $records = ($form !== '') ? _pg_tpl_preview_records($tpl, $form) : array();
    if (!$records) return array();
    $fields = _pg_tpl_preview_form_fields($tpl, $form);
    foreach ($records as $i => $record) $records[$i] = $record + array_fill_keys(array_keys($fields), '');
    foreach ((isset($config['filters']) && is_array($config['filters'])) ? $config['filters'] : array() as $filter) {
        $records = array_filter($records, function ($record) use ($filter) {
            return _pg_tpl_preview_filter($record, (array)$filter);
        });
    }
    $by = isset($config['order_by_field']) ? mb_strtolower((string)$config['order_by_field'], 'UTF-8') : '';
    $descending = !isset($config['order_by_direction']) || strtoupper((string)$config['order_by_direction']) !== 'ASC';
    if (isset($fields[$by]) || substr($by, -14) === '_date_and_time') {
        $records = _pg_tpl_preview_sort($records, function ($record) use ($by) {
            return isset($record[$by]) ? $record[$by] : '';
        }, $descending);
    }
    $types = $fields;
    foreach (array('submitted_date_and_time', 'last_modified_date_and_time', 'newest_activity_date_and_time') as $name) $types[$name] = 'date and time';
    $rows = array();
    foreach ($records as $record) {
        $rows[] = array('values' => $record, 'image' => '', 'types' => $types, 'flags' => array());
    }
    return $rows;
}

/**
 * What a widget of a template draws its loop from in a preview.
 *
 * @param array $tpl  the template
 * @param array $w    the widget (an entry of its 'widgets')
 * @param int   $most the most rows a preview's list has
 * @return array 'config', 'total' (records found) and 'rows': one row a
 *               sample, at most $most and the list's own limit; one empty
 *               row (the card as the template writes it) for a list the
 *               template ships no matching sample for
 */
function _pg_tpl_preview_context($tpl, $w, $most = 3)
{
    $config = (isset($w['config']) && is_array($w['config'])) ? $w['config'] : array();
    $kind = pg_sw_widget_kind($config);
    $rows = array();
    if ($kind === 'catalog_listing') $rows = _pg_tpl_preview_products($tpl, $config);
    elseif ($kind === 'form_list_view') $rows = _pg_tpl_preview_record_rows($tpl, $config);
    $limit = isset($config['max_results']) ? (int)$config['max_results'] : 0;
    if ($limit > 0) $most = min($most, $limit);
    $total = $limit > 0 ? min($limit, count($rows)) : count($rows);
    $rows = array_slice($rows, 0, $most);
    foreach ($rows as $i => $row) {
        // Read here, for the rows drawn only.
        if ($kind === 'catalog_listing') {
            $rows[$i]['values']['__image_url'] = $row['image'] !== '' ? _pg_tpl_preview_picture(isset($tpl['id']) ? $tpl['id'] : '', $row['image']) : '';
            $rows[$i]['flags']['catalog_item_has_image'] = $rows[$i]['values']['__image_url'] !== '';
        }
        $rows[$i]['values']['__loop_index'] = (string)($i + 1);
        $rows[$i]['values']['__loop_count'] = (string)count($rows);
    }
    return array('config' => $config, 'total' => $total, 'rows' => $rows ? $rows : array(null), 'row' => null);
}

// The value a node's binding reads in a preview, as plain text; null when
// the template has no sample for it (the node keeps its own words).
// $prop: 'text', 'href', 'src' or 'alt'.
function _pg_tpl_preview_value($props, $prop, $tpl, $context)
{
    $token = $props['_bindings'][$prop];
    if (!is_string($token) || $token === '') return null;
    $spec = (isset($props['_bindParams'][$prop]) && is_array($props['_bindParams'][$prop])) ? $props['_bindParams'][$prop] : array();
    $config = $context ? $context['config'] : array();

    // A link to a page of the template: {{page:<key>}}, which becomes the
    // page's preview address, or '#' when no preview draws it.
    if ($prop === 'href') {
        $settings = array('__login_url' => 'login_page_id', '__back_url' => 'login_page_id', '__register_url' => 'register_page_id',
            '__forgot_password_url' => 'forgot_password_page_id', 'form_item_view' => 'detail_page_id', '__detail_url' => 'detail_page_id');
        $kinds = array('__login_url' => 'login_form', '__back_url' => 'login_form', '__register_url' => 'registration', '__forgot_password_url' => 'forgot_password');
        $key = '';
        if ($token === '__page_link') $key = _pg_tpl_preview_tab_key(isset($spec['page_id']) ? $spec['page_id'] : '');
        elseif (isset($settings[$token])) $key = _pg_tpl_preview_tab_key(isset($config[$settings[$token]]) ? $config[$settings[$token]] : '');
        if ($key === '' && isset($kinds[$token])) $key = _pg_tpl_preview_widget_page($tpl, $kinds[$token]);
        if ($key !== '') return '{{page:' . $key . '}}';
        if (isset($settings[$token]) || $token === '__page_link') return null;
    }
    if ($token === '__site_name') return '{{site_name}}';
    if (!$context) return null;
    $row = $context['row'];
    if (!$row) return ($token === '__result_count' && $context['rows'][0]) ? (string)$context['total'] : null;

    // A field of the record a reference field points at, by its label.
    if ($token === '__ref') {
        $field = isset($spec['field']) ? mb_strtolower((string)$spec['field'], 'UTF-8') : '';
        $label = isset($row['values'][$field]) ? mb_strtolower($row['values'][$field], 'UTF-8') : '';
        $show = isset($spec['show']) ? mb_strtolower((string)$spec['show'], 'UTF-8') : '';
        if ($label === '') return null;
        foreach (_pg_tpl_preview_records($tpl, _pg_tpl_preview_tab_key(isset($spec['page_id']) ? $spec['page_id'] : '')) as $record) {
            foreach (array('title', 'name') as $title) {
                if (isset($record[$title]) && mb_strtolower($record[$title], 'UTF-8') === $label) return isset($record[$show]) ? $record[$show] : '';
            }
        }
        return null;
    }
    $token = mb_strtolower($token, 'UTF-8');
    if (!isset($row['values'][$token])) return null;
    $value = $row['values'][$token];
    $type = isset($row['types'][$token]) ? $row['types'][$token] : '';
    $format = isset($props['_bindFormats'][$prop]) && is_string($props['_bindFormats'][$prop]) ? $props['_bindFormats'][$prop] : '';
    if ($value === '' || $prop !== 'text') return $value;
    if ($type === 'date' || $type === 'date and time') {
        $value = str_replace('T', ' ', $value);
        // "3 days ago" needs the site's settings; the installer has none yet.
        if ($format === 'relative' && !defined('DATE_FORMAT')) $format = '';
        if ($format === 'relative') {
            return html_entity_decode(strip_tags((string)get_relative_time(array('timestamp' => strtotime($value), 'format' => 'plain_text', 'type' => $type === 'date' ? 'date' : 'date_and_time'))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return (string)prepare_form_data_for_output($value, $type, false, $format !== '' ? $format : pg_sw_default_date_format($type));
    }
    if ($type === 'time') return (string)prepare_form_data_for_output($value, $type, false);
    // A rich text's words: a node's text is plain.
    if (strpos($value, '<') !== false) $value = trim(preg_replace('/\s+/u', ' ', strip_tags(str_replace('<', ' <', $value))));
    if ($format === '') return $value;
    return html_entity_decode(strip_tags(pg_sw_fill_value(h($value), $format)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

// The values a node's own words and attributes name - ^^field^^, or
// {{field}} in an attribute - filled from the row drawn. A name the row has
// no value for stays, for _pg_tpl_fill().
function _pg_tpl_preview_words($text, $row)
{
    if (!is_string($text) || (strpos($text, '^^') === false && strpos($text, '{{') === false)) return $text;
    return preg_replace_callback('/\^\^([^\^]+)\^\^(?:%%.*?%%)?|\{\{([a-z0-9_]+)\}\}/i', function ($m) use ($row) {
        $name = mb_strtolower($m[1] !== '' ? $m[1] : $m[2], 'UTF-8');
        return isset($row['values'][$name]) ? $row['values'][$name] : $m[0];
    }, $text);
}

/**
 * A node of a template drawn in a preview: its bindings turned into the
 * sample's values and dropped. A binding with no sample leaves the words and
 * the picture the template wrote.
 *
 * @param array      $node
 * @param array      $tpl
 * @param array|null $context _pg_tpl_preview_context() of the widget it is
 *                            in, with 'row' the row being drawn; null
 *                            outside a widget
 * @return array|null null for a node that is not shown
 */
function _pg_tpl_preview_bind($node, $tpl, $context)
{
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    $bindings = (isset($props['_bindings']) && is_array($props['_bindings'])) ? $props['_bindings'] : array();
    $row = $context ? $context['row'] : null;
    // What a link hands to the page it opens (?product=...) goes: the
    // preview's address of a page takes none.
    if (isset($props['href']) && is_string($props['href'])) {
        $node['props']['href'] = $props['href'] = preg_replace('/^(\{\{page:[a-z0-9_-]+\}\})\?[^#]*/', '$1', $props['href']);
    }
    // The page is in a frame: a field that takes the focus by itself would
    // take it from the tour's own bar.
    if (isset($props['_attrs']) && is_array($props['_attrs'])) {
        $node['props']['_attrs'] = $props['_attrs'] = array_values(array_filter($props['_attrs'], function ($a) {
            return !isset($a['name']) || $a['name'] !== 'autofocus';
        }));
    }
    if ($row) {
        foreach (array('text', 'href', 'src', 'alt') as $prop) {
            if (isset($props[$prop])) $node['props'][$prop] = $props[$prop] = _pg_tpl_preview_words($props[$prop], $row);
        }
        foreach ((isset($props['_attrs']) && is_array($props['_attrs'])) ? $props['_attrs'] : array() as $i => $a) {
            if (isset($a['value'])) $node['props']['_attrs'][$i]['value'] = $props['_attrs'][$i]['value'] = _pg_tpl_preview_words($a['value'], $row);
        }
    }
    if (!$bindings) return $node;

    if (isset($bindings['eo_visible_if'])) {
        $flag = (string)$bindings['eo_visible_if'];
        $on = ($row && isset($row['flags'][$flag])) ? $row['flags'][$flag] : _pg_tpl_preview_flag_on($flag);
        if (!$on) return null;
    }
    // Parts the site draws by its own settings (pg_design_template_visitor_pages()).
    if (isset($bindings['section']) && in_array($bindings['section'], array('guest', 'captcha', 'google_signin', 'google_signup', 'password_rules'), true)
        && $context && in_array(pg_sw_widget_kind($context['config']), array('login_form', 'registration', 'forgot_password'), true)) {
        return null;
    }
    // A value condition is tested when every value it reads is a sample's.
    if ($row && pg_sw_cond_present($props)) {
        $cond = pg_sw_cond_specs($props);
        $tests = array();
        foreach ($cond ? $cond['conds'] : array() as $c) {
            $token = mb_strtolower($c['token'], 'UTF-8');
            if (isset($row['values'][$token])) $tests[] = array($c['op'], $row['values'][$token], $c['operand']);
        }
        if ($cond && count($tests) === count($cond['conds']) && !pg_sw_cond_eval_all($cond['join'], $tests)) return null;
    }

    foreach (array('text', 'href', 'src', 'alt') as $prop) {
        if (!isset($bindings[$prop])) continue;
        $value = _pg_tpl_preview_value($props, $prop, $tpl, $context);
        if ($value !== null) $node['props'][$prop] = $value;
    }
    // The preview takes no order: its script answers the button instead
    // (_pg_tpl_preview_foot()).
    if (isset($bindings['action']) && $bindings['action'] === 'catalog_add_to_cart') {
        $cart = pg_design_template_cart_page($tpl);
        $node['props']['_attrs'] = array_merge((isset($props['_attrs']) && is_array($props['_attrs'])) ? $props['_attrs'] : array(),
            array(array('name' => 'data-pg-preview-cart', 'value' => $cart !== '' ? '{{page:' . $cart . '}}' : '')));
    }
    unset($node['props']['_bindings']);
    return $node;
}

// The page a template places its first widget of this kind on; '' for none.
function _pg_tpl_preview_widget_page($tpl, $kind)
{
    foreach ((isset($tpl['widgets']) && is_array($tpl['widgets'])) ? $tpl['widgets'] : array() as $w) {
        $page = isset($w['page']) ? (string)$w['page'] : '';
        if ($page !== '' && isset($w['config']) && pg_sw_widget_kind($w['config']) === $kind) return $page;
    }
    return '';
}

// Whether a preview can draw every page widget placed in $node: the ones
// with a layout of their own, and those $drawn names the kind of.
function _pg_tpl_preview_drawable($node, $tpl, $drawn)
{
    if (!is_array($node)) return true;
    if (isset($node['type']) && $node['type'] === 'shared_ref' && isset($node['props']['templateWidget'])) {
        $key = (string)$node['props']['templateWidget'];
        $w = isset($tpl['widgets'][$key]) ? $tpl['widgets'][$key] : null;
        if ($w && isset($w['tree']) && $w['tree'] === 'starter' && !empty($w['page'])
            && !in_array(pg_sw_widget_kind($w['config']), $drawn, true)) return false;
    }
    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
        if (!_pg_tpl_preview_drawable($child, $tpl, $drawn)) return false;
    }
    return true;
}

/**
 * The pages a visitor's own presses lead to that a preview can draw: sign
 * in, register, forgotten password, then the cart when it has a layout in the
 * template (pg_design_template_cart_page()): array(key => title). They are out of the site map, so pg_design_template_preview_pages()
 * does not list them.
 */
function pg_design_template_visitor_pages($tpl)
{
    $out = array();
    if (!is_array($tpl)) return $out;
    $kinds = array('login_form', 'registration', 'forgot_password');
    foreach ($kinds as $kind) {
        $page = _pg_tpl_preview_page($tpl, _pg_tpl_preview_widget_page($tpl, $kind));
        if (!$page || (isset($page['folder']) ? (string)$page['folder'] : '') !== 'public') continue;
        if (!_pg_tpl_requirement_met(isset($page['requires']) ? $page['requires'] : '')) continue;
        if (!isset($page['tree']) || !_pg_tpl_preview_drawable($page['tree'], $tpl, $kinds)) continue;
        $out[(string)$page['key']] = isset($page['title']) ? (string)$page['title'] : (string)$page['key'];
    }
    $cart = _pg_tpl_preview_page($tpl, pg_design_template_cart_page($tpl));
    if ($cart) $out[(string)$cart['key']] = isset($cart['title']) ? (string)$cart['title'] : (string)$cart['key'];
    return $out;
}

// The key of the template's cart page when a preview can draw it: one whose
// cart has a layout of its own in the template. '' otherwise.
function pg_design_template_cart_page($tpl)
{
    $page = _pg_tpl_preview_page($tpl, _pg_tpl_preview_widget_page($tpl, 'shopping_cart'));
    if (!$page || empty($page['tree']) || !_pg_tpl_requirement_met(isset($page['requires']) ? $page['requires'] : '')) return '';
    return _pg_tpl_preview_drawable($page['tree'], $tpl, array()) ? (string)$page['key'] : '';
}

// What a preview prints before </body> beside the page's own scripts:
// nothing on it is submitted, and a press on Add to Cart opens the
// template's cart page or says that no order is taken. The line is a live
// region, there from the start, so it is read out when it is filled. In the
// tour's frame (by its name) a link to another page of the template is asked
// of the tour (pg_design_tour_html()); elsewhere it opens as any link.
function _pg_tpl_preview_foot($html)
{
    $foot = '<script>document.addEventListener("submit",function(e){e.preventDefault();},true);'
        . 'function pgPreviewOpen(a){if(window.name!=="pg-design-tour"||parent===window)return false;var q;try{q=new URL(a,location.href).searchParams;}catch(x){return false;}'
        . 'if(!q.get("template")||!q.get("page"))return false;parent.postMessage({pgDesignPreviewOpen:q.get("page")},"*");return true;}'
        . 'document.addEventListener("click",function(e){var a=e.target.closest?e.target.closest("a[href]"):null;'
        . 'if(!a||a.getAttribute("href").charAt(0)==="#"||e.button||e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;if(pgPreviewOpen(a.href))e.preventDefault();});</script>';
    if (strpos($html, 'data-pg-preview-cart') === false) return $foot;
    return $foot . '<style>form [data-pg-preview-cart]{pointer-events:auto}'
        . '#pg-preview-note{position:fixed;left:50%;bottom:1.5rem;transform:translateX(-50%);z-index:2000;width:max-content;max-width:calc(100% - 2rem);'
        . 'padding:.75rem 1.25rem;border:1px solid #6b7280;border-radius:.5rem;background:#1f2937;color:#fff;font-size:1rem;line-height:1.4;text-align:center}'
        . '#pg-preview-note:empty{visibility:hidden}</style>'
        . '<div id="pg-preview-note" role="status" data-text="' . h(lang('This is a preview of the template: it takes no order.')) . '"></div>'
        . '<script>(function(){var n=document.getElementById("pg-preview-note"),t=0;document.addEventListener("click",function(e){'
        . 'var b=e.target.closest?e.target.closest("[data-pg-preview-cart]"):null;if(!b)return;e.preventDefault();e.stopPropagation();'
        . 'var a=b.getAttribute("data-pg-preview-cart");if(a&&a!=="#"){if(!pgPreviewOpen(a))location.href=a;return;}'
        . 'n.textContent=n.getAttribute("data-text");clearTimeout(t);t=setTimeout(function(){n.textContent="";},6000);},true);})();</script>';
}

/**
 * The layout of a sign-in widget the template leaves to the editor ('tree'
 * => 'starter'): twin of the login_form, registration and forgot_password
 * cases of _buildStarterTree() (style_designer.src.js), which no preview can
 * run. tests/design_preview_samples_test.php compares the two.
 *
 * @param string $kind pg_sw_widget_kind()
 * @return array|null null for any other kind
 */
/* @pg-site-output */
function _pg_tpl_preview_starter_tree($kind) {
    $mk = function ($type, $props, $children = array()) {
        return array('type' => $type, 'props' => $props, 'children' => $children);
    };
    $attrs = function ($list) {
        $out = array();
        foreach ($list as $name => $value) $out[] = array('name' => (string)$name, 'value' => (string)$value);
        return $out;
    };
    $label = function ($text, $id, $class = 'form-label', $bindings = null) use ($mk, $attrs) {
        $props = array('tag' => 'label', 'cssClass' => $class, 'text' => $text, 'customName' => lang('Label'), '_attrs' => $attrs(array('for' => $id)));
        if ($bindings) $props['_bindings'] = $bindings;
        return $mk('semantic', $props);
    };
    $field = function ($text, $id, $type, $name, $autocomplete, $extra = array(), $class = 'mb-3') use ($mk, $attrs, $label) {
        return $mk('semantic', array('tag' => 'div', 'cssClass' => $class, 'customName' => $text), array(
            $label($text, $id),
            $mk('semantic', array('tag' => 'input', 'cssClass' => 'form-control', 'id' => $id,
                '_attrs' => $attrs(array('type' => $type, 'name' => $name, 'required' => '', 'autocomplete' => $autocomplete) + $extra))),
        ));
    };
    $check = function ($text, $id, $name, $title, $class, $bindings = null) use ($mk, $attrs, $label) {
        return $mk('semantic', array('tag' => 'div', 'cssClass' => $class, 'customName' => $title), array(
            $mk('semantic', array('tag' => 'input', 'cssClass' => 'form-check-input', 'id' => $id,
                '_attrs' => $attrs(array('type' => 'checkbox', 'name' => $name, 'value' => '1')))),
            $label($text, $id, 'form-check-label', $bindings),
        ));
    };
    $link = function ($text, $token) use ($mk) {
        return $mk('content', array('contentType' => 'link', 'text' => $text, 'href' => '#', 'cssClass' => '', '_bindings' => array('href' => $token)));
    };
    $button = function ($text, $title) use ($mk, $attrs) {
        return $mk('semantic', array('tag' => 'button', 'cssClass' => 'btn btn-primary w-100', 'text' => $text, 'customName' => $title, '_attrs' => $attrs(array('type' => 'submit'))));
    };
    $box = function ($title, $class, $bindings, $children = array()) use ($mk) {
        $props = array('tag' => 'div', 'cssClass' => $class, 'customName' => $title);
        if ($bindings) $props['_bindings'] = $bindings;
        return $mk('semantic', $props, $children);
    };
    $heading = function ($text) use ($mk) {
        return $mk('content', array('contentType' => 'heading', 'tag' => 'h1', 'text' => $text, 'cssClass' => 'h4 card-title mb-1 text-center'));
    };
    $intro = function ($text, $bindings = null) use ($mk) {
        $props = array('contentType' => 'paragraph', 'text' => $text, 'cssClass' => 'text-muted text-center small mb-4');
        if ($bindings) $props['_bindings'] = $bindings;
        return $mk('content', $props);
    };
    $card = function ($title, $md, $lg, $children) use ($mk) {
        return $mk('root', array(), array($mk('container', array('fluid' => false, 'cssClass' => 'py-4'), array(
            $mk('row', array('gutter' => '', 'justify' => 'center', 'align' => '', 'cssClass' => ''), array(
                $mk('col', array('xs' => '12', 'sm' => '', 'md' => $md, 'lg' => $lg, 'xl' => '', 'xxl' => '', 'offsetXs' => '', 'offsetMd' => '', 'order' => '', 'cssClass' => ''), array(
                    $mk('semantic', array('tag' => 'div', 'cssClass' => 'card shadow-sm', 'customName' => $title), array(
                        $mk('semantic', array('tag' => 'div', 'cssClass' => 'card-body p-4', 'customName' => lang('Card Body')), $children),
                    )),
                    $mk('loop_area', array()),
                )),
            )),
        ))));
    };

    switch ((string)$kind) {
        case 'login_form':
            return $card(lang('Sign-in Card'), '6', '5', array(
                $heading(lang('Log In')),
                $intro(lang('Site name'), array('text' => '__site_name')),
                $field(lang('Email or user name'), 'f_login_email', 'text', 'email', 'username', array('autofocus' => '', 'spellcheck' => 'false')),
                $field(lang('Password'), 'f_login_password', 'password', 'password', 'current-password'),
                $check(lang('Remember me'), 'f_login_remember', 'remember_me', lang('Remember Me'), 'form-check mb-3'),
                $button(lang('Log In'), lang('Sign-in Button')),
                $box(lang('Links'), 'd-flex justify-content-between mt-3 small', null, array(
                    $link(lang('Forgot my password'), '__forgot_password_url'),
                    $link(lang('Create an account'), '__register_url'),
                )),
                $box(lang('Sign-in Buttons'), '', array('section' => 'google_signin')),
            ));
        case 'forgot_password':
            return $card(lang('Forgot Password Card'), '6', '5', array(
                $heading(lang('Forgot Password')),
                $intro(lang('Enter your email address and we will send you a password reset link.')),
                $field(lang('Email'), 'f_forgot_email', 'email', 'email', 'email', array('autofocus' => '')),
                $button(lang('Send the Reset Link'), lang('Send Button')),
                $box(lang('Links'), 'text-center mt-3 small', null, array($link(lang('Back to sign-in'), '__back_url'))),
            ));
        case 'registration':
            return $card(lang('Registration Card'), '8', '6', array(
                $heading(lang('Create Your Account')),
                $intro(lang('Site name'), array('text' => '__site_name')),
                $box(lang('Full Name'), 'row', null, array(
                    $field(lang('First Name'), 'f_register_first', 'text', 'first_name', 'given-name', array(), 'col-sm-6 mb-3'),
                    $field(lang('Last Name'), 'f_register_last', 'text', 'last_name', 'family-name', array(), 'col-sm-6 mb-3'),
                )),
                $field(lang('Email'), 'f_register_email', 'email', 'email', 'email', array('spellcheck' => 'false'), ' mb-3'),
                $box(lang('Password Rules'), 'mb-2', array('section' => 'password_rules')),
                $box(lang('Password'), 'row', null, array(
                    $field(lang('Password'), 'f_register_password', 'password', 'password', 'new-password', array(), 'col-sm-6 mb-3'),
                    $field(lang('Password (again)'), 'f_register_password2', 'password', 'password_verify', 'new-password', array(), 'col-sm-6 mb-3'),
                )),
                $box(lang('Password Hint'), 'mb-3', null, array(
                    $label(lang('Password hint'), 'f_register_hint'),
                    $mk('semantic', array('tag' => 'input', 'cssClass' => 'form-control', 'id' => 'f_register_hint',
                        '_attrs' => $attrs(array('type' => 'text', 'name' => 'password_hint', 'maxlength' => '100', 'autocomplete' => 'off')))),
                )),
                $check(lang('I want to receive campaign emails'), 'f_register_optin', 'opt_in', lang('Campaign Consent'), 'form-check mb-2', array('text' => '__opt_in_label')),
                $check(lang('Remember me'), 'f_register_remember', 'register_remember_me', lang('Remember Me'), 'form-check mb-3'),
                $box(lang('CAPTCHA'), 'mb-3', array('section' => 'captcha')),
                $button(lang('Sign Up'), lang('Registration Button')),
                $box(lang('Sign-up Buttons'), '', array('section' => 'google_signup')),
                $box(lang('Continue as a Guest'), 'mt-3', array('section' => 'guest'), array(
                    $mk('semantic', array('tag' => 'button', 'cssClass' => 'btn btn-outline-primary w-100', 'text' => lang('Continue as a Guest'), 'customName' => lang('Guest Button'),
                        '_attrs' => $attrs(array('type' => 'submit')), '_bindings' => array('action' => 'continue_as_guest'))),
                )),
                $box(lang('Links'), 'text-center mt-3 small', null, array($link(lang('Already have an account? Sign in'), '__login_url'))),
            ));
    }
    return null;
}
