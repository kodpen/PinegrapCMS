<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The record layout a site wrote for a form list view or form item view page
// (column `layout`) as the row template of the page's widget: elements where
// the markup fits them, the site's own HTML where it does not. Loaded by the
// converters; the widget fills such a row with classic_record_row.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The nodes of a record layout. Every piece is built, drawn again and
 * compared with what the site wrote; a piece that is not the same is opened
 * and its parts are tried, and a part that has none stays as an HTML block.
 * A "[[shown with a value || shown without]]" around whole elements becomes
 * the value condition of those elements, one inside a text stays in it.
 * Pure.
 *
 * @param string $layout
 * @param array  $names  lower case names a condition may read: the form's
 *                       fields and the record's own columns
 * @param bool   $list   a form list's layout: the record's link is written
 *                       before its conditions are read, and decides none
 * @return array  nodes
 */
function pg_classic_layout_nodes($layout, $names, $list = false)
{
    $layout = (string)$layout;
    if (trim($layout) === '') return array();
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_import.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_region_import.php');
    $st = new stdClass();
    $st->names = array_flip($names);
    $st->whens = array();
    $link = $list ? '^^form_item_view^^' : '';
    $marked = _pg_crl_mark(($link === '') ? $layout : str_replace($link, '~~form_item_view~~', $layout), $st);
    if ($marked !== null && $link !== '') $marked = str_replace('~~form_item_view~~', $link, $marked);
    return ($marked === null) ? array(_pg_crl_raw($layout)) : _pg_crl_carry($marked, $st);
}

/**
 * Whether a layout cannot be a widget's row at all: it holds PHP, which the
 * classic page runs with the record's values in it. Pure.
 *
 * @param string $layout
 * @return bool
 */
function pg_classic_layout_refused($layout)
{
    return strpos((string)$layout, '<?') !== false;
}

/**
 * The whole layout of a record page's widget when the page draws no layout
 * file: the list's own built-in template around the records, or the record
 * with its buttons under it.
 *
 * @param string $type    form list view or form item view
 * @param array  $record  pg_classic_record_facts()
 * @param array  $state   pg_layout_convert_state()
 * @return array  root node
 */
function pg_classic_record_tree($type, $record, $state)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
    if ((string)$type === 'form list view') {
        $code = (string)@file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/form_list_view.php');
        $r = pg_layout_convert($type, pg_layout_strip_template_header($code), array('state' => $state) + $record);
        if ($r['ok']) return $r['tree'];
    }
    $nodes = array(pg_di_mk('loop_area', array(), $record['row']));
    if ((string)$type === 'form item view') {
        // The classic page ends with a line for its buttons, empty or not.
        $edit = pg_di_mk('content', array('contentType' => 'link', 'text' => pg_cw_mark('Edit'), 'href' => '', 'cssClass' => 'software_button_primary',
            '_bindings' => array('href' => '__edit_url', 'eo_visible_if' => 'can_edit')));
        $back = pg_di_mk('semantic', array('tag' => 'span', 'cssClass' => '', '_bindings' => array('eo_visible_if' => 'has_back_button')), array(
            pg_di_mk('content', array('contentType' => 'link', 'text' => pg_cw_mark('Back'), 'href' => '', 'cssClass' => 'software_button_primary back_button',
                '_bindings' => array('href' => '__back_url'))),
            pg_di_mk('content', array('contentType' => 'custom_html', 'html' => '&nbsp;&nbsp;&nbsp;'))));
        $nodes[] = pg_di_mk('semantic', array('tag' => 'div', 'cssClass' => ''),
            array($back, $edit, pg_di_mk('content', array('contentType' => 'custom_html', 'html' => '<br />&nbsp;'))));
        // The classic page's box: it also ends an element the layout leaves open.
        $nodes = array(pg_di_mk('semantic', array('tag' => 'div', 'cssClass' => 'software_form_item_view'), $nodes));
    }
    return pg_di_root(pg_cw_store($nodes));
}

/**
 * What the converters need of a record page beside its settings.
 *
 * @param string $type        form list view or form item view
 * @param array  $row         the page's row of its type table
 * @param array  $field_names the form's field names
 * @return array  'row' (nodes), 'header', 'footer' (the list's own HTML)
 */
function pg_classic_record_facts($type, $row, $field_names)
{
    $names = array_column(get_standard_fields_for_view(), 'value');
    foreach ($field_names as $name) $names[] = mb_strtolower((string)$name, 'UTF-8');
    $layout = (string)($row['layout'] ?? '');
    return array(
        'row'    => pg_classic_layout_refused($layout) ? array() : pg_classic_layout_nodes($layout, $names, (string)$type === 'form list view'),
        'header' => (string)($row['header'] ?? ''),
        'footer' => (string)($row['footer'] ?? ''),
    );
}

function _pg_crl_raw($html)
{
    return pg_di_mk('content', array('contentType' => 'custom_html', 'html' => trim((string)$html), 'cssClass' => ''));
}

// Each condition of $html between markers, or null when one cannot be read
// apart from the markup around it: it opens or closes an element the rest
// does not, or the delimiters do not pair. A condition inside a tag stays as
// it is written, for the row's fill. The pattern is the classic page's.
function _pg_crl_mark($html, $st)
{
    if (preg_match('/\{\s*(?:if\b|else\s*\}|endif\s*\})/i', $html) || !_pg_crl_balanced($html)) return null;
    $out = '';
    $at = 0;
    $n = preg_match_all('/\[\[(.*?\^\^(.*?)\^\^.*?)(\|\|(.*?))?\]\]/si', $html, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    if (substr_count($html, '[[') !== (int)$n || substr_count($html, ']]') !== (int)$n) return null;
    foreach ($found as $m) {
        $out .= substr($html, $at, $m[0][1] - $at);
        $at = $m[0][1] + strlen($m[0][0]);
        $open = strrpos($out, '<');
        $name = mb_strtolower($m[2][0], 'UTF-8');
        if ($name === 'reference_code' && preg_match('/\[\[(.*?\^\^reference_code\^\^.*?\^\^(.*?)\^\^.*?)(\|\|(.*?))?\]\]/si', $m[0][0], $second)) {
            $name = mb_strtolower($second[2], 'UTF-8');
        }
        if (($open !== false && strpos($out, '>', $open) === false) || !isset($st->names[$name])) {
            $out .= $m[0][0];
            continue;
        }
        $with = $m[1][0];
        $without = isset($m[4]) ? $m[4][0] : '';
        if (!_pg_crl_balanced($with) || !_pg_crl_balanced($without)) return null;
        $i = count($st->whens);
        $st->whens[] = $name;
        $out .= '<pg-when data-i="' . $i . '" data-s="0">' . $with . '</pg-when><pg-when data-i="' . $i . '" data-s="1">' . $without . '</pg-when>';
    }
    return $out . substr($html, $at);
}

// The markers back as the site wrote the conditions.
function _pg_crl_unmark($html)
{
    $html = preg_replace('~</pg-when>\s*<pg-when data-i="\d+" data-s="1">~', '||', (string)$html);
    return str_replace('</pg-when>', ']]', preg_replace('~<pg-when data-i="\d+" data-s="0">~', '[[', $html));
}

// Whether every element $html opens is closed in it, in order.
function _pg_crl_balanced($html)
{
    $open = array();
    foreach (_pg_crl_tags($html) as $t) {
        if ($t['void']) continue;
        if (!$t['close']) $open[] = $t['tag'];
        elseif (array_pop($open) !== $t['tag']) return false;
    }
    return !$open;
}

// The tags of $html outside comments and raw text, with their places.
function _pg_crl_tags($html)
{
    $void = array('area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr');
    $out = array();
    preg_match_all('~<!--.*?-->|<(script|style|textarea|noscript)\b[^>]*>.*?</\1\s*>|<(/?)([a-z][a-z0-9\-]*)((?:"[^"]*"|\'[^\']*\'|[^>"\'])*)>~is', $html, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($found as $m) {
        if (!isset($m[3])) continue;
        $tag = strtolower($m[3][0]);
        $out[] = array('tag' => $tag, 'close' => $m[2][0] === '/', 'at' => $m[0][1], 'end' => $m[0][1] + strlen($m[0][0]),
            'void' => in_array($tag, $void, true) || (substr($m[4][0], -1) === '/' && in_array($tag, array('path', 'use', 'circle', 'rect', 'line', 'polygon'), true)));
    }
    return $out;
}

// The nodes of marked markup: whole when it comes back as written, else its
// elements one by one, each opened in turn.
function _pg_crl_carry($html, $st)
{
    if (trim($html) === '') return array();
    $nodes = _pg_crl_build($html, $st);
    if ($nodes !== null) return $nodes;
    // What stands on lines of its own, and each run between: in a run the
    // space between two parts shows, so a run stays in one piece.
    $parts = array();
    $run = false;
    foreach (_pg_crl_parts($html) as $p) {
        $block = _pg_crl_block($p);
        if (!$block && $run) $parts[count($parts) - 1] .= $p;
        else $parts[] = $p;
        $run = !$block;
    }
    if (count($parts) > 1) {
        $out = array();
        foreach ($parts as $p) $out = array_merge($out, _pg_crl_carry($p, $st));
        return $out;
    }
    $sides = _pg_crl_sides($html);
    if ($sides !== null) {
        $name = $st->whens[$sides[0]];
        if (!preg_match('/^[a-z0-9_\-]+$/', $name) || !pg_sw_cond_token_allowed($name)) return array(_pg_crl_raw(_pg_crl_unmark($html)));
        return array_merge(_pg_crl_when(_pg_crl_carry($sides[1], $st), $name, 'not_empty'), _pg_crl_when(_pg_crl_carry($sides[2], $st), $name, 'empty'));
    }
    $tags = _pg_crl_tags($html);
    if (count($tags) < 2 || !_pg_crl_block($html)) return array(_pg_crl_raw(_pg_crl_unmark($html)));
    $last = end($tags);
    $inner = substr($html, $tags[0]['end'], $last['at'] - $tags[0]['end']);
    $shell = _pg_crl_build(substr($html, 0, $tags[0]['end']) . '</' . $tags[0]['tag'] . '>', $st);
    if ($shell === null || count($shell) !== 1 || $shell[0]['type'] !== 'semantic') return array(_pg_crl_raw(_pg_crl_unmark($html)));
    $shell[0]['children'] = _pg_crl_carry($inner, $st);
    return $shell;
}

// The top-level pieces of balanced markup: each element, each text between,
// a condition with its other side.
function _pg_crl_parts($html)
{
    $out = array();
    $from = $depth = 0;
    foreach (_pg_crl_tags($html) as $t) {
        if ($depth === 0 && !$t['close'] && $t['at'] > $from) {
            $out[] = substr($html, $from, $t['at'] - $from);
            $from = $t['at'];
        }
        if (!$t['void']) $depth += $t['close'] ? -1 : 1;
        if ($depth === 0) {
            $piece = substr($html, $from, $t['end'] - $from);
            if (preg_match('~^<pg-when data-i="\d+" data-s="1">~', $piece)) $out[count($out) - 1] .= $piece;
            else $out[] = $piece;
            $from = $t['end'];
        }
    }
    if ($from < strlen($html)) $out[] = substr($html, $from);
    return $out;
}

// The two sides of a piece that is one condition, else null.
function _pg_crl_sides($html)
{
    return preg_match('~^\s*<pg-when data-i="(\d+)" data-s="0">(.*)</pg-when><pg-when data-i="\1" data-s="1">(.*)</pg-when>\s*$~s', $html, $m)
        ? array((int)$m[1], $m[2], $m[3]) : null;
}

// Whether a piece stands on lines of its own.
function _pg_crl_block($html)
{
    $sides = _pg_crl_sides($html);
    if ($sides === null) return (bool)preg_match('~^\s*<(?:' . _pg_crl_block_tags() . ')\b~i', $html);
    foreach (array($sides[1], $sides[2]) as $side) {
        $parts = array_values(array_filter(_pg_crl_parts($side), function ($p) { return trim($p) !== ''; }));
        if ($parts && (!_pg_crl_block($parts[0]) || !_pg_crl_block(end($parts)))) return false;
    }
    return true;
}

function _pg_crl_block_tags()
{
    return 'address|article|aside|blockquote|dd|div|dl|dt|figcaption|figure|footer|form|h[1-6]|header|hr|li|main|nav|ol|p|pre|section|table|tbody|td|tfoot|th|thead|tr|ul';
}

// The nodes of marked markup when they draw what it says, else null.
function _pg_crl_build($html, $st)
{
    $res = pg_di_designer_region_tree($html, null, array());
    $nodes = _pg_crl_finish($res['tree']['children'], $st);
    if ($nodes === null) return null;
    $drawn = _pg_crl_draw($nodes);
    // Once with every condition met and once with none: the two sides never
    // stand beside each other.
    foreach (array(1 => '1', 2 => '') as $side => $value) {
        $plain = function ($s) use ($side) {
            return preg_replace('/\[\[(.*?\^\^.*?\^\^.*?)(?:\|\|(.*?))?\]\]/si', '$' . $side, $s);
        };
        if (_pg_crl_canon($plain(_pg_crl_answer($drawn, $value))) !== _pg_crl_canon($plain(_pg_crl_unmark($html)))) return null;
    }
    return $nodes;
}

// The nodes as a widget draws them, every condition between its markers:
// what stands beside a condition is compared as the page prints it.
function _pg_crl_draw($nodes)
{
    $html = '';
    pg_sw_finish_open(array());
    try {
        foreach ($nodes as $n) $html .= _render_tree_node($n, 0, 0);
    } finally {
        pg_sw_finish_close();
    }
    return $html;
}

// What is left of drawn nodes when every condition reads $value, as the
// widget's finish pass leaves it.
function _pg_crl_answer($html, $value)
{
    $nonce = pg_sw_marker_nonce();
    $cut = false;
    $html = preg_replace('~(<!--pg-cv:' . $nonce . ':(\d+)-->)\^\^[^<>]*\^\^(<!--/pg-cv:' . $nonce . ':\2-->)~', '${1}' . $value . '$3', $html);
    $html = pg_sw_finish_strip_carriers(pg_sw_finish_resolve($html, $nonce, $cut), $nonce);
    return str_replace(array(pg_sw_finish_cut_shell($nonce), pg_sw_finish_cut_mark($nonce)), '', $html);
}

// The nodes shown only when $name has a value, or has none.
function _pg_crl_when($nodes, $name, $op)
{
    foreach ($nodes as $i => $n) {
        $nodes[$i]['props']['_bindings']['show_if'] = $name;
        $nodes[$i]['props']['_bindParams']['show_if'] = array('op' => $op);
    }
    return $nodes;
}

// The markers taken out of built nodes: a marker of its own gives its nodes
// the condition, one inside a text goes back to the words the site wrote.
// Null when a condition has no element to stand on.
function _pg_crl_finish($nodes, $st)
{
    $out = array();
    foreach ((array)$nodes as $n) {
        $props = (array)($n['props'] ?? array());
        if ($n['type'] === 'semantic' && ($props['tag'] ?? '') === 'pg-when') {
            $attr = array();
            foreach ((array)($props['_attrs'] ?? array()) as $a) $attr[$a['name']] = $a['value'];
            $kids = $n['children'];
            if (!$kids && trim((string)($props['text'] ?? '')) !== '') {
                $kids = array(pg_di_mk('content', array('contentType' => 'span', 'text' => h($props['text']), 'cssClass' => '')));
            }
            $kids = _pg_crl_finish($kids, $st);
            $name = (string)($st->whens[(int)($attr['data-i'] ?? -1)] ?? '');
            if ($kids === null || !preg_match('/^[a-z0-9_\-]+$/', $name) || !pg_sw_cond_token_allowed($name)) return null;
            $out = array_merge($out, _pg_crl_when($kids, $name, ((string)($attr['data-s'] ?? '') === '1') ? 'empty' : 'not_empty'));
            continue;
        }
        foreach (array('text', 'html') as $key) {
            if (isset($props[$key]) && is_string($props[$key]) && strpos($props[$key], '<pg-when') !== false) $n['props'][$key] = _pg_crl_unmark($props[$key]);
        }
        if (!empty($n['children'])) {
            $kids = _pg_crl_finish($n['children'], $st);
            if ($kids === null) return null;
            $n['children'] = $kids;
        }
        $out[] = $n;
    }
    return $out;
}

// Markup as a browser reads it, for comparing: names, attributes and words,
// white space only where it shows. What the renderer adds to a picture or a
// link (how it loads, its sizes, rel) is no difference.
function _pg_crl_canon($html)
{
    $doc = new DOMDocument('1.0', 'UTF-8');
    $was = libxml_use_internal_errors(true);
    $ok = $doc->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($was);
    $body = $ok ? $doc->getElementsByTagName('body')->item(0) : null;
    if (!$body) return '';
    $walk = function ($node) use (&$walk) {
        $s = '';
        foreach ($node->childNodes as $c) {
            if ($c->nodeType === XML_COMMENT_NODE) { $s .= '<!--' . trim($c->nodeValue) . '-->'; continue; }
            if ($c->nodeType !== XML_ELEMENT_NODE) { $s .= h($c->nodeValue); continue; }
            $attrs = array();
            foreach ($c->attributes as $a) {
                $v = trim(preg_replace('/\s+/', ' ', $a->value));
                if (in_array($a->name, array('srcset', 'sizes', 'loading', 'decoding', 'fetchpriority', 'onerror', 'data-pg-fallback', 'rel'), true)) continue;
                if ($a->name === 'style') $v = rtrim(preg_replace('/\s*([:;,])\s*/', '$1', $v), ';');
                if ($a->name === 'class') {
                    $v = array_unique(explode(' ', $v));
                    sort($v);
                    $v = implode(' ', $v);
                    if ($v === '') continue;
                }
                $attrs[$a->name] = $a->name . '="' . h($v) . '"';
            }
            ksort($attrs);
            $s .= '<' . $c->nodeName . ($attrs ? ' ' . implode(' ', $attrs) : '') . '>' . $walk($c) . '</' . $c->nodeName . '>';
        }
        return $s;
    };
    $s = trim(preg_replace('/[ \t\r\n\f]+/', ' ', $walk($body)));
    // A space at either end of a line shows nowhere, inside an inline
    // element that opens or ends the line as well.
    $edge = '</?(?:' . _pg_crl_block_tags() . '|br)\b[^>]*>';
    $s = preg_replace(array('~((?:^|' . $edge . ')(?:<(?!/|img)[^>]*>)*) ~', '~ (?=(?:</(?!img)[^>]*>)*(?:' . $edge . '|$))~'), array('$1', ''), $s);
    return trim($s);
}
