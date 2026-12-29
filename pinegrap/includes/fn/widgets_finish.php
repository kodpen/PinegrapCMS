<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the finish pass every system widget render
// goes through.
//
// Loaded by functions.php through require_once, never on its own.
//
// The outer callback of _expand_system_widgets() is the one door of every
// widget render: the page, an e-mail, the editor's Preview and its ghost
// rows, and the widgets nested in a widget. It opens a scope around the
// renderer and hands the finished markup to pg_sw_finish_widget_html().
// While a scope is open, _render_tree_node() writes a node that carries a
// value condition between two markers, with a carrier after the node:
//
//   <!--pg-if:NONCE:N:OP:OPERAND-->  the node  <!--pg-cv:NONCE:N-->^^token^^<!--/pg-cv:NONCE:N-->  <!--/pg-if:NONCE:N-->
//
// A node with several conditions (pg_sw_cond_specs()) carries them all in
// its open marker, joined by '.', with the join last, and one carrier for
// each, the first numbered N and the others N.2, N.3:
//
//   <!--pg-if:NONCE:N:OP:OPERAND.OP:OPERAND:any-->  the node  carriers  <!--/pg-if:NONCE:N-->
//
// The renderer fills ^^token^^ in the carrier with its own fill, whatever
// that is (pg_sw_apply_tokens(), strtr(), str_replace()), as it fills the
// node, so a span copied into every row carries that row's value. The pass
// then reads each carrier, keeps or cuts its span and takes every marker
// out. The nonce is random per request: a value that holds text shaped like
// a marker is not one. Outside a scope no marker is ever written, so a page
// body saved from a render holds none.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The marker nonce of this request.
function pg_sw_marker_nonce()
{
    static $nonce = null;
    if ($nonce === null) $nonce = bin2hex(random_bytes(8));
    return $nonce;
}

// The open widget scopes, innermost last.
function &_pg_sw_finish_stack()
{
    static $stack = array();
    return $stack;
}

// Whether the page being drawn is read as text (page_as_visitor.php): what
// each widget drew stands between marks that name it. Never on a page a
// visitor is served.
function pg_sw_drawn_marks($set = null)
{
    static $on = false;
    if ($set !== null) $on = (bool)$set;
    return $on;
}

// $html between the marks of one widget; as it is while no text is read.
function pg_sw_drawn_mark($html, $name)
{
    if (!pg_sw_drawn_marks()) return $html;
    $nonce = pg_sw_marker_nonce();
    return '<!--pg-drawn:' . $nonce . ':' . rtrim(strtr(base64_encode((string)$name), '+/', '-_'), '=') . '-->'
        . $html . '<!--/pg-drawn:' . $nonce . '-->';
}

// A widget's name as the text tells it: its own and its kind.
function pg_sw_drawn_name($name, $kind)
{
    $kind = str_replace('_', ' ', pg_sw_finish_kind($kind));
    return ((string)$name !== '') ? $name . ' (' . $kind . ')' : $kind;
}

// The System regions of a classic page between marks: the page type that
// draws in each, or the page it names. A standard page's own region draws
// nothing by nature and is not marked. A page the visitor may not see is not
// named; $shown (page name => bool) asks that, by the page's own rule when null.
function pg_sw_drawn_regions($content, $page_type, $shown = null)
{
    if (!pg_sw_drawn_marks()) return $content;
    return preg_replace_callback('/(<!--pg-synth-system-start-->)?<system>(.*?)<\/system>/i', function ($m) use ($page_type, $shown) {
        $named = strip_tags($m[2]);
        if ($m[1] !== '' || ($named === '' && $page_type === 'standard')) return $m[0];
        if ($named === '') return pg_sw_drawn_mark($m[0], 'the page\'s own content (' . $page_type . ')');
        $page = $shown ? null : db_item("SELECT page_id, page_folder FROM page WHERE page_name = '" . e($named) . "' LIMIT 1");
        $open = $shown ? $shown($named) : ($page && pg_page_view_access($page['page_id'], $page['page_folder']));
        return pg_sw_drawn_mark($m[0], $open ? 'the content of the page ' . $named : 'the content of another page');
    }, $content);
}

// The kind a widget renders as. The early names of the form list
// (submitted_forms_list, form_list, blog_list) render through the form list
// renderer, so they are that kind here too.
function pg_sw_finish_kind($kind)
{
    $kind = is_string($kind) ? $kind : '';
    if ($kind === 'submitted_forms_list' || $kind === 'form_list' || $kind === 'blog_list') return 'form_list_view';
    return $kind;
}

// Opens the scope of one widget render: array('sid' => widget id, 'kind' =>
// its regionType, 'email' => whether it is drawn for an e-mail). Returns the
// scope as it was stored.
function pg_sw_finish_open($scope)
{
    $scope = is_array($scope) ? $scope : array();
    $scope = array(
        'sid'   => isset($scope['sid']) ? (int)$scope['sid'] : 0,
        'kind'  => pg_sw_finish_kind(isset($scope['kind']) ? $scope['kind'] : ''),
        'email' => !empty($scope['email']),
    );
    $stack = &_pg_sw_finish_stack();
    $stack[] = $scope;
    return $scope;
}

// Closes the innermost scope.
function pg_sw_finish_close()
{
    $stack = &_pg_sw_finish_stack();
    array_pop($stack);
}

// Whether a widget is being rendered.
function pg_sw_finish_active()
{
    $stack = &_pg_sw_finish_stack();
    return !empty($stack);
}

// The scope of the widget being rendered, or null.
function pg_sw_finish_scope()
{
    $stack = &_pg_sw_finish_stack();
    return $stack ? $stack[count($stack) - 1] : null;
}

// $html (a node drawn inside a widget) between the markers of its
// conditions, with the carrier of each token after the node: the row id
// passes skip only leading comments, so a row's first element stays first.
// $spec is one condition (pg_sw_cond_spec()) or all of a node's
// (pg_sw_cond_specs()); one condition writes the markers it always did.
function pg_sw_finish_wrap($html, $spec)
{
    static $seq = 0;
    $n     = ++$seq;
    $nonce = pg_sw_marker_nonce();
    $conds = isset($spec['conds']) ? $spec['conds'] : array($spec);
    $heads = array();
    $carry = '';
    foreach (array_values($conds) as $i => $cond) {
        $id       = $i ? $n . '.' . ($i + 1) : (string)$n;
        $heads[]  = $cond['op'] . ':' . rtrim(strtr(base64_encode((string)$cond['operand']), '+/', '-_'), '=');
        $carry   .= '<!--pg-cv:' . $nonce . ':' . $id . '-->^^' . $cond['token'] . '^^<!--/pg-cv:' . $nonce . ':' . $id . '-->';
    }
    $join = (count($heads) > 1) ? ':' . (($spec['join'] === 'any') ? 'any' : 'all') : '';
    return '<!--pg-if:' . $nonce . ':' . $n . ':' . implode('.', $heads) . $join . '-->'
         . $html
         . $carry
         . '<!--/pg-if:' . $nonce . ':' . $n . '-->';
}

// The operand a marker carries (URL-safe base64 without padding).
function _pg_sw_finish_operand($b64)
{
    $b64 = strtr((string)$b64, '-_', '+/');
    $pad = strlen($b64) % 4;
    if ($pad) $b64 .= str_repeat('=', 4 - $pad);
    $operand = base64_decode($b64, true);
    return ($operand === false) ? '' : $operand;
}

// What a cut span leaves of itself: a cut point, which the pg-hide-if-empty
// rerun follows to the elements around it. When the cut node is the value
// element of a "label: value" row (class pg-field-value, as the form
// starters bind it), an empty value element stands after the cut point, so
// the row is judged as one whose field was left blank. The strip stage
// takes out whatever of it is still standing.
function pg_sw_finish_cut_mark($nonce)
{
    return '<!--pg-cut:' . $nonce . '-->';
}

function pg_sw_finish_cut_shell($nonce)
{
    return pg_sw_finish_cut_mark($nonce) . '<span class="pg-field-value"></span>';
}

// Whether the first element of $html (after white space and comments)
// carries the class pg-field-value.
function _pg_sw_finish_is_field_value($html)
{
    $at  = 0;
    $len = strlen($html);
    while (true) {
        $at += strspn($html, " \t\r\n\f", $at);
        if ($at >= $len) return false;
        if (substr($html, $at, 4) !== '<!--') break;
        $end = strpos($html, '-->', $at + 4);
        if ($end === false) return false;
        $at = $end + 3;
    }
    if (!preg_match('/\G<[a-z][a-z0-9]*\b[^>]*>/i', $html, $m, 0, $at)) return false;
    return (bool)preg_match('/\bclass="[^"]*\bpg-field-value\b[^"]*"/i', $m[0]);
}

// Where the pair whose body starts at $from closes: array(offset of its
// close marker, offset just past it), or null when it never does. $open is
// the start of the open marker (up to its number), $close the whole close
// marker. A pair of the same number inside it (a row template placed in a
// copy of itself, a reply in its comment) is counted, so the pairs match.
// An inner open marker is looked for only before the next close marker, so
// a pair costs the length of its own body, not of the markup after it (a
// search to the end per pair made a page of many records quadratic).
function _pg_sw_finish_pair_end($html, $open, $close, $from)
{
    $depth = 1;
    while (($c = strpos($html, $close, $from)) !== false) {
        $o = ($c > $from) ? strpos(substr($html, $from, $c - $from), $open) : false;
        if ($o !== false) {
            $depth++;
            $from += $o + strlen($open);
            continue;
        }
        if (--$depth === 0) return array($c, $c + strlen($close));
        $from = $c + strlen($close);
    }
    return null;
}

// Keeps or cuts every condition span of $nonce in $html, outermost first; a
// span that is kept has the spans inside it resolved in turn. A
// condition's value is its own carrier, the last one of its number in the
// span's body (the wrap writes them just before the close marker), taken
// out of the body; several conditions are joined as the marker says
// (pg_sw_cond_eval_all()). A token the renderer neither filled nor swept reads as empty, never as
// '^^token^^'. A cut span leaves its cut point (pg_sw_finish_cut_mark()).
// The spans are found with strpos(), never with one pattern over a body,
// so no body is too big to judge. A marker without its pair is left for
// the strip stage. $cut is set to true when a span was cut.
function pg_sw_finish_resolve($html, $nonce, &$cut)
{
    $open = '<!--pg-if:' . $nonce . ':';
    if (!is_string($html) || strpos($html, $open) === false) return $html;

    $out = '';
    $pos = 0;
    while (($at = strpos($html, $open, $pos)) !== false) {
        $head_end = strpos($html, '-->', $at);
        if ($head_end === false) break;
        $after = $head_end + 3;
        $head  = substr($html, $at + strlen($open), $head_end - $at - strlen($open));
        $end   = preg_match('/^(\d+):([a-z_]+:[A-Za-z0-9_\-]*(?:\.[a-z_]+:[A-Za-z0-9_\-]*)*)(?::(all|any))?$/', $head, $h)
            ? _pg_sw_finish_pair_end($html, $open . $h[1] . ':', '<!--/pg-if:' . $nonce . ':' . $h[1] . '-->', $after) : null;
        if ($end === null) {
            $out .= substr($html, $pos, $after - $pos);
            $pos  = $after;
            continue;
        }

        $out  .= substr($html, $pos, $at - $pos);
        $body  = substr($html, $after, $end[0] - $after);
        $pos   = $end[1];
        $tests = array();
        foreach (explode('.', $h[2]) as $i => $test) {
            list($op, $operand) = explode(':', $test, 2);
            $id    = $i ? $h[1] . '.' . ($i + 1) : $h[1];
            $value = '';
            $cv_open  = '<!--pg-cv:' . $nonce . ':' . $id . '-->';
            $cv_close = '<!--/pg-cv:' . $nonce . ':' . $id . '-->';
            $c0 = strrpos($body, $cv_open);
            $c1 = ($c0 === false) ? false : strpos($body, $cv_close, $c0);
            if ($c1 !== false) {
                $value = pg_sw_cond_text(pg_sw_late_fill(pg_sw_sweep_tokens(substr($body, $c0 + strlen($cv_open), $c1 - $c0 - strlen($cv_open))), $nonce));
                $body  = substr($body, 0, $c0) . substr($body, $c1 + strlen($cv_close));
            }
            $tests[] = array($op, $value, _pg_sw_finish_operand($operand));
        }

        if (pg_sw_cond_eval_all(isset($h[3]) ? $h[3] : 'all', $tests)) {
            $out .= pg_sw_finish_resolve($body, $nonce, $cut);
        } else {
            $cut  = true;
            $out .= _pg_sw_finish_is_field_value($body) ? pg_sw_finish_cut_shell($nonce) : pg_sw_finish_cut_mark($nonce);
        }
    }
    return $out . substr($html, $pos);
}

// Every carrier of this request taken out with what it holds, so a measure
// of what a visitor sees (pg_sw_has_content()) never counts a value that
// is only there for a condition or an attribute (aK, widgets_attrs.php).
// Found with strpos(), as the spans are.
function pg_sw_finish_strip_carriers($html, $nonce = null)
{
    if (!is_string($html) || strpos($html, '<!--pg-cv:') === false) return $html;
    $nonce = ($nonce === null) ? pg_sw_marker_nonce() : (string)$nonce;
    $open  = '<!--pg-cv:' . $nonce . ':';
    $out   = '';
    $pos  = 0;
    while (($at = strpos($html, $open, $pos)) !== false) {
        $head_end = strpos($html, '-->', $at);
        if ($head_end === false) break;
        $n     = substr($html, $at + strlen($open), $head_end - $at - strlen($open));
        $close = '<!--/pg-cv:' . $nonce . ':' . $n . '-->';
        $c     = preg_match('/^a?\d+(?:\.\d)?$/', $n) ? strpos($html, $close, $head_end + 3) : false;
        if ($c === false) {
            $out .= substr($html, $pos, $head_end + 3 - $pos);
            $pos  = $head_end + 3;
            continue;
        }
        $out .= substr($html, $pos, $at - $pos);
        $pos  = $c + strlen($close);
    }
    return $out . substr($html, $pos);
}

// Whether a record's edit pencil waits for the pass (pg_sw_add_edit_chip()):
// the record holds a value condition of this request, or, while a widget
// renders, a pg-hide-if-empty element the pass may still drop: in a kind
// whose mark the pass judges (stage 4) any, in the others one around a
// list, which the rerun drops when the list comes out empty. Put in at
// once, the pencil went with an empty marked first element judged by its
// value element, and kept one without a value element standing as if it
// were content.
function pg_sw_finish_holds_condition($html)
{
    if (!is_string($html)) return false;
    $nonce = pg_sw_marker_nonce();
    if (strpos($html, '<!--pg-if:' . $nonce . ':') !== false) return true;
    if (strpos($html, 'pg-hide-if-empty') === false) return false;
    $scope = pg_sw_finish_scope();
    if ($scope === null) return false;
    return !in_array($scope['kind'], pg_sw_finish_judged_kinds(), true)
        || strpos($html, '<!--pg-list:' . $nonce . ':') !== false;
}

// A record's edit pencil, kept for the pass: the record between two pencil
// markers, the open one carrying the pencil's address, title and tone (JSON,
// URL-safe base64). Put in at once, the pencil lands in the record's first
// element, which a condition may cut or the pg-hide-if-empty rerun drop with
// the pencil inside, and a box would count it as content. null when the
// values cannot be written.
function pg_sw_finish_defer_chip($html, $url, $title, $tone)
{
    static $seq = 0;
    $json = json_encode(array((string)$url, (string)$title, (string)$tone));
    if (!is_string($json)) return null;
    $n     = ++$seq;
    $nonce = pg_sw_marker_nonce();
    return '<!--pg-chip:' . $nonce . ':' . $n . ':' . rtrim(strtr(base64_encode($json), '+/', '-_'), '=') . '-->'
         . $html
         . '<!--/pg-chip:' . $nonce . ':' . $n . '-->';
}

// Every pencil kept for the pass put in the first element its record kept,
// by the rules of pg_sw_insert_edit_chip() (none when that element cannot
// hold one or the record kept nothing), its markers taken out. A record in
// a record (a reply in its comment) gets its own. A marker without its pair
// is left for the strip stage.
function pg_sw_finish_place_chips($html, $nonce)
{
    $open = '<!--pg-chip:' . $nonce . ':';
    if (!is_string($html) || strpos($html, $open) === false) return $html;

    $out = '';
    $pos = 0;
    while (($at = strpos($html, $open, $pos)) !== false) {
        $head_end = strpos($html, '-->', $at);
        if ($head_end === false) break;
        $after = $head_end + 3;
        $head  = substr($html, $at + strlen($open), $head_end - $at - strlen($open));
        $end   = preg_match('/^(\d+):([A-Za-z0-9_\-]*)$/', $head, $h)
            ? _pg_sw_finish_pair_end($html, $open . $h[1] . ':', '<!--/pg-chip:' . $nonce . ':' . $h[1] . '-->', $after) : null;
        if ($end === null) {
            $out .= substr($html, $pos, $after - $pos);
            $pos  = $after;
            continue;
        }

        $out   .= substr($html, $pos, $at - $pos);
        $record = pg_sw_finish_place_chips(substr($html, $after, $end[0] - $after), $nonce);
        $chip   = json_decode(_pg_sw_finish_operand($h[2]), true);
        if (is_array($chip) && count($chip) === 3 && is_string($chip[0]) && is_string($chip[1]) && is_string($chip[2])) {
            $record = pg_sw_insert_edit_chip($record, $chip[0], $chip[1], $chip[2]);
        }
        $out .= $record;
        $pos  = $end[1];
    }
    return $out . substr($html, $pos);
}

// Row positions. A list's row template that uses one of the six position
// tokens is drawn between two row marks (_split_widget_tree()), so every
// copy of it the renderer prints is a row span:
//
//   <!--pg-row:NONCE-->  one row, ^^__loop_index^^ and the rest unfilled  <!--/pg-row:NONCE-->
//
// No renderer fills these tokens, and the sweep keeps them while a widget
// renders (pg_sw_sweep_tokens()); the pass numbers the spans it finds.

// The two row marks of $nonce.
function pg_sw_finish_row_marks($nonce)
{
    return array('<!--pg-row:' . $nonce . '-->', '<!--/pg-row:' . $nonce . '-->');
}

// Whether a list's row template ($children, the loop_area's children)
// should be drawn between row marks: only inside a widget render, and only
// when a node of it names a position token, in a binding (a condition
// too), a text or custom HTML. A template without one draws as before. The
// tokens in a list inside the rows (a loop_area with props.source) number
// that list's rows, not these (widgets_lists.php), so they do not count.
function pg_sw_finish_uses_positions($children)
{
    if (!pg_sw_finish_active() || !is_array($children) || !$children) return false;
    $json = json_encode(pg_sw_list_unsourced($children));
    return is_string($json) && (bool)preg_match('/__loop_(?:index|count|is_first|is_last|is_odd|is_even)\b/', $json);
}

// The values of the six position tokens for row $i (counted from 0) of $n
// rows: the row number, the number of rows, and '1' or '' for the first,
// the last, an odd and an even row.
function pg_sw_finish_position_values($i, $n)
{
    $i = (int)$i;
    $n = (int)$n;
    return array(
        '__loop_index'    => (string)($i + 1),
        '__loop_count'    => (string)$n,
        '__loop_is_first' => ($i === 0) ? '1' : '',
        '__loop_is_last'  => ($i === $n - 1) ? '1' : '',
        '__loop_is_odd'   => (($i + 1) % 2 === 1) ? '1' : '',
        '__loop_is_even'  => (($i + 1) % 2 === 0) ? '1' : '',
    );
}

// The pattern of a position token with its optional format suffix.
function _pg_sw_finish_position_pattern()
{
    return '/\^\^(__loop_(?:index|count|is_first|is_last|is_odd|is_even))\^\^(?:%%.*?%%)?/';
}

// The row spans of $html at its top level, numbered in the order they
// stand: the spans inside a span's body number among themselves first,
// then the position tokens left in the body take the span's values (the
// format suffix goes; the values are digits, '1' or '', so nothing needs
// escaping). The marks of a span are taken out; a mark without its pair
// is left. Pairs are found with strpos(), never one pattern over a body.
function _pg_sw_finish_number_rows($html, $open, $close)
{
    $spans = array();
    $pos   = 0;
    while (($at = strpos($html, $open, $pos)) !== false) {
        $after = $at + strlen($open);
        $end   = _pg_sw_finish_pair_end($html, $open, $close, $after);
        if ($end === null) {
            $pos = $after;
            continue;
        }
        $spans[] = array($at, $after, $end[0], $end[1]);
        $pos     = $end[1];
    }
    if (!$spans) return $html;

    $n       = count($spans);
    $pattern = _pg_sw_finish_position_pattern();
    $out     = '';
    $pos     = 0;
    foreach ($spans as $i => $span) {
        $out   .= substr($html, $pos, $span[0] - $pos);
        $body   = _pg_sw_finish_number_rows(substr($html, $span[1], $span[2] - $span[1]), $open, $close);
        $values = pg_sw_finish_position_values($i, $n);
        $filled = preg_replace_callback($pattern, function ($m) use ($values) {
            return $values[$m[1]];
        }, $body);
        $out .= ($filled === null) ? $body : $filled;
        $pos  = $span[3];
    }
    return $out . substr($html, $pos);
}

// The position stage of the pass: every row span of $nonce numbered
// (_pg_sw_finish_number_rows()), then every row mark and every position
// token still standing taken out: a token bound outside the loop, or one
// in markup no row mark reached, reads as empty.
function pg_sw_finish_positions($html, $nonce)
{
    if (!is_string($html) || $html === '') return $html;
    list($open, $close) = pg_sw_finish_row_marks($nonce);
    if (strpos($html, $open) !== false) {
        $html = str_replace(array($open, $close), '', _pg_sw_finish_number_rows($html, $open, $close));
    } elseif (strpos($html, $close) !== false) {
        $html = str_replace($close, '', $html);
    }
    if (strpos($html, '^^__loop_') === false) return $html;
    $out = preg_replace(_pg_sw_finish_position_pattern(), '', $html);
    return ($out === null) ? $html : $out;
}

// The kinds whose renderer judges pg-hide-if-empty itself
// (pg_sw_hide_empty_fields() over its rows and its whole markup): the pass
// judges again only around a cut.
function pg_sw_finish_judged_kinds()
{
    return array('form_list_view', 'form_item_view', 'comments', 'comments_recent');
}

// pg-hide-if-empty in a kind whose renderer does not judge it: every marked
// element that came out empty goes, with its heading, its words and its
// frame. On a product page whose variant picker redraws the bound values
// (pg_civ_variants.js), an empty element holding one of them waits hidden
// instead, and the script shows it when a variant fills it, or hides one a
// variant empties; the rule printed before them keeps a design's display
// utility (Bootstrap's d-flex is !important) from showing a hidden one.
function pg_sw_finish_hide_empty($html, $kind)
{
    if (!is_string($html) || strpos($html, 'pg-hide-if-empty') === false) return $html;
    $wait = ($kind === 'catalog_item_view' && strpos($html, 'pgCivVariants.push(') !== false);
    $out  = pg_sw_finish_drop_tabs($html, pg_sw_hide_empty_fields($html, null, $wait));
    $rule = '<style>[data-pg-empty-wait][hidden]{display:none!important}</style>';
    if ($wait && strpos($out, 'pg-hide-if-empty') !== false && strpos($out, $rule) === false) $out = $rule . $out;
    return $out;
}

// Bootstrap tabs whose marked pane came out empty: a tab pane with
// pg-hide-if-empty and an id that $before (the markup the empty elements were
// judged in) holds and $after no longer does takes its trigger along, with
// the li or .nav-item around it. A pane that waits for a variant
// (data-pg-empty-wait) has its trigger wait hidden with it, for settleTab()
// in pg_civ_variants.js to show. When the pane was the open one, the first
// tab with a pane to show opens. The last pane of a tab set takes the empty
// menu and frame with it, and the element that held only the two; while a
// variant may still fill one, menu and frame wait hidden.
function pg_sw_finish_drop_tabs($before, $after)
{
    if ($before === $after || strpos($before, 'tab-pane') === false) return $after;
    if (!preg_match_all('#<[a-z][a-z0-9]*\b[^>]*\bclass="[^"]*\btab-pane\b[^"]*"[^>]*>#i', $before, $panes)) return $after;
    foreach ($panes[0] as $pane) {
        if (!_pg_sw_finish_tag_has_class($pane, 'pg-hide-if-empty') || !preg_match('#\sid="([^"]+)"#', $pane, $m)) continue;
        if (strpos($pane, ' data-pg-empty-wait') !== false) continue;
        $left  = _pg_sw_finish_tag_by_id($after, $m[1]);
        $waits = ($left !== null && strpos($left[0], ' data-pg-empty-wait') !== false);
        if ($left !== null && !$waits) continue;
        $to = preg_quote('#' . $m[1], '~');
        if (!preg_match('~<(a|button)\b[^>]*\s(?:data-bs-target|href)="' . $to . '"[^>]*>~i', $after, $t, PREG_OFFSET_CAPTURE)) continue;
        if ($waits) {
            // The pane stands after its trigger or before it: each is
            // looked up again once the other changed.
            $after = substr_replace($after, _pg_sw_finish_tag_close_tab($left[0]), $left[1], strlen($left[0]));
            preg_match('~<(a|button)\b[^>]*\s(?:data-bs-target|href)="' . $to . '"[^>]*>~i', $after, $t, PREG_OFFSET_CAPTURE);
            $closed = _pg_sw_finish_tag_close_tab($t[0][0]);
            $after  = substr_replace($after, $closed, $t[0][1], strlen($t[0][0]));
            $t[0][0] = $closed;
        }
        $tag   = strtolower($t[1][0]);
        $start = $t[0][1];
        $open  = $t[0][0];
        if (preg_match('#<(li|div)\b[^>]*>\s*$#i', substr($after, 0, $start), $holder, PREG_OFFSET_CAPTURE)
            && (strtolower($holder[1][0]) === 'li' || _pg_sw_finish_tag_has_class($holder[0][0], 'nav-item'))) {
            $tag   = strtolower($holder[1][0]);
            $start = $holder[0][1];
            $open  = rtrim($holder[0][0]);
        }
        if ($waits) {
            $after = substr_replace($after, pg_sw_empty_wait_tag($open), $start, strlen($open));
        } else {
            $close = pg_sw_closing_tag($after, $tag, $start + strlen($open));
            if ($close === null) continue;
            $after = substr($after, 0, $start) . substr($after, $close[1]);
        }

        // The menu the trigger stood in: the last .nav opened before it.
        if (!preg_match_all('#<([a-z][a-z0-9]*)\b[^>]*\bclass="(?:[^"]*\s)?nav(?:\s[^"]*)?"[^>]*>#i', substr($after, 0, $start), $navs, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) continue;
        $nav       = end($navs);
        $nav_from  = $nav[0][1] + strlen($nav[0][0]);
        $nav_close = pg_sw_closing_tag($after, strtolower($nav[1][0]), $nav_from);
        if ($nav_close === null || $nav_close[0] < $start) continue;

        $menu = substr($after, $nav_from, $nav_close[0] - $nav_from);
        if (preg_match_all('#<(?:a|button)\b[^>]*\sdata-bs-toggle="(?:tab|pill)"[^>]*>#i', $menu, $tabs, PREG_OFFSET_CAPTURE)) {
            // The first tab whose pane shows. One whose own pane went too is
            // met later in this loop.
            $only_waiting = true;
            $next = null;
            foreach ($tabs[0] as $tab) {
                $target = preg_match('~\s(?:data-bs-target|href)="#([^"]+)"~', $tab[0], $m) ? _pg_sw_finish_tag_by_id($after, $m[1]) : null;
                if ($target !== null && strpos($target[0], ' data-pg-empty-wait') !== false) continue;
                $only_waiting = false;
                if ($target === null) continue;
                $next = array($tab, $m[1]);
                break;
            }
            if ($next !== null && _pg_sw_finish_tag_has_class($pane, 'active')) {
                $open   = $next[0][0];
                $opened = _pg_sw_finish_tag_add_classes($open, 'active');
                $opened = (strpos($opened, ' aria-selected="') !== false)
                    ? preg_replace('#\saria-selected="[^"]*"#', ' aria-selected="true"', $opened, 1)
                    : substr($opened, 0, -1) . ' aria-selected="true">';
                $after = substr_replace($after, $opened, $nav_from + $next[0][1], strlen($open));
                $target = _pg_sw_finish_tag_by_id($after, $next[1]);
                $shown  = _pg_sw_finish_tag_add_classes($target[0], _pg_sw_finish_tag_has_class($target[0], 'fade') ? 'show active' : 'active');
                $after  = substr_replace($after, $shown, $target[1], strlen($target[0]));
            }
            if (!$only_waiting) continue;

            // Every tab left waits: the menu and its frame wait too.
            if (preg_match('#\G\s*(<[a-z][a-z0-9]*\b[^>]*\bclass="[^"]*\btab-content\b[^"]*"[^>]*>)#i', $after, $frame, PREG_OFFSET_CAPTURE, $nav_close[1])
                && strpos($frame[1][0], ' data-pg-empty-wait') === false) {
                $after = substr_replace($after, pg_sw_empty_wait_tag($frame[1][0]), $frame[1][1], strlen($frame[1][0]));
            }
            if (strpos($nav[0][0], ' data-pg-empty-wait') === false) {
                $after = substr_replace($after, pg_sw_empty_wait_tag($nav[0][0]), $nav[0][1], strlen($nav[0][0]));
            }
            continue;
        }

        // No tab left: the menu goes, and the frame behind it when it holds
        // nothing any more, then the element around them left empty.
        $rest = substr($after, $nav_close[1]);
        if (preg_match('#^\s*<([a-z][a-z0-9]*)\b[^>]*\bclass="[^"]*\btab-content\b[^"]*"[^>]*>#i', $rest, $frame)
            && ($end = pg_sw_closing_tag($rest, strtolower($frame[1]), strlen($frame[0]))) !== null
            && trim(substr($rest, strlen($frame[0]), $end[0] - strlen($frame[0]))) === '') {
            $rest = substr($rest, $end[1]);
        }
        $head = substr($after, 0, $nav[0][1]);
        if (preg_match('#<(div|section)\b[^>]*>\s*$#i', $head, $around, PREG_OFFSET_CAPTURE)
            && preg_match('#^\s*</' . $around[1][0] . '\s*>#i', $rest, $end)) {
            $head = substr($head, 0, $around[0][1]);
            $rest = substr($rest, strlen($end[0]));
        }
        $after = $head . $rest;
    }
    return $after;
}

// The opening tag of the element with $id: array(tag, its offset), null when
// there is none.
function _pg_sw_finish_tag_by_id($html, $id)
{
    return preg_match('~<[a-z][a-z0-9]*\b[^>]*\sid="' . preg_quote($id, '~') . '"[^>]*>~i', $html, $m, PREG_OFFSET_CAPTURE) ? $m[0] : null;
}

// A tab's or a pane's opening tag without what marks it as the open one.
function _pg_sw_finish_tag_close_tab($open)
{
    $open = preg_replace_callback('#(\sclass=")([^"]*)"#', function ($m) {
        return $m[1] . implode(' ', array_diff(preg_split('/\s+/', trim($m[2])), array('show', 'active'))) . '"';
    }, $open, 1);
    return str_replace(' aria-selected="true"', ' aria-selected="false"', $open);
}

// Whether an opening tag's class attribute holds $class.
function _pg_sw_finish_tag_has_class($open, $class)
{
    return preg_match('#\sclass="([^"]*)"#', $open, $m) && in_array($class, preg_split('/\s+/', trim($m[1])), true);
}

// An opening tag with $classes added to its class attribute.
function _pg_sw_finish_tag_add_classes($open, $classes)
{
    return preg_replace('#(\sclass="[^"]*)"#', '$1 ' . $classes . '"', $open, 1);
}

// ── A part built only where it is seen ─────────────────────────────────────
// A renderer fills its tokens before the conditions are decided, so a part
// that costs queries (the cart's quick add box) would be read for a box no
// visitor gets. pg_sw_late() writes a marker in its place and keeps the
// builder; the finish pass builds the parts whose marker is still standing
// (pg_sw_late_fill()).

// The parts of this request by number: a builder, its text once it ran.
function &_pg_sw_late_store()
{
    static $store = array();
    return $store;
}

// The part $build returns, or its marker while a widget is being rendered.
function pg_sw_late($build)
{
    if (!pg_sw_finish_active()) return (string)$build();
    static $n = 0;
    $store = &_pg_sw_late_store();
    $store[++$n] = $build;
    return '<!--pg-late:' . pg_sw_marker_nonce() . ':' . $n . '-->';
}

// $html with every part whose marker stands built, each once. A condition on
// the part's own value builds it too (pg_sw_finish_resolve()).
function pg_sw_late_fill($html, $nonce)
{
    if (!is_string($html) || strpos($html, '<!--pg-late:' . $nonce . ':') === false) return $html;
    $out = preg_replace_callback('/<!--pg-late:' . preg_quote($nonce, '/') . ':(\d+)-->/', function ($m) {
        $store = &_pg_sw_late_store();
        $n = (int)$m[1];
        if (!isset($store[$n])) return '';
        if (!is_string($store[$n])) $store[$n] = (string)$store[$n]();
        return $store[$n];
    }, $html);
    return ($out === null) ? $html : $out;
}

// ── A box the widget adds by itself ────────────────────────────────────────
// A renderer prints some boxes on its own while the design shows them
// nowhere (the applied offers of a cart). What the design shows is known
// only here: a condition, an empty list or a display class may hide the copy
// it holds. So the renderer marks every copy the design draws
// (pg_sw_box_mark(), and pg_sw_list_span() each row of a list of the same
// things), writes its own beside them (pg_sw_box_auto()), and
// pg_sw_box_settle() keeps that one for the screen sizes no copy stands at.

// The box a list's rows show, or ''.
function pg_sw_box_of_list($source)
{
    $boxes = array('cart.offers' => 'offers', 'checkout.offers' => 'offers', 'checkout.suggestions' => 'suggestions');
    return isset($boxes[$source]) ? $boxes[$source] : '';
}

// $html marked as a copy of the box $key; an empty one is no copy.
function pg_sw_box_mark($key, $html)
{
    if (trim((string)$html) === '') return (string)$html;
    $id = pg_sw_marker_nonce() . ':' . $key . '-->';
    return '<!--pg-box:' . $id . $html . '<!--/pg-box:' . $id;
}

// $html marked as the copy of the box $key the widget adds by itself.
function pg_sw_box_auto($key, $html)
{
    if (trim((string)$html) === '') return '';
    $id = pg_sw_marker_nonce() . ':' . $key . '-->';
    return '<!--pg-auto:' . $id . $html . '<!--/pg-auto:' . $id;
}

// The screen sizes an element's display classes hide it at, one bool for
// each of Bootstrap's six sizes, smallest first.
function pg_sw_box_class_hidden($class)
{
    $sizes  = array('', 'sm', 'md', 'lg', 'xl', 'xxl');
    $at     = array();
    if (preg_match_all('/(?<!\S)d-(?:(sm|md|lg|xl|xxl)-)?(none|block|flex|grid|table|table-row|table-cell|inline|inline-block|inline-flex|inline-grid)(?!\S)/', (string)$class, $m, PREG_SET_ORDER)) {
        // d-none is written after the others, so it wins at its size.
        foreach ($m as $one) $at[$one[1]] = !empty($at[$one[1]]) || $one[2] === 'none';
    }
    $out    = array();
    $hidden = false;
    foreach ($sizes as $size) {
        if (isset($at[$size])) $hidden = $at[$size];
        $out[] = $hidden;
    }
    return $out;
}

// The sizes what stands at offset $at of $html is hidden at by the display
// classes of the elements around it.
function pg_sw_box_hidden_at($html, $at)
{
    $none   = array_fill(0, 6, false);
    $before = substr($html, 0, $at);
    if (!preg_match('/\bd-(?:[a-z]+-)?none\b/', $before)) return $none;
    $tags = '~<!--.*?-->|<(script|style|textarea)\b[^>]*>.*?</\1\s*>|<(/?)([a-z][a-z0-9-]*+)((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)>~is';
    if (!preg_match_all($tags, $before, $m, PREG_SET_ORDER)) return $none;
    $void = array_flip(array('area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'));
    $open = array();
    foreach ($m as $tag) {
        if (!isset($tag[3])) continue;
        $name = strtolower($tag[3]);
        if ($tag[2] === '/') {
            // An end tag closes what was left open inside its element.
            for ($i = count($open) - 1; $i >= 0 && $open[$i][0] !== $name; $i--);
            if ($i >= 0) array_splice($open, $i);
        } elseif (!isset($void[$name])) {
            $open[] = array($name, preg_match('/\sclass\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag[4], $c) ? end($c) : '');
        }
    }
    foreach ($open as $element) {
        foreach (pg_sw_box_class_hidden($element[1]) as $i => $hidden) $none[$i] = $none[$i] || $hidden;
    }
    return $none;
}

// The display classes that show an element at the sizes set in $show and
// hide it at the others ('' when it shows at all of them).
function pg_sw_box_show_class($show)
{
    $out   = array();
    $shown = true;
    foreach (array('', 'sm-', 'md-', 'lg-', 'xl-', 'xxl-') as $i => $size) {
        if ((bool)$show[$i] === $shown) continue;
        $shown = (bool)$show[$i];
        $out[] = 'd-' . $size . ($shown ? 'block' : 'none');
    }
    return implode(' ', $out);
}

// Each box the widget added by itself (pg_sw_box_auto()) kept where no copy
// the design draws stands: everywhere without one, nowhere beside one seen
// at every size, else at the sizes it is hidden at. A copy left without
// content stands nowhere. The markers are taken out.
function pg_sw_box_settle($html, $nonce)
{
    if (!is_string($html) || strpos($html, $nonce) === false) return $html;
    $open = '<!--pg-auto:' . $nonce . ':';
    $pos  = 0;
    while (($at = strpos($html, $open, $pos)) !== false) {
        $head  = strpos($html, '-->', $at);
        $key   = substr($html, $at + strlen($open), $head - $at - strlen($open));
        $close = '<!--/pg-auto:' . $nonce . ':' . $key . '-->';
        $end   = strpos($html, $close, $head);
        if ($end === false) break;

        $missing = array_fill(0, 6, true);
        $mark    = '<!--pg-box:' . $nonce . ':' . $key . '-->';
        $from    = 0;
        while (($c = strpos($html, $mark, $from)) !== false) {
            $from = $c + strlen($mark);
            $stop = strpos($html, '<!--/pg-box:' . $nonce . ':' . $key . '-->', $from);
            $body = substr($html, $from, ($stop === false ? strlen($html) : $stop) - $from);
            if (!pg_sw_has_content($body)) continue;
            // Judged where its first words stand, so the classes of its own
            // element count.
            $words = preg_match('/^(?:\s|<!--.*?-->|<[^>]*>)*/s', $body, $w) ? strlen($w[0]) : 0;
            foreach (pg_sw_box_hidden_at($html, $from + ($words < strlen($body) ? $words : 0)) as $i => $hidden) {
                $missing[$i] = $missing[$i] && $hidden;
            }
        }

        $box = '';
        if (in_array(true, $missing, true)) {
            $box   = substr($html, $head + 3, $end - $head - 3);
            $class = pg_sw_box_show_class($missing);
            if ($class !== '') $box = '<div class="' . $class . '">' . $box . '</div>';
        }
        $html = substr($html, 0, $at) . $box . substr($html, $end + strlen($close));
        $pos  = $at + strlen($box);
    }
    $out = preg_replace('/<!--\/?pg-(?:box|auto):' . preg_quote($nonce, '/') . ':[a-z]+-->/', '', $html);
    return ($out === null) ? $html : $out;
}

// The finish pass of one widget's markup. What the renderer published for
// its lists is taken first, so nothing outlives the pass. Its stages, in
// order:
//   1. row positions (pg_sw_finish_positions()), first, so a condition on
//      a position token reads its row's value;
//   2. lists inside a record (pg_sw_lists_expand(), widgets_lists.php),
//      drawn from the published rows, each row with its own positions, so
//      a condition in a list's row reads that row;
//   3. conditions (pg_sw_finish_resolve()), then the values in attributes
//      (pg_sw_attr_resolve(), widgets_attrs.php) of the elements kept, and
//      a link waiting for a list row no row filled (pg_sw_page_link_settle()),
//      and the parts built only where they are seen (pg_sw_late_fill());
//   4. pg-hide-if-empty: in the kinds whose renderer judges it
//      (pg_sw_finish_judged_kinds()), again when a span was cut or a list
//      came out empty, on the elements around a cut point only, so a row
//      whose value left and a box whose last row left go with it, and an
//      element no cut touched is judged as the renderer judged it; in every
//      other kind here for the first time, on every marked element
//      (pg_sw_finish_hide_empty());
//   5. every marker, carrier and cut point of this request still standing
//      taken out;
//   6. a box the widget adds by itself kept where the design shows none
//      (pg_sw_box_settle());
//   7. each record's edit pencil put in the first element the record kept
//      (pg_sw_finish_place_chips()), then any pencil marker left taken out.
// Markup that holds neither a marker of this request nor a position token
// comes back as it was, but for stage 4 outside the judged kinds; markup
// without a marker ends after stage 1 (and that stage 4).
function pg_sw_finish_widget_html($html, $scope)
{
    $published = pg_sw_list_take($scope);
    if (!is_string($html) || $html === '') return $html;
    $nonce  = pg_sw_marker_nonce();
    $kind   = (is_array($scope) && isset($scope['kind'])) ? pg_sw_finish_kind($scope['kind']) : '';
    $judged = in_array($kind, pg_sw_finish_judged_kinds(), true);
    if (strpos($html, $nonce) === false && strpos($html, '^^__loop_') === false) {
        return $judged ? $html : pg_sw_finish_hide_empty($html, $kind);
    }

    $html = pg_sw_finish_positions($html, $nonce);
    if (strpos($html, $nonce) === false) return $judged ? $html : pg_sw_finish_hide_empty($html, $kind);

    $cut  = false;
    $html = pg_sw_lists_expand($html, $nonce, $scope, $published, $cut);
    // A donation without a price leaves its product line's "(price)" empty.
    if (($kind === 'catalog_item_view') && (strpos($html, ' data-pg-donation-amount') !== false)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_donation_box.php');
        $html = pg_product_donation_no_brackets($html);
    }
    // The sub-item lists' rows have their own ids by now.
    if ($kind === 'menu_region') {
        pg_widget_load('menu');
        $html = pg_mw_open_anchors($html);
    }
    $html = pg_sw_finish_resolve($html, $nonce, $cut);
    $html = pg_sw_attr_resolve($html, $nonce);
    $html = pg_sw_page_link_settle($html, $nonce);
    $html = pg_sw_late_fill($html, $nonce);

    if ($judged) {
        if ($cut) $html = pg_sw_hide_empty_fields($html, pg_sw_finish_cut_mark($nonce));
    } else {
        $html = pg_sw_finish_hide_empty($html, $kind);
    }

    $html = pg_sw_finish_strip_carriers($html, $nonce);
    $html = str_replace(array(pg_sw_finish_cut_shell($nonce), pg_sw_finish_cut_mark($nonce)), '', $html);
    $out  = preg_replace('/<!--\/?pg-(?:if|cv):' . preg_quote($nonce, '/') . ':[^>]*?-->/', '', $html);
    if ($out !== null) $html = $out;
    $html = pg_sw_box_settle($html, $nonce);

    $html = pg_sw_finish_place_chips($html, $nonce);
    $out  = preg_replace('/<!--\/?pg-chip:' . preg_quote($nonce, '/') . ':[^>]*?-->/', '', $html);
    return ($out === null) ? $html : $out;
}
