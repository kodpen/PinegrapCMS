<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: values of a system widget's record in an
// element's attributes (attribute bindings).
//
// Loaded by functions.php through require_once, never on its own.
//
// An Attributes panel entry (props._attrs) or a title of an element inside
// a widget may hold {{token}}: data-id="{{submitted_form_id}}",
// aria-label="Open {{title}}". A carrier cannot stand in an attribute (h()
// escapes a comment), so while a widget renders the token is written as a
// placeholder of plain characters, and its carrier after the element:
//
//   <span data-id="pgav-NONCE-K-">...</span><!--pg-cv:NONCE:aK-->^^token^^<!--/pg-cv:NONCE:aK-->
//
// The renderer fills the carrier with its own fill, as it fills a
// condition's (widgets_finish.php), a list row's fill fills a row token in
// it, and the finish pass (pg_sw_attr_resolve()) puts each carrier's value
// in its placeholder as plain text, escaped once. Outside a widget render
// the attribute prints as written.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The attributes that never take a value: the ones the element's own props
// write (id, class, style), the event handlers, and the ones a browser reads
// as an address or as markup, where a record's text could become a script
// address, and an SVG animation's attributeName, to, values, from and by,
// which set another attribute (an href too) to their value. A link's or an
// image's address has its own binding.
function pg_sw_attr_denied_names()
{
    return array(
        'id', 'class', 'style',
        'href', 'src', 'srcset', 'srcdoc', 'action', 'formaction', 'poster', 'data', 'cite',
        'background', 'ping', 'xlink:href', 'manifest', 'codebase', 'longdesc', 'usemap',
        'archive', 'lowsrc', 'dynsrc', 'content', 'http-equiv',
        'attributename', 'to', 'values', 'from', 'by',
    );
}

// Whether attribute $name may hold a value of the record.
function pg_sw_attr_name_ok($name)
{
    $name = strtolower(trim((string)$name));
    if (!preg_match('/^[a-z][a-z0-9_.:-]*$/', $name)) return false;
    if (strncmp($name, 'on', 2) === 0) return false;
    return !in_array($name, pg_sw_attr_denied_names(), true);
}

// Whether $token may be printed in an attribute: a token a condition may
// read (no block, no sentinel), and no token whose value is markup.
function pg_sw_attr_token_ok($token)
{
    if (!pg_sw_cond_token_allowed($token)) return false;
    $keys = pg_sw_raw_token_keys();
    return !isset($keys[strtolower((string)$token)]);
}

// The attributes a browser reads as a number: a bar's figures and what a
// hand-drawn bar tells a screen reader. There "6.317" is six, not 6317.
function pg_sw_attr_number_names()
{
    return array('value', 'max', 'min', 'low', 'high', 'optimum', 'aria-valuenow', 'aria-valuemax', 'aria-valuemin');
}

// The whole counts the widgets print with the page language's thousands
// separator (pg_format_number($n, 0)). A record's own number is not among
// them: its point may be a decimal one.
function pg_sw_attr_count_tokens()
{
    return array('__result_count', '__comments_count', '__comments_likes_count', '__comments_boosts_count',
                 '__comment_closed_replies', '__comment_like_count');
}

// A printed whole count without its separators: "6.317", "6 317" => "6317".
// A text that is no such figure is returned as it is.
function pg_sw_attr_plain_count($text)
{
    $text = (string)$text;
    if (!preg_match('/^\d{1,3}(?:[.,\'’\s\x{00A0}\x{202F}]\d{3})+$/u', $text)) return $text;
    return preg_replace('/\D+/u', '', $text);
}

// The tokens of a written attribute value, in order: the names inside
// {{...}} (the characters a binding keeps, no space).
function pg_sw_attr_tokens($value)
{
    if (strpos((string)$value, '{{') === false) return array();
    preg_match_all('/\{\{([A-Za-z0-9_-]+)\}\}/', (string)$value, $m);
    return $m[1];
}

// The carriers waiting for the element being drawn (_render_tree_node()
// writes them after it).
function &_pg_sw_attr_queue()
{
    static $queue = array();
    return $queue;
}

// The escaped value of attribute $name as written ($value), ready to stand
// between double quotes. Inside a widget render each allowed {{token}} is a
// placeholder whose carrier waits in the queue; a token the attribute or
// the token rules refuse prints nothing (fail closed). Outside a widget
// render, and for a value without a token, h($value).
function pg_sw_attr_value_html($name, $value)
{
    $value = (string)$value;
    if (strpos($value, '{{') === false || !pg_sw_finish_active()) return h($value);
    $parts = preg_split('/\{\{([A-Za-z0-9_-]+)\}\}/', $value, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($parts) || count($parts) < 2) return h($value);

    static $seq = 0;
    $name_ok = pg_sw_attr_name_ok($name);
    $nonce   = pg_sw_marker_nonce();
    $queue   = &_pg_sw_attr_queue();
    $out     = '';
    foreach ($parts as $i => $part) {
        if ($i % 2 === 0) {
            $out .= h($part);
            continue;
        }
        if (!$name_ok || !pg_sw_attr_token_ok($part)) continue;
        $k = ++$seq;
        $count   = in_array(strtolower(trim((string)$name)), pg_sw_attr_number_names(), true)
            && in_array(strtolower($part), pg_sw_attr_count_tokens(), true);
        $out    .= 'pgav-' . $nonce . '-' . $k . '-';
        // "pgan:" tells pg_sw_attr_resolve() that the attribute takes a number.
        $queue[] = '<!--pg-cv:' . $nonce . ':a' . $k . '-->' . ($count ? 'pgan:' : '') . '^^' . $part . '^^<!--/pg-cv:' . $nonce . ':a' . $k . '-->';
    }
    return $out;
}

// The number of carriers queued so far: the mark an element's drawing
// starts from.
function pg_sw_attr_mark()
{
    return count(_pg_sw_attr_queue());
}

// The carriers queued since $mark, taken out of the queue. The elements
// drawn inside an element take their own first, so what is left after its
// mark is the element's own.
function pg_sw_attr_take($mark)
{
    $queue = &_pg_sw_attr_queue();
    if (count($queue) <= $mark) return '';
    $out = implode('', array_slice($queue, $mark));
    array_splice($queue, $mark);
    return $out;
}

// The attribute stage of the finish pass: each placeholder of $nonce gets
// the value of its carrier as plain text (tags stripped, entities decoded,
// white space collapsed), escaped once. A placeholder pairs with the next
// carrier of its number the way brackets pair, so a record template drawn
// inside a copy of itself (a reply in its comment) reads its own. The
// carriers stay for the strip; a placeholder with no carrier reads as empty.
function pg_sw_attr_resolve($html, $nonce)
{
    if (!is_string($html) || strpos($html, 'pgav-' . $nonce . '-') === false) return $html;
    $place = 'pgav-' . $nonce . '-';
    $open  = '<!--pg-cv:' . $nonce . ':a';
    $close = '<!--/pg-cv:' . $nonce . ':a';

    // Every placeholder and carrier in document order.
    $events = array();
    $pos = 0;
    while (($at = strpos($html, $place, $pos)) !== false) {
        $p = $at + strlen($place);
        $e = strpos($html, '-', $p);
        if ($e !== false && $e > $p && ctype_digit(substr($html, $p, $e - $p))) {
            $events[] = array($at, 0, substr($html, $p, $e - $p), $e + 1);
            $pos = $e + 1;
        } else {
            $pos = $p;
        }
    }
    $pos = 0;
    while (($at = strpos($html, $open, $pos)) !== false) {
        $p = $at + strlen($open);
        $e = strpos($html, '-->', $p);
        if ($e === false) break;
        $k = substr($html, $p, $e - $p);
        $c = ctype_digit($k) ? strpos($html, $close . $k . '-->', $e + 3) : false;
        if ($c === false) {
            $pos = $e + 3;
            continue;
        }
        $events[] = array($at, 1, $k, substr($html, $e + 3, $c - $e - 3));
        $pos = $c;
    }
    usort($events, function ($a, $b) {
        return ($a[0] < $b[0]) ? -1 : (($a[0] > $b[0]) ? 1 : 0);
    });

    $stack  = array();
    $values = array();
    foreach ($events as $i => $ev) {
        if ($ev[1] === 0) {
            $stack[$ev[2]][] = $i;
        } elseif (!empty($stack[$ev[2]])) {
            $count = (strncmp($ev[3], 'pgan:', 5) === 0);
            $text  = pg_sw_cond_text(pg_sw_sweep_tokens($count ? substr($ev[3], 5) : $ev[3]));
            $values[array_pop($stack[$ev[2]])] = h($count ? pg_sw_attr_plain_count($text) : $text);
        }
    }

    $out  = '';
    $pos  = 0;
    $drop = '/\s(?:' . implode('|', pg_sw_attr_dropped_when_empty()) . ')="$/i';
    foreach ($events as $i => $ev) {
        if ($ev[1] !== 0) continue;
        $out  .= substr($html, $pos, $ev[0] - $pos);
        $value = isset($values[$i]) ? $values[$i] : '';
        $pos   = $ev[3];
        // A switch or a limit whose whole value is an empty token is left
        // out: required="" would still require, maxlength="" is invalid.
        if ($value === '' && substr($html, $pos, 1) === '"' && preg_match($drop, substr($out, -16), $m)) {
            $out = substr($out, 0, -strlen($m[0]));
            $pos++;
            continue;
        }
        $out .= $value;
    }
    return $out . substr($html, $pos);
}

// The attributes left out when their whole value is one {{token}} that is
// empty: the switches (any value turns them on) and the limits (an empty
// one is invalid, of an upload's types it says nothing), so a row's value
// decides whether a control has them.
function pg_sw_attr_dropped_when_empty()
{
    return array('required', 'multiple', 'checked', 'selected', 'disabled', 'readonly',
                 'maxlength', 'minlength', 'min', 'max', 'step', 'size', 'rows', 'cols', 'accept');
}

// ── The name of a quantity box ──────────────────────────────────────────
//
// A number box bound to `quantity` or `cart_qty` prints with no name of its
// own, and a screen reader says only its number. The name is written on the
// widget's finished output, where every label of the layout can be seen, so
// a saved layout needs no change and a name the layout gives is kept.

// The attributes of a start tag, names in lower case, values decoded.
function pg_sw_tag_attributes($tag)
{
    $out = array();
    if (!preg_match_all('~\s([^\s=>"\'/]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?~', (string)$tag, $m, PREG_SET_ORDER)) return $out;
    foreach ($m as $a) {
        $name = strtolower($a[1]);
        if (isset($out[$name])) continue;
        $value = isset($a[4]) ? $a[4] : (isset($a[3]) && $a[3] !== '' ? $a[3] : (isset($a[2]) ? $a[2] : ''));
        $out[$name] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return $out;
}

// Whether markup $html says anything to a screen reader: words, or a
// picture's alternative text or an aria-label inside it.
function pg_sw_markup_says($html)
{
    $html = preg_replace('~<!--.*?-->~s', '', (string)$html);
    if (preg_match('~\s(?:alt|aria-label)\s*=\s*(?:"\s*[^"\s]|\'\s*[^\'\s])~i', $html)) return true;
    return preg_match('/[^\s\x{00A0}]/u', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === 1;
}

/**
 * The visible inputs of $html that have no name: no label (by for or around
 * it), aria-label, aria-labelledby or title that says anything. Scripts and
 * comments are not read.
 *
 * @param string $html
 * @param string $name_re  pattern the input's name attribute must match
 * @return array of array(offset, tag, name attribute), in page order
 */
function pg_sw_unnamed_inputs($html, $name_re)
{
    $html = (string)$html;
    if (stripos($html, '<input') === false) return array();
    $re = '~<!--.*?-->|<(script|style|textarea)\b.*?</\1\s*>|</label\s*>|<(?:label|input)\b(?:[^>"\']++|"[^"]*"|\'[^\']*\')*+>~is';
    if (!preg_match_all($re, $html, $m, PREG_OFFSET_CAPTURE)) return array();

    $inputs = array();
    $for = array();
    $open = null;      // the label being read: array(for, content offset, its inputs)
    foreach ($m[0] as $hit) {
        list($tag, $at) = $hit;
        if (strncasecmp($tag, '<label', 6) === 0) {
            $attrs = pg_sw_tag_attributes($tag);
            $open = array(isset($attrs['for']) ? $attrs['for'] : '', $at + strlen($tag), array());
        } elseif (strncasecmp($tag, '</label', 7) === 0) {
            if ($open !== null && pg_sw_markup_says(substr($html, $open[1], $at - $open[1]))) {
                if ($open[0] !== '') {
                    $for[$open[0]] = true;
                } else {
                    // A label without for names the first control in it.
                    foreach (array_slice($open[2], 0, 1) as $i) $inputs[$i]['named'] = true;
                }
            }
            $open = null;
        } elseif (strncasecmp($tag, '<input', 6) === 0) {
            $attrs = pg_sw_tag_attributes($tag);
            if (strtolower(isset($attrs['type']) ? $attrs['type'] : '') === 'hidden') continue;
            $named = false;
            foreach (array('aria-label', 'aria-labelledby', 'title') as $a) {
                if (isset($attrs[$a]) && pg_sw_markup_says(h($attrs[$a]))) $named = true;
            }
            $inputs[] = array('at' => $at, 'tag' => $tag, 'attrs' => $attrs, 'named' => $named);
            if ($open !== null) $open[2][] = count($inputs) - 1;
        }
    }

    $out = array();
    foreach ($inputs as $input) {
        $name = isset($input['attrs']['name']) ? $input['attrs']['name'] : '';
        $type = strtolower(isset($input['attrs']['type']) ? $input['attrs']['type'] : 'text');
        if ($input['named'] || !in_array($type, array('number', 'text', 'tel'), true) || !preg_match($name_re, $name)) continue;
        if (isset($input['attrs']['id']) && isset($for[$input['attrs']['id']])) continue;
        $out[] = array($input['at'], $input['tag'], $name);
    }
    return $out;
}

// The name of a quantity box, plain text: "Quantity of <product>", so two
// rows are told apart, or "Quantity" where no product is known.
function pg_sw_quantity_label($product = '')
{
    $product = (string)pg_tr_data_text(trim((string)$product));
    return (string)(($product !== '') ? lang(array('string' => 'Quantity of {var:1}', 'vars' => array($product))) : lang('Quantity'));
}

// The name of the link that takes a row out of the cart, plain text: "Remove
// <product> from the cart", so two rows are told apart, or "Remove" where no
// product is known.
function pg_sw_remove_label($product = '')
{
    $product = (string)pg_tr_data_text(trim((string)$product));
    return (string)(($product !== '') ? lang(array('string' => 'Remove {var:1} from the cart', 'vars' => array($product))) : lang('Remove'));
}

// The name of a donation's amount box, plain text: "Amount: <product>".
function pg_sw_amount_label($product = '')
{
    $product = (string)pg_tr_data_text(trim((string)$product));
    return lang('Amount') . (($product !== '') ? ': ' . $product : '');
}

/**
 * Names every quantity box of $html that has no name. The box's name in the
 * form matches $name_re; the pattern's first group, when it has one, is the
 * row's id, looked up in the map $products gives for all the ids found.
 * "Quantity" alone where no product is known.
 *
 * @param string        $html      a widget's finished output
 * @param string        $name_re
 * @param callable|null $products  ids => array(id => product name)
 * @return string
 */
function pg_sw_name_quantity_boxes($html, $name_re, $products = null)
{
    $boxes = pg_sw_unnamed_inputs($html, $name_re);
    if (!$boxes) return $html;
    $ids = array();
    foreach ($boxes as $i => $box) {
        $ids[$i] = (preg_match($name_re, $box[2], $m) && isset($m[1])) ? (int)$m[1] : 0;
    }
    $wanted = array_values(array_unique(array_filter($ids)));
    $names = ($products !== null && $wanted) ? call_user_func($products, $wanted) : array();
    // From the last box to the first, so the offsets before it stay right.
    foreach (array_reverse($boxes, true) as $i => $box) {
        $product = isset($names[$ids[$i]]) ? trim((string)$names[$ids[$i]]) : '';
        $label = pg_sw_quantity_label($product);
        $tag = preg_replace('~\saria-label(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'))?(?=[\s/>])~i', '', $box[1]);
        $tag = substr($tag, 0, 6) . ' aria-label="' . h($label) . '"' . substr($tag, 6);
        $html = substr_replace($html, $tag, $box[0], strlen($box[1]));
    }
    return $html;
}

/**
 * Makes a text box with the digit keyboard of every number box of $html whose
 * name matches $name_re: a number box loses a comma typed in it ("1,5" is
 * sent as 15). Done on the finished output, so a saved layout needs no
 * change. min and max stay for the page's scripts; scripts and comments are
 * not read.
 *
 * @param string $html
 * @param string $name_re pattern the input's name attribute must match
 * @return string
 */
function pg_sw_quantity_boxes_as_text($html, $name_re)
{
    $html = (string)$html;
    if (stripos($html, 'number') === false) return $html;
    $re = '~<!--.*?-->|<(script|style|textarea)\b.*?</\1\s*>|<input\b(?:[^>"\']++|"[^"]*"|\'[^\']*\')*+>~is';
    $out = preg_replace_callback($re, function ($m) use ($name_re) {
        $tag = $m[0];
        if (strncasecmp($tag, '<input', 6) !== 0) return $tag;
        $attrs = pg_sw_tag_attributes($tag);
        if (strtolower($attrs['type'] ?? '') !== 'number' || !preg_match($name_re, $attrs['name'] ?? '')) return $tag;
        $tag = preg_replace('~\s(?:type|step|inputmode|autocomplete)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'>]+)~i', '', $tag);
        return substr($tag, 0, 6) . ' type="text" inputmode="numeric" autocomplete="off"' . substr($tag, 6);
    }, $html);
    return ($out === null) ? $html : $out;
}

// The names the cart shows for order lines $ids, by line id: the product's
// short description, else its name, else the name stored with the line.
function pg_sw_order_line_names($ids)
{
    $out = array();
    $ids = implode(',', array_map('intval', $ids));
    if ($ids === '') return $out;
    $rows = db_items(
        "SELECT order_items.id, order_items.product_name, products.name, products.short_description
         FROM order_items
         LEFT JOIN products ON products.id = order_items.product_id
         WHERE order_items.id IN ($ids)"
    );
    foreach ($rows as $r) {
        foreach (array('short_description', 'name', 'product_name') as $k) {
            if (trim((string)$r[$k]) === '') continue;
            $out[(int)$r['id']] = (string)$r[$k];
            break;
        }
    }
    return $out;
}
