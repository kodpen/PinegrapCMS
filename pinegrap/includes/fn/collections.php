<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Collections: designer forms whose records point at the records of another
 * form. A record keeps the reference as a value of one of its own fields:
 * the other record's reference code, or its address name when the other
 * form has pretty URLs. Several references sit in one value joined by ", ",
 * as a multiple pick list stores its choices.
 *
 * In a form list or form detail widget an element prints a field of the
 * record a reference points at. The element is bound to the sentinel
 * '__ref' and keeps beside it which own field holds the reference, which
 * form the reference points into and which of that form's fields to print:
 *   props._bindings.text   = '__ref'
 *   props._bindParams.text = array('field' => 'category', 'page_id' => 12, 'show' => 'title')
 * The renderer gives each such element a token of its own (__ref_<n>, the
 * way links to another page are expanded), reads the records every element
 * points at in one query per form and request, and puts the value under the
 * element's token beside the record's own fields, so pg_sw_apply_tokens()
 * escapes, formats and filters it once like any field. The editor's twin is
 * _swRefSpec() in style_designer.js.
 *
 * A form is marked as a collection (custom_form_pages.collection, 11.0.43)
 * and each field may carry a kind beyond its type (form_fields.collection_kind)
 * and, for a reference, the form it points into (reference_page_id). The
 * canvas is the record: the kind sits on the control (props._cf.kind,
 * props._cf.ref) and the design save writes the columns
 * (pg_cf_sync_page_form()).
 *
 * Only complete records are read, and never a field kept for staff only.
 * The values print as stored: the translation extracts a widget's own
 * records only, so a lookup of another form's text would find nothing and
 * count against the page under the "reviewed" policy.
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
 * The most references one value is read for; the rest are left out.
 */
function pg_coll_ref_max()
{
    return 50;
}

/**
 * The record fields an element may print besides the other form's own
 * fields: the record's reference code and its address name.
 */
function pg_coll_ref_standard_shows()
{
    return array('reference_code', 'address_name');
}

/**
 * What an element may print of the product or page a field of that kind
 * points at (pg_coll_ref_product_fields(), pg_coll_ref_page_fields()).
 *
 * @param string $kind 'product' or 'page'
 * @return array
 */
function pg_coll_ref_shows($kind)
{
    if ($kind === 'product') return array('name', 'url', 'price', 'image');
    if ($kind === 'page') return array('name', 'url');
    return array();
}

/**
 * Where a spec's references are read: the form page id, 'product' or
 * 'page'; null when the spec asks for nothing (no field, nothing to show,
 * no form, or a show its kind does not have).
 *
 * @param array $spec pg_coll_ref_spec()
 * @return int|string|null
 */
function pg_coll_ref_target($spec)
{
    if (!is_array($spec) || empty($spec['field']) || empty($spec['show'])) return null;
    $kind = isset($spec['kind']) ? $spec['kind'] : '';
    if ($kind !== '') return in_array($spec['show'], pg_coll_ref_shows($kind), true) ? $kind : null;
    return !empty($spec['page_id']) ? (int)$spec['page_id'] : null;
}

/**
 * A stored reference spec in the shape the renderer reads: `field` and
 * `show` cut to the characters a binding token keeps and lowercased, as the
 * record index is keyed; `page_id` a positive id, else 0 (a tab of the
 * design not published yet, 'tab:<key>', is 0 here until Publish resolves
 * it); `kind` 'product' or 'page' when the field holds product or page ids
 * (pg_coll_ref_shows()), which point into no form, else ''.
 *
 * @param mixed $spec
 * @return array
 */
function pg_coll_ref_spec($spec)
{
    $out = array('field' => '', 'page_id' => 0, 'show' => '', 'kind' => '');
    if (!is_array($spec)) return $out;

    if (isset($spec['kind']) && is_string($spec['kind']) && in_array($spec['kind'], array('product', 'page'), true)) {
        $out['kind'] = $spec['kind'];
    }

    foreach (array('field', 'show') as $key) {
        if (isset($spec[$key]) && is_string($spec[$key])) {
            $out[$key] = strtolower(preg_replace('/[^a-z0-9_\-]/i', '', $spec[$key]));
        }
    }

    $page_id = ($out['kind'] === '' && isset($spec['page_id'])) ? $spec['page_id'] : 0;
    if (is_int($page_id) && $page_id > 0) {
        $out['page_id'] = $page_id;
    } elseif (is_string($page_id) && $page_id !== '' && ctype_digit($page_id) && (int)$page_id > 0) {
        $out['page_id'] = (int)$page_id;
    }

    return $out;
}

/**
 * The pre-pass over a widget tree: every binding to '__ref' becomes a token
 * of its own (__ref_0, __ref_1, ... in walk order) and its spec is collected
 * under that token.
 *
 * @param array $tree the widget tree, changed in place
 * @return array token => spec
 */
function pg_coll_ref_bindings(&$tree)
{
    $refs = array();
    _pg_coll_ref_walk($tree, $refs, 0);
    return $refs;
}

function _pg_coll_ref_walk(&$node, &$refs, $depth)
{
    if (!is_array($node) || $depth > 80) return;
    if (isset($node['props']['_bindings']) && is_array($node['props']['_bindings'])) {
        foreach ($node['props']['_bindings'] as $prop => $value) {
            if ($value !== '__ref') continue;
            $token = '__ref_' . count($refs);
            $node['props']['_bindings'][$prop] = $token;
            $refs[$token] = pg_coll_ref_spec(isset($node['props']['_bindParams'][$prop]) ? $node['props']['_bindParams'][$prop] : null);
        }
    }
    if (empty($node['children']) || !is_array($node['children'])) return;
    foreach ($node['children'] as &$child) _pg_coll_ref_walk($child, $refs, $depth + 1);
    unset($child);
}

/**
 * The references a stored value holds: split at commas, trimmed, each a
 * reference code or an address name (letters, digits, "_", "-", "[", "]"),
 * a repeat left out, at most pg_coll_ref_max().
 *
 * @param mixed $value
 * @return array
 */
function pg_coll_ref_codes($value)
{
    if (!is_scalar($value)) return array();
    $codes = array();
    foreach (explode(',', (string)$value) as $part) {
        $part = trim($part);
        if ($part === '' || strlen($part) > 255 || !preg_match('/^[A-Za-z0-9_\-\[\]]+$/', $part)) continue;
        if (in_array($part, $codes, true)) continue;
        $codes[] = $part;
        if (count($codes) >= pg_coll_ref_max()) break;
    }
    return $codes;
}

/**
 * What the references of a page's records ask for: the other form's page id
 * (or 'product', 'page': pg_coll_ref_target()) => its references, each
 * listed once; a product or page reference is an id.
 *
 * @param array $refs    token => spec (pg_coll_ref_bindings())
 * @param array $records record id => fields as stored (pg_sw_index_form_data())
 * @return array
 */
function pg_coll_ref_wanted($refs, $records)
{
    $wanted = array();
    foreach ((array)$refs as $spec) {
        $target = pg_coll_ref_target($spec);
        if ($target === null) continue;
        foreach ((array)$records as $fields) {
            if (!isset($fields[$spec['field']]['data'])) continue;
            foreach (pg_coll_ref_codes($fields[$spec['field']]['data']) as $code) {
                if (is_string($target) && !ctype_digit((string)$code)) continue;
                $wanted[$target][(string)$code] = true;
            }
        }
    }
    return array_map(function ($codes) { return array_map('strval', array_keys($codes)); }, $wanted);
}

/**
 * The value an element prints for one record: the `show` field of each
 * record its references point at, in the order the references are stored,
 * joined by ", "; a reference that points at nothing is left out. The value
 * has the shape of an indexed field (data, type, wysiwyg, translate) and
 * takes the type of the first record that answers; null when none does. A
 * product or page value is plain text (a link, a price, an image address).
 *
 * @param array $spec   pg_coll_ref_spec()
 * @param array $fields the record's own fields as stored
 * @param array $loaded pg_coll_ref_load() of the spec's page
 * @return array|null
 */
function pg_coll_ref_value($spec, $fields, $loaded)
{
    if (pg_coll_ref_target($spec) === null) return null;
    if (!isset($fields[$spec['field']]['data']) || !is_array($loaded) || empty($loaded['codes'])) return null;
    $from_row = !empty($spec['kind']) || in_array($spec['show'], pg_coll_ref_standard_shows(), true);

    $out = null;
    foreach (pg_coll_ref_codes($fields[$spec['field']]['data']) as $code) {
        if (!isset($loaded['codes'][$code])) continue;
        $id = $loaded['codes'][$code];
        if ($from_row) {
            $value = array('data' => isset($loaded['rows'][$id][$spec['show']]) ? (string)$loaded['rows'][$id][$spec['show']] : '', 'type' => '', 'wysiwyg' => 0, 'translate' => 0);
        } elseif (isset($loaded['records'][$id][$spec['show']])) {
            $value = $loaded['records'][$id][$spec['show']];
        } else {
            continue;
        }
        if (!isset($value['data']) || (string)$value['data'] === '') continue;
        if ($out === null) {
            $out = $value;
        } else {
            $out['data'] .= ', ' . $value['data'];
            // Texts of several records go through one filter: the visitor's,
            // unless the team wrote every one.
            if (($value['rich_profile'] ?? '') !== 'staff') unset($out['rich_profile']);
        }
    }
    return $out;
}

/**
 * The records of form page $page_id that $codes name by reference code or
 * by address name, complete ones only, with their fields minus the staff
 * only ones: array('codes' => reference => record id, 'rows' => record id
 * => reference_code/address_name, 'records' => record id => fields as
 * pg_sw_index_form_data() indexes them). Read once per form, reference and
 * request.
 *
 * @param int   $page_id
 * @param array $codes
 * @return array
 */
function pg_coll_ref_load($page_id, $codes)
{
    static $cache = array();
    $page_id = (int)$page_id;
    if (!isset($cache[$page_id])) $cache[$page_id] = array('codes' => array(), 'rows' => array(), 'records' => array(), 'asked' => array());
    $have = &$cache[$page_id];

    $ask = array();
    foreach ((array)$codes as $code) {
        $code = (string)$code;
        if ($code === '' || isset($have['asked'][$code])) continue;
        $have['asked'][$code] = true;
        $ask[] = "'" . e($code) . "'";
    }

    if ($page_id > 0 && $ask) {
        $in = implode(',', $ask);
        $rows = db_items(
            "SELECT id, reference_code, address_name
             FROM forms
             WHERE page_id = '$page_id'
               AND complete = 1
               AND (reference_code IN ($in) OR address_name IN ($in))"
        );
        $ids = array();
        foreach ((array)$rows as $row) {
            $id = (int)$row['id'];
            $ids[$id] = $id;
            $have['rows'][$id] = array('reference_code' => (string)$row['reference_code'], 'address_name' => (string)$row['address_name']);
            if ($row['reference_code'] !== '') $have['codes'][(string)$row['reference_code']] = $id;
            if ($row['address_name'] !== '' && !isset($have['codes'][(string)$row['address_name']])) {
                $have['codes'][(string)$row['address_name']] = $id;
            }
        }
        if ($ids) {
            $data_rows = db_items(
                "SELECT
                    form_data.form_id,
                    form_data.data,
                    form_data.name      AS data_name,
                    form_fields.name    AS field_name,
                    form_fields.label   AS field_label,
                    form_fields.type    AS field_type,
                    form_fields.wysiwyg AS field_wysiwyg,
                    form_fields.page_id AS field_page_id,"
                    . (pg_coll_ready() ? " form_fields.collection_kind AS field_coll_kind," : "")
                    . (pg_schema_has('form_fields', 'rules') ? " form_fields.rules AS field_rules," : "")
                    . pg_tr_field_on_column() . "
                    files.name          AS file_name
                 FROM form_data
                 LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
                 LEFT JOIN files       ON form_data.file_id       = files.id
                 WHERE form_data.form_id IN (" . implode(',', $ids) . ")
                   AND form_fields.office_use_only = 0"
            );
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_option_answers.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_record.php');
            $have['records'] = pg_sw_index_form_data(pg_record_rich_text_rows(pg_cf_option_rows_today($data_rows))) + $have['records'];
        }
    }

    return array('codes' => $have['codes'], 'rows' => $have['rows'], 'records' => $have['records']);
}

/**
 * What an element prints of one product: its short description (else its
 * name), the link to it on $detail_prefix (the catalog detail page, '' for
 * none: no link), its price as the visitor reads it (plain text, the
 * product's own price before offers) and the address of its image.
 *
 * @param array  $row           products row: id, name, short_description, address_name, price, image_name
 * @param string $detail_prefix the detail page's address with a trailing '/', or ''
 * @param string $base_path     the site's output path
 * @return array show => text
 */
function pg_coll_ref_product_fields($row, $detail_prefix, $base_path)
{
    $title = trim((string)(isset($row['short_description']) ? $row['short_description'] : ''));
    $address = (string)(isset($row['address_name']) ? $row['address_name'] : '');
    $image = (string)(isset($row['image_name']) ? $row['image_name'] : '');
    $price = round((float)(isset($row['price']) ? $row['price'] : 0));
    $market = pg_market_visitor_list_price(isset($row['id']) ? $row['id'] : 0, $price);
    return array(
        'name'  => ($title !== '') ? $title : (string)(isset($row['name']) ? $row['name'] : ''),
        'url'   => ($detail_prefix !== '' && $address !== '') ? $detail_prefix . encode_url_path($address) : '',
        'price' => ($market !== null) ? pg_shown_money_text($market) : pg_money_text(pg_money_converted(pg_visitor_price(pg_market_own_minor($price) / 100)), null,
            defined('VISITOR_CURRENCY_CODE_FOR_OUTPUT') ? VISITOR_CURRENCY_CODE_FOR_OUTPUT : ''),
        'image' => pg_product_picture_url($image, $base_path),
    );
}

/**
 * What an element prints of one page: its name and its address.
 *
 * @param array  $row       page row: page_name
 * @param string $base_path the site's output path
 * @return array show => text
 */
function pg_coll_ref_page_fields($row, $base_path)
{
    $name = (string)(isset($row['page_name']) ? $row['page_name'] : '');
    return array('name' => $name, 'url' => $base_path . encode_url_path($name));
}

/**
 * The products $ids name, in pg_coll_ref_load()'s shape (codes: id => id,
 * rows: id => pg_coll_ref_product_fields()): enabled ones out of the
 * recycle bin only, as the product pick list offers them.
 *
 * @param array $ids
 * @return array
 */
function pg_coll_ref_load_products($ids)
{
    $out = array('codes' => array(), 'rows' => array(), 'records' => array());
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids))));
    if (!$ids) return $out;

    $base   = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    $detail = pg_sw_catalog_detail_page_name(0);
    $prefix = ($detail !== '') ? $base . encode_url_path($detail) . '/' : '';
    $binned = pg_schema_has('products', 'recycled') ? "AND recycled = '0'" : '';
    // Without what only pages closed to the visitor list.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
    $ids = array_values(array_diff($ids, array_keys(pg_catalog_closed_products($ids))));
    if (!$ids) return $out;
    pg_market_prices_read($ids);
    // No picture whose file was deleted, asked once for all of them.
    foreach (pg_shop_rows_pictures(db_items(
        "SELECT id, name, short_description, address_name, price, image_name
         FROM products
         WHERE id IN (" . implode(',', $ids) . ") AND enabled = '1' $binned")) as $row) {
        $id = (int)$row['id'];
        $out['codes'][(string)$id] = $id;
        $out['rows'][$id] = pg_coll_ref_product_fields($row, $prefix, $base);
    }
    return $out;
}

/**
 * The pages $ids name, in pg_coll_ref_load()'s shape (rows: id =>
 * pg_coll_ref_page_fields()): those the page pick list offers the visitor
 * (folder neither archived nor in the recycle bin, pg_page_view_access()).
 *
 * @param array $ids
 * @return array
 */
function pg_coll_ref_load_pages($ids)
{
    $out = array('codes' => array(), 'rows' => array(), 'records' => array());
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids))));
    if (!$ids) return $out;

    $may_view = pg_page_view_checker();
    $base = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    foreach ((array)db_items(
        "SELECT page.page_id, page.page_name, page.page_folder
         FROM page
         INNER JOIN folder ON folder.folder_id = page.page_folder
         WHERE page.page_id IN (" . implode(',', $ids) . ")
           AND folder.folder_archived = '0'" . pg_designer_not_binned_sql('page.page_folder')) as $row) {
        if (!$may_view($row['page_id'], $row['page_folder'])) continue;
        $id = (int)$row['page_id'];
        $out['codes'][(string)$id] = $id;
        $out['rows'][$id] = pg_coll_ref_page_fields($row, $base);
    }
    return $out;
}

/**
 * Put each '__ref' element's value beside the fields of every record it is
 * drawn for: $by_form[record id]['__ref_<n>']. The references are read from
 * the values as stored ($by_form_source).
 *
 * @param array $refs           token => spec (pg_coll_ref_bindings())
 * @param array $by_form        record id => fields, changed in place
 * @param array $by_form_source record id => fields as stored
 */
function pg_coll_ref_fill($refs, &$by_form, $by_form_source)
{
    if (!$refs || !is_array($by_form_source)) return;

    $loaded = array();
    foreach (pg_coll_ref_wanted($refs, $by_form_source) as $target => $codes) {
        if ($target === 'product') {
            $loaded[$target] = pg_coll_ref_load_products($codes);
        } elseif ($target === 'page') {
            $loaded[$target] = pg_coll_ref_load_pages($codes);
        } else {
            $loaded[$target] = pg_reference_told_loaded($target, pg_coll_ref_load($target, $codes));
        }
    }

    foreach ($by_form_source as $id => $fields) {
        foreach ($refs as $token => $spec) {
            $target = pg_coll_ref_target($spec);
            $value = pg_coll_ref_value($spec, $fields, ($target !== null && isset($loaded[$target])) ? $loaded[$target] : array());
            if ($value !== null) $by_form[$id][$token] = $value;
        }
    }
}

/**
 * Whether the collections columns are there (2026.11.0, 11.0.43):
 * custom_form_pages.collection, form_fields.collection_kind and
 * form_fields.reference_page_id. Before the upgrade runs, nothing reads or
 * writes them and every form behaves as before.
 *
 * @return bool
 */
function pg_coll_ready()
{
    static $ready = null;
    if ($ready === null) {
        $ready = pg_schema_has('custom_form_pages', 'collection')
            && pg_schema_has('form_fields', 'collection_kind')
            && pg_schema_has('form_fields', 'reference_page_id');
    }
    return $ready;
}

/**
 * The kinds a field of a collection may have beyond its type, and the field
 * types each one is given to. A text, a rich text, a date, a file or an
 * option set is the field's type itself; these say what the type cannot:
 * a number, an image, a reference to another form's records, a product, a
 * page of the site (its id), the record's address name (a slug, read by
 * update_submitted_form_address_name() before the Title field) or the
 * record's own rows, kept as records of a child collection whose codes the
 * field holds in order (includes/fn/collection_rows.php), or a length of
 * time, whose kind also says its unit ('duration:minutes',
 * includes/fn/duration_field.php). The editor's twin is _CF_KINDS in
 * style_designer.js.
 *
 * @return array kind => field types
 */
function pg_coll_kinds()
{
    return array(
        'number'    => array('text box'),
        'image'     => array('file upload'),
        'reference' => array('text box', 'pick list', 'radio button', 'check box'),
        'product'   => array('pick list'),
        'page'      => array('pick list'),
        'slug'      => array('text box'),
        'rows'      => array('text box'),
        'duration'  => array('text box'),
    );
}

/**
 * The kind a field is written with: $kind when it is one of pg_coll_kinds()
 * given to the field's $type, else ''. A field that changes type loses a
 * kind its new type cannot have. A duration comes back with its unit
 * ('duration:seconds'), so it is asked by pg_duration_unit(), never compared
 * with 'duration'.
 *
 * @param mixed  $kind
 * @param string $type
 * @return string
 */
function pg_coll_field_kind($kind, $type)
{
    $kinds = pg_coll_kinds();
    $kind  = is_string($kind) ? strtolower(trim($kind)) : '';
    $unit  = pg_duration_unit($kind);
    if ($unit !== '') return in_array((string)$type, $kinds['duration'], true) ? 'duration:' . $unit : '';
    if (!isset($kinds[$kind]) || !in_array((string)$type, $kinds[$kind], true)) return '';
    return $kind;
}

/**
 * The text a record's address name is made from: the first non-blank value
 * of a slug field, else the first non-blank value of a Title field (RSS
 * title) that is not for office use only. $rows are the record's values in
 * field order, each with 'data', 'kind' (form_fields.collection_kind), 'rss'
 * (form_fields.rss_field) and 'office_use_only'.
 *
 * @param array $rows
 * @return string
 */
function pg_coll_address_source($rows)
{
    $field = pg_coll_address_field($rows);
    return ($field === null) ? '' : $field['data'];
}

/**
 * The field a record's address name is made from, by the rule of
 * pg_coll_address_source(): array('id', 'data') of the first non-blank slug
 * field, else of the first non-blank Title field visitors may read, else
 * null: the record then opens by its reference code. A slug field is picked
 * for the address itself, so it counts for office use only too. Each row may
 * carry 'id' (form_fields.id); 'data' comes back trimmed.
 *
 * @param array $rows
 * @param bool  $office whether a Title field for office use only counts, for
 *                      pg_coll_address_stays() alone
 * @return array|null
 */
function pg_coll_address_field($rows, $office = false)
{
    $title = null;
    foreach ((array)$rows as $row) {
        $data = isset($row['data']) ? trim((string)$row['data']) : '';
        if ($data === '') continue;
        $id = isset($row['id']) ? $row['id'] : null;
        if (isset($row['kind']) && $row['kind'] === 'slug') return array('id' => $id, 'data' => $data);
        if ($title === null && isset($row['rss']) && $row['rss'] === 'title' && ($office || empty($row['office_use_only']))) $title = array('id' => $id, 'data' => $data);
    }
    return $title;
}

/**
 * Whether a record keeps the address name it has: its first Title value is
 * of a field for office use only, which gives no new address, and no slug
 * field has a value. Pure.
 *
 * @param string $stored forms.address_name
 * @param array  $rows   as pg_coll_address_field() reads them
 * @return bool
 */
function pg_coll_address_stays($stored, $rows)
{
    return ((string)$stored !== '') && (pg_coll_address_field($rows, true) !== pg_coll_address_field($rows));
}

/**
 * Whether the address a record's text gives (its Title, or a typed address)
 * is another record's of the form, so the save asks for another text. No when
 * the text gives no name: a title in Arabic or Chinese, or of signs alone,
 * and its record is opened by its reference code. No either when the text has
 * letters the common table does not know: the name leaves them out ("冬 2026"
 * and "春 2026" are both "2026") or two of them are written alike ("Все" and
 * "Всё"), so the texts may differ, and update_submitted_form_address_name()
 * numbers the second name.
 *
 * @param string        $text
 * @param int|string    $page_id the custom form's page
 * @param int|string    $form_id the record itself, '' for a new one
 * @param callable|null $held    whether another record has a name; asks the
 *                               database when null
 * @return bool
 */
function pg_record_address_taken($text, $page_id, $form_id = '', $held = null)
{
    $name = create_address_name($text);
    if ($name === '' || preg_match('/[^\x00-\x7F]/u', (string)preg_replace('/[^\p{L}]+/u', '', pg_transliterate_to_ascii($text)))) return false;
    if ($held !== null) return (bool)$held($name);
    return db_value("SELECT COUNT(*) FROM forms
        WHERE page_id = '" . (int)$page_id . "' AND address_name = '" . e($name) . "'"
        . (((string)$form_id !== '') ? " AND id != '" . (int)$form_id . "'" : '')) > 0;
}

/**
 * The form a reference field points into, or the child collection a rows
 * field keeps its rows in, as written: a positive page id for a field of
 * kind 'reference' or 'rows', else 0. Whether that page holds a form is the
 * caller's check (pg_coll_reference_target()); whether a rows field may
 * use it is pg_coll_rows_spec()'s.
 *
 * @param string $kind pg_coll_field_kind()
 * @param mixed  $page_id
 * @return int
 */
function pg_coll_field_reference($kind, $page_id)
{
    if ($kind !== 'reference' && $kind !== 'rows') return 0;
    if (is_int($page_id)) return max(0, $page_id);
    if (is_string($page_id) && ctype_digit($page_id)) return (int)$page_id;
    return 0;
}

/**
 * $page_id when it holds a form (a custom_form_pages row), else 0. A
 * reference that points nowhere is written as none.
 *
 * @param int $page_id
 * @return int
 */
function pg_coll_reference_target($page_id)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0) return 0;
    return db_value("SELECT COUNT(*) FROM custom_form_pages WHERE page_id = '$page_id'") ? $page_id : 0;
}

/**
 * A number as a collection's number field stores it: trimmed, a decimal
 * comma read as a point, a plus sign and a leading point's missing zero
 * settled ('+.5' is '0.5'); '' for an empty value (the required check is the
 * form's). null when it is not a plain decimal number: a thousands
 * separator, an exponent and anything longer than 30 characters are
 * refused, so the stored text sorts and compares as the number it shows.
 *
 * @param mixed $value
 * @return string|null
 */
function pg_coll_number_value($value)
{
    if (!is_string($value)) return null;
    $value = trim($value);
    if ($value === '') return '';
    if (strlen($value) > 30) return null;

    $value = str_replace(',', '.', $value);
    if (!preg_match('/^([+-]?)(\d*)(?:\.(\d*))?$/', $value, $m)) return null;
    $int  = $m[2];
    $frac = isset($m[3]) ? $m[3] : '';
    if ($int === '' && $frac === '') return null;
    if ($int === '') $int = '0';

    return ($m[1] === '-' ? '-' : '') . $int . ($frac !== '' ? '.' . $frac : '');
}

/**
 * The image types a collection's image field takes, by extension. SVG is
 * left out: it is a document that can carry script.
 *
 * @return array extension => media type
 */
function pg_coll_image_types()
{
    return array(
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
    );
}

/**
 * Whether an uploaded file's name is one of pg_coll_image_types().
 *
 * @param mixed $name
 * @return bool
 */
function pg_coll_image_name_ok($name)
{
    if (!is_string($name) || !preg_match('/\.([A-Za-z0-9]+)$/', $name, $m)) return false;
    $types = pg_coll_image_types();
    return isset($types[strtolower($m[1])]);
}

/**
 * Why an image field does not take an uploaded file: a HEIC photo, told by
 * its bytes as a phone also sends one named .jpg, or a name that is no
 * picture's.
 *
 * @param mixed  $upload one $_FILES entry
 * @param string $label  the field's label
 * @return string plain text, '' when it is taken or no file was chosen
 */
function pg_coll_image_refusal($upload, $label)
{
    $name = is_array($upload) ? ($upload['name'] ?? '') : '';
    if (!is_string($name) || $name === '') return '';

    $path = is_string($upload['tmp_name'] ?? null) ? $upload['tmp_name'] : '';
    if (pg_image_file_heic($path)) return pg_image_heic_refusal($name);

    return pg_coll_image_name_ok($name)
        ? ''
        : lang(array('string' => 'Please choose an image (JPG, PNG, GIF or WebP) for {var:1}', 'vars' => $label));
}

/**
 * Whether every reference in a posted value is a record of the form the
 * field points into. $value is one code, several joined by commas (a text
 * box) or a list of them (a check box group or a multiple pick list); an
 * empty one is left out, and an empty value passes (the required check is
 * the form's).
 *
 * @param mixed $value
 * @param array $codes reference code => label (pg_coll_reference_options())
 * @return bool
 */
function pg_coll_reference_ok($value, $codes)
{
    $parts = is_array($value) ? $value : explode(',', (string)$value);
    foreach ($parts as $part) {
        if (!is_scalar($part)) return false;
        $part = trim((string)$part);
        if ($part === '') continue;
        if (!isset($codes[$part])) return false;
    }
    return true;
}

/**
 * What a posted value names that is not among the choices. A part that is no
 * code at all counts as ''. Pure.
 *
 * @param mixed $value   as pg_coll_reference_ok() reads it
 * @param array $choices code => label
 * @return array the codes refused, none for a value that passes
 */
function pg_coll_choices_unknown($value, $choices)
{
    $unknown = array();
    foreach (is_array($value) ? $value : explode(',', (string)$value) as $part) {
        $code = is_scalar($part) ? trim((string)$part) : '';
        if (is_scalar($part) && $code === '') continue;
        if (!isset($choices[$code])) $unknown[] = $code;
    }
    return $unknown;
}

/**
 * The records, products or pages among $codes a field of $kind may name,
 * code => label, by the rule of its choices without their 500 most recent.
 * All codes are read together; one that is gone, incomplete or in the
 * recycle bin is left out.
 *
 * @param array $kind  pg_coll_field_kinds() entry
 * @param array $codes
 * @return array
 */
function pg_coll_choices_named($kind, $codes)
{
    if ($kind['kind'] !== 'reference') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/reference_labels.php');
        return array_filter(pg_reference_labels($kind['kind'], $codes), 'is_string');
    }

    // Ten characters are the column's width: a longer text is no code.
    $codes = array_unique(array_filter(array_map('strval', $codes), function ($code) {
        return $code !== '' && strlen($code) <= 10;
    }));
    $named = array();
    foreach (array_chunk($codes, 500) as $some) {
        $named += pg_coll_reference_options((int)$kind['reference_page_id'], "forms.reference_code IN ('" . implode("','", array_map('e', $some)) . "')");
    }
    return $named;
}

/**
 * The choices a field of $kind offers (pg_coll_kind_options()) with those
 * $asked names beside them: the list is cut at the 500 most recent, and an
 * older one is asked for by itself. Choices handed in with the kind are all
 * there are. The staff's side; a visitor's is pg_reference_visitor_options().
 *
 * @param array $kind  as pg_coll_kind_options() takes it
 * @param mixed $asked a posted or stored value, or a list of them
 * @return array|null null where pg_coll_kind_options() gives none
 */
function pg_coll_choices_asked($kind, $asked)
{
    $choices = pg_coll_kind_options($kind);
    if ($choices === null || isset($kind['options'])) return $choices;
    return pg_reference_with_asked($choices, $asked, function ($codes) use ($kind) {
        return pg_coll_choices_named($kind, $codes);
    });
}

/**
 * Why a reference, product or page field does not take an answer that comes
 * from outside the form's screens, by the rule of the screens
 * (pg_coll_check_field()): each pick of it names one of the field's choices.
 * '' when it does, when it is empty and for a field of another kind.
 *
 * @param array  $kinds    pg_coll_field_kinds()
 * @param int    $field_id
 * @param mixed  $answer
 * @param string $label    the field's label
 * @return string plain text
 */
function pg_coll_choice_answer_refusal($kinds, $field_id, $answer, $label)
{
    $kind = $kinds[(int)$field_id] ?? null;
    if ($kind === null || !in_array($kind['kind'], array('reference', 'product', 'page'), true)) return '';

    $choices = pg_coll_choices_asked($kind, $answer);
    $unknown = ($choices === null) ? array() : pg_coll_choices_unknown($answer, $choices);

    return !$unknown ? '' : lang(array(
        'string' => 'The {var:1} field cannot hold "{var:2}": it names nothing the field offers.',
        'vars'   => array((string)$label, mb_strimwidth(implode(', ', $unknown), 0, 60, '…', 'UTF-8')),
    ));
}

/**
 * The attributes a control of a field's kind is drawn with: a number field
 * is a text box with the decimal keyboard (a number box drops the decimal
 * mark the browser's language does not use), whose data-pg-number is the
 * page's decimal mark (pg_form_rules.js holds the box to a drawn min and max
 * with it), an image field offers
 * pg_coll_image_types() and shows the chosen picture
 * (pg_cf_validation_script()). A duration box keeps the ordinary keyboard: a
 * phone's number pads have no colon. A reference is drawn by its choices instead
 * (pg_coll_reference_options()).
 *
 * @param string $kind
 * @param string $type
 * @return array attribute => value
 */
function pg_coll_input_attrs($kind, $type)
{
    $kind = pg_coll_field_kind($kind, $type);
    if ($kind === 'number') {
        return array(
            'type' => 'text', 'inputmode' => 'decimal', 'autocomplete' => 'off',
            'data-pg-number' => pg_number_separators()['decimal'],
        );
    }
    if (pg_duration_unit($kind) !== '') {
        return array('type' => 'text', 'inputmode' => 'text', 'autocomplete' => 'off', 'autocapitalize' => 'off', 'spellcheck' => 'false');
    }
    if ($kind === 'image') {
        return array('accept' => implode(',', array_values(array_unique(pg_coll_image_types()))), 'data-pg-image-preview' => '');
    }
    return array();
}

/**
 * The records a reference field may point at: the complete records of the
 * form on $page_id, reference code => label (pg_coll_reference_labels()).
 * The label is the record's Title field, else its reference code. At most 500 are read,
 * the most recent; a form with more is better pointed at by a text box.
 * A visitor's form asks pg_reference_visitor_options() instead.
 *
 * @param int         $page_id
 * @param string|null $shown   a condition on `forms` the records keep to
 *                             (pg_reference_shown_sql()), null for none
 * @return array
 */
function pg_coll_reference_options($page_id, $shown = null)
{
    static $cache = array();
    $page_id = (int)$page_id;
    if ($page_id <= 0) return array();
    $key = $page_id . '|' . $shown;
    if (isset($cache[$key])) return $cache[$key];

    $options = array();
    foreach ((array)db_items(
        "SELECT
            forms.reference_code,
            (SELECT form_data.data
             FROM form_data
             JOIN form_fields ON form_data.form_field_id = form_fields.id
             WHERE form_data.form_id = forms.id
               AND form_fields.rss_field = 'title'
               AND form_fields.office_use_only = 0
             LIMIT 1) AS title
         FROM forms
         WHERE forms.page_id = '$page_id'
           AND forms.complete = 1
           AND forms.reference_code != ''" . (($shown !== null) ? " AND $shown" : '') . "
         ORDER BY forms.id DESC
         LIMIT 500") as $row) {
        $code  = (string)$row['reference_code'];
        $title = trim((string)$row['title']);
        $options[$code] = ($title !== '') ? $title : $code;
    }

    return $cache[$key] = pg_coll_reference_labels($options);
}

/**
 * Reference choices as they are offered: a label two records share gets
 * each record's code after it, so every choice reads differently (a pick
 * list is keyed by its labels), then sorted by label.
 *
 * @param array $options reference code => label
 * @return array
 */
function pg_coll_reference_labels($options)
{
    $count = array_count_values(array_map('strval', $options));
    foreach ($options as $code => $label) {
        if ($count[(string)$label] > 1 && $label !== (string)$code) $options[$code] = $label . ' (' . $code . ')';
    }
    uasort($options, function ($a, $b) {
        return pg_geo_label_compare($a, $b, true);
    });
    return $options;
}

/**
 * Choices of a product or page pick list from the rows read for it: id =>
 * label (the id when the label is empty), rows $visible refuses left out,
 * then labelled and sorted as reference choices are
 * (pg_coll_reference_labels()), so two pages of one name read differently.
 *
 * @param array         $rows    array('id', 'label', ...) each
 * @param callable|null $visible row => whether the visitor may see it
 * @return array id => label
 */
function pg_coll_pick_options($rows, $visible = null)
{
    $options = array();
    foreach ((array)$rows as $row) {
        $id = (is_array($row) && isset($row['id']) && is_scalar($row['id'])) ? (int)$row['id'] : 0;
        if ($id <= 0) continue;
        if ($visible !== null && !call_user_func($visible, $row)) continue;
        $label = isset($row['label']) ? trim((string)$row['label']) : '';
        $options[$id] = ($label !== '') ? $label : (string)$id;
    }
    return pg_coll_reference_labels($options);
}

/**
 * The products a product field may point at: id => label (its short
 * description, else its name), the enabled ones out of the recycle bin, at
 * most 500, the most recent.
 *
 * @return array
 */
function pg_coll_product_options()
{
    static $options = null;
    if ($options !== null) return $options;

    $binned = pg_schema_has('products', 'recycled') ? "AND products.recycled = '0'" : '';
    return $options = pg_coll_pick_options(db_items(
        "SELECT products.id, IF(products.short_description != '', products.short_description, products.name) AS label
         FROM products
         WHERE products.enabled = '1' $binned
         ORDER BY products.id DESC
         LIMIT 500"));
}

/**
 * The pages a page field may point at: id => page name, those of folders
 * neither archived nor in the recycle bin that the visitor may see
 * (pg_page_view_access()), at most 500 read, the most recent.
 *
 * @return array
 */
function pg_coll_page_options()
{
    static $options = null;
    if ($options !== null) return $options;

    $may_view = pg_page_view_checker();

    return $options = pg_coll_pick_options(db_items(
        "SELECT page.page_id AS id, page.page_name AS label, page.page_folder AS folder
         FROM page
         INNER JOIN folder ON folder.folder_id = page.page_folder
         WHERE folder.folder_archived = '0'" . pg_designer_not_binned_sql('page.page_folder') . "
         ORDER BY page.page_id DESC
         LIMIT 500"), function ($row) use ($may_view) {
        return $may_view($row['id'], $row['folder']);
    });
}

/**
 * The choices a field of $kind offers in place of its drawn ones, value =>
 * label: a reference's records (pg_coll_reference_options()), products,
 * pages; null when its choices stay the drawn ones (another kind, or a
 * reference whose form is gone). $field['options'], when given, stands for
 * that read.
 *
 * @param array $field array('kind', 'reference_page_id', optional 'options')
 * @return array|null
 */
function pg_coll_kind_options($field)
{
    $kind = isset($field['kind']) ? (string)$field['kind'] : '';
    if (!in_array($kind, array('reference', 'product', 'page'), true)) return null;
    if (isset($field['options']) && is_array($field['options'])) return $field['options'];
    if ($kind === 'product') return pg_coll_product_options();
    if ($kind === 'page') return pg_coll_page_options();
    $page_id = isset($field['reference_page_id']) ? (int)$field['reference_page_id'] : 0;
    return ($page_id > 0) ? pg_coll_reference_options($page_id) : null;
}

/**
 * The kinds of a form's fields: field id => array('kind', 'reference_page_id'),
 * only the fields that have one. Empty before step 11.0.43 has run.
 *
 * @param int $page_id
 * @return array
 */
function pg_coll_field_kinds($page_id)
{
    static $cache = array();
    $page_id = (int)$page_id;
    if ($page_id <= 0 || !pg_coll_ready()) return array();
    if (isset($cache[$page_id])) return $cache[$page_id];

    $kinds = array();
    foreach ((array)db_items(
        "SELECT id, type, collection_kind, reference_page_id
         FROM form_fields
         WHERE page_id = '$page_id' AND collection_kind != ''") as $row) {
        $kind = pg_coll_field_kind($row['collection_kind'], $row['type']);
        if ($kind === '') continue;
        $kinds[(int)$row['id']] = array('kind' => $kind, 'reference_page_id' => (int)$row['reference_page_id']);
    }

    return $cache[$page_id] = $kinds;
}

/**
 * Marks the kind errors of one posted field: a number that is not one (a
 * valid one is stored as pg_coll_number_value() writes it), an image field
 * given another file, a reference to a record the form it points into does
 * not have, a product or a page the visitor may not pick
 * (pg_coll_kind_options()), a rows field naming what is not a record of its
 * child collection, or a row another record lists
 * (pg_coll_rows_outside_refusal()). Run after the field's own checks; a field
 * already marked is left alone. A newly typed number that can be read two
 * ways (pg_submitted_form_number_ways()) is refused: the value the screen
 * opened with ("<field id>_was") and the form's own default pass.
 *
 * @param liveform  $liveform
 * @param array     $field  form_fields row: id, label, type, default_value;
 *                          'number_read' => true for a number the caller has
 *                          read already (the API, an assistant)
 * @param array     $kinds  pg_coll_field_kinds()
 * @param bool|null $comma  whether the page's decimal mark is a comma, null
 *                          to read it
 * @param int|string $form_id  the record written, '' or 0 for a new one
 */
function pg_coll_check_field($liveform, $field, $kinds, $comma = null, $form_id = 0)
{
    $id = (int)$field['id'];
    if (!isset($kinds[$id]) || $liveform->check_field_error($field['id'])) return;
    $kind  = $kinds[$id]['kind'];
    $label = h(function_exists('pg_tr_label') ? pg_tr_label($field['label']) : $field['label']);

    if ($kind === 'image') {
        $refusal = pg_coll_image_refusal($_FILES[$field['id']] ?? null, function_exists('pg_tr_label') ? pg_tr_label($field['label']) : $field['label']);
        if ($refusal !== '') $liveform->mark_error($field['id'], h($refusal));
        return;
    }

    $value = $liveform->get_field_value($field['id']);

    // A rows field holds codes of its child collection's records, in order,
    // each in one record's list only, by the API's rule and in its words;
    // its rows editor writes them through pg_coll_rows_write().
    if ($kind === 'rows') {
        $refusal = pg_coll_rows_outside_refusal($value, (int)$kinds[$id]['reference_page_id'], (int)$form_id, $id, function_exists('pg_tr_label') ? pg_tr_label($field['label']) : $field['label']);
        if ($refusal !== '') $liveform->mark_error($field['id'], h($refusal));
        return;
    }

    if ($kind === 'number') {
        // The browser hands the number over as it was typed, so its marks are
        // read by the site's language, as an imported cell's are.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');
        $typed  = is_array($value) ? '' : (string)$value;
        $number = pg_submitted_form_import_number($typed, $comma);
        $was    = json_decode((string)$liveform->get_field_value($field['id'] . '_was'), true);
        $given  = array_merge(is_array($was) ? array_filter($was, 'is_string') : array(), array((string)(isset($field['default_value']) ? $field['default_value'] : '')));
        $ways   = (!empty($field['number_read']) || in_array(trim($typed), $given, true)) ? '' : pg_submitted_form_number_ways_message($label, $typed, $comma);
        if ($ways !== '') {
            $liveform->mark_error($field['id'], $ways);
        } elseif ($number === null) {
            $liveform->mark_error($field['id'], lang(array('string' => 'Please enter a number for {var:1}', 'vars' => $label)));
        } elseif ($number !== (string)$value) {
            $liveform->assign_field_value($field['id'], $number);
        }
        return;
    }

    $unit = pg_duration_unit($kind);
    if ($unit !== '') {
        pg_duration_check_field($liveform, $field, $unit, $label);
        return;
    }

    // A reference, a product or a page names one of the listed choices; a
    // reference whose form is gone points nowhere and is not checked.
    $choices = pg_coll_choices_asked($kinds[$id], $value);
    if ($choices !== null && pg_coll_choices_unknown($value, $choices)) {
        $liveform->mark_error($field['id'], lang(array('string' => 'Please choose one of the listed items for {var:1}', 'vars' => $label)));
    }
}

/**
 * The ORDER BY part that sorts a number field's stored text (joined as
 * $alias, pg_coll_number_value() wrote it) as the number it shows; a
 * record without a value comes last in either direction.
 *
 * @param string $alias     the joined form_data alias
 * @param string $direction ASC or DESC
 * @return string
 */
function pg_coll_number_order_sql($alias, $direction)
{
    $alias     = preg_replace('/[^a-z0-9_]/i', '', (string)$alias);
    $direction = (strtoupper((string)$direction) === 'ASC') ? 'ASC' : 'DESC';
    return "($alias.data IS NULL OR $alias.data = '') ASC, CAST($alias.data AS DECIMAL(65,15)) $direction";
}

/**
 * The comparison a filter on a reference text box makes: whether the
 * comma-joined codes of $data_sql hold $code. Codes never hold a comma or
 * a space, so every space is dropped before the comparison: a value typed
 * as "news ,sport" or "news,  sport" holds both codes, as it prints them
 * (pg_coll_ref_codes() trims each one).
 *
 * @param string $data_sql SQL giving the stored value
 * @param string $code
 * @return string SQL, 1 when held, else 0
 */
function pg_coll_reference_holds_sql($data_sql, $code)
{
    return "(FIND_IN_SET('" . e((string)$code) . "', REPLACE(IFNULL($data_sql, ''), ' ', '')) > 0)";
}

/**
 * Whether a value is written as a reference code is
 * (generate_form_reference_code()): ten digits and capital letters. Another
 * text may be an answer stored before its field pointed at records. Pure.
 *
 * @param string $value
 * @return bool
 */
function pg_coll_reference_code_shaped($value)
{
    return preg_match('/^[0-9A-Z]{10}$/D', (string)$value) === 1;
}

/**
 * The reference code of the record a detail page shows, as a list filter
 * valued "shown record" compares it: ?r= under the rules of an address
 * value (pg_sw_url_param_value()), '' when there is none. A pretty record
 * address has put the code there before the page is drawn
 * (pg_sw_route_record_address()).
 *
 * @param array|null $request the query parameters (pg_sw_filter_request())
 * @return string
 */
function pg_coll_shown_record_code($request)
{
    return pg_sw_url_param_value($request, 'r');
}

/**
 * The record of form page $page_id a filter value names, by address name
 * or reference code, byte for byte: array('code' => its reference code,
 * 'label' => its Title field, else the code), complete records only; null
 * when none has it. A list filtered by ?category=news compares the code
 * and prints the label. A name no record has now finds the record that had
 * it before (form_old_address), so an old ?category= lists as the name of
 * today does.
 *
 * @param int    $page_id
 * @param string $value
 * @return array|null
 */
function pg_coll_reference_lookup($page_id, $value)
{
    $page_id = (int)$page_id;
    $value   = (string)$value;
    if ($page_id <= 0 || $value === '' || strlen($value) > 255) return null;

    $title_sql = "(SELECT form_data.data
             FROM form_data
             JOIN form_fields ON form_data.form_field_id = form_fields.id
             WHERE form_data.form_id = forms.id
               AND form_fields.rss_field = 'title'
               AND form_fields.office_use_only = 0
             LIMIT 1)";
    $row = db_item(
        "SELECT
            forms.reference_code,
            $title_sql AS title
         FROM forms
         WHERE forms.page_id = '$page_id'
           AND forms.complete = 1
           AND forms.reference_code != ''
           AND (CAST(forms.address_name AS BINARY) = CAST('" . e($value) . "' AS BINARY)
                OR CAST(forms.reference_code AS BINARY) = CAST('" . e($value) . "' AS BINARY))
         ORDER BY (CAST(forms.address_name AS BINARY) = CAST('" . e($value) . "' AS BINARY)) DESC, forms.id ASC
         LIMIT 1");
    if (!$row && function_exists('pg_record_old_address_record')) {
        $old = pg_record_old_address_record($page_id, $value, true);
        if ($old) {
            $row = db_item("SELECT forms.reference_code, $title_sql AS title FROM forms WHERE forms.id = '" . (int)$old['id'] . "'");
        }
    }
    if (!$row) return null;

    $code  = (string)$row['reference_code'];
    $title = trim((string)$row['title']);
    return array('code' => $code, 'label' => ($title !== '') ? $title : $code);
}

/**
 * The "Use as a collection" switches a design save carries for the forms its
 * Form List View and Form Item View widgets show: form page id => 1 or 0.
 * Anything that is not a positive page id is left out; at most 100 forms.
 *
 * @param mixed $raw the posted JSON object (or an array already decoded)
 * @return array<int,int>
 */
function pg_coll_switch_flags($raw)
{
    if (is_string($raw)) $raw = json_decode($raw, true);
    if (!is_array($raw)) return array();
    $out = array();
    foreach ($raw as $id => $on) {
        if (!is_int($id) && !(is_string($id) && ctype_digit($id))) continue;
        $id = (int)$id;
        if ($id <= 0 || is_array($on) || is_object($on)) continue;
        $out[$id] = (!empty($on) && $on !== '0') ? 1 : 0;
        if (count($out) >= 100) break;
    }
    return $out;
}

/**
 * Whether a person may turn a form's "Use as a collection" switch: the one
 * who may change the form on its own page, that is edit rights to the
 * page's folder (the form's Fields screen asks the same). A member or a
 * visitor (role above 3) never may.
 *
 * @param int  $role        the person's role (0 administrator .. 3 user)
 * @param bool $folder_edit edit rights to the form page's folder
 * @param bool $is_form     the page holds a custom form
 * @return bool
 */
function pg_coll_switch_allowed($role, $folder_edit, $is_form)
{
    return $is_form && (int)$role <= 3 && (bool)$folder_edit;
}

/**
 * Whether $user may change the custom form on $page_id, as
 * pg_coll_switch_allowed() decides it for the stored page.
 *
 * @param array $user validate_user()'s row (id, role)
 * @param int   $page_id
 * @return bool
 */
function pg_form_person_may_change($user, $page_id)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0 || !is_array($user) || !isset($user['id'], $user['role'])) return false;
    $row = db_item(
        "SELECT page.page_folder
         FROM page
         INNER JOIN custom_form_pages ON custom_form_pages.page_id = page.page_id
         WHERE page.page_id = '$page_id' AND " . pg_form_page_sql('page') . "
         LIMIT 1");
    if (!is_array($row)) return false;
    $edit = ((int)$user['role'] <= 3) && pg_page_person_edit_access($page_id, (int)$row['page_folder'], (int)$user['id'], (int)$user['role']);
    return pg_coll_switch_allowed((int)$user['role'], $edit, true);
}

/**
 * Whether $user may set the collection switch of the form on $page_id.
 *
 * @param array $user validate_user()'s row (id, role)
 * @param int   $page_id
 * @return bool
 */
function pg_coll_switch_may_set($user, $page_id)
{
    return pg_coll_ready() && pg_form_person_may_change($user, $page_id);
}

/**
 * Write the collection switch of the form on $page_id for $user: only
 * custom_form_pages.collection, and only when pg_coll_switch_may_set()
 * allows it. The form's fields keep their kinds either way.
 *
 * @param array $user
 * @param int   $page_id
 * @param mixed $on
 * @return bool written
 */
function pg_coll_switch_set($user, $page_id, $on)
{
    $page_id = (int)$page_id;
    if (!pg_coll_switch_may_set($user, $page_id)) return false;
    $flag = !empty($on) ? '1' : '0';
    $done = (bool)db("UPDATE custom_form_pages SET collection = '$flag' WHERE page_id = '$page_id'");
    // A field only staff see is in the translation of a collection alone.
    if ($done) {
        require_once(PG_FUNCTIONS_DIR . '/includes/translate/record_texts.php');
        pg_tr_form_fields_saved($page_id);
    }
    return $done;
}

// The duration kind: how a length is read, stored, shown, sorted and filtered.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/duration_field.php');

// A rows field's spec, its records in order and the writer of a posted list.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_rows.php');

// The records a reference field offers a visitor and may name to them.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/reference_choices.php');
