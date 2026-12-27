<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the typed fill of system widget tokens.
//
// Loaded by functions.php through require_once, never on its own.
//
// A bound value may carry a format after its token, written by
// _apply_bindings() from props._bindFormats:
//
//   ^^__event_date^^%%Y-m-d%%      a date format, as the form views read it
//   ^^section^^%%upper%%            a text filter
//   ^^__price^^%%number:2%%         a filter that takes a number
//   ^^__excerpt^^%%truncate:120 nl2br%%   filters run left to right
//
// The suffix is a filter chain when every space-separated word in it is a
// filter of pg_sw_fill_filters(); anything else is a date format, as it was
// before filters existed, so a stored tree keeps its meaning. The fills
// replace the token and its suffix in one pass and never print the suffix.
// A value reaches a filter as plain text (an escaped value is decoded
// first) and leaves it escaped once; a value holding markup (a raw key, a
// link list, a relative date's tooltip) is never filtered.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The text filters, in the order the editor lists them: whether each takes
// a number (name:N) and the range that number is clamped to.
function pg_sw_fill_filters()
{
    return array(
        'upper'      => array('arg' => false),
        'lower'      => array('arg' => false),
        'capitalize' => array('arg' => false),
        'number'     => array('arg' => true, 'min' => 0, 'max' => 6),
        'figure'     => array('arg' => false),
        'truncate'   => array('arg' => true, 'min' => 1, 'max' => 1000),
        'yesno'      => array('arg' => false),
        'nl2br'      => array('arg' => false),
        'url'        => array('arg' => false),
    );
}

// The filters a suffix names, as array(array(name, number or null), ...),
// or null when the suffix is not a filter chain: then it is a date format
// ('d.m.Y', 'j F Y, H:i', 'relative') or empty. Each word is a known filter,
// written 'name' or 'name:N' as the filter requires; one word that is not
// makes the whole suffix a date format. A no-break space, which the
// rich-text editor writes for a second space, separates words too.
function pg_sw_fill_parse($mods)
{
    $mods = trim(str_replace("\xC2\xA0", ' ', (string)$mods), ' ');
    if ($mods === '') return null;

    $known   = pg_sw_fill_filters();
    $filters = array();
    foreach (preg_split('/ +/', $mods) as $word) {
        if (!preg_match('/^([a-z][a-z0-9]*)(?::([0-9]+))?$/', $word, $m) || !isset($known[$m[1]])) return null;
        $filter  = $known[$m[1]];
        $has_arg = isset($m[2]) && $m[2] !== '';
        if ($has_arg !== $filter['arg']) return null;

        $arg = null;
        if ($has_arg) {
            // Nine digits fit an int everywhere; a longer number is above
            // every range anyway.
            $n   = (strlen(ltrim($m[2], '0')) > 9) ? $filter['max'] : (int)$m[2];
            $arg = max($filter['min'], min($filter['max'], $n));
        }
        $filters[] = array($m[1], $arg);
    }
    return $filters;
}

// Whether $lang ('tr', 'tr-TR', 'az') writes the Turkish i: a dotted i with
// the capital İ and a dotless ı with the capital I.
function _pg_sw_fill_turkic($lang)
{
    $base = strtolower((string)preg_replace('/[-_].*$/', '', (string)$lang));
    return ($base === 'tr' || $base === 'az');
}

// $text in capitals ('upper'), small letters ('lower'), or with its first
// letter a capital ('capitalize'; the letters before it, a quote or a
// figure, stay). In Turkish and Azerbaijani the i pairs are mapped first, so
// 'istanbul' gives 'İSTANBUL' and 'IRMAK' gives 'ırmak'; mbstring alone
// would give 'ISTANBUL' and 'irmak'.
function pg_sw_fill_case($text, $mode, $lang)
{
    $text   = (string)$text;
    $turkic = _pg_sw_fill_turkic($lang);

    if ($mode === 'upper') {
        if ($turkic) $text = str_replace(array('i', 'ı'), array('İ', 'I'), $text);
        return mb_strtoupper($text, 'UTF-8');
    }
    if ($mode === 'lower') {
        if ($turkic) $text = str_replace(array('İ', 'I'), array('i', 'ı'), $text);
        return mb_strtolower($text, 'UTF-8');
    }
    if ($mode === 'capitalize') {
        $out = preg_replace_callback('/^(\P{L}*)(\p{L})/u', function ($m) use ($lang) {
            return $m[1] . pg_sw_fill_case($m[2], 'upper', $lang);
        }, $text);
        // Not valid UTF-8: the text as it is rather than nothing.
        return ($out === null) ? $text : $out;
    }
    return $text;
}

// Plain $text through $filters (pg_sw_fill_parse()), left to right, then
// escaped once; line breaks, when asked, are added after the escaping. Its
// carets are written as &#94; too, as the comments widget and the list
// filters write a visitor's text, so a filtered value never forms a
// ^^token^^ that a later fill or the sweep would act on.
//
//   number    the figure the text shows (pg_sw_cond_number(): '-₺12,50',
//             '1.234,56') written with the site's separators and N
//             decimals; a text that shows no number stays as it is
//   figure    a stored number with the marks of the page's language, its
//             digits and decimals as stored (pg_sw_fill_figure())
//   truncate  the first N characters and '…', only when it cut
//   yesno     No for '', 0, no, false, off and the word for No of each
//             language the site ships (pg_sw_fill_no_words()), else Yes
//   url       the text encoded for an address (rawurlencode())
function pg_sw_fill_apply($text, $filters, $lang)
{
    $text  = (string)$text;
    $nl2br = false;
    foreach ((array)$filters as $filter) {
        $name = isset($filter[0]) ? $filter[0] : '';
        $arg  = isset($filter[1]) ? (int)$filter[1] : 0;
        switch ($name) {
            case 'upper':
            case 'lower':
            case 'capitalize':
                $text = pg_sw_fill_case($text, $name, $lang);
                break;

            case 'number':
                $n = pg_sw_cond_number($text);
                if ($n !== null) $text = pg_format_number($n, $arg);
                break;

            case 'figure':
                $text = pg_sw_fill_figure($text);
                break;

            case 'truncate':
                if (mb_strlen($text, 'UTF-8') > $arg) $text = mb_substr($text, 0, $arg, 'UTF-8') . '…';
                break;

            case 'yesno':
                $text = in_array(pg_sw_cond_fold(trim($text)), pg_sw_fill_no_words(), true) ? lang('No') : lang('Yes');
                break;

            case 'url':
                $text = rawurlencode($text);
                break;

            case 'nl2br':
                $nl2br = true;
                break;
        }
    }

    $html = str_replace('^', '&#94;', h($text));
    return $nl2br ? nl2br($html) : $html;
}

// A stored number ('-12500.50') with the marks of the page's language
// (pg_number_separators()): grouped as text, so no decimal is rounded, added
// or lost, however long the number. Anything else comes back as it is: a
// text, several values in one, a code with a leading zero. Plain text in,
// plain text out.
function pg_sw_fill_figure($text)
{
    $text = (string)$text;
    if (!preg_match('/^(-?)(0|[1-9][0-9]*)(?:\.([0-9]+))?$/D', trim($text), $m)) return $text;
    $marks = pg_number_separators();
    $whole = implode($marks['thousands'], array_map('strrev', array_reverse(str_split(strrev($m[2]), 3))));
    return $m[1] . $whole . (isset($m[3]) ? $marks['decimal'] . $m[3] : '');
}

// The tokens, in small letters, that a text of the design tree $node is
// bound to with the figure filter. Pure.
function pg_sw_fill_figure_tokens($node)
{
    if (!is_array($node)) return array();
    $out   = array();
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    $token = (isset($props['_bindings']['text']) && is_string($props['_bindings']['text'])) ? $props['_bindings']['text'] : '';
    $mods  = (isset($props['_bindFormats']['text']) && is_string($props['_bindFormats']['text'])) ? $props['_bindFormats']['text'] : '';
    if ($token !== '' && in_array('figure', array_column((array)pg_sw_fill_parse($mods), 0), true)) {
        $out[] = mb_strtolower($token, 'UTF-8');
    }
    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
        $out = array_merge($out, pg_sw_fill_figure_tokens($child));
    }
    return array_values(array_unique($out));
}

// The fields the feed of the list widget $sid writes as figures: those the
// widget's own layout does, the components placed in it included. Another
// widget placed in it shows other records and keeps its choice to itself.
function pg_sw_feed_figure_tokens($sid)
{
    $out   = array();
    $sid   = (int)$sid;
    $seen  = array($sid => true);
    $level = ($sid > 0) ? array($sid) : array();
    // Eight levels, the depth a page draws (_expand_shared_refs()).
    for ($depth = 0; $depth < 8 && $level; $depth++) {
        $rows  = db_items("SELECT id, tree_json, system_region_config FROM shared_components WHERE id IN (" . implode(',', $level) . ")");
        $level = array();
        foreach ((array)$rows as $row) {
            if (!is_array($row)) continue;
            $cfg = json_decode((string)$row['system_region_config'], true);
            if ((int)$row['id'] !== $sid && is_array($cfg) && $cfg) continue;
            $tree = json_decode((string)$row['tree_json'], true);
            if (!is_array($tree)) continue;
            $out  = array_merge($out, pg_sw_fill_figure_tokens($tree));
            $kids = array();
            _vt_collect_shared_ids($tree, $kids);
            foreach (array_keys($kids) as $kid) {
                if (!isset($seen[$kid])) $level[] = (int)$kid;
                $seen[$kid] = true;
            }
        }
    }
    return array_values(array_unique($out));
}

// The values yesno reads as No, folded as pg_sw_cond_fold() folds them
// (any case, the Turkish i pairs alike): the empty value, 0, the English
// words a switch is stored as, and the word for No of each language the
// site ships (includes/local: tr Hayır, de Nein) and of the page's, so a
// choice a visitor answered in the site's language reads the same.
function pg_sw_fill_no_words()
{
    $words = array('', '0', 'no', 'false', 'off', 'hayir', 'nein');
    $page  = pg_sw_cond_fold(lang('No'));
    if (!in_array($page, $words, true)) $words[] = $page;
    return $words;
}

// The language a filter writes letters in: the page's, or the language the
// pages are written in.
function pg_sw_fill_lang()
{
    $lang = function_exists('pg_tr_language') ? pg_tr_language() : '';
    if ($lang === '' && function_exists('pg_tr_source_language')) $lang = pg_tr_source_language();
    return $lang;
}

// What an escaped value shows with its suffix $mods (what stood between
// %%...%%, entities decoded). The suffix itself never shows.
//
// A filter chain filters the value read as plain text. A value holding
// markup comes back as it is, except the line breaks the form views write
// into a multi-line value (prepare_form_data_for_output()): those are read
// as line breaks and written back after the filters.
//
// A date format formats $typed = array('type' => 'date' | 'date and time',
// 'data' => 'Y-m-d[ H:i:s]') the way the form views do, 'relative'
// included; a value without one comes back as it is.
function pg_sw_fill_value($escaped, $mods, $typed = null)
{
    $escaped = (string)$escaped;
    $filters = pg_sw_fill_parse($mods);

    if ($filters !== null) {
        $breaks = false;
        $plain  = $escaped;
        if (strpos($plain, '<') !== false) {
            $plain  = (string)preg_replace('#<br />(\r\n|\n\r|\n|\r)#', '$1', $plain);
            $breaks = ($plain !== $escaped);
            if (strpos($plain, '<') !== false) return $escaped;
        }
        $plain = html_entity_decode($plain, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($breaks) {
            $asked = false;
            foreach ($filters as $filter) $asked = $asked || ($filter[0] === 'nl2br');
            if (!$asked) $filters[] = array('nl2br', null);
        }
        return pg_sw_fill_apply($plain, $filters, pg_sw_fill_lang());
    }

    $format = (string)$mods;
    if ($format !== '' && is_array($typed) && isset($typed['type'], $typed['data'])
        && ($typed['type'] === 'date' || $typed['type'] === 'date and time')) {
        return (string)prepare_form_data_for_output((string)$typed['data'], $typed['type'], true, $format);
    }
    return $escaped;
}

// Fill ^^token^^ slots, with their %%...%% suffix, from an already-escaped
// map in one pass: a value is never read again, as with strtr(). A key of
// $values (exact case) gives its value through pg_sw_fill_value() when a
// suffix follows, else the value. $typed names the keys that hold a date
// (key => array('type', 'data')) for a date format. Any other token comes
// back as it was, suffix included, for the caller's sweep.
function pg_sw_fill_typed($html, $values, $typed = array())
{
    if (!is_string($html) || $html === '' || !$values) return $html;
    if (!is_array($typed)) $typed = array();

    $out = preg_replace_callback('/\^\^([^\^]+?)\^\^(?:%%(.*?)%%)?/', function ($m) use ($values, $typed) {
        $key = $m[1];
        if (!array_key_exists($key, $values)) return $m[0];
        $value = (string)$values[$key];
        if (!isset($m[2])) return $value;
        // A format typed into the rich-text editor may carry entities, a
        // no-break space (&nbsp;) too: each is read as its character.
        return pg_sw_fill_value($value, html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), isset($typed[$key]) ? $typed[$key] : null);
    }, $html);

    return ($out === null) ? $html : $out;
}

// Fill ^^token^^ slots from an already-escaped map the way the shop widgets
// (catalog, catalog detail, cart, express order, order view) always did:
// str_replace(), longest key first, so '^^__foo_bar^^' is never cut short
// by '^^__foo^^'. A template with a format after a token (^^x^^%%upper%%)
// is filled in one typed pass instead (pg_sw_fill_typed()), so the format
// is read, never printed; one without fills byte for byte as before. A
// token the map does not hold keeps its suffix for a later pass or the
// sweep. $typed as in pg_sw_fill_typed().
function pg_sw_fill_longest($html, $values, $typed = array())
{
    if (!is_string($html) || $html === '' || !is_array($values) || !$values) return $html;
    if (strpos($html, '^^%%') !== false) return pg_sw_fill_typed($html, $values, $typed);
    $keys = array_keys($values);
    usort($keys, function ($a, $b) { return strlen($b) - strlen($a); });
    foreach ($keys as $k) {
        $html = str_replace('^^' . $k . '^^', (string)$values[$k], $html);
    }
    return $html;
}

// The same for a map keyed by the whole token ('^^__cart_total^^' => …), as
// the express order builds its own: strtr() when no format follows a token,
// as before, else the typed pass.
function pg_sw_fill_token_map($html, $map, $typed = array())
{
    if (!is_string($html) || $html === '' || !is_array($map) || !$map) return $html;
    if (strpos($html, '^^%%') === false) return strtr($html, $map);
    $values = array();
    foreach ($map as $token => $value) {
        $token = (string)$token;
        if (strlen($token) > 4 && substr($token, 0, 2) === '^^' && substr($token, -2) === '^^') {
            $values[substr($token, 2, -2)] = $value;
        }
    }
    return pg_sw_fill_typed($html, $values, $typed);
}

/**
 * A box bound to a section, holding the section alone: what stood in it was
 * the designer's sample. An empty section takes its box along
 * (pg-hide-if-empty), so no empty card or margin is left. Pure.
 *
 * @param array  $node
 * @param string $token pg_cart_section_token()
 * @return void
 */
function pg_cart_fill_section_box(&$node, $token)
{
    // A section is a box, a form or a table, which none of these may hold.
    if (preg_match('/^(p|h[1-6]|span|a|button|label|ul|ol|dl|table)$/i', (string)($node['props']['tag'] ?? ''))) {
        $node['props']['tag'] = 'div';
    }
    unset($node['props']['text'], $node['props']['_sentence'], $node['props']['_bindings']['text']);
    $node['props']['cssClass'] = trim((string)($node['props']['cssClass'] ?? '') . ' pg-hide-if-empty');
    $node['children'] = array(array('type' => 'content',
        'props' => array('contentType' => 'custom_html', 'html' => '^^' . $token . '^^'), 'children' => array()));
}
