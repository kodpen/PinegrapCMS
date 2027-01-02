<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: where a system widget's blocks come from.
//
// Loaded by functions.php through require_once, never on its own.
//
// One rule: a part the designer placed always wins, and a renderer adds its
// own copy of a block only when the saved tree places none of its tokens
// (pg_sw_placed()).
//
// Default parts: a token that used to stand for a block of markup the
// renderer built (the order view's timeline and status badge) is drawn by a
// part made of real design elements, a list and elements with conditions,
// which the designer can select and change. A saved tree still binding the
// old token is given the part where the widget's tree is read for a render
// (_expand_system_widgets()); the editor gives it the same part when the
// widget loads (_sdDefaultParts() in style_designer.js), and the next save
// stores it.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Whether the widget tree $tree (decoded, or its JSON) places any of
// $tokens: as a binding, a literal ^^token^^ or an attribute {{token}}. A
// value condition names a token without placing it, so conditions are
// taken out first (pg_sw_cond_tree_json()). A token is matched whole:
// '__returns' is not placed by '__returns_list'.
function pg_sw_placed($tree, $tokens)
{
    $json = pg_sw_cond_tree_json($tree);
    foreach ((array)$tokens as $token) {
        $token = (string)$token;
        if ($token === '' || strpos($json, $token) === false) continue;
        if (preg_match('/(?<![A-Za-z0-9_])' . preg_quote($token, '/') . '(?![A-Za-z0-9_])/', $json)) return true;
    }
    return false;
}

// The tokens drawn by a default part, by widget kind: pairs of the token
// and the function that builds the part's nodes from the widget's settings.
// Old names, so no renderer fills them and the editor offers none (pairs,
// not keys, so tools/check_bindings.php does not read them as filled).
function pg_sw_default_part_tokens()
{
    return array(
        'order_view' => array(
            array('__timeline', 'pg_sw_part_order_timeline'),
            array('__order_status_badge', 'pg_sw_part_order_status_badge'),
            array('__item_form_data_html', 'pg_sw_part_order_item_form'),
            array('__item_gift_card_html', 'pg_sw_part_order_item_gift_card'),
            array('__returns', 'pg_sw_part_order_returns_list'),
            array('__cancel_form', 'pg_sw_part_order_cancel_form'),
            array('__return_form', 'pg_sw_part_order_return_form'),
            array('__return_actions_html', 'pg_sw_part_order_return_moves'),
        ),
        'comments' => array(
            array('__comment_stars_html', 'pg_sw_part_comment_stars'),
        ),
        'shopping_cart' => array(
            array('__item_form_data_html', 'pg_sw_part_cart_item_form'),
            array('__item_gift_card_html', 'pg_sw_part_cart_item_gift_card'),
            array('__item_recurring_schedule_html', 'pg_sw_part_cart_item_schedule'),
        ),
        // A section binding and a content type are read as the tokens
        // 'section:<name>' and 'content:<type>' (pg_sw_part_token_of()).
        'catalog_listing' => array(
            array('__breadcrumb_html', 'pg_sw_part_catalog_breadcrumb_listing'),
            array('__breadcrumb_inner_html', 'pg_sw_part_catalog_crumbs'),
            array('section:breadcrumb', 'pg_sw_part_catalog_crumbs'),
            array('content:breadcrumb', 'pg_sw_part_catalog_breadcrumb_listing'),
            array('__filter_chips', 'pg_sw_part_catalog_filter_chips'),
            array('__filter_chips_inner_html', 'pg_sw_part_catalog_filter_chips_inner'),
            array('section:filter_chips', 'pg_sw_part_catalog_filter_chips_inner'),
            array('__active_filters_html', 'pg_sw_part_catalog_active_filters'),
            array('__active_filters_inner_html', 'pg_sw_part_catalog_active_filters'),
            array('section:active_filters', 'pg_sw_part_catalog_active_filters'),
        ),
        'catalog_item_view' => array(
            array('__breadcrumb_html', 'pg_sw_part_catalog_breadcrumb_item'),
            array('__breadcrumb_inner_html', 'pg_sw_part_catalog_crumbs'),
            array('section:breadcrumb', 'pg_sw_part_catalog_crumbs'),
            array('content:breadcrumb', 'pg_sw_part_catalog_breadcrumb_item'),
            array('__cross_sell_html', 'pg_sw_part_catalog_cross_sell'),
        ),
    );
}

// The blocks a renderer put before a widget's main loop whose layout
// placed none of their tokens, now default parts added just before the
// main loop once, by widget kind: pairs of the tokens that place the block
// and the function that builds it from the widget's settings.
function pg_sw_default_lead_parts()
{
    return array(
        'catalog_listing' => array(
            array(array('__breadcrumb_html', '__breadcrumb_inner_html', 'catalog.crumbs'), 'pg_sw_part_catalog_breadcrumb_listing'),
        ),
    );
}

// Puts $nodes just before the main loop under $node (pg_sw_main_loop_ref()).
// Returns whether there was a main loop to put them before.
function pg_sw_insert_before_main_loop(&$node, $nodes)
{
    if (!is_array($node) || pg_sw_list_is_sourced($node) || !isset($node['children']) || !is_array($node['children'])) return false;
    foreach ($node['children'] as $i => $child) {
        if (is_array($child) && isset($child['type']) && $child['type'] === 'loop_area' && !pg_sw_list_is_sourced($child)) {
            array_splice($node['children'], $i, 0, $nodes);
            return true;
        }
        if (pg_sw_insert_before_main_loop($node['children'][$i], $nodes)) return true;
    }
    return false;
}

// The blocks a renderer added after a widget whose layout placed none of
// their tokens, now default parts added to the end of the tree once, by
// widget kind: pairs of the tokens that place the block and the function
// that builds it from the widget's settings and tree. In the order the
// renderer added them.
function pg_sw_default_tail_parts()
{
    return array(
        'order_view' => array(
            array(array('__return_form', '__returns', 'order.returns', 'order.return_deliveries'), 'pg_sw_part_order_returns'),
            array(array('order.withdrawals'), 'pg_sw_part_order_withdrawals'),
            array(array('__withdrawal_online_url'), 'pg_sw_part_order_withdrawal'),
            array(array('__legal_preinfo_url', '__legal_contract_url', '__legal_kvkk_url'), 'pg_sw_part_order_legal_documents'),
            array(array('__legal_kvkk_url'), 'pg_sw_part_order_legal_kvkk'),
        ),
    );
}

// The blocks a renderer added after each row of a widget's main loop whose
// row placed none of their tokens, now default parts added to the end of
// the main loop once, by widget kind: pairs of the tokens that place the
// block (the old token, the list the part draws) and the function that
// builds it, then 'tree' when the block is placed by its tokens anywhere in
// the tree (one block a page, added to the end of the tree when there is no
// main loop). In the order the renderer added them.
function pg_sw_default_loop_tail_parts()
{
    return array(
        'order_view' => array(
            array(array('__item_form_data_html', 'order.item_forms'), 'pg_sw_part_order_item_form'),
            array(array('__item_gift_card_html', 'order.item_gift_cards'), 'pg_sw_part_order_item_gift_card'),
        ),
        'shopping_cart' => array(
            array(array('__item_form_data_html', 'cart.item_forms'), 'pg_sw_part_cart_item_form'),
            array(array('__item_gift_card_html', 'cart.item_gift_cards'), 'pg_sw_part_cart_item_gift_card'),
            array(array('__item_recurring_schedule_html', 'cart.item_schedule'), 'pg_sw_part_cart_item_schedule'),
        ),
        'catalog_item_view' => array(
            array(array('__cross_sell_html', 'product.related'), 'pg_sw_part_catalog_cross_sell', 'tree'),
        ),
    );
}

// The main loop of the widget tree $node (its first loop_area without a
// source, lists not searched), by reference; null for none.
function &pg_sw_main_loop_ref(&$node)
{
    $none = null;
    if (!is_array($node) || pg_sw_list_is_sourced($node)) return $none;
    if (isset($node['type']) && $node['type'] === 'loop_area') return $node;
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $i => $child) {
            $found = &pg_sw_main_loop_ref($node['children'][$i]);
            if ($found !== null) return $found;
            unset($found);
        }
    }
    return $none;
}

// Adds to the end of $tree's main loop each row block of $kind its row
// does not place (pg_sw_default_loop_tail_parts()), in a row of its own
// where the loop repeats table rows. Returns whether anything changed.
function pg_sw_default_loop_tails(&$tree, $kind, $cfg)
{
    $all = pg_sw_default_loop_tail_parts();
    if (!isset($all[$kind])) return false;
    // Each tree is read without its conditions once, not once a block; the
    // whole tree only when a block is placed anywhere in it.
    $placed = '';
    foreach ($all[$kind] as $pair) {
        if (!empty($pair[2])) { $placed = pg_sw_cond_tree_json($tree); break; }
    }
    $loop = &pg_sw_main_loop_ref($tree);
    $row = pg_sw_cond_tree_json(array('type' => 'root', 'children' => ($loop !== null && isset($loop['children']) && is_array($loop['children'])) ? $loop['children'] : array()));
    $added = false;
    foreach ($all[$kind] as $pair) {
        $whole = !empty($pair[2]);
        if (pg_sw_placed($whole ? $placed : $row, $pair[0])) continue;
        if ($loop !== null) {
            $loop['children'] = array_merge(isset($loop['children']) && is_array($loop['children']) ? $loop['children'] : array(), call_user_func($pair[1], $cfg));
        } elseif ($whole) {
            $tree['children'] = array_merge(isset($tree['children']) && is_array($tree['children']) ? $tree['children'] : array(), call_user_func($pair[1], $cfg));
        } else {
            continue;
        }
        $added = true;
    }
    if ($loop !== null) $added = pg_sw_loop_blocks_in_rows($loop, array_column($all[$kind], 0)) || $added;
    return $added;
}

// Puts each row block of $placing (lists of the tokens that place one) that
// stands beside the table rows of the main loop $loop into a row of its own:
// one cell over all columns, dropped when the block came out empty. A browser
// and a mail client move a div out of a tbody, above the table. A part drawn
// elsewhere on the page keeps its fences and its shape
// (pg_sw_away_inject()). Returns whether anything changed.
function pg_sw_loop_blocks_in_rows(&$loop, $placing)
{
    $children = (isset($loop['children']) && is_array($loop['children'])) ? array_values($loop['children']) : array();
    $columns = 0;
    foreach ($children as $child) {
        if (!pg_sw_draws_table_row($child, false)) continue;
        $n = 0;
        foreach (isset($child['children']) && is_array($child['children']) ? $child['children'] : array() as $cell) {
            $span = 1;
            foreach (isset($cell['props']['_attrs']) && is_array($cell['props']['_attrs']) ? $cell['props']['_attrs'] : array() as $a) {
                if (isset($a['name'], $a['value']) && strtolower((string)$a['name']) === 'colspan') $span = max(1, (int)$a['value']);
            }
            $n += $span;
        }
        $columns = max($columns, $n, 1);
    }
    if ($columns === 0) return false;
    $changed = false;
    foreach ($children as $i => $child) {
        $type = isset($child['type']) ? $child['type'] : '';
        if (($type !== 'semantic' && $type !== 'loop_area') || pg_sw_draws_table_row($child, true)) continue;
        if ($i > 0 && isset($children[$i - 1]['props']['html']) && strpos((string)$children[$i - 1]['props']['html'], '<!--pg-wpart-s:') === 0) continue;
        if (!pg_sw_placed($child, call_user_func_array('array_merge', $placing))) continue;
        // The block's conditions go to the row, so a record without the block
        // draws no empty row.
        $when = array();
        foreach (pg_sw_cond_names() as $name) {
            foreach (array('_bindings', '_bindParams') as $kept) {
                if (!isset($child['props'][$kept][$name])) continue;
                $when[$kept][$name] = $child['props'][$kept][$name];
                unset($child['props'][$kept][$name]);
            }
        }
        $children[$i] = pg_sw_part_el('tr', 'pg-hide-if-empty', 'Row', $when, array(
            pg_sw_part_el('td', '', 'Cell', $columns > 1 ? array('_attrs' => array(array('name' => 'colspan', 'value' => (string)$columns))) : array(), array($child)),
        ));
        $changed = true;
    }
    if ($changed) $loop['children'] = $children;
    return $changed;
}

// Whether $node is a table row; with $lists also a list that repeats one.
function pg_sw_draws_table_row($node, $lists)
{
    if (!is_array($node) || !isset($node['type'])) return false;
    if ($node['type'] === 'semantic') return isset($node['props']['tag']) && strtolower((string)$node['props']['tag']) === 'tr';
    if (!$lists || $node['type'] !== 'loop_area') return false;
    foreach (isset($node['children']) && is_array($node['children']) ? $node['children'] : array() as $child) {
        if (pg_sw_draws_table_row($child, true)) return true;
    }
    return false;
}

// $tree_json with every node that draws an old token of $kind given its
// default part, each block the layout does not place added at its end
// (pg_sw_default_tail_parts()), and in an e-mail the parts' look written
// inline. JSON that needs none of it comes back as it is.
function pg_sw_default_parts_apply($tree_json, $kind, $cfg = array(), $email = false)
{
    $tree_json = (string)$tree_json;
    $all   = pg_sw_default_part_tokens();
    $parts = array();
    foreach (isset($all[$kind]) ? $all[$kind] : array() as $pair) $parts[$pair[0]] = $pair[1];
    $found = false;
    foreach ($parts as $token => $builder) {
        $colon = strpos($token, ':');
        if (strpos($tree_json, ($colon === false) ? $token : '"' . substr($token, $colon + 1) . '"') !== false) { $found = true; break; }
    }
    // The tree read without its conditions once for every check below: a
    // check of its own decoded and encoded the whole tree again, on every
    // render of the widget.
    $tails = pg_sw_default_tail_parts();
    // A widget built from a classic shop page draws what that page drew.
    $own = !is_array($cfg) || empty($cfg['classic_page']);
    $loop_tails = $own ? pg_sw_default_loop_tail_parts() : array();
    $leads = $own ? pg_sw_default_lead_parts() : array();
    $plain = (isset($tails[$kind]) || isset($loop_tails[$kind]) || isset($leads[$kind])) ? pg_sw_cond_tree_json($tree_json) : '';
    $due = array();
    foreach (isset($tails[$kind]) ? $tails[$kind] : array() as $pair) {
        if (!pg_sw_placed($plain, $pair[0])) $due[] = $pair[1];
    }
    // A row block is due unless the whole tree places it (then the row
    // itself is read below). A layout with table rows is read too: one saved
    // before may hold a block beside them (pg_sw_loop_blocks_in_rows()).
    $loop_due = isset($loop_tails[$kind]) && stripos($tree_json, '"tag":"tr"') !== false;
    foreach (isset($loop_tails[$kind]) ? $loop_tails[$kind] : array() as $pair) {
        if (!pg_sw_placed($plain, $pair[0])) { $loop_due = true; break; }
    }
    // A lead block is read again once the parts are given: a section
    // binding or a content type places it only as its part.
    $lead_due = false;
    foreach (isset($leads[$kind]) ? $leads[$kind] : array() as $pair) {
        if (!pg_sw_placed($plain, $pair[0])) { $lead_due = true; break; }
    }
    $mail = $email && (strpos($tree_json, 'pg-ov-timeline') !== false || strpos($tree_json, 'pg-comment-stars') !== false);
    if (!$found && !$due && !$loop_due && !$lead_due && !$mail) return $tree_json;

    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return $tree_json;
    $cfg = is_array($cfg) ? $cfg : array();
    // The parts these two kinds name in the lists above that stand in a file
    // of their own.
    if ($kind === 'order_view' || $kind === 'shopping_cart') pg_widget_load('part_forms');
    $changed = $found ? pg_sw_default_parts_tree($tree, $parts, $cfg) : false;
    if ($own && !pg_sw_tree_is_placeholder($tree)) {
        $changed = pg_sw_default_loop_tails($tree, $kind, $cfg) || $changed;
    }
    if ($lead_due && !pg_sw_tree_is_placeholder($tree)) {
        foreach ($leads[$kind] as $pair) {
            if (pg_sw_placed($tree, $pair[0])) continue;
            $changed = pg_sw_insert_before_main_loop($tree, call_user_func($pair[1], $cfg)) || $changed;
        }
    }
    if ($due && !pg_sw_tree_is_placeholder($tree)) {
        $placed = $tree;
        if (!isset($tree['children']) || !is_array($tree['children'])) $tree['children'] = array();
        foreach ($due as $builder) {
            $tree['children'] = array_merge($tree['children'], call_user_func($builder, $cfg, $placed));
        }
        $changed = true;
    }
    if ($email) {
        $changed = pg_sw_parts_mail_styles($tree) || $changed;
        $changed = pg_sw_parts_mail_stars($tree) || $changed;
    }
    if (!$changed) return $tree_json;
    $out = json_encode($tree, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return ($out === false) ? $tree_json : $out;
}

// The place of the stored label "breadcrumb" among $node's attributes, when
// $node is a nav around a catalog path; -1 for any other element and for a
// nav whose label the designer wrote. The path is the crumbs list, or an old
// placement not turned into it yet (a section binding, the inner token).
function pg_sw_breadcrumb_label_at($node)
{
    $props = (is_array($node) && isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    if (!isset($props['tag']) || $props['tag'] !== 'nav' || !isset($props['_attrs']) || !is_array($props['_attrs'])) return -1;
    foreach ($props['_attrs'] as $i => $a) {
        if (!is_array($a) || !isset($a['name'], $a['value']) || $a['value'] !== 'breadcrumb' || strtolower((string)$a['name']) !== 'aria-label') continue;
        if (isset($props['_bindings']['section']) && $props['_bindings']['section'] === 'breadcrumb') return $i;
        return pg_sw_placed($node, array('catalog.crumbs', '__breadcrumb_inner_html')) ? $i : -1;
    }
    return -1;
}

// $tree_json with the label of each catalog path said in the page's
// language. The attribute is named in the node's _softwareAttrs: words of
// the software, which the translation neither looks up nor counts
// (pg_tr_node_fields()). So are the words a converted classic page printed
// with lang() (converted_words.php). JSON with neither comes back as it is.
function pg_sw_say_labels($tree_json)
{
    $tree_json = (string)$tree_json;
    $words = strpos($tree_json, '"_words"') !== false;
    if (!$words && strpos($tree_json, '"breadcrumb"') === false) return $tree_json;
    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return $tree_json;
    $changed = pg_sw_say_labels_tree($tree);
    if ($words) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/converted_words.php');
        $changed = pg_cw_say($tree) || $changed;
    }
    if (!$changed) return $tree_json;
    $out = json_encode($tree, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return ($out === false) ? $tree_json : $out;
}

// pg_sw_say_labels() for $node and all under it. Returns whether anything
// changed.
function pg_sw_say_labels_tree(&$node)
{
    if (!is_array($node)) return false;
    $changed = false;
    $at = pg_sw_breadcrumb_label_at($node);
    if ($at !== -1) {
        $node['props']['_attrs'][$at]['value'] = lang('Breadcrumb');
        $node['props']['_softwareAttrs'] = array('aria-label');
        $changed = true;
    }
    if (isset($node['children']) && is_array($node['children'])) {
        foreach (array_keys($node['children']) as $i) {
            $changed = pg_sw_say_labels_tree($node['children'][$i]) || $changed;
        }
    }
    return $changed;
}

// Whether $tree is the placeholder a design template leaves for the editor
// to fill with the kind's starter layout (_swIsTemplatePlaceholder()): a
// root holding one empty loop area. It draws nothing, and gets no part.
function pg_sw_tree_is_placeholder($tree)
{
    if (!is_array($tree) || !isset($tree['type']) || $tree['type'] !== 'root' || !empty($tree['props'])) return false;
    if (!isset($tree['children']) || !is_array($tree['children']) || count($tree['children']) !== 1) return false;
    $la = $tree['children'][0];
    return is_array($la) && isset($la['type']) && $la['type'] === 'loop_area' && empty($la['children']) && empty($la['props']);
}

// Gives every node under $node that draws a token of $parts its part.
// Returns whether anything changed.
function pg_sw_default_parts_tree(&$node, $parts, $cfg)
{
    if (!is_array($node)) return false;
    $token = pg_sw_part_token_of($node, array_keys($parts));
    if (strncmp($token, 'content:', 8) === 0) {
        // The content node stood for the whole block: the part takes its
        // place.
        $built = call_user_func($parts[$token], $cfg);
        $node = $built[0];
        return true;
    }
    if (strncmp($token, 'section:', 8) === 0) {
        // The bound element keeps its tag, classes and attributes; the
        // part replaces what it held, as the section's markup did.
        unset($node['props']['_bindings']['section']);
        if (!$node['props']['_bindings']) unset($node['props']['_bindings']);
        $node['children'] = call_user_func($parts[$token], $cfg);
        return true;
    }
    if ($token !== '') {
        $host = pg_sw_part_host($node);
        $host['children'] = array_merge(
            call_user_func($parts[$token], $cfg),
            (isset($host['children']) && is_array($host['children'])) ? $host['children'] : array()
        );
        $node = $host;
        return true;
    }
    $changed = false;
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $i => $child) {
            if (pg_sw_default_parts_tree($child, $parts, $cfg)) {
                $node['children'][$i] = $child;
                $changed = true;
            }
        }
    }
    return $changed;
}

// The token of $tokens that $node draws: its text binding, or a text that is
// the token alone (^^token^^, as older layouts wrote it); its section
// binding as 'section:<name>', a content node as 'content:<type>'. '' for
// none.
function pg_sw_part_token_of($node, $tokens)
{
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    if (isset($props['_bindings']['section']) && is_string($props['_bindings']['section'])
        && in_array('section:' . $props['_bindings']['section'], $tokens, true)) {
        return 'section:' . $props['_bindings']['section'];
    }
    if (isset($node['type'], $props['contentType']) && $node['type'] === 'content' && is_string($props['contentType'])
        && in_array('content:' . $props['contentType'], $tokens, true)) {
        return 'content:' . $props['contentType'];
    }
    if (isset($props['_bindings']['text']) && in_array($props['_bindings']['text'], $tokens, true)) {
        return $props['_bindings']['text'];
    }
    // A custom HTML node holding the token alone counts as its text.
    $text = (isset($props['contentType']) && $props['contentType'] === 'custom_html' && isset($props['html'])) ? $props['html']
          : (isset($props['text']) ? $props['text'] : null);
    if (is_string($text)
        && preg_match('/^\s*\^\^([A-Za-z0-9_]+)\^\^\s*$/', $text, $m)
        && in_array($m[1], $tokens, true)) {
        return $m[1];
    }
    return '';
}

// $node as an element that holds a part: its text and text binding go, a
// content node (a paragraph, a heading, a span) becomes the element it
// drew, its classes, attributes, name and other bindings kept.
function pg_sw_part_host($node)
{
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    unset($props['text']);
    foreach (array('_bindings', '_bindParams', '_bindFormats') as $key) {
        if (!isset($props[$key]) || !is_array($props[$key])) continue;
        unset($props[$key]['text']);
        if (!$props[$key]) unset($props[$key]);
    }
    $type = isset($node['type']) ? $node['type'] : '';
    if ($type === 'content') {
        $ct  = isset($props['contentType']) ? $props['contentType'] : '';
        $tag = 'div';
        if ($ct === 'paragraph') $tag = 'p';
        elseif ($ct === 'span' || $ct === 'text') $tag = 'span';
        elseif ($ct === 'heading') $tag = (isset($props['tag']) && preg_match('/^h[1-6]$/i', (string)$props['tag'])) ? strtolower($props['tag']) : 'h2';
        // The classes _render_content_html() writes for these two props.
        $cls = array();
        if (!empty($props['lead']) && $ct === 'paragraph') $cls[] = 'lead';
        if (!empty($props['align'])) $cls[] = 'text-' . $props['align'];
        if (isset($props['cssClass']) && (string)$props['cssClass'] !== '') $cls[] = (string)$props['cssClass'];
        unset($props['contentType'], $props['lead'], $props['align'], $props['html']);
        $props['tag'] = $tag;
        $props['cssClass'] = implode(' ', $cls);
        $type = 'semantic';
    } elseif ($type !== 'semantic') {
        // Any other node moves into a <div> that takes its place.
        $node['props'] = $props;
        return array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array($node));
    }
    $node['type']  = $type;
    $node['props'] = $props;
    if (!isset($node['children']) || !is_array($node['children'])) $node['children'] = array();
    return $node;
}

// The order timeline: one item per step of the order (the order.steps
// list), its icon and colour chosen by the step's kind, an estimated date
// greyed, the label, a cancellation's reason after a dash, the date. The
// look is in pg_carousel_layout.css (.pg-ov-timeline).
function pg_sw_part_order_timeline($cfg = array())
{
    $icon = function ($colour, $bi, $props = array()) {
        return pg_sw_part_el('span', 'pg-ov-timeline-icon bg-' . $colour, 'Icon', $props, array(
            pg_sw_part_el('i', 'bi ' . $bi, 'Icon'),
        ));
    };
    $kind = function ($kind, $children) {
        return pg_sw_part_el('span', '', 'Step: ' . $kind, pg_sw_part_when('__step_kind', 'eq', $kind), $children);
    };
    $dated = function ($colour, $bi) use ($icon) {
        return array(
            $icon($colour, $bi, pg_sw_part_when('__step_is_estimate', 'empty')),
            $icon('secondary', $bi, pg_sw_part_when('__step_is_estimate', 'not_empty')),
        );
    };
    $text = function ($tag, $class, $name, $token, $sample) {
        return pg_sw_part_el($tag, $class, $name, array('text' => $sample, '_bindings' => array('text' => $token)));
    };
    return array(
        pg_sw_part_el('ul', 'pg-ov-timeline', 'Order timeline', array(), array(
            array('type' => 'loop_area', 'props' => array('source' => 'order.steps'), 'children' => array(
                pg_sw_part_el('li', 'pg-ov-timeline-item', 'Step', array(), array(
                    $kind('created',   array($icon('primary', 'bi-receipt'))),
                    $kind('paid',      array($icon('success', 'bi-credit-card'))),
                    $kind('shipped',   $dated('info', 'bi-truck')),
                    $kind('delivered', $dated('success', 'bi-box-seam')),
                    $kind('cancelled', array($icon('danger', 'bi-x-circle'))),
                    pg_sw_part_el('div', 'pg-ov-timeline-label', 'Step', array(), array(
                        $text('span', '', 'Step', '__step_label', 'Order Created'),
                        pg_sw_part_el('span', '', 'Dash', array_merge(array('text' => ' — '), pg_sw_part_when('__step_note', 'not_empty'))),
                        $text('span', '', 'Note (the reason of a cancellation)', '__step_note', ''),
                    )),
                    $text('div', 'pg-ov-timeline-ts', 'Date', '__step_date', '20.10.2026 10:00'),
                )),
            )),
        )),
    );
}

// The stages of an order's status badge, in the order the part lists them
// (_pg_order_status_stage()).
function pg_sw_order_status_stages()
{
    return array('complete', 'pending', 'shipped', 'cancelled', 'refunded', 'default');
}

// The order's status badge: one badge per stage of the status, drawn when
// the order is at that stage, with the classes the widget's settings gave
// that stage (_pg_order_status_badge_class()). The text is the status as
// the order view shows it.
function pg_sw_part_order_status_badge($cfg = array())
{
    $out = array();
    foreach (pg_sw_order_status_stages() as $stage) {
        $out[] = pg_sw_part_el('span', _pg_order_status_badge_class($stage, $cfg), 'Status: ' . $stage, array_merge(
            array('text' => 'Completed', '_bindings' => array('text' => '__order_status_text', 'show_if' => '__order_status_stage')),
            array('_bindParams' => array('show_if' => array('op' => 'eq', 'value' => $stage)))
        ));
    }
    return $out;
}

// The props of an element showing $token, $sample on the canvas, drawn
// only when $token passes $op when one is given.
function pg_sw_part_value($token, $sample, $op = '')
{
    $props = array('text' => $sample, '_bindings' => array('text' => $token));
    if ($op !== '') {
        $props['_bindings']['show_if'] = $token;
        $props['_bindParams'] = array('show_if' => array('op' => $op));
    }
    return $props;
}

// The heading of an item's form or gift card: its name, and its number
// among the item's when there is more than one.
function pg_sw_part_order_item_legend($props, $name, $number, $count)
{
    return pg_sw_part_el('legend', 'float-none w-auto px-2 fs-6 fw-semibold', 'Heading', $props, array(
        pg_sw_part_el('span', '', 'Name', $name),
        pg_sw_part_el('span', '', 'Number', array_merge(array('text' => ' (^^' . $number . '^^ / ^^' . $count . '^^)'), pg_sw_part_when($count, 'gt', '1'))),
    ));
}

// One label above its value, as the order view prints a form's answers:
// the value element takes $props and $children.
function pg_sw_part_order_item_line($label, $props, $children = array())
{
    return pg_sw_part_el('div', 'mb-2', $label, array(), array(
        pg_sw_part_el('div', 'form-label mb-0 fw-semibold', 'Label', array('text' => $label)),
        pg_sw_part_el('div', 'pg-ov-form-value', $label, $props, $children),
    ));
}

// The answers an item's buyer gave in the product's order form, printed: a
// box per form (order.item_forms; one per unit for 'One Form per
// Quantity'), its heading, then each field's label above its answer
// (order.item_form_fields); an information field shows its label and text.
// The box carries the item's id for page scripts (data-pg-ov-item-form).
function pg_sw_part_order_item_form($cfg = array())
{
    return array(pg_sw_part_el('div', 'pg-ov-item-form mt-2', 'Product Form Answers', array_merge(
        array('_attrs' => array(array('name' => 'data-pg-ov-item-form', 'value' => '{{__item_id}}'))),
        pg_sw_part_when('__item_has_form_data', 'not_empty')
    ), array(
        array('type' => 'loop_area', 'props' => array('source' => 'order.item_forms'), 'children' => array(
            pg_sw_part_el('fieldset', 'pg-ov-item-form-block border rounded p-3 mt-2', 'Form', array(), array(
                pg_sw_part_order_item_legend(pg_sw_part_when('__form_has_legend', 'not_empty'),
                    pg_sw_part_value('__form_name', 'Order Form'), '__form_number', '__form_count'),
                array('type' => 'loop_area', 'props' => array('source' => 'order.item_form_fields'), 'children' => array(
                    pg_sw_part_el('div', 'mb-2', 'Field', pg_sw_part_when('__field_is_info', 'empty'), array(
                        pg_sw_part_el('div', 'form-label mb-0 fw-semibold', 'Label', pg_sw_part_value('__field_label', 'Label')),
                        pg_sw_part_el('div', 'pg-ov-form-value', 'Answer', pg_sw_part_value('__field_value_html', 'Answer')),
                    )),
                    pg_sw_part_el('div', 'mb-2 small', 'Information', pg_sw_part_when('__field_is_info', 'not_empty'), array(
                        pg_sw_part_el('div', 'fw-semibold', 'Label', pg_sw_part_value('__field_label', 'Label', 'not_empty')),
                        pg_sw_part_el('div', 'text-muted', 'Information', pg_sw_part_value('__field_info_html', '')),
                    )),
                )),
            )),
        )),
    )));
}

// An item's gift cards, printed: a box per card filled in
// (order.item_gift_cards), its heading, then the amount, the recipient's
// address, the sender's name, the message and the delivery date, each
// label above its value. The box carries the item's id for page scripts
// (data-pg-ov-item-gift-card).
function pg_sw_part_order_item_gift_card($cfg = array())
{
    return array(pg_sw_part_el('div', 'pg-ov-item-gift-card mt-2', 'Gift Card Details', array_merge(
        array('_attrs' => array(array('name' => 'data-pg-ov-item-gift-card', 'value' => '{{__item_id}}'))),
        pg_sw_part_when('__item_has_gift_card', 'not_empty')
    ), array(
        array('type' => 'loop_area', 'props' => array('source' => 'order.item_gift_cards'), 'children' => array(
            pg_sw_part_el('fieldset', 'pg-ov-item-gift-card-block border rounded p-3 mt-2', 'Gift card', array(), array(
                pg_sw_part_order_item_legend(array(), array('text' => lang('Gift card')), '__gift_card_number', '__gift_card_count'),
                pg_sw_part_order_item_line(lang('Amount'), array(), array(
                    pg_sw_part_el('strong', '', 'Amount', pg_sw_part_value('__gift_card_amount', '100,00')),
                )),
                pg_sw_part_order_item_line(lang('Recipient Email'), pg_sw_part_value('__gift_card_email', 'name@example.com')),
                pg_sw_part_order_item_line(lang('Your Name'), pg_sw_part_value('__gift_card_from_name', 'Name')),
                pg_sw_part_order_item_line(lang('Message'), pg_sw_part_value('__gift_card_message_html', 'Message')),
                pg_sw_part_order_item_line(lang('Delivery Date'), pg_sw_part_value('__gift_card_delivery', '20.10.2026')),
            )),
        )),
    )));
}

// The cart's gift card controls: binding value => array(the column the
// cart saves, the list token of its value, its type, whether it is
// required, its maxlength). The recipient's address is required: checkout
// refuses a gift card without it.
function pg_sw_cart_gift_card_control_specs()
{
    return array(
        'gift_card_email'         => array('recipient_email_address', '__gift_card_email', 'email', true, 0),
        'gift_card_from_name'     => array('from_name', '__gift_card_from_name', 'text', false, 100),
        'gift_card_message'       => array('message', '__gift_card_message', 'textarea', false, 500),
        'gift_card_delivery_date' => array('delivery_date', '__gift_card_delivery_date', 'date', false, 0),
    );
}

function pg_sw_cart_gift_card_control_spec($value)
{
    $specs = pg_sw_cart_gift_card_control_specs();
    return (is_string($value) && isset($specs[$value])) ? $specs[$value] : null;
}

// Makes the control $node bound to a gift card field send it: its id and
// name the cart's (order_item_<id>_quantity_number_<n>_gift_card_<column>,
// from the list row's ^^__gift_card_field^^), its value the one the
// visitor gave, its type, required and maxlength the field's, in the cart
// form $form_id. Its other attributes, classes and text stay the design's.
// A node that is no input or text area is left.
function pg_sw_cart_gift_card_control(&$node, $form_id)
{
    $b    = isset($node['props']['_bindings']) && is_array($node['props']['_bindings']) ? $node['props']['_bindings'] : array();
    $spec = pg_sw_cart_gift_card_control_spec(isset($b['value']) ? $b['value'] : '');
    $tag  = isset($node['props']['tag']) ? strtolower((string)$node['props']['tag']) : '';
    if ($spec === null || !isset($node['type']) || $node['type'] !== 'semantic' || ($tag !== 'input' && $tag !== 'textarea')) return;
    $name    = '^^__gift_card_field^^' . $spec[0];
    $managed = array('type' => 1, 'name' => 1, 'value' => 1, 'form' => 1, 'required' => 1, 'maxlength' => 1, 'id' => 1);
    $kept    = array();
    foreach ((isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array() as $a) {
        if (is_array($a) && isset($a['name']) && !isset($managed[strtolower((string)$a['name'])])) $kept[] = $a;
    }
    if ($tag === 'input') {
        $kept[] = array('name' => 'type', 'value' => ($spec[2] === 'textarea') ? 'text' : $spec[2]);
        $kept[] = array('name' => 'value', 'value' => '^^' . $spec[1] . '^^');
    } else {
        $node['props']['text'] = '^^' . $spec[1] . '^^';
        $node['children'] = array();
    }
    $kept[] = array('name' => 'name', 'value' => $name);
    if ($form_id !== '') $kept[] = array('name' => 'form', 'value' => $form_id);
    if ($spec[3]) $kept[] = array('name' => 'required', 'value' => '');
    if ($spec[4] > 0) $kept[] = array('name' => 'maxlength', 'value' => (string)$spec[4]);
    $node['props']['_attrs'] = $kept;
    $node['props']['id']     = $name;
    if ($spec[0] === 'delivery_date') {
        $node['props']['cssClass'] = trim((isset($node['props']['cssClass']) ? (string)$node['props']['cssClass'] : '') . ' ^^__gift_card_delivery_invalid^^');
    }
}

// Puts why the last save refused a card's delivery date right after the
// control among $node's children, in every layout: shown while there is a
// message, and left out where the design places it itself beside the control.
function pg_sw_cart_gift_card_date_error(&$node)
{
    if (empty($node['children']) || !is_array($node['children'])) return;
    $at = null;
    foreach (array_values($node['children']) as $i => $c) {
        $b = (is_array($c) && isset($c['props']['_bindings']) && is_array($c['props']['_bindings'])) ? $c['props']['_bindings'] : array();
        if (isset($b['text']) && $b['text'] === '__gift_card_delivery_error') return;
        if (isset($b['value']) && $b['value'] === 'gift_card_delivery_date') $at = $i;
    }
    if ($at === null) return;
    $node['children'] = array_values($node['children']);
    array_splice($node['children'], $at + 1, 0, array(pg_sw_part_el('div', 'invalid-feedback d-block', 'Message',
        pg_sw_part_value('__gift_card_delivery_error', 'Message', 'not_empty'))));
}

// Gives each label among $node's children that names no control the id of
// the gift card or schedule control beside it, so a click on the words focuses it.
function pg_sw_cart_gift_card_label_for(&$node)
{
    if (empty($node['children']) || !is_array($node['children'])) return;
    $id = '';
    foreach ($node['children'] as $c) {
        $b = (is_array($c) && isset($c['props']['_bindings']) && is_array($c['props']['_bindings'])) ? $c['props']['_bindings'] : array();
        if (isset($b['value']) && (pg_sw_cart_gift_card_control_spec($b['value']) !== null || pg_sw_cart_schedule_control_spec($b['value']) !== null)
            && !empty($c['props']['id'])) {
            $id = (string)$c['props']['id'];
            break;
        }
    }
    if ($id === '') return;
    foreach ($node['children'] as &$c) {
        if (!is_array($c) || !isset($c['props']['tag']) || strtolower((string)$c['props']['tag']) !== 'label') continue;
        $attrs = (isset($c['props']['_attrs']) && is_array($c['props']['_attrs'])) ? $c['props']['_attrs'] : array();
        foreach ($attrs as $a) {
            if (is_array($a) && isset($a['name']) && strtolower((string)$a['name']) === 'for') continue 2;
        }
        $attrs[] = array('name' => 'for', 'value' => $id);
        $c['props']['_attrs'] = $attrs;
    }
    unset($c);
}

// Whether a node under $node is bound to the gift card control $value.
function pg_sw_cart_gift_card_has_control($node, $value)
{
    if (!is_array($node)) return false;
    if (isset($node['props']['_bindings']['value']) && $node['props']['_bindings']['value'] === $value) return true;
    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $c) {
        if (pg_sw_cart_gift_card_has_control($c, $value)) return true;
    }
    return false;
}

// A card ($loop, the cart.item_gift_cards list) whose required controls
// were deleted gets each back, as the part draws it, at the end of its
// first element (the card's box), else of the list.
function pg_sw_cart_gift_card_restore(&$loop)
{
    foreach (pg_sw_cart_gift_card_control_specs() as $value => $spec) {
        if (!$spec[3] || pg_sw_cart_gift_card_has_control($loop, $value)) continue;
        if (!isset($loop['children']) || !is_array($loop['children'])) $loop['children'] = array();
        $field = pg_sw_part_cart_gift_card_field($value);
        if (isset($loop['children'][0]) && is_array($loop['children'][0]) && isset($loop['children'][0]['type']) && $loop['children'][0]['type'] === 'semantic') {
            if (!isset($loop['children'][0]['children']) || !is_array($loop['children'][0]['children'])) $loop['children'][0]['children'] = array();
            $loop['children'][0]['children'][] = $field;
        } else {
            $loop['children'][] = $field;
        }
    }
}

// One gift card field as the cart drew it: its label (a star when it is
// required), the control bound to $value, a help line for the delivery
// date. The box carries the field's column for page scripts.
function pg_sw_part_cart_gift_card_field($value)
{
    $spec   = pg_sw_cart_gift_card_control_spec($value);
    $labels = array('gift_card_email' => lang('Recipient Email'), 'gift_card_from_name' => lang('From Name'),
                    'gift_card_message' => lang('Message'), 'gift_card_delivery_date' => lang('Delivery Date'));
    $label  = isset($labels[$value]) ? $labels[$value] : '';
    $words  = array(pg_sw_part_el('span', '', 'Text', array('text' => $label)));
    if ($spec[3]) $words[] = pg_sw_part_el('span', 'text-danger', 'Required mark', array('text' => '*'));
    $control = ($spec[2] === 'textarea')
        ? pg_sw_part_el('textarea', 'form-control', $label, array('_bindings' => array('value' => $value), '_attrs' => array(array('name' => 'rows', 'value' => '3'))))
        : pg_sw_part_el('input', 'form-control', $label, array('_bindings' => array('value' => $value)));
    $children = array(pg_sw_part_el('label', 'form-label', 'Label', array(), $words), $control);
    if ($value === 'gift_card_delivery_date') {
        $children[] = pg_sw_part_el('div', 'form-text', 'Help', array('text' => lang('Leave blank to send immediately.')));
    }
    return pg_sw_part_el('div', 'mb-3 pg-cart-gc-field', $label,
        array('_attrs' => array(array('name' => 'data-pg-gc-field', 'value' => $spec[0]))), $children);
}

// The gift cards of a cart line, each a box of controls (the
// cart.item_gift_cards list): its heading "Gift card" and its number when
// the line holds more than one, then recipient e-mail, from name, message
// and delivery date. The box around them carries the line's id and goes
// on a line that is no gift card (pg-hide-if-empty).
function pg_sw_part_cart_item_gift_card($cfg = array())
{
    $fields = array();
    foreach (array_keys(pg_sw_cart_gift_card_control_specs()) as $value) $fields[] = pg_sw_part_cart_gift_card_field($value);
    return array(pg_sw_part_el('div', 'pg-cart-gift-cards pg-hide-if-empty', 'Gift Card Details',
        array('_attrs' => array(array('name' => 'data-pg-cart-gc-item', 'value' => '{{__item_id}}'))), array(
        array('type' => 'loop_area', 'props' => array('source' => 'cart.item_gift_cards'), 'children' => array(
            pg_sw_part_el('fieldset', 'pg-cart-gc-set border rounded p-3 mb-3', 'Gift card',
                array('_attrs' => array(array('name' => 'data-pg-gc-set', 'value' => '{{__gift_card_number}}'))),
                array_merge(array(pg_sw_part_order_item_legend(array(), array('text' => lang('Gift card')), '__gift_card_number', '__gift_card_count')), $fields)),
        )),
    )));
}

// The cart's payment schedule controls: binding value => array(the name
// the cart reads without the item id, the list token of its value, its
// kind). Whether the number of payments is required, its range and whether
// the start date is asked are the gateway's (pg_cart_schedule_rules()).
function pg_sw_cart_schedule_control_specs()
{
    return array(
        'schedule_period'   => array('recurring_payment_period_', '__schedule_period', 'select'),
        'schedule_payments' => array('recurring_number_of_payments_', '__schedule_payments', 'whole'),
        'schedule_start'    => array('recurring_start_date_', '__schedule_start', 'date'),
    );
}

function pg_sw_cart_schedule_control_spec($value)
{
    $specs = pg_sw_cart_schedule_control_specs();
    return (is_string($value) && isset($specs[$value])) ? $specs[$value] : null;
}

// Whether the schedule control $value is required under $rules
// (pg_cart_schedule_rules()): the frequency always, the number of payments
// when the gateway needs one, the start date when it is asked.
function pg_sw_cart_schedule_required($value, $rules)
{
    if ($value === 'schedule_period') return true;
    if ($value === 'schedule_payments') return !empty($rules['payments_required']);
    if ($value === 'schedule_start') return !empty($rules['show_start']);
    return false;
}

// Makes the control $node bound to a schedule field send it: its id and
// name the cart's (recurring_payment_period_<item id> …, from the list
// row's ^^__schedule_item^^), its value (a select: the frequency's choices,
// the row's selected), and the gateway's rules from $rules: required, the
// number's range, the start date's earliest day, in the cart form $form_id.
// A start date the gateway does not ask is disabled, so it never sends. The
// error class follows the design's classes; its other attributes, classes
// and the label's words stay the design's. A node of another tag is left.
function pg_sw_cart_schedule_control(&$node, $form_id, $rules)
{
    $b     = isset($node['props']['_bindings']) && is_array($node['props']['_bindings']) ? $node['props']['_bindings'] : array();
    $value = isset($b['value']) ? $b['value'] : '';
    $spec  = pg_sw_cart_schedule_control_spec($value);
    $tag   = isset($node['props']['tag']) ? strtolower((string)$node['props']['tag']) : '';
    if ($spec === null || !isset($node['type']) || $node['type'] !== 'semantic') return;
    if ($spec[2] === 'select' ? $tag !== 'select' : $tag !== 'input') return;
    $name    = $spec[0] . '^^__schedule_item^^';
    $managed = array('type' => 1, 'name' => 1, 'value' => 1, 'form' => 1, 'required' => 1, 'min' => 1, 'max' => 1,
                     'step' => 1, 'id' => 1, 'disabled' => 1);
    if ($spec[2] === 'whole') $managed += array('inputmode' => 1, 'autocomplete' => 1);
    $kept    = array();
    foreach ((isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array() as $a) {
        if (is_array($a) && isset($a['name']) && !isset($managed[strtolower((string)$a['name'])])) $kept[] = $a;
    }
    if ($spec[2] === 'select') {
        $node['props']['text'] = '^^__schedule_period_options_html^^';
        $node['children'] = array();
    } else {
        // A number box loses a typed comma ("1,5" is sent as 15): the whole
        // number is a text box with the digit keyboard, read on the server.
        $kept[] = array('name' => 'type', 'value' => ($spec[2] === 'whole') ? 'text' : $spec[2]);
        $kept[] = array('name' => 'value', 'value' => '^^' . $spec[1] . '^^');
    }
    $kept[] = array('name' => 'name', 'value' => $name);
    if ($form_id !== '') $kept[] = array('name' => 'form', 'value' => $form_id);
    if ($spec[2] === 'whole') {
        $kept[] = array('name' => 'inputmode', 'value' => 'numeric');
        $kept[] = array('name' => 'autocomplete', 'value' => 'off');
        $kept[] = array('name' => 'min', 'value' => (string)(int)$rules['payments_min']);
        if ((int)$rules['payments_max'] > 0) $kept[] = array('name' => 'max', 'value' => (string)(int)$rules['payments_max']);
    } elseif ($spec[2] === 'date') {
        $kept[] = array('name' => 'min', 'value' => date('Y-m-d'));
        if (empty($rules['show_start'])) $kept[] = array('name' => 'disabled', 'value' => '');
    }
    if (pg_sw_cart_schedule_required($value, $rules)) $kept[] = array('name' => 'required', 'value' => '');
    $node['props']['_attrs']   = $kept;
    $node['props']['id']       = $name;
    $node['props']['cssClass'] = trim((isset($node['props']['cssClass']) ? (string)$node['props']['cssClass'] : '') . ' ^^' . $spec[1] . '_invalid^^');
}

// A schedule ($loop, the cart.item_schedule list) whose controls required
// under $rules were deleted gets each back, as the part draws it, at the
// end of its first element (the schedule's box), else of the list.
function pg_sw_cart_schedule_restore(&$loop, $rules)
{
    foreach (array_keys(pg_sw_cart_schedule_control_specs()) as $value) {
        if (!pg_sw_cart_schedule_required($value, $rules) || pg_sw_cart_gift_card_has_control($loop, $value)) continue;
        if (!isset($loop['children']) || !is_array($loop['children'])) $loop['children'] = array();
        $field = pg_sw_part_cart_schedule_field($value);
        if (isset($loop['children'][0]) && is_array($loop['children'][0]) && isset($loop['children'][0]['type']) && $loop['children'][0]['type'] === 'semantic') {
            if (!isset($loop['children'][0]['children']) || !is_array($loop['children'][0]['children'])) $loop['children'][0]['children'] = array();
            $loop['children'][0]['children'][] = $field;
        } else {
            $loop['children'][] = $field;
        }
    }
}

// One schedule field as the cart drew it: its label (a star when it is
// required: the frequency and the start date always, the number of payments
// when the gateway needs one), the control bound to $value, the accepted
// number of payments below it. The start date's box shows only where the
// gateway asks for one.
function pg_sw_part_cart_schedule_field($value)
{
    $labels = array('schedule_period' => (lang(array('string' => 'Frequency (of payments)', 'if_known' => true)) ?? lang('Frequency')), 'schedule_payments' => lang('Number of Payments'),
                    'schedule_start' => lang('Start Date'));
    $label  = isset($labels[$value]) ? $labels[$value] : '';
    $star   = ($value === 'schedule_payments') ? pg_sw_part_when('__schedule_payments_required', 'not_empty') : array();
    $words  = array(pg_sw_part_el('span', '', 'Text', array('text' => $label)),
                    pg_sw_part_el('span', 'text-danger', 'Required mark', array_merge(array('text' => '*'), $star)));
    $control = ($value === 'schedule_period')
        ? pg_sw_part_el('select', 'form-select', $label, array('_bindings' => array('value' => $value)))
        : pg_sw_part_el('input', 'form-control', $label, array('_bindings' => array('value' => $value)));
    $children = array(pg_sw_part_el('label', 'form-label', 'Label', array(), $words), $control);
    if ($value === 'schedule_payments') {
        $help = pg_sw_part_when('__schedule_payments_help', 'not_empty');
        $help['_bindings']['text'] = '__schedule_payments_help';
        $children[] = pg_sw_part_el('div', 'form-text', 'Help', $help);
    }
    return pg_sw_part_el('div', 'mb-3 pg-cart-recurring-field', $label,
        ($value === 'schedule_start') ? pg_sw_part_when('__schedule_start_shown', 'not_empty') : array(), $children);
}

// The payment schedule of a cart line whose product lets the customer set
// it (the cart.item_schedule list, one row): a box headed "Payment
// Schedule" holding frequency, number of payments and start date. A line
// with a fixed schedule has no row, so nothing is drawn.
function pg_sw_part_cart_item_schedule($cfg = array())
{
    $fields = array();
    foreach (array_keys(pg_sw_cart_schedule_control_specs()) as $value) $fields[] = pg_sw_part_cart_schedule_field($value);
    return array(array('type' => 'loop_area', 'props' => array('source' => 'cart.item_schedule'), 'children' => array(
        pg_sw_part_el('fieldset', 'pg-cart-recurring-set border rounded p-3 mb-3', 'Payment Schedule',
            array('_attrs' => array(array('name' => 'data-pg-recurring-item', 'value' => '{{__schedule_item}}'))),
            array_merge(array(pg_sw_part_el('legend', 'float-none w-auto px-2 fs-6 fw-semibold', 'Heading', array('text' => lang('Payment Schedule')))), $fields)),
    )));
}

// A card added after the order view: the shell the returns and legal
// documents cards had, a card with a small heading, shown by $flag.
function pg_sw_part_order_card($class, $name, $flag, $heading, $body)
{
    return pg_sw_part_el('div', 'container pb-4 ' . $class, $name, array('_bindings' => array('eo_visible_if' => $flag)), array(
        pg_sw_part_el('div', 'card', 'Card', array(), array(
            pg_sw_part_el('div', 'card-header', 'Card header', array(), array(
                pg_sw_part_el('h6', 'mb-0 fw-semibold', 'Heading', array('text' => $heading)),
            )),
            pg_sw_part_el('div', 'card-body', 'Card body', array(), $body),
        )),
    ));
}

// The returns card: the order's return requests (the returns list part)
// and the request forms (the return form part), shown while either has
// something and the setting is on (show_returns_card).
function pg_sw_part_order_returns($cfg = array(), $tree = array())
{
    pg_widget_load('part_forms');
    return array(pg_sw_part_order_card('pg-ov-returns-block', 'Returns', 'show_returns_card', lang('Returns'), array(
        pg_sw_part_el('div', '', 'Return requests', array(), pg_sw_part_order_returns_list($cfg)),
        pg_sw_part_el('div', '', 'Return request form', array(), pg_sw_part_order_return_form($cfg)),
    )));
}

// The classes of a return's status badge (pg_return_badge_class()), by
// status in the order the part lists them. A return whose goods went back is
// a closed one to the customer (pg_return_present()).
function pg_sw_return_badge_classes()
{
    $out = array();
    foreach (array_diff(pg_return_statuses(), array('given_back')) as $status) $out[$status] = pg_return_badge_class($status);
    return $out;
}

// The order's return requests, as pg_returns_list_html() printed them: a
// box per request (order.returns) with its heading, the day it was asked
// and a status badge per status; its products (order.return_lines); the
// reason, the notes; how to send the goods back once approved, the code
// after it; the tracking number, the refund date; then the customer's
// moves (pg_sw_part_order_return_moves()) and the return label's download
// link while one is offered (__return_has_label). Shown when the order has
// returns (has_returns).
function pg_sw_part_order_returns_list($cfg = array())
{
    pg_widget_load('part_forms');
    $detail = function ($label, $token, $sample, $test = '') {
        return pg_sw_part_el('div', 'small mb-1', $label, pg_sw_part_when($test !== '' ? $test : $token, 'not_empty'), array(
            pg_sw_part_el('span', 'text-muted', 'Label', array('text' => $label . ':')),
            pg_sw_part_el('span', '', $label, pg_sw_part_value($token, $sample)),
        ));
    };
    $badges = array();
    foreach (pg_sw_return_badge_classes() as $status => $class) {
        $badges[] = pg_sw_part_el('span', $class, 'Status: ' . $status, array_merge(
            array('text' => 'Return approved', '_bindings' => array('text' => '__return_status_label', 'show_if' => '__return_status')),
            array('_bindParams' => array('show_if' => array('op' => 'eq', 'value' => $status)))
        ));
    }
    return array(pg_sw_part_el('div', 'pg-ov-returns', 'Return requests', array('_bindings' => array('eo_visible_if' => 'has_returns')), array(
        array('type' => 'loop_area', 'props' => array('source' => 'order.returns'), 'children' => array(
            pg_sw_part_el('div', 'pg-ov-return border rounded p-3 mb-3', 'Return request', array(), array(
                pg_sw_part_el('div', 'd-flex flex-wrap justify-content-between align-items-start gap-2 mb-2', 'Heading', array(), array_merge(array(
                    pg_sw_part_el('div', '', 'Heading', array(), array(
                        pg_sw_part_el('div', 'fw-semibold', 'Heading', pg_sw_part_value('__return_title', 'Return request #12')),
                        pg_sw_part_el('div', 'small text-muted', 'Date asked', pg_sw_part_value('__return_asked', 'Asked on 20.10.2026', 'not_empty')),
                    )),
                ), $badges)),
                pg_sw_part_el('ul', 'small mb-2 ps-3', 'Products', pg_sw_part_when('__return_has_lines', 'not_empty'), array(
                    array('type' => 'loop_area', 'props' => array('source' => 'order.return_lines'), 'children' => array(
                        pg_sw_part_el('li', '', 'Product', array('text' => '^^__return_line_name^^ × ^^__return_line_qty^^')),
                    )),
                )),
                $detail(lang('Reason'), '__return_reason', 'It arrived damaged'),
                $detail(lang('Your note'), '__return_customer_note_html', '', '__return_customer_note'),
                $detail(lang('Note from the shop'), '__return_decision_note_html', '', '__return_decision_note'),
                pg_sw_part_el('div', 'alert alert-info small py-2 my-2', 'How to send it back', array_merge(
                    array('_attrs' => array(array('name' => 'role', 'value' => 'status'))),
                    pg_sw_part_when('__return_status', 'eq', 'approved')
                ), array(
                    pg_sw_part_el('span', '', 'How to send it back', pg_sw_part_value('__return_how', 'Your return was approved. You can send the goods back now.')),
                    pg_sw_part_el('strong', '', 'Return code', pg_sw_part_value('__return_code', '', 'not_empty')),
                )),
                $detail(lang('Tracking number'), '__return_tracking_number', ''),
                pg_sw_part_el('div', 'small mb-1', 'Exchange', array_merge_recursive(pg_sw_part_value('__return_exchange_html', ''), pg_sw_part_when('__return_exchanged', 'not_empty'))),
                $detail(lang('Refund due by'), '__return_refund_deadline', ''),
                pg_sw_part_el('div', '', 'The customer\'s moves', array(), pg_sw_part_order_return_moves($cfg)),
                pg_sw_part_el('div', 'mt-2', 'Return label', pg_sw_part_when('__return_has_label', 'not_empty'), array(
                    pg_sw_part_el('a', 'btn btn-sm btn-outline-primary', 'Download return label', array(
                        'text' => lang('Download return label'), 'href' => '#', '_bindings' => array('href' => '__return_label_url'),
                    )),
                )),
            )),
        )),
    )));
}

// The classes of a proof's status badge, by status in the order the part
// lists them.
function pg_sw_proof_badge_classes()
{
    return array(
        'to_send'  => 'badge text-bg-secondary',
        'sent'     => 'badge text-bg-warning',
        'changes'  => 'badge text-bg-info',
        'approved' => 'badge text-bg-success',
        'replaced' => 'badge text-bg-light border',
    );
}

// The proofs card: a box per version of a line's proof (order.proofs), the
// newest first, with the product, the version and the day it was sent, a
// status badge per status, the file, the shop's note, the buyer's answer and,
// on the newest, the button to the page that answers it. Shown when the order
// has proofs (has_proofs). No layout is given it by itself: a new order view
// opens with it, a classic one turned into design elements keeps it, and a
// designer takes it from the palette's lists.
function pg_sw_part_order_proofs()
{
    $badges = array();
    foreach (pg_sw_proof_badge_classes() as $status => $class) {
        $badges[] = pg_sw_part_el('span', $class, 'Status: ' . $status, array(
            'text' => 'Waiting for proof approval',
            '_bindings' => array('text' => '__proof_status_label', 'show_if' => '__proof_status'),
            '_bindParams' => array('show_if' => array('op' => 'eq', 'value' => $status)),
        ));
    }
    $file = pg_sw_part_value('__proof_file_name', 'proof.pdf', 'not_empty');
    $file['_bindings']['href'] = '__proof_file_url';
    $button = pg_sw_part_when('__proof_page_url', 'not_empty');
    $button['_bindings'] += array('href' => '__proof_page_url', 'text' => '__proof_page_label');
    $version = pg_sw_part_when('__proof_version', 'not_empty');
    $version['text'] = '^^__proof_version_label^^ · ^^__proof_sent^^';
    return array(pg_sw_part_el('div', 'card mb-3 pg-ov-proofs', 'Proofs', array('_bindings' => array('eo_visible_if' => 'has_proofs')), array(
        pg_sw_part_el('div', 'card-header', 'Card header', array(), array(
            pg_sw_part_el('h6', 'mb-0 fw-semibold', 'Heading', array('text' => lang('Proofs'))),
        )),
        pg_sw_part_el('div', 'card-body', 'Card body', array(), array(
            array('type' => 'loop_area', 'props' => array('source' => 'order.proofs'), 'children' => array(
                pg_sw_part_el('div', 'pg-ov-proof border rounded p-3 mb-3', 'Proof', array(), array(
                    pg_sw_part_el('div', 'd-flex flex-wrap justify-content-between align-items-start gap-2 mb-2', 'Heading', array(), array_merge(array(
                        pg_sw_part_el('div', '', 'Heading', array(), array(
                            pg_sw_part_el('div', 'fw-semibold', 'Product', pg_sw_part_value('__proof_product', 'Example product')),
                            pg_sw_part_el('div', 'small text-muted', 'Version', $version),
                        )),
                    ), $badges)),
                    pg_sw_part_el('div', 'small mb-1', 'File', array(), array(
                        pg_sw_part_el('a', '', 'File', array('href' => '#', 'target' => '_blank', 'rel' => 'noopener') + $file),
                        pg_sw_part_el('span', 'text-muted', 'File gone', pg_sw_part_value('__proof_file_gone', '', 'not_empty')),
                    )),
                    pg_sw_part_el('div', 'small mb-1', 'Note from the shop', pg_sw_part_when('__proof_note', 'not_empty'), array(
                        pg_sw_part_el('span', 'text-muted', 'Label', array('text' => lang('Note from the shop') . ':')),
                        pg_sw_part_el('span', '', 'Note from the shop', pg_sw_part_value('__proof_note_html', '')),
                    )),
                    pg_sw_part_el('div', 'small mb-1', 'Answer', pg_sw_part_when('__proof_answer', 'not_empty'), array(
                        pg_sw_part_el('div', 'fw-semibold', 'Who answered and when', pg_sw_part_value('__proof_answer', '')),
                        pg_sw_part_el('div', '', 'The buyer\'s words', pg_sw_part_value('__proof_answer_note_html', '')),
                    )),
                    pg_sw_part_el('a', 'btn btn-sm btn-primary mt-2', 'Proof page', array('text' => 'Look at the proof and answer', 'href' => '#') + $button),
                )),
            )),
        )),
    )));
}

// The classes of a withdrawal's status badge, by status in the order the part
// lists them.
function pg_sw_withdrawal_badge_classes()
{
    return array(
        'received' => 'badge text-bg-warning',
        'handled'  => 'badge text-bg-success',
        'refused'  => 'badge text-bg-danger',
    );
}

// The withdrawals card: a box per withdrawal the customer stated online
// (order.withdrawals), the newest first, with its day, a status badge per
// status, its products (order.withdrawal_lines), why it was not accepted and
// the day it was answered. Shown when the order has one (has_withdrawals).
function pg_sw_part_order_withdrawals($cfg = array(), $tree = array())
{
    $badges = array();
    foreach (pg_sw_withdrawal_badge_classes() as $status => $class) {
        $badges[] = pg_sw_part_el('span', $class, 'Status: ' . $status, array(
            'text' => 'Waits for an answer',
            '_bindings' => array('text' => '__withdrawal_status_label', 'show_if' => '__withdrawal_status'),
            '_bindParams' => array('show_if' => array('op' => 'eq', 'value' => $status)),
        ));
    }
    return array(pg_sw_part_order_card('pg-ov-withdrawals-block', 'Withdrawals', 'has_withdrawals', lang('Withdrawals'), array(
        array('type' => 'loop_area', 'props' => array('source' => 'order.withdrawals'), 'children' => array(
            pg_sw_part_el('div', 'pg-ov-withdrawn border rounded p-3 mb-3', 'Withdrawal', array(), array(
                pg_sw_part_el('div', 'd-flex flex-wrap justify-content-between align-items-start gap-2 mb-2', 'Heading', array(), array_merge(array(
                    pg_sw_part_el('div', '', 'Heading', array(), array(
                        pg_sw_part_el('div', 'fw-semibold', 'Heading', pg_sw_part_value('__withdrawal_title', 'Only some items')),
                        pg_sw_part_el('div', 'small text-muted', 'Date stated', pg_sw_part_value('__withdrawal_stated', '20.10.2026')),
                    )),
                ), $badges)),
                pg_sw_part_el('ul', 'small mb-2 ps-3', 'Products', pg_sw_part_when('__withdrawal_has_lines', 'not_empty'), array(
                    array('type' => 'loop_area', 'props' => array('source' => 'order.withdrawal_lines'), 'children' => array(
                        pg_sw_part_el('li', '', 'Product', array('text' => '^^__withdrawal_line_name^^ × ^^__withdrawal_line_qty^^')),
                    )),
                )),
                pg_sw_part_el('div', 'small mb-1', 'Reason', pg_sw_part_when('__withdrawal_reason', 'not_empty'), array(
                    pg_sw_part_el('span', 'text-muted', 'Label', array('text' => lang('Reason') . ':')),
                    pg_sw_part_el('span', '', 'Reason', pg_sw_part_value('__withdrawal_reason_html', '')),
                )),
                pg_sw_part_el('div', 'small text-muted', 'Date answered', pg_sw_part_value('__withdrawal_answered', '20.10.2026', 'not_empty')),
            )),
        )),
    )));
}

// The link to the online withdrawal (withdraw.php), shown while the buyer can
// withdraw from the order there. Its words are the law's, so they are a value
// and not a text of the layout.
function pg_sw_part_order_withdrawal($cfg = array(), $tree = array())
{
    return array(pg_sw_part_el('div', 'container pb-4 pg-ov-withdrawal', 'Online withdrawal', array('_bindings' => array('eo_visible_if' => 'can_withdraw_online')), array(
        pg_sw_part_el('a', 'btn btn-outline-secondary text-wrap', 'Link to withdraw', array(
            'text' => lang('Withdraw from contract here'), 'href' => '#',
            '_bindings' => array('href' => '__withdrawal_online_url', 'text' => '__withdrawal_online_label'),
        )),
    )));
}

// One line of the legal documents card: the link to the copy of $type kept
// with the order, in a new window, shown while that copy is kept ($flag).
function pg_sw_part_order_legal_link($type, $token, $flag)
{
    $types = pg_legal_document_labels();
    return pg_sw_part_el('li', '', $types[$type], array('_bindings' => array('eo_visible_if' => $flag)), array(
        pg_sw_part_el('a', '', $types[$type], array(
            'text' => $types[$type], 'href' => '#', 'target' => '_blank', 'rel' => 'noopener',
            '_bindings' => array('href' => $token),
        )),
    ));
}

// The legal documents card: a link to each copy kept with the order (the
// KVKK copy last), and the last day of the right of withdrawal under them
// (as a sentence: firm, estimated or ended) unless the layout shows that
// day itself.
function pg_sw_part_order_legal_documents($cfg = array(), $tree = array())
{
    $body = array(pg_sw_part_el('ul', 'list-unstyled mb-0', 'Links', array(), array(
        pg_sw_part_order_legal_link('preinfo', '__legal_preinfo_url', 'has_legal_preinfo'),
        pg_sw_part_order_legal_link('contract', '__legal_contract_url', 'has_legal_contract'),
        pg_sw_part_order_legal_link('kvkk', '__legal_kvkk_url', 'has_legal_kvkk'),
    )));
    if (!pg_sw_placed($tree, array('__withdrawal_deadline', '__withdrawal_text'))) {
        // One sentence per state, the day where the language puts it: the
        // words pg_legal_withdrawal_text() writes, each under its own flag.
        $line = function ($name, $text, $flag) {
            return pg_sw_part_sentence('p', 'small text-muted mt-2 mb-0', $name, $text, '__withdrawal_deadline', array('_bindings' => array('eo_visible_if' => $flag)));
        };
        $body[] = $line('Right of Withdrawal', lang('Last day of the right of withdrawal: {var:1}'), 'withdrawal_deadline_firm');
        $body[] = $line('Estimated Right of Withdrawal', lang('Last day of the right of withdrawal: {var:1} (estimated; the period runs from delivery).'), 'withdrawal_deadline_estimated');
        $body[] = $line('Ended Right of Withdrawal', lang('The right of withdrawal ended on {var:1}.'), 'withdrawal_ended');
    }
    return array(pg_sw_part_order_card('pg-ov-legal-documents', 'Legal Documents', 'has_legal_documents', lang('Legal Documents'), $body));
}

// The KVKK copy's card, for a layout that links the documents but was made
// before the KVKK copy had a link. A layout that links neither document gets
// the line inside the legal documents card instead.
function pg_sw_part_order_legal_kvkk($cfg = array(), $tree = array())
{
    if (!pg_sw_placed($tree, array('__legal_preinfo_url', '__legal_contract_url'))) return array();
    return array(pg_sw_part_order_card('pg-ov-legal-kvkk', 'Personal Data Notice', 'has_legal_kvkk', lang('Personal Data Notice'), array(
        pg_sw_part_el('ul', 'list-unstyled mb-0', 'Links', array(), array(
            pg_sw_part_order_legal_link('kvkk', '__legal_kvkk_url', 'has_legal_kvkk'),
        )),
    )));
}

// A comment's stars: five drawings in a span said once as "Rated N out of
// 5", one translatable sentence with the rating where the language puts it
// (the label's own words, __comment_rating in place of {var:1}), the first
// N filled (__comment_rating gte
// the star's place), the rest empty. Drawn only for a rating; the colour
// comes from the design (text-warning in the starters). The look that
// keeps the drawings side by side is in pg_carousel_layout.css.
function pg_sw_part_comment_stars($cfg = array())
{
    $stars = array();
    for ($i = 1; $i <= 5; $i++) {
        $stars[] = pg_sw_part_comment_star(true, $i);
        $stars[] = pg_sw_part_comment_star(false, $i);
    }
    return array(pg_sw_part_el('span', 'pg-comment-stars', 'Stars', array_merge(
        array('_attrs' => array(
            array('name' => 'role', 'value' => 'img'),
            array('name' => 'aria-label', 'value' => lang(array('string' => 'Rated {var:1} out of 5', 'vars' => '{{__comment_rating}}'))),
        )),
        pg_sw_part_when('__comment_rating', 'not_empty')
    ), $stars));
}

// The line of a comment e-mail that says what the comment is about: the
// record, product or page by its name, left out when it has none
// (pg_comment_mail_item_name()). Its style is inline, as mail programs drop
// the stylesheet.
function pg_sw_part_comment_mail_about()
{
    return pg_sw_part_el('p', 'fw-semibold mb-3 pg-hide-if-empty', 'About', array(
        'text'      => lang('Title'),
        '_bindings' => array('text' => '__comments_item_name'),
        '_attrs'    => array(array('name' => 'style', 'value' => 'margin:0 0 12px;font-weight:600;overflow-wrap:break-word;word-break:break-word')),
    ));
}

// The star at place $place, filled or empty: an SVG drawing node, the one
// _pg_comments_star_svg() draws, shown by the comment's rating.
function pg_sw_part_comment_star($filled, $place)
{
    pg_widget_load('comments');

    return array(
        'type'     => 'content',
        'props'    => array_merge(
            array('contentType' => 'svg', 'html' => _pg_comments_star_svg($filled), 'customName' => $filled ? 'Filled star' : 'Empty star'),
            pg_sw_part_when('__comment_rating', $filled ? 'gte' : 'lt', (string)$place)
        ),
        'children' => array(),
    );
}

// The crumbs of the catalog path as the catalog widgets drew them: an
// ol.breadcrumb of one item per crumb (catalog.crumbs), a link, words, or
// where the visitor is (span.active), by the crumb's kind. Drawn only when
// the widget draws a path (__has_breadcrumb), unless $when is false (the
// nav around it asks).
function pg_sw_part_catalog_crumbs($cfg = array(), $when = true)
{
    $crumb = function ($tag, $class, $name, $kind, $props = array()) {
        return pg_sw_part_el($tag, $class, $name, array_merge($props, array(
            'text'        => '',
            '_bindings'   => array_merge(isset($props['_bindings']) ? $props['_bindings'] : array(), array('text' => '__crumb_label', 'show_if' => '__crumb_kind')),
            '_bindParams' => array('show_if' => array('op' => 'eq', 'value' => $kind)),
        )));
    };
    return array(pg_sw_part_el('ol', 'breadcrumb mb-0', 'Breadcrumb List', $when ? pg_sw_part_when('__has_breadcrumb', 'not_empty') : array(), array(
        array('type' => 'loop_area', 'props' => array('source' => 'catalog.crumbs'), 'children' => array(
            pg_sw_part_el('li', 'breadcrumb-item', 'Crumb', array(), array(
                $crumb('a', '', 'Link', 'link', array('href' => '#', '_bindings' => array('href' => '__crumb_url'))),
                $crumb('span', 'active', 'Where the visitor is', 'active'),
                $crumb('span', '', 'Words', 'text'),
            )),
        )),
    )));
}

// The breadcrumb a catalog widget drew: a nav of $class around the crumbs,
// drawn only when the widget draws a path. Its label is stored as the word
// "breadcrumb", here and in the editor's part, and said in the page's
// language where the tree is read for a render (pg_sw_say_labels()).
function pg_sw_part_catalog_breadcrumb($class)
{
    return array(pg_sw_part_el('nav', $class, 'Breadcrumb', array_merge(
        array('_attrs' => array(array('name' => 'aria-label', 'value' => 'breadcrumb'))),
        pg_sw_part_when('__has_breadcrumb', 'not_empty')
    ), pg_sw_part_catalog_crumbs(array(), false)));
}

// The listing's breadcrumb (pg-sw-breadcrumb), as it stood before the
// toolbar.
function pg_sw_part_catalog_breadcrumb_listing($cfg = array())
{
    return pg_sw_part_catalog_breadcrumb('pg-sw-breadcrumb mb-3');
}

// The detail view's breadcrumb (pg-civ-breadcrumb).
function pg_sw_part_catalog_breadcrumb_item($cfg = array())
{
    return pg_sw_part_catalog_breadcrumb('pg-civ-breadcrumb mb-3');
}

// The attribute filters a catalog listing applies, as it drew them: a box
// (pg-sw-attr-active-filters) drawn when there are any
// (__has_active_attr_filters), one badge per filter (catalog.active_filters)
// linking to the listing without it, its words and a cross after them. The
// badges' weight, the cross's size and the box's flex row (no gap from the
// white space between the badges) are in pg_carousel_layout.css.
function pg_sw_part_catalog_active_filters($cfg = array())
{
    return array(pg_sw_part_el('div', 'pg-sw-attr-active-filters mb-3', 'Active attribute filters', pg_sw_part_when('__has_active_attr_filters', 'eq', '1'), array(
        array('type' => 'loop_area', 'props' => array('source' => 'catalog.active_filters'), 'children' => array(
            pg_sw_part_el('a', 'badge text-bg-secondary text-decoration-none me-2 mb-1 d-inline-flex align-items-center', 'Filter chip', array(
                'href' => '#', 'text' => '', 'textPosition' => 'start',
                '_bindings' => array('text' => '__filter_chip_label', 'href' => '__filter_chip_url'),
            ), array(
                pg_sw_part_el('span', 'bi bi-x-lg ms-2', 'Remove icon'),
            )),
        )),
    )));
}

// What the listing's filter chip strip held: the active attribute filters,
// then, while any filter is active (__has_active_filters), the button that
// clears them all, pushed to the row's end.
function pg_sw_part_catalog_filter_chips_inner($cfg = array())
{
    return array_merge(pg_sw_part_catalog_active_filters($cfg), array(
        pg_sw_part_el('span', 'ms-auto', 'Clear Filters', pg_sw_part_when('__has_active_filters', 'eq', '1'), array(
            pg_sw_part_el('a', 'btn btn-sm btn-outline-danger', 'Clear Filters button', array(
                'href' => '#', 'text' => lang('Clear Filters'), '_bindings' => array('href' => '__clear_filters_url'),
            ), array(
                pg_sw_part_el('i', 'bi bi-x-circle me-1', 'Icon'),
            )),
        )),
    ));
}

// The filter chip strip (pg-sw-filter-chips), a flex row drawn while any
// filter is active.
function pg_sw_part_catalog_filter_chips($cfg = array())
{
    return array(pg_sw_part_el('div', 'pg-sw-filter-chips d-flex align-items-center gap-2 flex-wrap py-2', 'Filter Chips',
        pg_sw_part_when('__has_active_filters', 'eq', '1'), pg_sw_part_catalog_filter_chips_inner($cfg)));
}

// The products bought together with the one a catalog detail view shows,
// as the view added them after its record: a box the variant script finds
// (data-pg-civ-cross-sell), drawn unless switched off (__has_related
// empty), holding, when there are any (__has_related 1, 0 for none), a
// heading and a row of up to four cards (product.related), each a link
// around the picture (or a grey box without one), the short description
// (else the name) and the price, struck through beside the sale price when
// a discount applies, with the price before the discount under it when the
// reference price rule gives one. The pictures' shape is in pg_carousel_layout.css.
function pg_sw_part_catalog_cross_sell($cfg = array())
{
    $value = function ($tag, $class, $name, $token, $op = '', $test = '') {
        $props = array('text' => '', '_bindings' => array('text' => $token));
        if ($op !== '') {
            $props['_bindings']['show_if'] = $test !== '' ? $test : $token;
            $props['_bindParams'] = array('show_if' => array('op' => $op));
        }
        return pg_sw_part_el($tag, $class, $name, $props);
    };
    $has = pg_sw_part_when('__has_related', 'eq', '1');
    $card = pg_sw_part_el('a', 'card h-100 text-decoration-none text-body', 'Product card', array('href' => '#', '_bindings' => array('href' => '__related_url')), array(
        array('type' => 'content', 'props' => array(
            'contentType' => 'image', 'src' => '', 'alt' => '', 'fluid' => false, 'rounded' => false, 'loading' => 'lazy',
            'cssClass' => 'card-img-top', 'customName' => 'Picture',
            '_bindings' => array('src' => '__related_image_url', 'show_if' => '__related_image_url'),
            '_bindParams' => array('show_if' => array('op' => 'not_empty')),
        ), 'children' => array()),
        pg_sw_part_el('div', 'card-img-top bg-body-tertiary', 'No picture', pg_sw_part_when('__related_image_url', 'empty')),
        pg_sw_part_el('div', 'card-body p-2', 'Card Body', array(), array(
            $value('div', 'small fw-semibold text-truncate', 'Short Description', '__related_short_description', 'not_empty'),
            $value('div', 'small fw-semibold text-truncate', 'Name', '__related_name', 'empty', '__related_short_description'),
            pg_sw_part_el('div', 'small mt-1', 'Price', array(), array(
                pg_sw_part_el('span', 'pg-price-block has-discount', 'Discounted price', pg_sw_part_when('__related_original_price', 'not_empty'), array(
                    $value('span', 'pg-price-original', 'Price before the discount', '__related_original_price'),
                    $value('span', 'pg-price-current', 'Price', '__related_price'),
                )),
                pg_sw_part_el('span', 'pg-price-block', 'Price', pg_sw_part_when('__related_original_price', 'empty'), array(
                    $value('span', 'pg-price', 'Price', '__related_price'),
                )),
                pg_sw_part_el('div', 'pg-price-reference text-body-secondary', 'Reference price', pg_sw_part_when('__related_reference_price', 'not_empty'), array(
                    $value('span', 'pg-price-reference-label me-1', 'Reference price label', '__related_reference_label'),
                    $value('span', 'pg-price-reference-amount', 'Price before the discount', '__related_reference_price'),
                )),
            )),
        )),
    ));
    return array(pg_sw_part_el('div', 'pg-civ-cross-sell mt-4', 'Products bought together', array_merge(array(
        '_attrs' => array(array('name' => 'data-pg-civ-cross-sell', 'value' => '1')),
    ), pg_sw_part_when('__has_related', 'not_empty')), array(
        pg_sw_part_el('h3', 'h5 mb-3', 'Heading', array_merge(array('text' => lang('Frequently bought together')), $has)),
        pg_sw_part_el('div', 'row g-3', 'Products', $has, array(
            array('type' => 'loop_area', 'props' => array('source' => 'product.related', 'limit' => 4), 'children' => array(
                pg_sw_part_el('div', 'col-6 col-md-3', 'Product', array(), array($card)),
            )),
        )),
    )));
}

// The stylesheet a page needs for the parts in a widget's output $html
// (pg_carousel_layout.css: the comment stars side by side, the starter's
// pressed Like), once a
// request; '' when $html holds none. Live pages only: an e-mail draws the
// stars as characters (pg_sw_parts_mail_stars()).
function pg_sw_parts_css($html)
{
    $html = (string)$html;
    return ((strpos($html, 'pg-comment-stars') !== false) || (strpos($html, 'pg-comment-like') !== false)) ? _pg_widget_layout_css_once() : '';
}

// The look of the parts in an e-mail, where the stylesheet may be dropped:
// written inline before the element's own style, which wins on a repeat.
// Plain boxes and colours only: no flex, no positioning, no pseudo element.
function pg_sw_parts_mail_style_map()
{
    return array(
        'pg-ov-timeline'       => 'list-style:none;padding:0;margin:0',
        'pg-ov-timeline-item'  => 'padding:0 0 12px 0',
        'pg-ov-timeline-icon'  => 'display:inline-block;width:12px;height:12px;border-radius:50%;margin-right:8px;vertical-align:middle',
        'pg-ov-timeline-label' => 'display:inline;font-weight:600',
        'pg-ov-timeline-ts'    => 'color:#6c757d;font-size:14px;padding-left:20px',
    );
}

// Writes the e-mail look on every node under $node carrying a class of the
// map, an icon's colour from its bg-* class. Returns whether anything
// changed.
function pg_sw_parts_mail_styles(&$node)
{
    if (!is_array($node)) return false;
    static $colours = array(
        'primary' => '#0d6efd', 'success' => '#198754', 'info' => '#0dcaf0',
        'danger'  => '#dc3545', 'secondary' => '#6c757d', 'warning' => '#ffc107',
    );
    $changed = false;
    $classes = isset($node['props']['cssClass']) ? preg_split('/\s+/', trim((string)$node['props']['cssClass'])) : array();
    $css = '';
    $map = pg_sw_parts_mail_style_map();
    foreach ($classes as $c) {
        if (isset($map[$c])) $css .= $map[$c] . ';';
        if (strpos($c, 'bg-') === 0 && isset($colours[substr($c, 3)]) && in_array('pg-ov-timeline-icon', $classes, true)) {
            $css .= 'background-color:' . $colours[substr($c, 3)] . ';';
        }
    }
    if ($css !== '') {
        $attrs = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array();
        $done = false;
        foreach ($attrs as $i => $a) {
            if (is_array($a) && isset($a['name']) && strtolower((string)$a['name']) === 'style') {
                $attrs[$i]['value'] = $css . (isset($a['value']) ? (string)$a['value'] : '');
                $done = true;
                break;
            }
        }
        if (!$done) $attrs[] = array('name' => 'style', 'value' => rtrim($css, ';'));
        $node['props']['_attrs'] = $attrs;
        $changed = true;
    }
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $i => $child) {
            if (pg_sw_parts_mail_styles($child)) {
                $node['children'][$i] = $child;
                $changed = true;
            }
        }
    }
    return $changed;
}

// In an e-mail, the star drawings of every comment stars span under $node
// (pg_sw_part_comment_stars()) become the stars as characters
// (__comment_stars_text): mail clients drop SVG. The span's other children
// stay. Returns whether anything changed.
function pg_sw_parts_mail_stars(&$node)
{
    if (!is_array($node)) return false;
    $changed = false;
    $classes = isset($node['props']['cssClass']) ? preg_split('/\s+/', trim((string)$node['props']['cssClass'])) : array();
    if (in_array('pg-comment-stars', $classes, true) && isset($node['children']) && is_array($node['children'])) {
        $kids = array();
        $text = false;
        foreach ($node['children'] as $child) {
            $is_star = is_array($child) && isset($child['type'], $child['props']['contentType'], $child['props']['html'])
                && $child['type'] === 'content' && $child['props']['contentType'] === 'svg'
                && preg_match('/\bbi-star(-fill)?\b/', (string)$child['props']['html']);
            if (!$is_star) {
                $kids[] = $child;
                continue;
            }
            if (!$text) {
                $kids[] = array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => '^^__comment_stars_text^^'), 'children' => array());
                $text = true;
            }
            $changed = true;
        }
        $node['children'] = $kids;
    }
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $i => $child) {
            if (pg_sw_parts_mail_stars($child)) {
                $node['children'][$i] = $child;
                $changed = true;
            }
        }
    }
    return $changed;
}
