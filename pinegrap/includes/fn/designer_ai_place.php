<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Page Design Studio - find and replace and "Place a component" as Assistant
 * operations: replace_text_many and place_component.
 *
 * replace_text_many is several finds and replacements in one call, read with
 * the options of the Studio's Find and Replace window (match case, whole
 * word, regular expression); each pair is a replace_text, and the number of
 * places it changes is kept as the proposal's hits, shown on its card before
 * Apply.
 *
 * place_component puts a ready part on the page: a palette block (by its
 * componentType), a shared component (by its id, with a variant and the
 * values of its open fields) or a My library entry (by its id). A shared
 * component is a shared_ref node written here; a block and a library entry
 * are built by the Studio itself, the way its palette builds them, so the
 * tree is left as it is and the place is handed to the Studio at Apply.
 *
 * The operations are pure; the readers of the catalogues (the block files,
 * shared_components, the library's files) are the only queries.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/component_overrides.php');

/** The most pairs one replace_text_many carries. */
define('PG_DESIGN_AI_REPLACE_PAIRS', 20);

/** The most rows find_components answers of each kind. */
define('PG_DESIGN_AI_FIND_COMPONENTS', 15);

/* ---------------------------------------------------------------------------
   replace_text_many
   --------------------------------------------------------------------------- */

/**
 * The operation replace_text_many: each pair of `pairs` ({find, replace}) is
 * a replace_text with the operation's match_case (default off, as the Find
 * and Replace window starts), whole_word, regex and node. All or nothing: a
 * pair that finds nothing stops the operation.
 *
 * @param array $tree
 * @param array $index pg_design_ai_index()
 * @param array $op
 * @return array ok, error, code, tree, line, dropped, hits (find, replace,
 *               count, texts of each pair)
 */
function pg_design_ai_replace_many($tree, $index, $op)
{
    $fail = function ($error, $code = 'design_op_invalid') {
        return array('ok' => false, 'error' => $error, 'code' => $code, 'tree' => null, 'line' => '', 'dropped' => array());
    };

    $pairs = isset($op['pairs']) ? $op['pairs'] : null;

    if (is_string($pairs)) {
        $pairs = json_decode($pairs, true);
    }

    if (!is_array($pairs) || empty($pairs)) {
        return $fail('pairs: a list of {"find":"…","replace":"…"}.');
    }

    if (count($pairs) > PG_DESIGN_AI_REPLACE_PAIRS) {
        return $fail('pairs: at most ' . PG_DESIGN_AI_REPLACE_PAIRS . ' in one operation.');
    }

    $hits = array();
    $lines = array();
    $written = array();

    foreach (array_values($pairs) as $i => $pair) {
        if (!is_array($pair) || !isset($pair['find']) || !is_scalar($pair['find']) || !array_key_exists('replace', $pair) || !is_scalar($pair['replace'])) {
            return $fail('pairs[' . $i . ']: {"find":"…","replace":"…"}.');
        }

        $one = array(
            'op'         => 'replace_text',
            'find'       => (string) $pair['find'],
            'replace'    => (string) $pair['replace'],
            'match_case' => isset($op['match_case']) && pg_design_ai_flag($op['match_case']),
            'whole_word' => isset($op['whole_word']) && pg_design_ai_flag($op['whole_word']),
            'regex'      => isset($op['regex']) && pg_design_ai_flag($op['regex']),
        );

        if (isset($op['node']) && ((string) $op['node'] !== '')) {
            $one['node'] = (string) $op['node'];
        }

        // A pair that would change the words an earlier pair writes (a
        // swap, "cat" -> "dog" then "dog" -> "cat") undoes it, and its count
        // on the card holds them: refused, as the earlier pair is all or
        // nothing.
        $clash = pg_design_ai_replace_clash($one, $written);

        if ($clash >= 0) {
            return $fail('pairs[' . $i . '] find: "' . pg_design_ai_cut($one['find']) . '" would also change what pairs[' . $clash . '] writes ("' . pg_design_ai_cut($written[$clash]) . '"); give each word one pair, or order the pairs so none changes an earlier one\'s words.');
        }

        $step = _pg_dai_replace_text($tree, $index, $one);

        if (!$step['ok']) {
            return $fail('pairs[' . $i . '] ' . $step['error'], $step['code']);
        }

        $tree = $step['tree'];
        $index = pg_design_ai_index($tree);
        $hits[] = $step['hits'];
        $written[$i] = $one['replace'];
        $lines[] = '"' . pg_design_ai_cut($one['find']) . '" -> "' . pg_design_ai_cut($one['replace']) . '": ' . $step['hits']['count'];
    }

    return array('ok' => true, 'error' => '', 'code' => '', 'tree' => $tree, 'dropped' => array(), 'hits' => $hits,
        'line' => 'replace_text_many: ' . implode('; ', $lines));
}

/**
 * The first earlier pair whose written words a pair would change, or -1.
 * An earlier regular expression's replacement is read as written, its
 * groups ($1, $&) left out of the reading.
 *
 * @param array $one     the pair as a replace_text (find, replace, match_case, whole_word, regex)
 * @param array $written index => the replacement each earlier pair writes
 * @return int
 */
function pg_design_ai_replace_clash($one, $written)
{
    $pattern = $one['regex'] ? pg_design_ai_regex_pattern($one['find'], $one['match_case'], $one['whole_word'])
        : pg_design_ai_find_pattern($one['find'], $one['match_case'], $one['whole_word']);

    if (($pattern === null) || (@preg_match($pattern, '') === false)) {
        return -1;
    }

    foreach ($written as $i => $words) {
        $words = (string) $words;

        if (($words === '') || (strpos($words, '$') !== false && $one['regex'])) {
            continue;
        }

        $n = 0;
        $after = pg_design_ai_replace_in_words($words, $pattern, $one['regex'] ? function ($m) use ($one) {
            return pg_design_ai_regex_expand($one['replace'], $m);
        } : $one['replace'], false, $n);

        if (($n > 0) && ($after !== $words)) {
            return (int) $i;
        }
    }

    return -1;
}

/**
 * The PCRE pattern of a regular expression as Find and Replace reads one
 * (PGFindReplace.pattern()): any case unless match_case, whole words held
 * by letters of any script. null when it does not compile or matches empty
 * text, which would put the replacement between every two letters.
 *
 * @param string $find
 * @param bool   $match_case
 * @param bool   $whole_word
 * @return string|null
 */
function pg_design_ai_regex_pattern($find, $match_case, $whole_word)
{
    // The delimiter ~ escaped where it is not already: "a\~b" stays as
    // typed (an escaped pair is skipped whole).
    $body = preg_replace('#\\\\.(*SKIP)(*F)|~#su', '\\\\~', (string) $find);

    if (!is_string($body)) {
        return null;
    }

    if ($whole_word) {
        $body = '(?<![\p{L}\p{N}_])(?:' . $body . ')(?![\p{L}\p{N}_])';
    }

    $pattern = '~' . $body . '~u' . ($match_case ? '' : 'i');

    if ((@preg_match($pattern, '') === false) || (@preg_match($pattern, '') === 1)) {
        return null;
    }

    return $pattern;
}

/**
 * A regular expression's replacement for one match, as the language of the
 * Find and Replace window reads it: $$, $&, $1 to $99 and $<name>.
 *
 * @param string $replace
 * @param array  $m the match, its groups by number and name
 * @return string
 */
function pg_design_ai_regex_expand($replace, $m)
{
    return preg_replace_callback('/\$(\$|&|<([^>]*)>|(\d{1,2}))/', function ($r) use ($m) {
        if ($r[1] === '$') {
            return '$';
        }

        if ($r[1] === '&') {
            return (string) $m[0];
        }

        if ($r[1][0] === '<') {
            return isset($m[$r[2]]) ? (string) $m[$r[2]] : '';
        }

        $n = (int) $r[3];

        if (($n >= 1) && array_key_exists($n, $m)) {
            return (string) $m[$n];
        }

        // $12 with one group is $1 followed by 2.
        if ((strlen($r[3]) === 2) && array_key_exists((int) $r[3][0], $m) && ((int) $r[3][0] >= 1)) {
            return (string) $m[(int) $r[3][0]] . $r[3][1];
        }

        return $r[0];
    }, (string) $replace);
}

/* ---------------------------------------------------------------------------
   place_component
   --------------------------------------------------------------------------- */

/**
 * What a place_component names: kind (block, component or library) and id.
 *
 * @param array $op
 * @return array kind, id ('' kind when none or more than one is named)
 */
function pg_design_ai_place_source($op)
{
    $found = array();

    foreach (array('block', 'component', 'library') as $kind) {
        if (isset($op[$kind]) && is_scalar($op[$kind]) && (trim((string) $op[$kind]) !== '')) {
            $found[] = array('kind' => $kind, 'id' => trim((string) $op[$kind]));
        }
    }

    return (count($found) === 1) ? $found[0] : array('kind' => '', 'id' => '');
}

/**
 * The palette's blocks, read from the designer's sources (each palette item
 * with a componentType): id => its English label. Read once a request.
 *
 * @return array
 */
function pg_design_ai_block_catalog()
{
    static $list = null;

    if ($list !== null) {
        return $list;
    }

    $list = array();

    foreach (pg_designer_js_sources() as $file) {
        $js = @file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

        if (!is_string($js)) {
            continue;
        }

        $list += pg_design_ai_block_items($js);
    }

    return $list;
}

/**
 * The palette items of one source: { label: _sdT('…'), … componentType: 'id' }
 * on one line, the first of an id kept.
 *
 * @param string $js
 * @return array id => label
 */
function pg_design_ai_block_items($js)
{
    $out = array();

    if (preg_match_all("~label:\s*_sdT\('((?:[^'\\\\]|\\\\.)*)'\)[^\n]*?componentType:\s*'([a-z0-9][a-z0-9-]*)'~", (string) $js, $found, PREG_SET_ORDER)) {
        foreach ($found as $m) {
            if (!isset($out[$m[2]])) {
                $out[$m[2]] = stripcslashes($m[1]);
            }
        }
    }

    return $out;
}

/**
 * What the operation needs to know of what it places, read from the site:
 * a block's label, a shared component's name and tree, a library entry's
 * name. null when there is none.
 *
 * @param string $kind
 * @param string $id
 * @return array|null name, tree
 */
function pg_design_ai_place_lookup($kind, $id)
{
    if ($kind === 'block') {
        $blocks = pg_design_ai_block_catalog();

        return isset($blocks[$id]) ? array('name' => $blocks[$id], 'tree' => null) : null;
    }

    if ($kind === 'component') {
        $row = ctype_digit($id) ? pg_design_ai_component_target((int) $id) : null;

        return $row ? array('name' => $row['page_name'], 'tree' => json_decode($row['tree_json'], true)) : null;
    }

    if ($kind === 'library') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_library.php');
        $item = ctype_digit($id) ? pg_library_get((int) $id) : null;

        return $item ? array('name' => (string) $item['name'], 'tree' => null) : null;
    }

    return null;
}

/**
 * The operation place_component, its lookup read from the site.
 *
 * @param array $tree
 * @param array $index
 * @param array $op
 * @return array
 */
function pg_design_ai_place($tree, $index, $op)
{
    $source = pg_design_ai_place_source($op);

    return pg_design_ai_place_op($tree, $index, $op, ($source['kind'] !== '') ? pg_design_ai_place_lookup($source['kind'], $source['id']) : null);
}

/**
 * The operation place_component, given what it places (pure). A shared
 * component goes into the tree as a shared_ref with its variant and the
 * values of its open fields; a block or a library entry leaves the tree as
 * it is and answers `place`, where the Studio builds it.
 *
 * @param array      $tree
 * @param array      $index
 * @param array      $op     block | component | library, parent (+ index),
 *                           before or after; for a component variant and
 *                           fields (label or field id => value)
 * @param array|null $found  pg_design_ai_place_lookup()
 * @return array ok, error, code, tree, line, dropped, placed (kind, id,
 *               name), place (kind, id, name, parent, before) for the Studio
 */
function pg_design_ai_place_op($tree, $index, $op, $found)
{
    $fail = function ($error, $code = 'design_op_invalid') {
        return array('ok' => false, 'error' => $error, 'code' => $code, 'tree' => null, 'line' => '', 'dropped' => array());
    };

    $source = pg_design_ai_place_source($op);

    if ($source['kind'] === '') {
        return $fail('Name one of block (a palette block\'s id), component (a shared component\'s id) or library (a My library entry\'s id); find_components finds them.');
    }

    if (!$found) {
        return $fail($source['kind'] . ': there is no ' . (($source['kind'] === 'library') ? 'My library entry' : (($source['kind'] === 'block') ? 'palette block' : 'shared component')) . ' ' . $source['id'] . '; find_components finds them.', 'design_node_unknown');
    }

    if ($source['kind'] !== 'component') {
        foreach (array('variant', 'fields') as $key) {
            if (!empty($op[$key])) {
                return $fail($key . ': only a shared component has variants and open fields.');
            }
        }
    }

    $at = _pg_dai_position($tree, $index, $op);

    if (!$at['ok']) {
        return $fail($at['error'], $at['code']);
    }

    $parent = _pg_dai_at($tree, $at['path']);
    $kids = isset($parent['children']) && is_array($parent['children']) ? array_values($parent['children']) : array();
    $where = 'in ' . (isset($parent['_id']) ? $parent['_id'] : 'the page') . ' at ' . $at['at'];
    $placed = array('kind' => $source['kind'], 'id' => $source['id'], 'name' => (string) $found['name']);
    $line = 'place_component: ' . $source['kind'] . ' ' . $source['id'] . ' "' . pg_design_ai_cut($found['name']) . '" ' . $where;

    if ($source['kind'] !== 'component') {
        $place = $placed + array(
            'parent' => isset($parent['_id']) ? (string) $parent['_id'] : '',
            'before' => isset($kids[$at['at']]['_id']) ? (string) $kids[$at['at']]['_id'] : '',
        );

        return array('ok' => true, 'error' => '', 'code' => '', 'tree' => $tree, 'line' => $line . ' (built in the Studio when applied)', 'dropped' => array(),
            'placed' => $placed, 'place' => $place);
    }

    $props = array('sharedId' => (int) $source['id'], 'sharedName' => (string) $found['name']);
    $component = is_array($found['tree']) ? $found['tree'] : array();

    if (!empty($op['variant'])) {
        $variant = is_scalar($op['variant']) ? pg_co_variant($component, (string) $op['variant']) : null;

        if (!$variant) {
            $names = array_map(function ($v) { return $v['name']; }, pg_co_variants($component));

            return $fail('variant: ' . (empty($names) ? 'this component has no variants.' : 'one of ' . implode(', ', $names) . '.'));
        }

        $props['_variant'] = $variant['name'];
        $line .= ', variant ' . $variant['name'];
    }

    if (!empty($op['fields'])) {
        $values = pg_design_ai_place_fields($component, $op['fields']);

        if ($values['error'] !== '') {
            return $fail($values['error']);
        }

        $props['_place'] = $values['values'];
        $line .= ', ' . count($values['values']) . ' open ' . ((count($values['values']) === 1) ? 'field' : 'fields') . ' set';
    }

    $node = array('type' => 'shared_ref', 'props' => $props, 'children' => array());
    $nodes = _pg_dai_new_ids($tree, array($node));
    $slot = &_pg_dai_at($tree, $at['path']);
    $list = isset($slot['children']) && is_array($slot['children']) ? array_values($slot['children']) : array();
    array_splice($list, $at['at'], 0, $nodes);
    $slot['children'] = $list;
    unset($slot);

    return array('ok' => true, 'error' => '', 'code' => '', 'tree' => $tree, 'line' => $line . ' as ' . $nodes[0]['_id'], 'dropped' => array(), 'placed' => $placed);
}

/**
 * A place's values of a shared component's open fields, named by their
 * label (any case, İ, I, ı and i alike) or their id; each value as the
 * field's kind takes it.
 *
 * @param array $component the component's tree
 * @param mixed $fields    label or id => value
 * @return array values (id => value), error
 */
function pg_design_ai_place_fields($component, $fields)
{
    $open = pg_co_open_fields($component);

    if (!is_array($fields)) {
        return array('values' => array(), 'error' => 'fields: an object, an open field\'s label => its value.');
    }

    if (empty($open)) {
        return array('values' => array(), 'error' => 'fields: this component has no open fields.');
    }

    $values = array();

    foreach ($fields as $key => $value) {
        $field = null;
        $name = trim((string) $key);

        foreach ($open as $one) {
            if (($one['id'] === (string) $key) || (trim($one['label']) === $name)) {
                $field = $one;
                break;
            }
        }

        // Folded only when no label is written the same: two labels may
        // differ in ı and i alone.
        if (!$field) {
            foreach ($open as $one) {
                if (pg_list_search_fold(trim($one['label'])) === pg_list_search_fold($name)) {
                    $field = $one;
                    break;
                }
            }
        }

        if (!$field) {
            return array('values' => array(), 'error' => 'fields: no open field "' . pg_design_ai_cut((string) $key) . '"; the fields are ' . implode(', ', array_map(function ($f) { return $f['label'] . ' (' . $f['kind'] . ')'; }, $open)) . '.');
        }

        $clean = pg_co_clean_value($field['kind'], $value);

        if ($clean === null) {
            return array('values' => array(), 'error' => 'fields: "' . $field['label'] . '" takes ' . (($field['kind'] === 'shown') ? 'true or false' : (($field['kind'] === 'picture') ? 'a picture\'s address' : 'text')) . '.');
        }

        // A text may be drawn as markup, as the component's own is.
        $values[$field['id']] = ($field['kind'] === 'text') ? pg_design_ai_as_markup($clean) : $clean;
    }

    return array('values' => pg_co_clean_place($values), 'error' => '');
}

// Whether an operation is place_component, its name in any case, as
// _pg_dai_op() runs it.
function _pg_dai_place_is($op)
{
    return is_array($op) && is_scalar($op['op'] ?? null) && (strtolower((string) $op['op']) === 'place_component');
}

/**
 * Whether a list of operations places what only the Studio builds (a
 * palette block, a My library entry, the list widget of a bind_list, the
 * design's variables of a move_to_variables, the pages, forms and folders
 * an add_* operation adds, or a photo or a drawing).
 *
 * @param mixed $ops
 * @return bool
 */
function pg_design_ai_place_in_studio($ops)
{
    if (function_exists('pg_design_ai_binds_any') && pg_design_ai_binds_any($ops)) {
        return true;
    }

    if (function_exists('pg_design_ai_moves_any') && pg_design_ai_moves_any($ops)) {
        return true;
    }

    if (function_exists('pg_design_ai_site_any') && pg_design_ai_site_any($ops)) {
        return true;
    }

    if (function_exists('pg_design_ai_photo_count') && pg_design_ai_photo_count($ops)) {
        return true;
    }

    foreach ((array) pg_design_ai_ops_in($ops) as $op) {
        if (_pg_dai_place_is($op) && in_array(pg_design_ai_place_source($op)['kind'], array('block', 'library'), true)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a list of operations places a component at all.
 *
 * @param mixed $ops
 * @return bool
 */
function pg_design_ai_places_any($ops)
{
    foreach ((array) pg_design_ai_ops_in($ops) as $op) {
        if (_pg_dai_place_is($op)) {
            return true;
        }
    }

    return false;
}

/**
 * The card's lines of what a proposal places and replaces (board B3), in
 * the person's language.
 *
 * @param array $placed the proposal's steps.placed
 * @param array $hits   the proposal's steps.hits
 * @return array of line
 */
function pg_design_ai_place_present($placed, $hits)
{
    $out = array();

    foreach ((array) $placed as $one) {
        if (is_array($one) && isset($one['name'])) {
            // A palette block's name is the palette's own label, translated
            // as the palette shows it; a component or library entry keeps
            // the name the site gave it.
            $name = (($one['kind'] ?? '') === 'block') ? lang((string) $one['name']) : (string) $one['name'];
            $out[] = array('line' => lang(array('string' => 'Component placed: {var:1}', 'vars' => array($name))));
        }
    }

    foreach ((array) $hits as $one) {
        if (!is_array($one) || !isset($one['find'])) {
            continue;
        }

        $out[] = array('line' => ((int) $one['texts'] === 1)
            ? lang(array('string' => '1 text replaced: “{var:1}” for “{var:2}”', 'vars' => array((string) $one['replace'], (string) $one['find'])))
            : lang(array('string' => '{var:1} texts replaced: “{var:2}” for “{var:3}”', 'vars' => array((int) $one['texts'], (string) $one['replace'], (string) $one['find']))));
    }

    return $out;
}

/* ---------------------------------------------------------------------------
   find_components
   --------------------------------------------------------------------------- */

/**
 * find_components: the palette blocks, shared components and My library
 * entries whose name or id holds the words (all of them with no words), at
 * most PG_DESIGN_AI_FIND_COMPONENTS of each.
 *
 * @param array $args words
 * @return array blocks, components, library
 */
function pg_design_ai_find_components($args)
{
    $components = array();

    foreach (pg_design_ai_site_components(true) as $row) {
        $tree = json_decode((string) $row['tree_json'], true);
        $components[] = array(
            'id'       => (int) $row['id'],
            'name'     => (string) $row['name'],
            'variants' => array_map(function ($v) { return $v['name']; }, pg_co_variants($tree)),
            'fields'   => array_map(function ($f) { return $f['label'] . ' (' . $f['kind'] . ')'; }, pg_co_open_fields($tree)),
        );
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_library.php');
    $library = array();

    foreach (pg_library_list() as $item) {
        $library[] = array('id' => (int) $item['id'], 'name' => (string) $item['name'], 'group' => (string) ($item['group'] ?? ''));
    }

    return pg_design_ai_find_components_in((string) ($args['words'] ?? ''), pg_design_ai_block_catalog(), $components, $library);
}

/**
 * find_components over given catalogues (pure). Words and names are folded
 * as the panel's list searches fold them (pg_list_search_fold()), so
 * "iletişim" finds "İletişim".
 *
 * @param string $words
 * @param array  $blocks     id => label
 * @param array  $components rows: id, name, variants, fields
 * @param array  $library    rows: id, name, group
 * @return array
 */
function pg_design_ai_find_components_in($words, $blocks, $components, $library)
{
    $terms = array_filter(preg_split('/\s+/u', pg_list_search_fold(trim((string) $words))));
    $fits = function ($text) use ($terms) {
        $text = pg_list_search_fold($text);

        foreach ($terms as $term) {
            if (mb_strpos($text, $term) === false) {
                return false;
            }
        }

        return true;
    };

    $out = array('blocks' => array(), 'components' => array(), 'library' => array());

    foreach ($blocks as $id => $label) {
        if ($fits($id . ' ' . $label)) {
            $out['blocks'][] = array('block' => (string) $id, 'name' => $label);
        }
    }

    foreach ($components as $row) {
        if ($fits($row['name'])) {
            $one = array('component' => (int) $row['id'], 'name' => $row['name']);

            foreach (array('variants', 'fields') as $key) {
                if (!empty($row[$key])) {
                    $one[$key] = array_values($row[$key]);
                }
            }

            $out['components'][] = $one;
        }
    }

    foreach ($library as $row) {
        if ($fits($row['name'] . ' ' . $row['group'])) {
            $out['library'][] = array('library' => (int) $row['id'], 'name' => $row['name']);
        }
    }

    foreach ($out as $key => $list) {
        if (count($list) > PG_DESIGN_AI_FIND_COMPONENTS) {
            $out['more_' . $key] = count($list) - PG_DESIGN_AI_FIND_COMPONENTS;
            $out[$key] = array_slice($list, 0, PG_DESIGN_AI_FIND_COMPONENTS);
        }
    }

    $out['note'] = 'Place one with place_component: block, component or library with its id, and where (node and where). A shared component takes variant and fields (an open field\'s label => its value).';

    return $out;
}
