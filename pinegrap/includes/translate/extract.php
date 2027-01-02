<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - extraction: the texts a page draws, read out of its
 * layout tree and written to the store as segments.
 *
 * The same walk serves the page body, a shared component and a system
 * widget's tree. What counts as a text, and in which format, is decided once
 * here (pg_tr_node_fields()) and read by the renderer too, so the hash the
 * renderer looks up is the hash the extraction wrote.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// pg_tr_node_fields() reads the worded attribute list and the input label
// rule from content.php; a caller may load this file alone.
if (!function_exists('pg_tr_worded_attrs')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
}

/**
 * The texts of one node: which props carry words, and in which format.
 *
 * A content node's text is inline markup the renderer emits raw; everything
 * else is plain text the renderer escapes. A prop that is bound to data is
 * not a text, it is a sample the binding replaces. Code samples, scripts and
 * form values are left alone: a <pre> holds code, an <option>'s value is what
 * the form posts.
 *
 * @param string $type  node type
 * @param array  $props
 * @return array of array(field, format) where field is a prop name or "_attrs:<name>"
 */
function pg_tr_node_fields($type, $props)
{
    $fields = array();
    $bound = (!empty($props['_bindings']) && is_array($props['_bindings'])) ? $props['_bindings'] : array();

    $add = function ($field, $format) use (&$fields, $props, $bound) {
        // "_prop:<name>": a prop drawn as an attribute, not as the
        // element's own words (pg_tr_render_lang_mark() skips it).
        $prop = (strpos($field, '_prop:') === 0) ? substr($field, 6) : $field;

        if (isset($bound[$prop]) && ($bound[$prop] !== '')) {
            return;
        }

        if (!isset($props[$prop]) || !is_string($props[$prop]) || (trim($props[$prop]) === '')) {
            return;
        }

        $fields[] = array($field, $format);
    };

    switch ($type) {
        case 'content':
            $content_type = isset($props['contentType']) ? (string) $props['contentType'] : '';

            if (in_array($content_type, array('heading', 'paragraph', 'span', 'link', 'text'), true)) {
                $add('text', 'inline');
            } elseif ($content_type === 'image') {
                $add('alt', 'text');
            }
            break;

        case 'semantic':
            $tag = isset($props['tag']) ? strtolower((string) $props['tag']) : 'div';

            if (!in_array($tag, array('pre', 'code', 'kbd', 'samp', 'var', 'script', 'style', 'textarea', 'noscript'), true)) {
                $add('text', 'text');
            }

            if ($tag === 'img') {
                $add('alt', 'text');
            }
            break;

        case 'component':
            $component_type = isset($props['componentType']) ? (string) $props['componentType'] : '';

            switch ($component_type) {
                case 'btn':
                case 'alert_box':
                case 'badge':
                    $add('text', 'text');
                    break;
                case 'hero':
                    $add('title', 'text');
                    $add('subtitle', 'text');
                    $add('btnText', 'text');
                    break;
                case 'card':
                    $add('headerText', 'text');
                    $add('title', 'text');
                    $add('text', 'text');
                    $add('footerText', 'text');
                    break;
                case 'navbar':
                    $add('brand', 'text');
                    break;
                case 'markdown':
                    $add('markdown', 'text');
                    break;
            }
            break;
    }

    // An element's Title, or its Tooltip while that is on: drawn as its
    // title attribute on content, semantic and grid nodes
    // (_pg_node_title_attrs()), unless the Attributes panel writes one,
    // which is read below. A component's title is its heading text.
    $titled = in_array($type, array('semantic', 'container', 'row', 'col'), true)
        || (($type === 'content') && !in_array(isset($props['contentType']) ? (string) $props['contentType'] : '', array('custom_html', 'custom_php'), true));

    if ($titled && !pg_tr_attrs_have($props, 'title')) {
        $tip = !empty($props['tooltipEnabled']) && isset($props['tooltipTitle']) && is_string($props['tooltipTitle'])
            && ($props['tooltipTitle'] !== '') && !pg_tr_attrs_have($props, 'data-bs-toggle');
        $add($tip ? '_prop:tooltipTitle' : '_prop:title', 'text');
    }

    // The two captions of a catalog row's adaptive link: written on the node
    // by the designer, one of them picked per row by the renderer
    // (_apply_catalog_listing_bindings()). The bound text itself is a sample.
    if (isset($bound['text']) && ($bound['text'] === '__link_label')) {
        $add('_labelDetail', 'text');
        $add('_labelExpand', 'text');
    }

    // The text each value condition compares with (_bindParams.show_if.value,
    // show_if_2, show_if_3) when it is words: the value it is compared with
    // is drawn in the page's language, so the compared text is read in it
    // too (pg_tr_condition_props()).
    if (function_exists('pg_sw_cond_operand_is_words')) {
        foreach (pg_sw_cond_names() as $cond_name) {
            if (pg_sw_cond_operand_is_words($props, $cond_name)) $fields[] = array('_cond:' . $cond_name, 'text');
        }
    }

    // Attributes with words in them, on any node. A submit, button or reset
    // input's value is its label; any other value (a text input's, a
    // <button>'s) is what the form posts (pg_tr_input_value_is_label()).
    if (!empty($props['_attrs']) && is_array($props['_attrs'])) {
        $tag = isset($props['tag']) ? strtolower((string) $props['tag']) : '';
        $input_type = '';

        // The first type attribute decides, as in a browser.
        foreach ($props['_attrs'] as $attr) {
            if (is_array($attr) && isset($attr['name']) && (strtolower((string) $attr['name']) === 'type')) {
                $input_type = strtolower(trim((string) (isset($attr['value']) ? $attr['value'] : '')));
                break;
            }
        }

        $worded = array_flip(pg_tr_worded_attrs());

        // Words of the software, already in the page's language
        // (pg_sw_say_labels()), are no text of the site.
        if (!empty($props['_softwareAttrs']) && is_array($props['_softwareAttrs'])) {
            $worded = array_diff_key($worded, array_flip(array_filter($props['_softwareAttrs'], 'is_string')));
        }

        $value_is_label = pg_tr_input_value_is_label($tag, $input_type);

        foreach ($props['_attrs'] as $attr) {
            if (!is_array($attr) || empty($attr['name']) || !isset($attr['value']) || !is_string($attr['value'])) {
                continue;
            }

            $name = strtolower((string) $attr['name']);

            if ((isset($worded[$name]) || (($name === 'value') && $value_is_label)) && (trim($attr['value']) !== '')) {
                $fields[] = array('_attrs:' . $name, 'text');
            }
        }
    }

    // So are the texts a converted page says by themselves
    // (converted_words.php).
    if (!empty($props['_softwareProps']) && is_array($props['_softwareProps'])) {
        $software = $props['_softwareProps'];
        $fields = array_values(array_filter($fields, function ($field) use ($software) {
            return !in_array($field[0], $software, true);
        }));
    }

    return $fields;
}

/**
 * The texts of one node as extraction stores them, normalised and worth
 * translating: its fields (pg_tr_node_fields()), and after an inline text
 * the worded attributes its own tags carry (a link's aria-label inside a
 * paragraph). The tree renderer draws the inline text whole, attributes
 * and all; the finished-page pass draws those attributes
 * (pg_tr_render_attrs()), so each one is a plain text of its own, named
 * "<field>@<attribute>#n".
 *
 * @param string $type
 * @param array  $props
 * @return array of array(field, text, format)
 */
function pg_tr_node_texts($type, $props)
{
    $out = array();

    foreach (pg_tr_node_fields($type, $props) as $spec) {
        list($field, $format) = $spec;
        $raw = pg_tr_field_get($props, $field);
        $normalized = pg_tr_normalize($raw, $format);

        if (($normalized !== '') && pg_tr_translatable($normalized)) {
            $out[] = array($field, $normalized, $format);
        }

        if ($format === 'inline') {
            foreach (pg_tr_html_attr_texts($raw) as $i => $attr) {
                $out[] = array($field . '@' . $attr[2] . '#' . $i, $attr[0], 'text');
            }
        }
    }

    return $out;
}

/**
 * The texts of a node's value conditions alone (pg_tr_node_texts()): what a
 * custom HTML block, a placed component or a region is translated by, as
 * their other props draw no words.
 *
 * @param string $type
 * @param array  $props
 * @return array of array(field, text, format)
 */
function pg_tr_node_cond_texts($type, $props)
{
    $out = array();

    foreach (pg_tr_node_texts($type, $props) as $text) {
        if (strpos($text[0], '_cond:') === 0) {
            $out[] = $text;
        }
    }

    return $out;
}

/**
 * Reads a field named by pg_tr_node_fields() from a props array.
 */
function pg_tr_field_get($props, $field)
{
    if (strpos($field, '_attrs:') === 0) {
        $name = substr($field, 7);

        if (!empty($props['_attrs']) && is_array($props['_attrs'])) {
            foreach ($props['_attrs'] as $attr) {
                if (is_array($attr) && isset($attr['name']) && (strtolower((string) $attr['name']) === $name)) {
                    return isset($attr['value']) ? (string) $attr['value'] : '';
                }
            }
        }

        return '';
    }

    if (strpos($field, '_cond:') === 0) {
        $name = substr($field, 6);

        return (isset($props['_bindParams'][$name]['value']) && is_scalar($props['_bindParams'][$name]['value']))
            ? (string) $props['_bindParams'][$name]['value'] : '';
    }

    if (strpos($field, '_prop:') === 0) {
        $field = substr($field, 6);
    }

    return isset($props[$field]) ? (string) $props[$field] : '';
}

/**
 * Writes a field named by pg_tr_node_fields() into a props array.
 */
function pg_tr_field_set(&$props, $field, $value)
{
    if (strpos($field, '_attrs:') === 0) {
        $name = substr($field, 7);

        if (!empty($props['_attrs']) && is_array($props['_attrs'])) {
            foreach ($props['_attrs'] as $i => $attr) {
                if (is_array($attr) && isset($attr['name']) && (strtolower((string) $attr['name']) === $name)) {
                    $props['_attrs'][$i]['value'] = $value;
                }
            }
        }

        return;
    }

    if (strpos($field, '_cond:') === 0) {
        $name = substr($field, 6);

        if (isset($props['_bindParams'][$name]) && is_array($props['_bindParams'][$name])) {
            $props['_bindParams'][$name]['value'] = $value;
        }

        return;
    }

    if (strpos($field, '_prop:') === 0) {
        $field = substr($field, 6);
    }

    $props[$field] = $value;
}

/**
 * Whether a node's Attributes panel holds an attribute of this name.
 *
 * @param array  $props
 * @param string $name lowercase
 * @return bool
 */
function pg_tr_attrs_have($props, $name)
{
    if (!empty($props['_attrs']) && is_array($props['_attrs'])) {
        foreach ($props['_attrs'] as $attr) {
            if (is_array($attr) && isset($attr['name']) && (strtolower((string) $attr['name']) === $name)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Walks a tree and collects its texts.
 *
 * @param array  $node
 * @param array  $segments  out: array(hash, text, format, node_id, field, position)
 * @param array  $refs      out: array('shared' => array(id => true), 'menu' => array(name => true))
 * @param int    $position  running counter
 * @param string $path      the node's place, for a node without an id
 */
function pg_tr_walk_tree($node, &$segments, &$refs, &$position, $path = '0')
{
    if (!is_array($node) || !isset($node['type'])) {
        return;
    }

    $type = (string) $node['type'];
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    $node_id = (isset($node['_id']) && is_string($node['_id']) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $node['_id'])) ? $node['_id'] : ('p' . $path);

    if ($type === 'shared_ref') {
        $shared_id = isset($props['sharedId']) ? (int) $props['sharedId'] : 0;

        if ($shared_id > 0) {
            $refs['shared'][$shared_id] = true;

            // A place's own texts of the component's open fields are the
            // page's texts, stored with it beside the component's own.
            $place = pg_co_place_values($node);

            if (!empty($place)) {
                $segments = array_merge($segments, pg_tr_place_segments(pg_tr_shared_tree($shared_id), $place, $node_id, $position));
            }
        }
    } elseif ($type === 'region') {
        $region_type = isset($props['regionType']) ? (string) $props['regionType'] : '';
        $region_name = isset($props['regionName']) ? trim((string) $props['regionName']) : '';

        if (in_array($region_type, array('menu', 'menu_sequence'), true) && ($region_name !== '')) {
            $refs['menu'][$region_name] = true;
        }
    } elseif (pg_tr_render_custom_html($type, $props)) {
        // A custom HTML block: its leaf blocks, drawn by the finished-page
        // pass (includes/translate/content.php).
        $segments = array_merge($segments, pg_tr_custom_html_segments($props['html'], $node_id, $position));
    }

    // The label of a catalog path is stored as a fixed word and said in the
    // page's language at the draw (pg_sw_say_labels()): no text to translate.
    if (function_exists('pg_sw_breadcrumb_label_at') && (pg_sw_breadcrumb_label_at($node) !== -1)) {
        $props['_softwareAttrs'] = array('aria-label');
    }

    // So are the words a classic layout printed with lang().
    if (!empty($props['_words'])) {
        require_once dirname(__DIR__) . '/fn/converted_words.php';
        $props = pg_cw_name_software($props, array_keys(pg_cw_node_words($node, true)));
    }

    // A placed component, a region and a custom HTML block draw no words of
    // their own from their props, but the words their value condition
    // compares with are read in the page's language on every node
    // (pg_tr_condition_props()).
    $own = (in_array($type, array('shared_ref', 'region'), true) || pg_tr_render_custom_html($type, $props))
        ? pg_tr_node_cond_texts($type, $props) : pg_tr_node_texts($type, $props);

    foreach ($own as $text) {
        list($field, $normalized, $format) = $text;

        $segments[] = array(
            'hash'     => pg_tr_hash($normalized, $format),
            'text'     => $normalized,
            'format'   => $format,
            'node_id'  => $node_id,
            'field'    => $field,
            'position' => $position++,
        );
    }

    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $i => $child) {
            pg_tr_walk_tree($child, $segments, $refs, $position, $path . '.' . $i);
        }
    }
}

/**
 * The texts a place gives a shared component's open text fields, as
 * extraction stores them: each under the placing node's id and the field's
 * id, so a translation follows the place, not the component.
 *
 * @param array|null $tree      the component's tree (null: none)
 * @param array      $values    the place's values (props._place)
 * @param string     $node_id   the placing node's id
 * @param int        $position  running counter
 * @return array segments shaped as pg_tr_walk_tree() writes them
 */
function pg_tr_place_segments($tree, $values, $node_id, &$position)
{
    if (!is_array($tree)) {
        return array();
    }

    $segments = array();

    foreach (pg_co_place_texts($tree, $values) as $place) {
        $node = $place['node'];
        $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();

        foreach (pg_tr_node_texts(isset($node['type']) ? (string) $node['type'] : '', $props) as $text) {
            list($field, $normalized, $format) = $text;

            // The place's text and the worded attributes of its own tags
            // ("text@<attribute>#n"), or a picture's description; the
            // node's other texts are the component's, stored with it.
            if ($place['kind'] === 'picture') {
                if ($field !== 'alt') {
                    continue;
                }
            } elseif (($field !== 'text') && (strpos($field, 'text@') !== 0)) {
                continue;
            }

            $segments[] = array(
                'hash'     => pg_tr_hash($normalized, $format),
                'text'     => $normalized,
                'format'   => $format,
                'node_id'  => substr($node_id . '.' . $place['id'], 0, 64),
                'field'    => $field,
                'position' => $position++,
            );
        }
    }

    return $segments;
}

/**
 * A shared component's stored tree, read once per request; null when the
 * row is gone or its tree does not read.
 *
 * @param int $shared_id
 * @return array|null
 */
function pg_tr_shared_tree($shared_id)
{
    static $trees = array();
    $shared_id = (int) $shared_id;

    if (!array_key_exists($shared_id, $trees)) {
        $json = db_value("SELECT tree_json FROM shared_components WHERE id = '$shared_id' LIMIT 1");
        $tree = ($json !== null && $json !== '') ? json_decode((string) $json, true) : null;
        $trees[$shared_id] = is_array($tree) ? $tree : null;
    }

    return $trees[$shared_id];
}

/**
 * The texts of one node as extraction stores them, its children left out:
 * what the visual editor lists for the selected element. The node is the
 * editor's own, so it may hold wording that is not saved yet.
 *
 * @param array $node array('type' => ..., 'props' => array(...))
 * @return array of array(hash, text, format, field)
 */
function pg_tr_node_segments($node)
{
    if (!is_array($node) || !isset($node['type']) || !is_string($node['type'])) {
        return array();
    }

    $type = $node['type'];
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    $position = 0;

    $segments = array();
    $texts = pg_tr_node_texts($type, $props);

    if (pg_tr_render_custom_html($type, $props)) {
        $segments = pg_tr_custom_html_segments($props['html'], 'node', $position);
        $texts = pg_tr_node_cond_texts($type, $props);
    }

    foreach ($texts as $text) {
        list($field, $normalized, $format) = $text;

        $segments[] = array(
            'hash'   => pg_tr_hash($normalized, $format),
            'text'   => $normalized,
            'format' => $format,
            'field'  => $field,
        );
    }

    return $segments;
}

/**
 * Writes a set of walked segments for an owner: the strings first, then the
 * uses. Returns the string ids in order.
 *
 * @param string $owner_type
 * @param int    $owner_id
 * @param array  $segments  from pg_tr_walk_tree() (or shaped like it)
 * @param string $kind      content | seo | ui | option
 * @return array string ids
 */
function pg_tr_store_segments($owner_type, $owner_id, $segments, $kind = 'content')
{
    $uses = array();
    $ids = array();
    $by_hash = array();
    $strings = array();

    foreach ($segments as $segment) {
        $strings[$segment['hash']] = array($segment['text'], $segment['format']);

        if (!isset($by_hash[$segment['hash']])) {
            $by_hash[$segment['hash']] = pg_tr_string_upsert($segment['text'], $segment['format'], $kind);
        }

        $string_id = $by_hash[$segment['hash']];
        $ids[] = $string_id;
        $uses[] = array(
            'string_id' => $string_id,
            'node_id'   => $segment['node_id'],
            'field'     => $segment['field'],
            'position'  => $segment['position'],
        );
    }

    pg_tr_uses_rewrite($owner_type, $owner_id, $uses);
    pg_tr_addresses_hand_over($strings, $by_hash);

    return array_values(array_unique($ids));
}

/**
 * Extracts one page: its tree, its title and description, its comment label,
 * the order receipt it sends, and - through the references the tree holds - the shared components and
 * menus it shows, with the records of a form a widget on it includes.
 *
 * @param int        $page_id
 * @param array|null $memo  shared components and menus already extracted in
 *                          this request (pg_tr_extract_all()): a header every
 *                          page shows is not extracted again for each of them
 * @return array('ok' => bool, 'segments' => int, 'shared' => int, 'menus' => int)
 */
function pg_tr_extract_page($page_id, &$memo = null)
{
    $page_id = (int) $page_id;
    $result = array('ok' => false, 'segments' => 0, 'shared' => 0, 'menus' => 0);

    $page = db_item("SELECT page_id, page_name, page_title, page_meta_description, comments, comments_label FROM page WHERE page_id = '$page_id' LIMIT 1");

    if (!is_array($page)) {
        return $result;
    }

    $tree_json = pg_page_tree_json($page_id);
    $tree = ($tree_json !== '') ? json_decode($tree_json, true) : null;

    if (!is_array($tree)) {
        return $result;
    }

    $segments = array();
    $refs = array('shared' => array(), 'menu' => array());
    $position = 0;

    pg_tr_walk_tree($tree, $segments, $refs, $position);

    // The label of the page's comments ("Comment" when none is set): the
    // comment area repeats it in its headings, buttons and messages
    // (get_comment_label()).
    if (!empty($page['comments'])) {
        $label = pg_tr_normalize((string) $page['comments_label'], 'text');

        if (($label !== '') && pg_tr_translatable($label)) {
            $segments[] = array(
                'hash'     => pg_tr_hash($label, 'text'),
                'text'     => $label,
                'format'   => 'text',
                'node_id'  => 'page',
                'field'    => 'comments_label',
                'position' => $position++,
            );
        }
    }

    // The receipt a checkout page sends, drawn by pg_order_complete_receipt().
    if (defined('ECOMMERCE') && ECOMMERCE) {
        $segments = array_merge($segments, pg_tr_receipt_segments(pg_order_checkout_page_row($page_id), $position));
    }

    pg_tr_store_segments('page', $page_id, $segments);
    $result['segments'] = count($segments);

    // Title and description: plain text, their own kind so the SEO fields can
    // be listed apart from the body.
    $seo = array();
    $seo_position = 0;

    foreach (array('page_title', 'page_meta_description') as $field) {
        $normalized = pg_tr_normalize((string) $page[$field], 'text');

        if (($normalized !== '') && pg_tr_translatable($normalized)) {
            $seo[] = array(
                'hash'     => pg_tr_hash($normalized, 'text'),
                'text'     => $normalized,
                'format'   => 'text',
                'node_id'  => 'page',
                'field'    => $field,
                'position' => $seo_position++,
            );
        }
    }

    pg_tr_store_segments('page_seo', $page_id, $seo, 'seo');
    $result['segments'] += count($seo);

    // What the page references, so "update this page" can reach the texts
    // drawn into it from elsewhere.
    $ref_rows = array();

    // The components the page places, and the ones those place in turn (a
    // widget inside a header): all of them are drawn on this page.
    $queue = array_keys($refs['shared']);
    $done = array();

    while (!empty($queue)) {
        $shared_id = (int) array_shift($queue);

        if (($shared_id <= 0) || isset($done[$shared_id])) {
            continue;
        }

        $done[$shared_id] = true;

        if (is_array($memo) && isset($memo['s' . $shared_id])) {
            $extracted = $memo['s' . $shared_id];
        } else {
            $extracted = pg_tr_extract_shared($shared_id);

            if (is_array($memo)) {
                $memo['s' . $shared_id] = $extracted;
            }
        }

        // The menus it draws (a Menu widget, a header's menu region): their
        // item names are read with the page's own menu regions below.
        foreach (isset($extracted['menus']) ? $extracted['menus'] : array() as $menu_name) {
            $refs['menu'][$menu_name] = true;
        }

        foreach ($extracted['shared'] as $nested_id) {
            if (!isset($done[$nested_id])) {
                $queue[] = $nested_id;
            }
        }

        if ($extracted['ok']) {
            $result['shared']++;
            $ref_rows[] = array('string_id' => 0, 'node_id' => 'shared', 'field' => (string) $shared_id, 'position' => 0);

            // A list or detail widget that includes its records: the form's
            // records are drawn on this page too.
            if ($extracted['records'] > 0) {
                $ref_rows[] = array('string_id' => 0, 'node_id' => 'form_records', 'field' => (string) $extracted['records'], 'position' => 0);
            }
        }
    }

    foreach (array_keys($refs['menu']) as $menu_name) {
        $menu_id = (int) db_value("SELECT id FROM menus WHERE name = '" . e($menu_name) . "' LIMIT 1");

        if ($menu_id > 0) {
            if (!is_array($memo) || !isset($memo['m' . $menu_id])) {
                pg_tr_extract_menu($menu_id);

                if (is_array($memo)) {
                    $memo['m' . $menu_id] = true;
                }
            }

            $result['menus']++;
            $ref_rows[] = array('string_id' => 0, 'node_id' => 'menu', 'field' => (string) $menu_id, 'position' => 0);
        }
    }

    pg_tr_uses_rewrite('page_ref', $page_id, $ref_rows);

    $result['ok'] = true;

    return $result;
}

/**
 * Extracts a shared component (or a system widget) from its stored tree.
 *
 * @param int $shared_id
 * @return array('ok' => bool, 'segments' => int, 'records' => int, 'shared' => int[], 'menus' => string[])
 *               records: the custom form whose records the widget includes, 0 for
 *               none; shared: the shared components this one places; menus:
 *               the menus it draws (pg_tr_shared_menu_names())
 */
function pg_tr_extract_shared($shared_id)
{
    $shared_id = (int) $shared_id;
    $result = array('ok' => false, 'segments' => 0, 'records' => 0, 'shared' => array());

    $row = db_item("SELECT tree_json, system_region_config FROM shared_components WHERE id = '$shared_id' LIMIT 1");
    $tree_json = is_array($row) ? $row['tree_json'] : null;
    $tree = ($tree_json !== null && $tree_json !== '') ? json_decode((string) $tree_json, true) : null;

    if (!is_array($tree)) {
        return $result;
    }

    $segments = array();
    $refs = array('shared' => array(), 'menu' => array());
    $position = 0;

    pg_tr_walk_tree($tree, $segments, $refs, $position);

    // A system widget's settings: the messages and labels it prints.
    $segments = array_merge($segments, pg_tr_widget_config_segments($row['system_region_config'], $position));

    pg_tr_store_segments('shared', $shared_id, $segments);

    // A form list or form item view set to include its records in the
    // translation: the form's records are read as well.
    $result['records'] = pg_tr_extract_widget_records($row['system_region_config']);

    $result['ok'] = true;
    $result['segments'] = count($segments);
    $result['shared'] = array_map('intval', array_keys($refs['shared']));
    $result['menus'] = pg_tr_shared_menu_names($tree, $row['system_region_config']);

    return $result;
}

/**
 * The menus a shared component or a system widget draws: the classic menu
 * regions its tree holds (a header's <menu>) and the menu a Menu or Menu
 * Sequence widget names in its settings. A page reaches these menus only
 * through the component, so the page's extraction reads them from here.
 *
 * @param array       $tree         the component's layout tree
 * @param string|null $config_json  system_region_config (null: a plain component)
 * @return string[] menu names, each once, in the order met
 */
function pg_tr_shared_menu_names($tree, $config_json)
{
    $segments = array();
    $refs = array('shared' => array(), 'menu' => array());
    $position = 0;

    pg_tr_walk_tree($tree, $segments, $refs, $position);

    $names = array();

    foreach (array_keys($refs['menu']) as $name) {
        $names[(string) $name] = true;
    }

    $config = ($config_json !== null && $config_json !== '') ? json_decode((string) $config_json, true) : null;

    if (is_array($config)) {
        // A widget's settings sit under "config" in some widgets and at the
        // top in others (pg_tr_widget_config_segments()).
        $settings = (isset($config['config']) && is_array($config['config'])) ? array_merge($config, $config['config']) : $config;
        $kind = isset($settings['regionType']) ? $settings['regionType'] : '';
        $name = (isset($settings['menu_name']) && is_string($settings['menu_name'])) ? trim($settings['menu_name']) : '';

        if (in_array($kind, array('menu_region', 'menu_sequence_region'), true) && ($name !== '')) {
            $names[$name] = true;
        }
    }

    return array_map('strval', array_keys($names));
}

/**
 * Extracts the item names of a menu. One owner per menu; the item id is the
 * node.
 *
 * @param int $menu_id
 * @return int segments
 */
function pg_tr_extract_menu($menu_id)
{
    $menu_id = (int) $menu_id;
    $rows = db_items("SELECT id, name FROM menu_items WHERE menu_id = '$menu_id' ORDER BY parent_id, sort_order");
    $segments = array();
    $position = 0;

    if (is_array($rows)) {
        foreach ($rows as $row) {
            $normalized = pg_tr_normalize((string) $row['name'], 'text');

            if (($normalized === '') || !pg_tr_translatable($normalized)) {
                continue;
            }

            $segments[] = array(
                'hash'     => pg_tr_hash($normalized, 'text'),
                'text'     => $normalized,
                'format'   => 'text',
                'node_id'  => (string) $row['id'],
                'field'    => 'name',
                'position' => $position++,
            );
        }
    }

    pg_tr_store_segments('menu', $menu_id, $segments);

    return count($segments);
}

/**
 * Whether a translatable page shows the menu, itself or through a shared
 * component, as the last reading of the pages left it (pg_tr_extract_page()).
 * The names of any other menu are drawn in no other language, and
 * pg_tr_uses_prune() removes them.
 *
 * @param int $menu_id
 * @return bool
 */
function pg_tr_menu_shown($menu_id)
{
    return (bool) db_value("SELECT 1 FROM translation_uses WHERE owner_type = 'page_ref' AND node_id = 'menu' AND field = '" . (int) $menu_id . "' LIMIT 1");
}

/**
 * The pages that can be translated: pages of a visual design that have a
 * tree, outside the recycle bin.
 *
 * @return array rows (page_id, page_name, page_title, page_home, page_timestamp)
 */
function pg_tr_translatable_pages()
{
    if (!pg_multi_page_design_ready()) {
        return array();
    }

    $rows = db_items("SELECT page.page_id, page.page_name, page.page_title, page.page_home, page.page_timestamp, page.noindex
                      FROM page
                      INNER JOIN style ON page.page_style = style.style_id
                      WHERE COALESCE(NULLIF(page.page_tree_json, ''), style.style_tree_json) IS NOT NULL
                        AND COALESCE(NULLIF(page.page_tree_json, ''), style.style_tree_json) != ''"
                      . pg_designer_not_binned_sql() . "
                      ORDER BY page.page_home DESC, page.page_name");

    return is_array($rows) ? $rows : array();
}

/**
 * Extracts every translatable page, then what the pages draw from the
 * database: the groups of pg_tr_owner_groups() but the cookie window.
 *
 * With a deadline the work is done in turns. It stops after the step that
 * passes the deadline and says where the next turn starts: 'next' out of
 * 'total' steps (the pages, then the groups). A site of many pages took
 * longer than the server's time limit in one request.
 *
 * @param float $deadline microtime(true) to stop after; 0 = no limit
 * @param int   $from     the step to start at
 * @return array('pages' => int, 'segments' => int, 'next' => int, 'total' => int)
 */
function pg_tr_extract_all($deadline = 0, $from = 0)
{
    $pages = pg_tr_translatable_pages();
    // The pictures a page in another language has shown join the whole
    // site with the bound of their own group (pg_tr_picture_owner_bound()).
    $groups = array('catalog', 'services', 'events', 'shipping', 'lists', 'mails', 'forms', 'gallery', 'pictures');
    $total = count($pages) + count($groups);
    $summary = array('pages' => 0, 'segments' => 0, 'next' => $total, 'total' => $total);

    // The components and menus the pages share: once in a turn.
    $memo = array();

    for ($step = max(0, (int) $from); $step < $total; $step++) {
        if ($step < count($pages)) {
            $result = pg_tr_extract_page($pages[$step]['page_id'], $memo);

            if ($result['ok']) {
                $summary['pages']++;
                $summary['segments'] += $result['segments'];
            }
        } else {
            $result = pg_tr_extract_group($groups[$step - count($pages)]);
            $summary['segments'] += $result['segments'];
        }

        if (($deadline > 0) && ($step + 1 < $total) && (microtime(true) >= $deadline)) {
            $summary['next'] = $step + 1;

            return $summary;
        }
    }

    // Every page as it is now has been read: what no page draws any more
    // goes, before the caller counts what is pending.
    pg_tr_uses_prune(array_column($pages, 'page_id'));

    return $summary;
}

/**
 * Lets go of the uses nothing draws any more: those of a page that is not
 * among the translatable pages (deleted, in the recycle bin, no longer of a
 * visual design) - its body, its title and description, its references -
 * those of a shared component or a menu no page references, and those of a
 * calendar event that is over (pg_tr_calendar_events_prune()), of an album or a
 * photo no gallery shows (pg_tr_gallery_prune()) or of a deleted
 * product's pictures and form (pg_tr_product_pictures_prune()). They kept
 * the texts in the site's counts and among the pending texts sent to the
 * engines. The strings and their translations stay, as source texts always
 * do: a page restored from the bin has its texts back, translations and all,
 * with the next extraction. With no translatable page at all nothing is
 * removed, so a failed page query cannot empty the store.
 *
 * @param array $page_ids the translatable pages (pg_tr_translatable_pages())
 * @return int uses removed
 */
function pg_tr_uses_prune($page_ids)
{
    $page_ids = array_values(array_unique(array_filter(array_map('intval', (array) $page_ids))));
    $removed = 0;

    if (!$page_ids) {
        return $removed;
    }

    if (db("DELETE FROM translation_uses
            WHERE owner_type IN ('page', 'page_seo', 'page_ref')
              AND owner_id NOT IN (" . implode(',', $page_ids) . ")")) {
        $removed += (int) mysqli_affected_rows(db::$con);
    }

    $removed += pg_tr_gallery_prune($page_ids);

    // What the remaining pages reference (pg_tr_extract_page()): node_id is
    // the referenced owner's type, field its id.
    foreach (array('shared', 'menu') as $owner_type) {
        $referenced = array();

        foreach ((array) db_items("SELECT DISTINCT field FROM translation_uses WHERE owner_type = 'page_ref' AND node_id = '$owner_type'") as $row) {
            if ((int) $row['field'] > 0) {
                $referenced[] = (int) $row['field'];
            }
        }

        if (db("DELETE FROM translation_uses
                WHERE owner_type = '$owner_type'"
                . ($referenced ? " AND owner_id NOT IN (" . implode(',', $referenced) . ")" : ''))) {
            $removed += (int) mysqli_affected_rows(db::$con);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/translate/calendar_events.php');
    return $removed + pg_tr_product_pictures_prune() + pg_tr_calendar_events_prune($page_ids);
}

/**
 * Extracts one of the groups the Translations screen lists below the pages.
 * The cookie window's group is brought in line with the window's texts
 * (pg_tr_ui_sync()).
 *
 * @param string $group a key of pg_tr_owner_groups()
 * @return array('owners' => int, 'segments' => int)
 */
function pg_tr_extract_group($group)
{
    switch ($group) {
        case 'catalog':
            return pg_tr_extract_catalog();
        case 'services':
            return pg_tr_extract_named_rows('booking_service');
        case 'events':
            require_once(PG_FUNCTIONS_DIR . '/includes/translate/calendar_events.php');
            return pg_tr_extract_calendar_events();
        case 'shipping':
            return pg_tr_extract_named_rows('shipping_method');
        case 'lists':
            return pg_tr_extract_named_rows('contact_group');
        case 'mails':
            return pg_tr_extract_campaign_profiles();
        case 'forms':
            return pg_tr_extract_forms();
        case 'gallery':
            return pg_tr_extract_gallery();
        case 'ui':
            return array('owners' => 0, 'segments' => pg_tr_ui_sync());
        case 'pictures':
            return pg_tr_extract_pictures();
    }

    return array('owners' => 0, 'segments' => 0);
}

/**
 * The Pictures group: the texts of every picture a page in another language
 * has shown (a row in file_translation) read again from its live document.
 * A picture deleted, binned or changed outside the editor since loses its
 * texts and rows (pg_picture_tr_forget()), as the daily sweep would. A
 * picture no page showed is not read.
 *
 * @return array('owners' => int, 'segments' => int)
 */
function pg_tr_extract_pictures()
{
    $summary = array('owners' => 0, 'segments' => 0);

    pg_picture_load();

    if (!pg_picture_tr_ready() || !pg_picture_tr_store_ready()) {
        return $summary;
    }

    $files = db_items("SELECT f.id, f.name, f.folder
                       FROM files f
                       INNER JOIN (SELECT DISTINCT file_id FROM file_translation) ft ON ft.file_id = f.id");
    $found = array();

    foreach (is_array($files) ? $files : array() as $file) {
        $file_id = (int) $file['id'];
        $found[$file_id] = true;
        $binned = pg_folder_binned((int) $file['folder']);
        $live = !$binned && pg_picture_tr_live($file_id, $file['name']);

        $reason = pg_picture_tr_prune_reason(true, $binned, $live);

        // A binned picture keeps its texts for a restore.
        if ($reason !== '') {
            pg_picture_tr_forget($file_id, $reason === 'binned');
            continue;
        }

        $words = pg_picture_tr_row_words(pg_file_versions_newest($file_id));
        pg_picture_tr_uses_write($file_id, $words);
        $summary['owners']++;
        $summary['segments'] += count($words);
    }

    // A row whose source is gone from files altogether.
    foreach ((array) db_items("SELECT DISTINCT file_id FROM file_translation") as $row) {
        if (!isset($found[(int) $row['file_id']])) {
            pg_picture_tr_forget((int) $row['file_id']);
        }
    }

    return $summary;
}
