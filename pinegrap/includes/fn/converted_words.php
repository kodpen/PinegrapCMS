<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The words a classic layout prints with lang(), on a page converted to
 * design elements. The converter marks each such word in the markup it writes
 * (pg_cw_mark()) and, once the elements are built, stores beside the shown
 * text which of its parts are words of the software (pg_cw_store(): the
 * node's props._words, the widget's setting `words`). Every draw says them in
 * the page's language (pg_cw_say(), pg_cw_say_cfg()), as the classic page
 * does. A text changed in the editor no longer reads as it was stored and is
 * drawn as typed.
 *
 * A stored text is a list of parts: a string is written as it is, a list is a
 * word of the software: its English text, then the values of its {var:N}.
 *
 * Pure but for lang(): no query.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The marks around a word in the converter's text: private use characters, so
// the markup reader keeps them in a text and in an attribute alike. They stand
// in no stored text.
define('PG_CW_OPEN', "\u{E0F0}");
define('PG_CW_CLOSE', "\u{E0F1}");
define('PG_CW_VAR', "\u{E0F2}");

/**
 * A word of the software as the converter writes it in the markup.
 *
 * @param string $string  lang()'s English text
 * @param array  $vars    the values of its {var:N}, as markup
 * @return string  escaped for HTML
 */
function pg_cw_mark($string, $vars = array())
{
    return PG_CW_OPEN . h($string) . ($vars ? PG_CW_VAR . implode(PG_CW_VAR, $vars) : '') . PG_CW_CLOSE;
}

/**
 * The parts of a text holding marks, null for one without.
 *
 * @param mixed $text
 * @return array|null
 */
function pg_cw_parts($text)
{
    if (!is_string($text) || strpos($text, PG_CW_OPEN) === false) {
        return null;
    }

    $parts = array();

    foreach (explode(PG_CW_OPEN, $text) as $i => $piece) {
        $end = ($i > 0) ? strpos($piece, PG_CW_CLOSE) : false;

        if ($end !== false) {
            $parts[] = explode(PG_CW_VAR, substr($piece, 0, $end));
            $piece = substr($piece, $end + strlen(PG_CW_CLOSE));
        }

        if ($piece !== '') {
            $parts[] = $piece;
        }
    }

    return $parts;
}

/**
 * The text of stored parts.
 *
 * @param array $parts
 * @param bool  $said  true: in the page's language, false: as it was stored
 * @param bool  $html  the text is markup (a text block's), not plain words
 * @return string
 */
function pg_cw_text($parts, $said, $html)
{
    $text = '';

    foreach ((array) $parts as $part) {
        if (!is_array($part)) {
            $text .= (string) $part;
            continue;
        }

        $word = (string) ($part[0] ?? '');

        if ($said && $word !== '') {
            $word = (string) lang($html ? html_entity_decode($word, ENT_QUOTES, 'UTF-8') : $word);
            $word = $html ? htmlspecialchars($word, ENT_NOQUOTES, 'UTF-8') : $word;
        }

        $values = array();

        foreach (array_slice($part, 1) as $i => $value) {
            $values['{var:' . ($i + 1) . '}'] = (string) $value;
        }

        $text .= $values ? strtr($word, $values) : $word;
    }

    return $text;
}

// Whether stored parts hold words of their own beside the software's: those
// are the site's, which its translations say.
function pg_cw_has_own_words($parts)
{
    $own = '';

    foreach ((array) $parts as $part) {
        $own .= ' ' . (is_array($part) ? '' : (string) $part);
    }

    $own = html_entity_decode(strip_tags(preg_replace('/\^\^.*?\^\^/', '', $own)), ENT_QUOTES, 'UTF-8');

    return (bool) preg_match('/\pL/u', $own);
}

// Whether the prop or attribute $field of a node holds markup.
function pg_cw_is_html($node, $field)
{
    return ((string) ($node['type'] ?? '') === 'content') && in_array($field, array('text', 'html'), true);
}

/**
 * The marks of a built tree and of its widget's settings taken out: the shown
 * English text stays in place, its parts beside it.
 *
 * @param array $nodes
 * @return array  the nodes
 */
function pg_cw_store($nodes)
{
    foreach ((array) $nodes as $i => $node) {
        if (!is_array($node)) {
            continue;
        }

        $words = array();

        foreach ((array) ($node['props'] ?? array()) as $name => $value) {
            $parts = pg_cw_parts($value);

            if ($parts !== null) {
                $words[$name] = $parts;
                $node['props'][$name] = pg_cw_text($parts, false, false);
            }
        }

        foreach ((array) ($node['props']['_attrs'] ?? array()) as $a => $attr) {
            $parts = pg_cw_parts($attr['value'] ?? null);

            if ($parts !== null) {
                $words['attr:' . strtolower((string) $attr['name'])] = $parts;
                $node['props']['_attrs'][$a]['value'] = pg_cw_text($parts, false, false);
            }
        }

        if ($words) {
            $node['props']['_words'] = $words;
        }

        if (!empty($node['children'])) {
            $node['children'] = pg_cw_store($node['children']);
        }

        $nodes[$i] = $node;
    }

    return $nodes;
}

// The same for the texts of a widget's settings: 'words', setting => parts.
function pg_cw_store_cfg($cfg)
{
    foreach ((array) $cfg as $name => $value) {
        $parts = pg_cw_parts($value);

        if ($parts !== null) {
            $cfg[$name] = pg_cw_text($parts, false, false);
            $cfg['words'][$name] = $parts;
        }
    }

    return $cfg;
}

/**
 * The stored words of one node that still read as they were stored: the
 * fields the software says, by name ('text', 'attr:title').
 *
 * @param array $node
 * @param bool  $alone  only those with no words of the site's own beside
 *                      them: in another language than the site's, a text with
 *                      such words is its translation's
 * @return array  field => parts
 */
function pg_cw_node_words($node, $alone)
{
    $out = array();

    foreach ((array) ($node['props']['_words'] ?? array()) as $field => $parts) {
        $field = (string) $field;

        if (!is_array($parts) || ($alone && pg_cw_has_own_words($parts))) {
            continue;
        }

        if (pg_cw_read($node, $field) === pg_cw_text($parts, false, false)) {
            $out[$field] = $parts;
        }
    }

    return $out;
}

// The value of a field of pg_cw_node_words(), null when the node has none.
function pg_cw_read($node, $field)
{
    if (strncmp($field, 'attr:', 5) !== 0) {
        return $node['props'][$field] ?? null;
    }

    foreach ((array) ($node['props']['_attrs'] ?? array()) as $attr) {
        if (strtolower((string) ($attr['name'] ?? '')) === substr($field, 5)) {
            return $attr['value'] ?? null;
        }
    }

    return null;
}

/**
 * The names a node's said words go by where the translation reads a node
 * (pg_tr_node_fields()): words of the software are no text of the site.
 *
 * @param array $props
 * @param array $fields  keys of pg_cw_node_words()
 * @return array  the props with _softwareProps and _softwareAttrs
 */
function pg_cw_name_software($props, $fields)
{
    foreach ($fields as $field) {
        if (strncmp($field, 'attr:', 5) === 0) {
            $props['_softwareAttrs'][] = substr($field, 5);
        } else {
            $props['_softwareProps'][] = $field;
        }
    }

    return $props;
}

// The settings of a widget with their stored words said in the page's language.
function pg_cw_say_cfg($cfg)
{
    foreach ((array) ($cfg['words'] ?? array()) as $name => $parts) {
        if (is_array($parts) && (($cfg[$name] ?? null) === pg_cw_text($parts, false, false))) {
            $cfg[$name] = pg_cw_text($parts, true, false);
        }
    }

    return $cfg;
}

// $node and all under it with their stored words said in the page's language.
// Returns whether anything was said.
function pg_cw_say(&$node)
{
    if (!is_array($node)) {
        return false;
    }

    $changed = false;

    if (!empty($node['props']['_words'])) {
        $words = pg_cw_node_words($node, pg_lang_frontend_language() !== '');

        foreach ($words as $field => $parts) {
            $text = pg_cw_text($parts, true, pg_cw_is_html($node, $field));

            if (strncmp($field, 'attr:', 5) !== 0) {
                $node['props'][$field] = $text;
                continue;
            }

            foreach ($node['props']['_attrs'] as $i => $attr) {
                if (strtolower((string) ($attr['name'] ?? '')) === substr($field, 5)) {
                    $node['props']['_attrs'][$i]['value'] = $text;
                }
            }
        }

        $node['props'] = pg_cw_name_software($node['props'], array_keys($words));
        unset($node['props']['_words']);
        $changed = true;
    }

    if (isset($node['children']) && is_array($node['children'])) {
        foreach (array_keys($node['children']) as $i) {
            $changed = pg_cw_say($node['children'][$i]) || $changed;
        }
    }

    return $changed;
}
