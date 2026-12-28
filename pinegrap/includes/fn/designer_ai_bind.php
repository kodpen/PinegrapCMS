<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Page Design Studio - "Bind this list to …" as an Assistant operation:
 * bind_list.
 *
 * A list drawn on the page by hand (a row of cards, a column of items) is
 * bound to a collection's records: its first item, or the one named, is the
 * one repeated for every record, its elements show the fields named, and
 * the records are those the filters keep, in the order asked, at most as
 * many as asked. The Studio builds it the way its own panels do: a form
 * list widget is made with these settings, its layout the list itself with
 * the item inside the loop area and the elements bound to the fields, and
 * it takes the list's place on the page. So the tree is left as it is here
 * and what the Studio builds is handed over at Apply, as place_component
 * does for a palette block.
 *
 * The operation is pure; the reader of the site's collections is the only
 * query.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most filters one binding carries, as a placement's filters. */
define('PG_DESIGN_AI_BIND_FILTERS', 10);

/** The most elements one binding binds. */
define('PG_DESIGN_AI_BIND_FIELDS', 30);

/**
 * The filter operators of a form list (pg_sw_form_list_filter_sql()).
 *
 * @return string[]
 */
function pg_design_ai_bind_operators()
{
    return array('contains', 'does not contain', 'is equal to', 'is not equal to',
        'is less than', 'is less than or equal to', 'is greater than', 'is greater than or equal to');
}

/**
 * The record's own fields a form list cannot filter by: nothing stored is
 * compared (pg_sw_standard_fields() gives them no column).
 *
 * @return string[]
 */
function pg_design_ai_bind_unfilterable()
{
    return array('form_item_view', 'submitted_form_id');
}

/**
 * The record's own fields a form list orders by: those it reads from the
 * record, and the counters kept per detail page (pg_sw_form_order_counters()).
 * Any other own field gives no order and the list keeps the date's.
 *
 * @return array read, counted
 */
function pg_design_ai_bind_orderable()
{
    return array('read' => array('submitted_date_and_time', 'submitted_form_id'),
        'counted' => array_keys(pg_design_ai_bind_order_names()));
}

/**
 * The record statistics a form list orders by, with their labels: the lists'
 * own (pg_sw_form_order_counters()) without the recent views, which take a
 * number of days besides. The star rating is one a list only orders by, so
 * it is no field to show or to filter on.
 *
 * @return array name => label
 */
function pg_design_ai_bind_order_names()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');

    $labels = array('number_of_views' => lang('Number of Views'), 'number_of_comments' => lang('Number of Comments'),
        'newest_activity_date_and_time' => lang('Newest Activity Date & Time'), 'comment_rating_average' => lang('Average star rating'), 'record_like_count' => lang('Number of likes'));
    $out = array();

    foreach (array_diff(pg_sw_form_order_counters(), array('recent_views')) as $name) {
        $out[$name] = isset($labels[$name]) ? $labels[$name] : $name;
    }

    return $out;
}

/**
 * The site's collections a list may be bound to, each with its fields, and
 * the record's own fields every collection has: page_id, name, fields
 * (name, label, kind), detail (the pages that show one record of it:
 * page_id, name). Read once a request; a test sets them.
 *
 * @param array|null $set
 * @return array collections, standard (name => label)
 */
function pg_design_ai_bind_catalog($set = null)
{
    static $catalog = null;

    if ($set !== null) {
        $catalog = $set;
    }

    if ($catalog !== null) {
        return $catalog;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_pages.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');

    $collections = array();

    foreach (pg_coll_pages_collections() as $row) {
        $fields = array();

        foreach ((array) $row['fields'] as $f) {
            $fields[] = array('name' => (string) $f['name'], 'label' => (string) $f['label'],
                'kind' => ((string) $f['kind'] !== '') ? (string) $f['kind'] : (string) $f['type']);
        }

        $collections[] = array('page_id' => (int) $row['page_id'], 'name' => (string) $row['name'], 'fields' => $fields, 'items' => (int) $row['items'],
            'detail' => pg_design_ai_bind_detail_pages((int) $row['page_id']));
    }

    $standard = array();

    foreach (pg_sw_standard_fields() as $name => $field) {
        $standard[$name] = (string) $field['label'];
    }

    return $catalog = array('collections' => $collections, 'standard' => $standard);
}

/**
 * The pages that show one record of a collection, as a list's Detail page
 * may name them (pg_sw_list_detail_target()): a page with a form item view
 * widget of it, then a classic form item view page of it.
 *
 * @param int $page_id the collection's page
 * @return array of page_id, name
 */
function pg_design_ai_bind_detail_pages($page_id)
{
    $page_id = (int) $page_id;
    $out = array();
    $name = function ($p) {
        return ((string) ($p['page_title'] ?? '') !== '') ? (string) $p['page_title'] : (string) $p['page_name'];
    };

    foreach (pg_sw_widget_pages('form_item_view', function ($cfg) use ($page_id) { return pg_sw_form_widget_form_page_id($cfg) === $page_id; }) as $p) {
        $out[(int) $p['page_id']] = array('page_id' => (int) $p['page_id'], 'name' => $name($p));
    }

    $classic = db_items(
        "SELECT page.page_id, page.page_name, page.page_title
            FROM page
            INNER JOIN form_item_view_pages ON form_item_view_pages.page_id = page.page_id
                AND form_item_view_pages.collection = 'a'
                AND form_item_view_pages.custom_form_page_id = '" . $page_id . "'
            WHERE 1 = 1" . pg_designer_not_binned_sql('page.page_folder') . "
            ORDER BY page.page_title ASC, page.page_name ASC");

    foreach ((array) $classic as $p) {
        if (!isset($out[(int) $p['page_id']])) {
            $out[(int) $p['page_id']] = array('page_id' => (int) $p['page_id'], 'name' => $name($p));
        }
    }

    return array_values($out);
}

/**
 * A collection named by its id or its name (any case).
 *
 * @param array $collections
 * @param mixed $which
 * @return array|null
 */
function pg_design_ai_bind_collection($collections, $which)
{
    if (!is_scalar($which) || (trim((string) $which) === '')) {
        return null;
    }

    $which = trim((string) $which);

    foreach ($collections as $one) {
        if ((ctype_digit($which) && ((int) $which === (int) $one['page_id'])) || (mb_strtolower($which) === mb_strtolower($one['name']))) {
            return $one;
        }
    }

    return null;
}

/**
 * A field of a collection named by its name or label (any case), or a
 * record's own field by its name: name, label. null when there is none.
 *
 * @param array  $collection
 * @param array  $standard name => label
 * @param mixed  $which
 * @return array|null
 */
function pg_design_ai_bind_field($collection, $standard, $which)
{
    if (!is_scalar($which) || (trim((string) $which) === '')) {
        return null;
    }

    $which = trim((string) $which);
    $low = mb_strtolower($which);

    // The exact name first, then the name in any case, then the label: one
    // field's label never takes the place of another field's own name.
    $tests = array(
        function ($f) use ($which) { return $f['name'] === $which; },
        function ($f) use ($low) { return mb_strtolower($f['name']) === $low; },
        function ($f) use ($low) { return mb_strtolower(trim($f['label'])) === $low; },
    );

    foreach ($tests as $test) {
        foreach ($collection['fields'] as $f) {
            if ($test($f)) {
                return array('name' => $f['name'], 'label' => ($f['label'] !== '') ? $f['label'] : $f['name'], 'kind' => $f['kind'], 'own' => false);
            }
        }
    }

    foreach ($standard as $name => $label) {
        if (((string) $name === $which) || (strtolower((string) $name) === $low)) {
            return array('name' => (string) $name, 'label' => (string) $label, 'kind' => '', 'own' => true);
        }
    }

    return null;
}

/**
 * A node's value read as a word: '' for a list or an object, which a tree
 * written over the API may carry where a word belongs.
 *
 * @param mixed $value
 * @return string
 */
function _pg_dai_bind_word($value)
{
    return is_scalar($value) ? (string) $value : '';
}

/**
 * The element kinds a binding may fill, as the Bind Data panel offers them:
 * text for words, src and alt for a picture, href for a link. '' for an
 * element no value goes on (a structural tag, a container).
 *
 * @param array $node
 * @return string[] the props it takes, the first the default
 */
function pg_design_ai_bind_props($node)
{
    $type = _pg_dai_bind_word($node['type'] ?? '');
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();

    if ($type === 'content') {
        $ct = _pg_dai_bind_word($props['contentType'] ?? '');

        if ($ct === 'image') {
            return array('src', 'alt');
        }

        if ($ct === 'link') {
            return array('text', 'href');
        }

        return in_array($ct, array('heading', 'paragraph', 'span', 'text'), true) ? array('text') : array();
    }

    if ($type === 'semantic') {
        $tag = strtolower(_pg_dai_bind_word($props['tag'] ?? ''));

        if ($tag === 'img') {
            return array('src', 'alt');
        }

        if ($tag === 'a') {
            return array('text', 'href');
        }

        // A value goes on a content element, never on a table's structure
        // (data-binding-to-content).
        return in_array($tag, array('h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'span', 'small', 'strong', 'em', 'time', 'blockquote', 'figcaption', 'li', 'label'), true) ? array('text') : array();
    }

    return array();
}

/**
 * An element's name for the card: its own name, else what it is with its
 * first words.
 *
 * @param array $node
 * @return string
 */
function pg_design_ai_bind_node_name($node)
{
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();

    if (!empty($props['customName']) && is_string($props['customName'])) {
        return $props['customName'];
    }

    $what = (_pg_dai_bind_word($node['type'] ?? '') === 'content') ? _pg_dai_bind_word($props['contentType'] ?? 'content') : strtolower(_pg_dai_bind_word($props['tag'] ?? 'div'));
    $words = trim(preg_replace('/\s+/u', ' ', strip_tags(_pg_dai_bind_word($props['text'] ?? ''))));

    return ($words !== '') ? $what . ' “' . ((mb_strlen($words) > 30) ? mb_substr($words, 0, 29) . '…' : $words) . '”' : $what;
}

/**
 * What an element is, for the card: heading, paragraph, link, image or text
 * ('' for an element named by its own name). The card says it in the
 * person's language (pg_design_ai_bind_present()).
 *
 * @param array $node
 * @return array what, words
 */
function pg_design_ai_bind_node_kind($node)
{
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();

    if (!empty($props['customName']) && is_string($props['customName'])) {
        return array('what' => '', 'words' => '');
    }

    $kinds = array('heading' => 'heading', 'paragraph' => 'paragraph', 'link' => 'link', 'image' => 'image',
        'h1' => 'heading', 'h2' => 'heading', 'h3' => 'heading', 'h4' => 'heading', 'h5' => 'heading', 'h6' => 'heading',
        'p' => 'paragraph', 'a' => 'link', 'img' => 'image');
    $key = (_pg_dai_bind_word($node['type'] ?? '') === 'content') ? _pg_dai_bind_word($props['contentType'] ?? '') : strtolower(_pg_dai_bind_word($props['tag'] ?? ''));
    $words = trim(preg_replace('/\s+/u', ' ', strip_tags(_pg_dai_bind_word($props['text'] ?? ''))));

    return array('what' => isset($kinds[$key]) ? $kinds[$key] : 'text', 'words' => (mb_strlen($words) > 30) ? mb_substr($words, 0, 29) . '…' : $words);
}

/**
 * The operation bind_list, its collections read from the site.
 *
 * @param array $tree
 * @param array $index
 * @param array $op
 * @return array
 */
function pg_design_ai_bind_list($tree, $index, $op)
{
    return pg_design_ai_bind_list_op($tree, $index, $op, pg_design_ai_bind_catalog());
}

/**
 * The operation bind_list, given the site's collections (pure). The tree
 * is left as it is; `place` says what the Studio builds at Apply.
 *
 * @param array $tree
 * @param array $index   pg_design_ai_index()
 * @param array $op      node (the list), collection (id or name), fields
 *                       (element id => field, or {field, as}), item, filters
 *                       ({field, operator, value} each), order ({field,
 *                       direction} or a field), max_results
 * @param array $catalog pg_design_ai_bind_catalog()
 * @return array ok, error, code, tree, line, dropped, bound (what the card
 *               shows), place (what the Studio builds)
 */
function pg_design_ai_bind_list_op($tree, $index, $op, $catalog)
{
    $fail = function ($error, $code = 'design_op_invalid') {
        return array('ok' => false, 'error' => $error, 'code' => $code, 'tree' => null, 'line' => '', 'dropped' => array());
    };

    $id = isset($op['node']) && is_scalar($op['node']) ? (string) $op['node'] : '';

    if (($id === '') || !isset($index[$id])) {
        return $fail('node: no node ' . (($id !== '') ? $id : '(empty)') . ' on the page; give the list\'s id.', 'design_node_unknown');
    }

    $path = $index[$id];

    if (empty($path)) {
        return $fail('node: the page itself is no list; give the element holding the items.');
    }

    // The list, and every element above it, must be the page's own: a list
    // inside a widget or a shared component is theirs to fill.
    for ($n = 0; $n <= count($path); $n++) {
        $at = $tree;

        foreach (array_slice($path, 0, $n) as $i) {
            $at = $at['children'][$i];
        }

        if (($n > 0) && (pg_design_ai_island_kind($at) !== '')) {
            return $fail('node: ' . (($n === count($path)) ? $id . ' is ' : $id . ' is inside ') . 'a ' . pg_design_ai_island_label($at) . '; only a list of the page\'s own elements can be bound.');
        }
    }

    $list = $at;
    $items = (isset($list['children']) && is_array($list['children'])) ? array_values($list['children']) : array();

    if (empty($items)) {
        return $fail('node: ' . $id . ' holds no items; give the element whose children are the list\'s items.');
    }

    $item_id = isset($op['item']) && is_scalar($op['item']) && ((string) $op['item'] !== '') ? (string) $op['item'] : (string) ($items[0]['_id'] ?? '');
    $item = null;

    foreach ($items as $one) {
        if ((string) ($one['_id'] ?? '') === $item_id) {
            $item = $one;
        }
    }

    if (!$item) {
        return $fail('item: ' . $item_id . ' is not an item of ' . $id . '; give one of its children, or leave it out for the first.');
    }

    $collection = pg_design_ai_bind_collection($catalog['collections'], $op['collection'] ?? null);

    if (!$collection) {
        $names = array_map(function ($c) { return $c['name'] . ' (' . $c['page_id'] . ')'; }, $catalog['collections']);

        return $fail('collection: ' . (empty($names) ? 'the site has no collections.' : 'one of ' . implode(', ', $names) . '.'), 'design_node_unknown');
    }

    $field_names = implode(', ', array_map(function ($f) { return $f['name']; }, $collection['fields']));
    $fields = isset($op['fields']) ? $op['fields'] : null;

    if (is_string($fields)) {
        $fields = json_decode($fields, true);
    }

    if (!is_array($fields) || empty($fields)) {
        return $fail('fields: an object, an element\'s id => the field it shows; the fields are ' . $field_names . '.');
    }

    if (count($fields) > PG_DESIGN_AI_BIND_FIELDS) {
        return $fail('fields: at most ' . PG_DESIGN_AI_BIND_FIELDS . ' elements.');
    }

    $item_path = $index[$item_id];
    $bindings = array();
    $shown = array();
    $links = false;

    foreach ($fields as $el => $want) {
        $el = (string) $el;
        $as = '';

        if (is_array($want)) {
            $as = isset($want['as']) && is_scalar($want['as']) ? strtolower(trim((string) $want['as'])) : '';
            $want = $want['field'] ?? null;
        }

        if (!isset($index[$el]) || (array_slice($index[$el], 0, count($item_path)) !== $item_path)) {
            return $fail('fields: ' . $el . ' is not an element of the item ' . $item_id . '.', 'design_node_unknown');
        }

        $node = pg_design_ai_node($tree, $el);
        $props = pg_design_ai_bind_props($node);

        if (empty($props)) {
            return $fail('fields: ' . $el . ' (' . pg_design_ai_bind_node_name($node) . ') shows no value; bind a heading, a text, a link or a picture inside it.');
        }

        $as = ($as === '') ? $props[0] : $as;

        if (!in_array($as, $props, true)) {
            return $fail('fields: ' . $el . ' takes ' . implode(' or ', $props) . ' as "as", not "' . $as . '".');
        }

        $field = pg_design_ai_bind_field($collection, $catalog['standard'], $want);

        if (!$field) {
            return $fail('fields: ' . $el . ': "' . pg_design_ai_cut(is_scalar($want) ? (string) $want : '') . '" is no field of ' . $collection['name'] . '; the fields are ' . $field_names . ', or a record\'s own (submitted_date_and_time, form_item_view for its page).');
        }

        $bindings[$el][$as] = $field['name'];
        $links = $links || ($field['own'] && ($field['name'] === 'form_item_view'));
        $shown[] = array('node' => $el, 'name' => pg_design_ai_bind_node_name($node), 'as' => $as, 'field' => $field['label']) + pg_design_ai_bind_node_kind($node);
    }

    // The filters and the order, as the list widget's panel writes them.
    $filters = isset($op['filters']) ? $op['filters'] : array();

    if (is_string($filters)) {
        $filters = json_decode($filters, true);
    }

    if (!is_array($filters)) {
        return $fail('filters: a list of {"field":"…","operator":"is equal to","value":"…"}.');
    }

    if (count($filters) > PG_DESIGN_AI_BIND_FILTERS) {
        return $fail('filters: at most ' . PG_DESIGN_AI_BIND_FILTERS . '.');
    }

    $rows = array();
    $filter_lines = array();

    foreach (array_values($filters) as $i => $f) {
        $field = is_array($f) ? pg_design_ai_bind_field($collection, $catalog['standard'], $f['field'] ?? null) : null;

        if (!$field) {
            return $fail('filters[' . $i . '] field: one of ' . $field_names . ', or a record\'s own.');
        }

        // A record's own field with nothing stored to compare would leave
        // the filter unapplied, and the list then shows no record at all
        // (pg_sw_filter_sql_closed()).
        if ($field['own'] && in_array($field['name'], pg_design_ai_bind_unfilterable(), true)) {
            return $fail('filters[' . $i . '] field: a list cannot be filtered by ' . $field['name'] . '; filter by a field of the collection or the record\'s date.');
        }

        $operator = strtolower(trim(is_scalar($f['operator'] ?? null) ? (string) $f['operator'] : 'is equal to'));

        if (!in_array($operator, pg_design_ai_bind_operators(), true)) {
            return $fail('filters[' . $i . '] operator: one of ' . implode(', ', pg_design_ai_bind_operators()) . '.');
        }

        if (!isset($f['value']) || !is_scalar($f['value']) || (mb_strlen((string) $f['value']) > 255)) {
            return $fail('filters[' . $i . '] value: words or a number, up to 255 characters.');
        }

        $rows[] = array('field' => $field['name'], 'operator' => $operator, 'value' => (string) $f['value'], 'dynamic_value' => '', 'dynamic_value_attribute' => '');
        $filter_lines[] = array('field' => $field['label'], 'operator' => $operator, 'value' => (string) $f['value']);
    }

    $cfg = array();

    if ($rows) {
        $cfg['filters'] = $rows;
    }

    $order = null;
    // The page a record link opens, and where the counters are kept.
    $detail = (isset($collection['detail']) && is_array($collection['detail']) && !empty($collection['detail'])) ? $collection['detail'][0] : null;
    $orderable = pg_design_ai_bind_orderable();
    $counted = false;

    if (isset($op['order']) && ($op['order'] !== '') && ($op['order'] !== array())) {
        $want = is_array($op['order']) ? ($op['order']['field'] ?? null) : $op['order'];
        $field = pg_design_ai_bind_field($collection, $catalog['standard'] + pg_design_ai_bind_order_names(), $want);

        if (!$field) {
            return $fail('order: {"field":"…","direction":"asc"|"desc"}, the field one of ' . $field_names . ', or a record\'s own.');
        }

        if ($field['own'] && !in_array($field['name'], array_merge($orderable['read'], $orderable['counted']), true)) {
            return $fail('order: a list cannot be ordered by ' . $field['name'] . '; order by a field of the collection, ' . implode(', ', array_merge($orderable['read'], $orderable['counted'])) . '.');
        }

        $counted = $field['own'] && in_array($field['name'], $orderable['counted'], true);

        if ($counted && !$detail) {
            return $fail('order: ' . $field['name'] . ' is counted on a detail page, and no page shows the records of ' . $collection['name'] . '; order by a field of the collection or submitted_date_and_time.');
        }

        $direction = strtoupper(trim(is_array($op['order']) && is_scalar($op['order']['direction'] ?? null) ? (string) $op['order']['direction'] : 'desc'));

        if (!in_array($direction, array('ASC', 'DESC'), true)) {
            return $fail('order direction: asc or desc.');
        }

        $cfg['order_by_field'] = $field['name'];
        $cfg['order_by_direction'] = $direction;
        $order = array('field' => $field['label'], 'direction' => $direction);
    }

    $max = 0;

    if (isset($op['max_results']) && ($op['max_results'] !== '') && ($op['max_results'] !== null)) {
        $max = is_numeric($op['max_results']) ? (int) $op['max_results'] : 0;

        if (($max < 1) || ($max > 100000)) {
            return $fail('max_results: a number from 1 to 100000.');
        }

        $cfg['max_results'] = $max;
    }

    if (($links || $counted) && $detail) {
        $cfg['detail_page_id'] = (int) $detail['page_id'];
    }

    $others = count($items) - 1;
    $bound = array('node' => $id, 'collection' => $collection['name'], 'fields' => $shown, 'filters' => $filter_lines, 'order' => $order, 'max' => $max, 'others' => $others);

    // The card says which page a record link opens, or that it opens none.
    if ($links) {
        $bound['detail'] = $detail ? (string) $detail['name'] : '';
    }
    $place = array('kind' => 'list', 'id' => (string) $collection['page_id'], 'name' => $collection['name'], 'node' => $id, 'item' => $item_id,
        'collection' => (int) $collection['page_id'], 'bindings' => $bindings, 'cfg' => (object) $cfg);
    $line = 'bind_list: ' . $id . ' to "' . pg_design_ai_cut($collection['name']) . '", ' . count($shown) . ' ' . ((count($shown) === 1) ? 'element' : 'elements') . ' bound'
        . ($rows ? ', ' . count($rows) . ' ' . ((count($rows) === 1) ? 'filter' : 'filters') : '') . ($order ? ', by ' . $cfg['order_by_field'] . ' ' . strtolower($order['direction']) : '')
        . ($max ? ', at most ' . $max : '') . ($others ? ', ' . $others . ' other ' . (($others === 1) ? 'item gives' : 'items give') . ' way to the records' : '');

    return array('ok' => true, 'error' => '', 'code' => '', 'tree' => $tree, 'line' => $line . ' (built in the Studio when applied)', 'dropped' => array(),
        'bound' => $bound, 'place' => $place);
}

/**
 * Why a list cannot be bound after the lists a proposal already binds: the
 * same list, one inside it or one holding it would each become a list
 * widget, and the second finds its list gone at Apply ('' when it can).
 * Pure.
 *
 * @param array    $index pg_design_ai_index() of the page
 * @param string[] $bound the lists bound before, by id
 * @param string   $id    the list
 * @return string
 */
function pg_design_ai_bind_overlap($index, $bound, $id)
{
    $id = (string) $id;

    foreach ((array) $bound as $other) {
        $other = (string) $other;

        if ($other === $id) {
            return 'node: ' . $id . ' is already bound by this proposal; bind each list once.';
        }

        if (!isset($index[$id], $index[$other])) {
            continue;
        }

        $mine = $index[$id];
        $theirs = $index[$other];

        if (array_slice($mine, 0, count($theirs)) === $theirs) {
            return 'node: ' . $id . ' is inside ' . $other . ', which this proposal already binds; bind each list once.';
        }

        if (array_slice($theirs, 0, count($mine)) === $mine) {
            return 'node: ' . $id . ' holds ' . $other . ', which this proposal already binds; bind each list once.';
        }
    }

    return '';
}

/**
 * Whether a list of operations binds a list.
 *
 * @param mixed $ops
 * @return bool
 */
function pg_design_ai_binds_any($ops)
{
    foreach ((array) pg_design_ai_ops_in($ops) as $op) {
        if (is_array($op) && (strtolower((string) ($op['op'] ?? '')) === 'bind_list')) {
            return true;
        }
    }

    return false;
}

/**
 * The card's lines of the lists a proposal binds, in the person's language:
 * the collection with each element and its field under it, the filters, the
 * order, the cap, and the items that give way to the records.
 *
 * @param array $bound the proposal's steps.bound
 * @return array of line, values (label, value)
 */
function pg_design_ai_bind_present($bound)
{
    $out = array();
    $operators = array(
        'contains'                    => lang('contains'),
        'does not contain'            => lang('does not contain'),
        'is equal to'                 => lang('is equal to'),
        'is not equal to'             => lang('is not equal to'),
        'is less than'                => lang('is less than'),
        'is less than or equal to'    => lang('is less than or equal to'),
        'is greater than'             => lang('is greater than'),
        'is greater than or equal to' => lang('is greater than or equal to'),
    );

    $kinds = array('heading' => lang('Heading'), 'paragraph' => lang('Paragraph'), 'link' => lang('Link'), 'image' => lang('Image'), 'text' => lang('Text'));

    foreach ((array) $bound as $one) {
        if (!is_array($one) || !isset($one['collection'])) {
            continue;
        }

        $values = array();

        // An element by what it is in the person's language, with its first
        // words; one with its own name, or of a proposal stored before, by
        // its name.
        foreach ((array) $one['fields'] as $f) {
            $what = isset($f['what'], $kinds[$f['what']]) ? $kinds[$f['what']] : '';
            $label = ($what === '') ? (string) $f['name'] : $what . ((($f['words'] ?? '') !== '') ? ' “' . $f['words'] . '”' : '');
            $values[] = array('label' => $label, 'value' => (string) $f['field']);
        }

        $out[] = array('line' => lang(array('string' => 'List bound to “{var:1}”', 'vars' => array((string) $one['collection']))), 'values' => $values);

        foreach ((array) $one['filters'] as $f) {
            $out[] = array('line' => lang(array('string' => 'Only records whose {var:1} {var:2} “{var:3}”',
                'vars' => array((string) $f['field'], isset($operators[$f['operator']]) ? $operators[$f['operator']] : (string) $f['operator'], (string) $f['value']))));
        }

        if (!empty($one['order'])) {
            $out[] = array('line' => ($one['order']['direction'] === 'ASC')
                ? lang(array('string' => 'Ordered by {var:1}, ascending', 'vars' => array((string) $one['order']['field'])))
                : lang(array('string' => 'Ordered by {var:1}, descending', 'vars' => array((string) $one['order']['field']))));
        }

        if (!empty($one['max'])) {
            $out[] = array('line' => lang(array('string' => 'At most {var:1} records', 'vars' => array((int) $one['max']))));
        }

        if (!empty($one['others'])) {
            $out[] = array('line' => ((int) $one['others'] === 1)
                ? lang('The 1 other item gives way to the records.')
                : lang(array('string' => 'The {var:1} other items give way to the records.', 'vars' => array((int) $one['others']))));
        }

        if (isset($one['detail'])) {
            $out[] = array('line' => ((string) $one['detail'] !== '')
                ? lang(array('string' => 'Links open the record on the page “{var:1}”', 'vars' => array((string) $one['detail'])))
                : lang('No page shows these records yet: the links open nothing until a detail page is chosen in the list\'s settings.'));
        }
    }

    return $out;
}

/**
 * find_collections: the site's collections whose name holds the words (all
 * with no words), each with its id, its fields and how many records it
 * has, and the record's own fields every one of them has.
 *
 * @param array $args words
 * @return array collections, own_fields, note
 */
function pg_design_ai_find_collections($args)
{
    return pg_design_ai_find_collections_in((string) ($args['words'] ?? ''), pg_design_ai_bind_catalog());
}

/**
 * find_collections over a given catalogue (pure).
 *
 * @param string $words
 * @param array  $catalog pg_design_ai_bind_catalog()
 * @return array
 */
function pg_design_ai_find_collections_in($words, $catalog)
{
    $terms = array_filter(preg_split('/\s+/u', mb_strtolower(trim((string) $words))));
    $out = array('collections' => array());

    foreach ($catalog['collections'] as $one) {
        $name = mb_strtolower($one['name']);
        $fits = true;

        foreach ($terms as $term) {
            $fits = $fits && (mb_strpos($name, $term) !== false);
        }

        if ($fits) {
            $out['collections'][] = array('collection' => (int) $one['page_id'], 'name' => $one['name'], 'records' => (int) ($one['items'] ?? 0),
                'fields' => array_map(function ($f) { return $f['name'] . ' (' . $f['label'] . ', ' . $f['kind'] . ')'; }, $one['fields']));
        }
    }

    $own = array();

    foreach (array('submitted_date_and_time', 'last_modified_date_and_time', 'form_item_view', 'address_name', 'submitter_name', 'number_of_views', 'number_of_comments') as $name) {
        if (isset($catalog['standard'][$name])) {
            $own[] = $name . ' (' . $catalog['standard'][$name] . ')';
        }
    }

    $out['own_fields'] = $own;
    $out['note'] = 'Bind a list with bind_list: node (the element holding the items), collection, fields (an element of the first item => a field; a picture takes its src, a link its text or {"field":"form_item_view","as":"href"}), filters, order, max_results. A list is ordered by a field of the collection, ' . implode(', ', array_merge(pg_design_ai_bind_orderable()['read'], pg_design_ai_bind_orderable()['counted'])) . '.';

    return $out;
}
