<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: conditions on the facts of the visit and on
// the record the page opens, for elements of a page outside any system
// widget.
//
// Loaded by functions.php through require_once, never on its own.
//
// A node outside a widget whose every value condition (show_if, show_if_2,
// show_if_3, widgets_conditions.php) reads one of the visit's facts is drawn
// between two markers, which the stored page body keeps:
//   <!--pg-pf:ID:SPEC--> node <!--/pg-pf:ID-->
// SPEC is the conditions as URL-safe base64 JSON. Every request decides the
// markers once its widgets are drawn (get_page_content.php,
// pg_page_facts_apply()): a span whose test holds keeps its node, the
// others go. The facts choose which element shows and are never printed.
// A page answer a cache may keep is drawn for a visitor who is signed out
// with an empty cart (page_cache.php bypasses a signed-in session and one
// holding an order), so a kept copy is right for everyone it is served to.
// The audience facts (page_audience.php) say themselves how a page that
// reads them may be kept.
//
// A value of the page's record bound to an element outside a widget is
// printed: the stored body keeps a placeholder (pg_page_record_bind_props())
// that every request fills, escaped, once the widgets are drawn.
//
// The year of a copyright line is renewed by the same pass: the text keeps
// it as a marked year (pg_year_live()) and the page prints the year of the
// day it is read.

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The facts of the visit a page condition may read: whether the visitor is
// signed in, whether the cart holds a product, how many it holds; and one of
// the shop, the same for everyone: whether buyers can withdraw from an order
// online (read only when a condition names it); and one of the page: the
// address of the feed it has by its page type (page_feed_icon.php), which a
// link may also open (pg_page_record_bind_props()), and whether the page
// shows share buttons where its element for them stands
// (page_share_buttons.php). A yes is
// '1', a no and a count of zero are '' (as an entity's yes/no and zero,
// widgets_entity_fields.php), so not_empty / empty read them.
function pg_page_fact_tokens()
{
    return array('__visit_signed_in', '__visit_cart_has_items', '__visit_cart_count', '__shop_withdrawal_online', '__page_feed', '__page_share');
}

// The record a page opens by its address: the product of a product page,
// the event of an event page, the record of a form record page. Its widget
// publishes it while it draws (pg_page_record_publish()); an element
// anywhere on the page may be shown by whether it was found
// (__record_found) and by its allow-listed values, each read as
// __record<token> (__record__is_free_shipping). The values come from
// pg_sw_entity_fields(), the same allow-list the widget offers. Output that
// depends on them depends on the address alone, so a cached copy stays
// right.
function pg_page_record_entities()
{
    return array('product', 'calendar_event', 'form_record');
}

// The record tokens a page condition may read.
function pg_page_record_tokens()
{
    $out = array('__record_found');
    foreach (pg_page_record_entities() as $entity) {
        foreach (array_keys(pg_sw_entity_fields($entity)) as $token) $out[] = '__record' . $token;
    }
    return array_values(array_unique($out));
}

// Whether $token names a form record's field by name
// (__record__field_<name>, pg_sw_entity_field_values()). Fields are the
// form's own, so the token is matched by its shape, not by a list.
function pg_page_record_field_token($token)
{
    return is_string($token) && (bool)preg_match('/^__record__field_[a-z0-9_]+$/', $token);
}

// The record slot of the page being drawn: null while no widget published
// one, else array('entity' => ..., 'values' => token => value, or null for
// a record the address named and the widget did not find).
function &_pg_page_record_slot()
{
    static $slot = null;
    return $slot;
}

// The record of the page, published by the widget that opens it. The first
// one counts: a second detail widget on the page does not change it.
// $data_rows: a form record's rows (name, label, type and rules of each
// field), for the conditions on a renamed option.
function pg_page_record_publish($entity, $values, $data_rows = array())
{
    $slot = &_pg_page_record_slot();
    if ($slot !== null || !in_array($entity, pg_page_record_entities(), true)) return;
    $slot = array('entity' => $entity, 'values' => is_array($values) ? $values : null,
        'rows' => array_filter((array)$data_rows, function ($row) { return strpos((string)($row['field_rules'] ?? ''), '"earlier"') !== false; }));
}

// The renamed options of the published form record's fields by its field
// tokens: token => (earlier value => today's value).
function pg_page_record_options()
{
    $slot = _pg_page_record_slot();
    $out = array();
    foreach (is_array($slot) ? $slot['rows'] : array() as $row) {
        $out['__record__field_' . preg_replace('/[^a-z0-9_]/', '', mb_strtolower((string)($row['field_name'] ?? ''), 'UTF-8'))]
            = pg_cf_option_earlier(array('type' => $row['field_type'], 'rules' => $row['field_rules']));
    }
    return $out;
}

// A page draw starts with no record and gives back the slot it found when
// it ends (pg_page_record_end()): an e-mail drawn while a page is drawn
// keeps neither's record.
function pg_page_record_begin()
{
    $slot = &_pg_page_record_slot();
    $depth = &_pg_page_record_depth();
    $depth++;
    $prev = $slot;
    $slot = null;
    return $prev;
}

function pg_page_record_end($prev)
{
    $slot = &_pg_page_record_slot();
    $depth = &_pg_page_record_depth();
    if ($depth > 0) $depth--;
    $slot = $prev;
}

// How many page passes are open (pg_page_record_begin() not yet ended).
function &_pg_page_record_depth()
{
    static $depth = 0;
    return $depth;
}

// Whether a page pass is drawing now: its record placeholders are marked
// (pg_page_record_mark()) and only marked ones are filled.
function pg_page_record_pass_open()
{
    return _pg_page_record_depth() > 0;
}

// The mark of this request's record placeholders: twelve random hex
// characters, the same for the whole request. Text a visitor wrote (a
// comment, a form answer) is drawn into the page before the placeholders
// are filled; a {pg-rv:...} typed there carries no mark, so it stays the
// visitor's own text and never prints a value of the record the page's
// design did not show.
function pg_page_record_nonce()
{
    static $nonce = null;
    if ($nonce === null) $nonce = bin2hex(random_bytes(6));
    return $nonce;
}

// $html with every record placeholder marked with $nonce
// (pg_page_record_nonce() when null): {pg-rv:TOKEN} becomes
// {pg-rv.NONCE:TOKEN}. Run on what the page's design drew (the stored body,
// a shared component's tree) before any widget adds its output. Pure for a
// given $nonce.
function pg_page_record_mark($html, $nonce = null)
{
    $html = (string)$html;
    if (strpos($html, '{pg-r') === false) return $html;
    if ($nonce === null) $nonce = pg_page_record_nonce();
    if (!preg_match('/^[0-9a-f]{12}$/', (string)$nonce)) return $html;
    return preg_replace('/\{pg-r([vuh]):(__record__[a-z0-9_]+|__page_feed|__page_share)\}/', '{pg-r$1.' . $nonce . ':$2}', $html);
}

// The record tokens with the published record's values: every token is
// there, '' when there is no record or it does not have the value; a form
// record's fields by name besides.
function pg_page_record_values()
{
    $slot = _pg_page_record_slot();
    $out = array_fill_keys(pg_page_record_tokens(), '');
    if (is_array($slot) && is_array($slot['values'])) {
        $out['__record_found'] = '1';
        foreach (array_keys(pg_sw_entity_fields($slot['entity'])) as $token) {
            if (isset($slot['values'][$token]) && is_scalar($slot['values'][$token])) {
                $out['__record' . $token] = (string)$slot['values'][$token];
            }
        }
        if ($slot['entity'] === 'form_record') {
            foreach ($slot['values'] as $token => $value) {
                if (is_scalar($value) && pg_page_record_field_token('__record' . $token)) $out['__record' . $token] = (string)$value;
            }
        }
    }
    return $out;
}

// The record values an element outside a widget may print: every record
// token but __record_found (W17). A yes/no value prints '1'; the editor
// offers it as a condition only.
function pg_page_record_value_tokens()
{
    return array_values(array_diff(pg_page_record_tokens(), array('__record_found')));
}

// $props of a node drawn outside any widget with each binding that names a
// value of the page's record (a text, a link's address, a picture's address
// or its alt text) turned into a placeholder the stored body keeps:
// {pg-rv:TOKEN} for a text, {pg-ru:TOKEN} for an address. A link's address
// may also name the page's own feed (__page_feed), and a Custom HTML
// element the page's share buttons: {pg-rh:__page_share}. Every request
// fills it (pg_page_record_fill()); the binding is taken off, so the
// widget's own binding pass never sees it. Plain characters, so they pass
// h() in an attribute as they are. $rich: the node prints its text as
// written, and the value takes the place of the words its markup wraps
// (pg_binding_text_slot()).
function pg_page_record_bind_props($props, $rich = false)
{
    if (empty($props['_bindings']) || !is_array($props['_bindings'])) return $props;
    static $slots = array('text' => 'rv', 'alt' => 'rv', 'href' => 'ru', 'src' => 'ru');
    $tokens = null;
    foreach ($props['_bindings'] as $prop => $token) {
        $feed = ($prop === 'href' && $token === '__page_feed');
        if ($prop === 'html' && $token === '__page_share') {
            $props['html'] = '{pg-rh:__page_share}';
            unset($props['_bindings'][$prop]);
            continue;
        }
        if (!isset($slots[$prop]) || !is_string($token) || (!$feed && strpos($token, '__record__') !== 0)) continue;
        if ($tokens === null) $tokens = pg_page_record_value_tokens();
        $token = strtolower($token);
        if (!$feed && !in_array($token, $tokens, true) && !pg_page_record_field_token($token)) continue;
        $slot = '{pg-' . $slots[$prop] . ':' . $token . '}';
        $props[$prop] = ($rich && $prop === 'text' && isset($props['text'])) ? pg_binding_text_slot($props['text'], $slot) : $slot;
        unset($props['_bindings'][$prop]);
        if (isset($props['_bindFormats'][$prop])) unset($props['_bindFormats'][$prop]);
        if (isset($props['_bindParams'][$prop])) unset($props['_bindParams'][$prop]);
    }
    if (empty($props['_bindings'])) unset($props['_bindings']);

    return $props;
}

// $html with every record value placeholder filled from $values
// (pg_page_record_values()), escaped once: a text as it is, an address only
// when it is an http(s) or site address, else empty. A placeholder of a
// token not in $values is emptied. With $nonce only the placeholders marked
// with it are filled (pg_page_record_mark()); an unmarked one is text a
// visitor typed and stays as it is. The share buttons' placeholder stays
// when the page shows them: get_page_content.php prints them in it.
function pg_page_record_fill($html, $values, $nonce = null)
{
    if (strpos($html, '{pg-r') === false) return $html;
    $mark = ($nonce === null) ? '' : '\.' . preg_quote((string)$nonce, '/');
    if (!preg_match_all('/\{pg-r([vuh])' . $mark . ':(__record__[a-z0-9_]+|__page_feed|__page_share)\}/', $html, $m, PREG_SET_ORDER)) return $html;
    $map = array();
    foreach ($m as $hit) {
        $value = isset($values[$hit[2]]) ? (string)$values[$hit[2]] : '';
        if ($hit[1] === 'h') {
            $map[$hit[0]] = ($hit[2] === '__page_share' && $value !== '') ? $hit[0] : '';
            continue;
        }
        if ($hit[1] === 'u' && !preg_match('#^(https?://|/)#i', $value)) $value = '';
        $map[$hit[0]] = h($value);
    }

    return strtr($html, $map);
}

// Whether every condition of $cond (pg_sw_cond_specs()) reads a fact of
// the visit or the page's record. A node that mixes one with any other
// value draws as before.
function pg_page_fact_spec($cond)
{
    if (!is_array($cond) || empty($cond['conds'])) return false;
    $facts = array_merge(pg_page_fact_tokens(), pg_page_record_tokens());
    foreach ($cond['conds'] as $c) {
        $token = strtolower((string)$c['token']);
        if (!in_array($token, $facts, true) && !pg_page_record_field_token($token) && (pg_audience_token_kind($token) === '')) return false;
    }
    return true;
}

// Whether a node outside a widget is drawn nowhere: its conditions cannot
// be evaluated (pg_sw_cond_specs() false: a compared text left empty, an
// operator or a join it does not know, a later row without the first) and
// every row it names reads a fact of the visit, the page's record or the
// audience. Such a node is meant for some visitors only, so it fails closed
// as it does inside a widget, instead of showing to everyone. A node whose
// rows name any other value draws as before.
function pg_page_fact_unreadable($props)
{
    if (pg_sw_cond_specs($props) !== false) return false;
    $facts = array_merge(pg_page_fact_tokens(), pg_page_record_tokens());
    $named = false;
    foreach (pg_sw_cond_names() as $name) {
        $raw = isset($props['_bindings'][$name]) ? $props['_bindings'][$name] : null;
        if ($raw === null || $raw === '' || $raw === false) continue;
        if (!is_string($raw)) return false;
        $token = strtolower(preg_replace('/[^a-z0-9_\-]/i', '', $raw));
        if (!in_array($token, $facts, true) && !pg_page_record_field_token($token) && (pg_audience_token_kind($token) === '')) return false;
        $named = true;
    }
    return $named;
}

// $html between the markers of $cond. The span's id is drawn from its
// conditions and its node, not a counter: a stored body drawn at save time
// and a shared component drawn now would count from 1 both, and a body
// drawn again from the same tree comes out the same. A span cannot hold one
// with its own id (what it holds is shorter); siblings with one pair in
// turn.
function pg_page_fact_wrap($html, $cond)
{
    $tests = array();
    foreach ($cond['conds'] as $c) $tests[] = array(strtolower((string)$c['token']), (string)$c['op'], (string)$c['operand']);
    $spec = rtrim(strtr(base64_encode(json_encode(array('j' => ($cond['join'] === 'any') ? 'any' : 'all', 'c' => $tests))), '+/', '-_'), '=');
    $n = substr(sha1($spec . "\n" . $html), 0, 12);
    return '<!--pg-pf:' . $n . ':' . $spec . '-->' . $html . '<!--/pg-pf:' . $n . '-->';
}

// Whether the span's SPEC holds for $values (token => value): false when it
// cannot be read, names another value or an operator that does not exist.
// A form record field the record does not have reads as ''.
// $options: pg_page_record_options(); a text compared that a renamed option
// had reads as the option's value of today, as the value does.
function pg_page_fact_holds($spec, $values, $options = array())
{
    $b64 = strtr((string)$spec, '-_', '+/');
    $pad = strlen($b64) % 4;
    if ($pad) $b64 .= str_repeat('=', 4 - $pad);
    $json = base64_decode($b64, true);
    $data = ($json === false) ? null : json_decode($json, true);
    if (!is_array($data) || empty($data['c']) || !is_array($data['c'])) return false;

    $ops = pg_sw_cond_ops();
    $tests = array();
    foreach ($data['c'] as $t) {
        if (!is_array($t) || count($t) !== 3) return false;
        list($token, $op, $operand) = array_map('strval', $t);
        if (!array_key_exists($token, $values) && pg_page_record_field_token($token)) $values[$token] = '';
        if (!array_key_exists($token, $values) || !isset($ops[$op])) return false;
        if ($ops[$op]['operand'] && trim($operand) === '') return false;
        $tests[] = array($op, (string)$values[$token], (string)($options[$token][trim($operand)] ?? $operand));
    }
    return pg_sw_cond_eval_all((isset($data['j']) && $data['j'] === 'any') ? 'any' : 'all', $tests);
}

// $html with every page condition decided for $values: a span that holds
// keeps its node, one that does not goes; an open marker without its close
// is dropped and its node shows. Spans are found with strpos(), outermost
// first; a span kept is read again from its start, so the spans inside it
// are decided too.
function pg_page_facts_resolve($html, $values)
{
    $open = '<!--pg-pf:';
    $options = pg_page_record_options();
    $pos = 0;
    while (($pos = strpos($html, $open, $pos)) !== false) {
        $head_end = strpos($html, '-->', $pos);
        if ($head_end === false) break;
        $head = substr($html, $pos + strlen($open), $head_end - $pos - strlen($open));
        $parts = explode(':', $head, 2);
        $close = ((count($parts) === 2) && preg_match('/^[0-9a-f]{12}$/', $parts[0])) ? '<!--/pg-pf:' . $parts[0] . '-->' : '';
        $close_at = ($close !== '') ? strpos($html, $close, $head_end) : false;
        if ($close_at === false) {
            $html = substr($html, 0, $pos) . substr($html, $head_end + 3);
            continue;
        }
        $inner = substr($html, $head_end + 3, $close_at - $head_end - 3);
        $keep = pg_page_fact_holds($parts[1], $values, $options) ? $inner : '';
        $html = substr($html, 0, $pos) . $keep . substr($html, $close_at + strlen($close));
    }
    return $html;
}

// Whether the page is drawn for no visit: an e-mail, a page drawn for the
// search index or the SEO score.
function pg_page_fact_background($email = false)
{
    return $email
        || (function_exists('pg_seo_rendering') && pg_seo_rendering())
        || (defined('UPDATE_SEARCH_INDEX') && UPDATE_SEARCH_INDEX === true);
}

// The facts of this visit (pg_page_fact_tokens()). An e-mail, a page drawn
// for the search index or the SEO score belongs to no visit: signed out,
// nothing in the cart.
function pg_page_fact_values($email = false)
{
    $background = pg_page_fact_background($email);
    $signed_in = !$background && defined('USER_LOGGED_IN') && (USER_LOGGED_IN === true);
    $count = 0;
    $order_id = (!$background && isset($_SESSION['ecommerce']['order_id'])) ? (int)$_SESSION['ecommerce']['order_id'] : 0;
    if ($order_id > 0 && defined('ECOMMERCE') && ECOMMERCE === true) {
        $row = db_item("SELECT SUM(quantity) AS qty FROM order_items WHERE order_id = '" . $order_id . "'" . pg_order_item_active_sql());
        if (is_array($row)) $count = max(0, (int)$row['qty']);
    }
    return array(
        '__visit_signed_in'      => $signed_in ? '1' : '',
        '__visit_cart_has_items' => ($count > 0) ? '1' : '',
        '__visit_cart_count'     => ($count > 0) ? (string)$count : '',
    ) + pg_page_record_values();
}

// Whether a condition or a link's address in $html reads the fact $token.
function pg_page_fact_named($html, $token)
{
    if (strpos($html, ':' . $token . '}') !== false) return true;
    preg_match_all('/<!--pg-pf:[0-9a-f]{12}:([A-Za-z0-9_-]+)-->/', $html, $found);
    foreach (array_unique($found[1]) as $spec) {
        if (strpos((string)base64_decode(strtr($spec, '-_', '+/')), '"' . $token . '"') !== false) return true;
    }
    return false;
}

// The shop's facts the conditions in $html read, token => value.
function pg_page_shop_values_for($html)
{
    if (!pg_page_fact_named($html, '__shop_withdrawal_online')) return array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_online.php');
    // In one read with the switch every page asks for its picture.
    pg_config_text_ahead(array('share_card', 'withdrawal_online'));
    return array('__shop_withdrawal_online' => pg_withdrawal_online_on() ? '1' : '');
}

// $text with the {{year}} of a copyright line (© {{year}}, © 2019–{{year}})
// as a marked year, which pg_year_live() renews: digits in an element that
// names them, so every reader of the stored text sees a year. Any other
// {{year}} is left for the caller to fill as plain digits. $text is a text
// printed as markup.
function pg_year_mark($text, $year)
{
    $text = (string)$text;
    if (strpos($text, '{{year}}') === false) return $text;
    $out = preg_replace('/((?:©|&copy;)(?:\s|&nbsp;)*(?:(?:19|20)\d{2}\s*(?:[–—-]|&[nm]dash;)\s*)?)\{\{year\}\}/iu',
        '$1<span data-pg-year="' . (int)$year . '">' . (int)$year . '</span>', $text);
    return is_string($out) ? $out : $text;
}

// $html with every marked year brought to $year (this year in the site's
// time zone when null). A marked year lives while its words hold the year
// its attribute names, the last one when they hold it twice; words that do
// not are what a person typed over it and stay as they are.
// $keep: a text of the design or a drawing that is stored; the mark stays
// and names the new year. Without it (a page being answered) the mark goes,
// with its element when that carries nothing else.
function pg_year_live($html, $keep = true, $year = null)
{
    $html = (string)$html;
    if (strpos($html, 'data-pg-year') === false) return $html;
    $year = ($year === null) ? date('Y') : (string)(int)$year;
    $out = preg_replace_callback('/<span\b([^<>]*?)\sdata-pg-year=(["\'])(\d{4})\2([^<>]*)>((?:[^<]++|<(?!\/?span\b))*+)<\/span>/i', function ($m) use ($keep, $year) {
        $words = $m[5];
        $lives = preg_match_all('/<[^>]*>(*SKIP)(*FAIL)|(?<!\d)' . $m[3] . '(?!\d)/', $words, $hits, PREG_OFFSET_CAPTURE);
        if ($lives) {
            $last = end($hits[0]);
            $words = substr_replace($words, $year, $last[1], 4);
        }
        $rest = $m[1] . $m[4];
        if ($lives && $keep) return '<span' . $m[1] . ' data-pg-year="' . $year . '"' . $m[4] . '>' . $words . '</span>';
        return (trim($rest) === '') ? $words : '<span' . $rest . '>' . $words . '</span>';
    }, $html);
    return is_string($out) ? $out : $html;
}

// The page conditions of a drawn page decided for this visit, the marked
// years renewed, then the record's values filled in; the facts are read only when the page holds a
// condition, the audience values (page_audience.php) only those its
// conditions name. $page: the facts of the drawn page itself, token => value
// (__page_feed, __page_share); a drawing that gives none has no feed and no
// share buttons.
function pg_page_facts_apply($html, $email = false, $page = array())
{
    $background = pg_page_fact_background($email);
    $page += array('__page_feed' => '', '__page_share' => '');
    if (strpos($html, '<!--pg-pf:') !== false) {
        $html = pg_page_facts_resolve($html, $page + pg_page_fact_values($email) + pg_page_shop_values_for($html) + pg_audience_values_for($html, $background));
    }
    $html = pg_year_live($html, false);
    $nonce = pg_page_record_pass_open() ? pg_page_record_nonce() : null;
    // An e-mail prints a chosen option's text where a reader reads it.
    if ($email && strpos($html, '{pg-rv') !== false) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_mail_options.php');
        $slot = _pg_page_record_slot();
        $html = pg_form_mail_option_record($html, is_array($slot) ? $slot['values'] : array(), $nonce);
    }
    return pg_page_record_fill($html, $page + pg_page_record_values(), $nonce);
}
