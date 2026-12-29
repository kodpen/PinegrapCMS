<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Search over visual designer trees: the texts of a page tree or a shared
 * component tree that site search counts and Find & Replace finds and
 * replaces. A converted classic region lives in such a tree, so the words a
 * region search found before are found here.
 *
 * The texts are the node fields the site translation reads
 * (pg_tr_node_fields()): words a visitor reads, never classes, ids, data
 * bindings, code or a condition's compared value. A replace therefore never
 * changes the structure or the wiring of a tree.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The searchable fields of one node: pg_tr_node_fields() without the
 * condition operands, which are wiring a replace must not change.
 *
 * @param string $type
 * @param array  $props
 * @return string[] field names for pg_tr_field_get() / pg_tr_field_set()
 */
function pg_tree_search_node_fields($type, $props)
{
    return array_keys(pg_tree_search_node_formats($type, $props));
}

/**
 * The searchable fields of one node with their formats: 'inline' for a
 * text written as inline HTML, 'sentence' for a sentence with values (a
 * plain text whose {var:N} marks where the N-th child is drawn,
 * pg_sentence_layout()), 'text' for a plain one.
 *
 * @param string $type
 * @param array  $props
 * @return array field name => format
 */
function pg_tree_search_node_formats($type, $props)
{
    if (!function_exists('pg_tr_node_fields')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/translate/extract.php');
    }

    $fields = array();

    foreach (pg_tr_node_fields((string) $type, is_array($props) ? $props : array()) as $spec) {
        if (strpos($spec[0], '_cond:') === 0) {
            continue;
        }
        if (!isset($fields[$spec[0]])) {
            $fields[$spec[0]] = isset($spec[1]) ? (string) $spec[1] : 'text';
        }
        if (($type === 'semantic') && ($spec[0] === 'text') && !empty($props['_sentence'])) {
            $fields[$spec[0]] = 'sentence';
        }
    }

    return $fields;
}

/**
 * The pieces of a text that Find & Replace reads: a plain text whole; an
 * inline HTML text as the words between its tags, then the values of the
 * worded attributes its tags carry (pg_tr_worded_attrs(): a title, an alt),
 * never a tag name, a class or an address. Entities are read as the
 * characters the page shows ("R&amp;D" is "R&D").
 *
 * @param string $value
 * @param string $format 'inline' or 'text'
 * @return string[]
 */
function pg_tree_search_runs($value, $format)
{
    $value = (string) $value;

    if ($format === 'sentence') {
        $runs = array();
        foreach (pg_tree_search_sentence_split($value) as $i => $part) {
            if (($i % 2 === 0) && ($part !== '')) {
                $runs[] = $part;
            }
        }
        return $runs;
    }

    if ($format !== 'inline') {
        return array($value);
    }

    $runs = array();

    foreach (pg_tree_search_inline_split($value) as $i => $part) {
        if (($i % 2 === 0) && ($part !== '')) {
            $runs[] = html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
    }

    pg_tree_search_inline_attrs($value, function ($text) use (&$runs) {
        $runs[] = $text;
        return null;
    });

    return $runs;
}

/**
 * A sentence with values cut into its words and its places: the words at
 * even indexes, a {var:N} at each odd one.
 *
 * @param string $text
 * @return string[]
 */
function pg_tree_search_sentence_split($text)
{
    $parts = preg_split('/(\{var:[1-9][0-9]?\})/', (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE);

    return is_array($parts) ? $parts : array((string) $text);
}

/**
 * Inline HTML cut into its words and its tags: the words at even indexes,
 * a tag or a comment at each odd one.
 *
 * @param string $html
 * @return string[]
 */
function pg_tree_search_inline_split($html)
{
    $parts = preg_split('~(<!--[\s\S]*?-->|</?[A-Za-z][A-Za-z0-9-]*(?:"[^"]*"|\'[^\']*\'|[^"\'>])*>)~', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE);

    return is_array($parts) ? $parts : array((string) $html);
}

/**
 * Runs $visit over the worded attribute values of inline HTML (entities
 * resolved); a string it answers is written in the value's place.
 *
 * @param string   $html
 * @param callable $visit function (string $value): string|null
 * @return string the HTML, changed values written with double quotes
 */
function pg_tree_search_inline_attrs($html, $visit)
{
    if (!function_exists('pg_tr_html_attrs_map')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
    }

    return pg_tr_html_attrs_map($html, function ($value) use ($visit) {
        return call_user_func($visit, $value);
    });
}

/**
 * Replaces in a text as pg_tree_search_runs() reads it; $replace answers
 * array(new text, replacements) for one piece.
 *
 * @param string   $value
 * @param string   $format
 * @param callable $replace
 * @return array array(new text, total replacements)
 */
function pg_tree_search_replace_runs($value, $format, $replace)
{
    $value = (string) $value;

    if ($format === 'sentence') {
        $total = 0;
        $parts = pg_tree_search_sentence_split($value);
        foreach ($parts as $i => $part) {
            if (($i % 2 === 1) || ($part === '')) {
                continue;
            }
            list($new, $count) = call_user_func($replace, $part);
            if ((int) $count > 0) {
                $parts[$i] = (string) $new;
                $total += (int) $count;
            }
        }
        return array(implode('', $parts), $total);
    }

    if ($format !== 'inline') {
        list($new, $count) = call_user_func($replace, $value);
        return ((int) $count > 0) ? array((string) $new, (int) $count) : array($value, 0);
    }

    $total = 0;
    // The attributes first, then the words: each piece is replaced once.
    $value = pg_tree_search_inline_attrs($value, function ($text) use ($replace, &$total) {
        list($new, $count) = call_user_func($replace, $text);
        if ((int) $count <= 0) {
            return null;
        }
        $total += (int) $count;
        return (string) $new;
    });

    $parts = pg_tree_search_inline_split($value);

    foreach ($parts as $i => $part) {
        if (($i % 2 === 1) || ($part === '')) {
            continue;
        }
        list($new, $count) = call_user_func($replace, html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ((int) $count > 0) {
            // A changed piece is written back as words: what the
            // replacement holds is escaped, a no-break space stays &nbsp;.
            $parts[$i] = str_replace("\xC2\xA0", '&nbsp;', htmlspecialchars((string) $new, ENT_NOQUOTES, 'UTF-8'));
            $total += (int) $count;
        }
    }

    return array(implode('', $parts), $total);
}

/**
 * Every searchable text of a tree, in document order. A shared_ref node
 * keeps no children in a stored tree; its component is a tree of its own.
 *
 * @param mixed $tree  a decoded tree: one node, or a list of nodes
 * @return array of array('field' => string, 'value' => string, 'format' =>
 *               'inline' or 'text', 'runs' => the pieces Find reads,
 *               pg_tree_search_runs())
 */
function pg_tree_search_texts($tree)
{
    $out = array();
    pg_tree_search_walk($tree, function ($field, $value, $format) use (&$out) {
        $out[] = array('field' => $field, 'value' => $value, 'format' => $format, 'runs' => pg_tree_search_runs($value, $format));
        return null;
    });

    return $out;
}

/**
 * The shared component ids a tree places (shared_ref nodes), each once.
 *
 * @param mixed $tree
 * @return int[]
 */
function pg_tree_search_shared_ids($tree)
{
    $ids = array();
    $stack = array($tree);

    while ($stack) {
        $node = array_pop($stack);
        if (!is_array($node)) {
            continue;
        }
        if (!isset($node['type'])) {
            foreach ($node as $child) {
                $stack[] = $child;
            }
            continue;
        }
        if (($node['type'] === 'shared_ref') && isset($node['props']['sharedId'])) {
            $id = (int) $node['props']['sharedId'];
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if (!empty($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $child) {
                $stack[] = $child;
            }
        }
    }

    ksort($ids);

    return array_values($ids);
}

/**
 * Replaces in every searchable text of a tree. $replace takes a text and
 * answers array(new text, number of replacements); a field whose count is 0
 * is left as it was. An inline HTML text is replaced piece by piece
 * (pg_tree_search_replace_runs()), so its markup stays.
 *
 * @param mixed    $tree
 * @param callable $replace
 * @return array array(tree, total replacements)
 */
function pg_tree_search_replace($tree, $replace)
{
    $total = 0;
    pg_tree_search_walk($tree, function ($field, $value, $format) use ($replace, &$total) {
        list($new, $count) = pg_tree_search_replace_runs($value, $format, $replace);
        if ((int) $count <= 0) {
            return null;
        }
        $total += (int) $count;
        return (string) $new;
    });

    return array($tree, $total);
}

/**
 * The words of a tree a visitor reads, one text per line: inline markup
 * removed and its entities decoded, a plain text as typed, for counting a
 * site search term. The
 * components the tree places are read from $components (id => decoded
 * tree), through nested ones, each at most once.
 *
 * @param mixed $tree
 * @param array $components
 * @return string
 */
function pg_tree_search_plain_text($tree, array $components = array())
{
    $lines = array();
    $queue = array($tree);
    $seen = array();

    while ($queue) {
        $current = array_shift($queue);
        foreach (pg_tree_search_texts($current) as $text) {
            // A plain text is drawn escaped: what looks like a tag or an
            // entity in it is shown as typed.
            // A sentence's {var:N} is a place, not words.
            $line = ($text['format'] === 'inline')
                ? html_entity_decode(strip_tags(str_replace('<', ' <', pg_year_live($text['value'], false))), ENT_QUOTES | ENT_HTML5, 'UTF-8')
                : implode(' ', pg_tree_search_runs($text['value'], $text['format']));
            $line = trim((string) preg_replace('/\s+/u', ' ', $line));
            if ($line !== '' && $line !== null) {
                $lines[] = $line;
            }
        }
        foreach (pg_tree_search_shared_ids($current) as $id) {
            if (!isset($seen[$id]) && isset($components[$id])) {
                $seen[$id] = true;
                $queue[] = $components[$id];
            }
        }
    }

    return implode("\n", $lines);
}

/**
 * The ids of the components whose words, with those of the components they
 * place, contain $needle (case folded), sorted. A page that places one of
 * them holds the words without its own tree carrying them.
 *
 * @param array  $components id => decoded tree (pg_tree_search_components())
 * @param string $needle
 * @return int[]
 */
function pg_tree_search_matching_components(array $components, $needle)
{
    $needle = mb_strtolower((string) $needle, 'UTF-8');
    $ids = array();

    if ($needle === '') {
        return $ids;
    }

    foreach ($components as $id => $tree) {
        $text = mb_strtolower(pg_tree_search_plain_text($tree, $components), 'UTF-8');
        if (mb_strpos($text, $needle, 0, 'UTF-8') !== false) {
            $ids[] = (int) $id;
        }
    }

    sort($ids);

    return $ids;
}

/**
 * A condition that a tree column or expression places one of the components
 * ('' for none): the id stored as a number or as a string.
 *
 * @param string $expr SQL expression, written into the query as it is
 * @param array  $ids
 * @return string
 */
function pg_tree_search_shared_ref_sql($expr, array $ids)
{
    $likes = array();

    foreach (array_unique(array_map('intval', $ids)) as $id) {
        if ($id <= 0) {
            continue;
        }
        $likes[] = $expr . " LIKE '%\"sharedId\":" . $id . ",%'";
        $likes[] = $expr . " LIKE '%\"sharedId\":" . $id . "}%'";
        $likes[] = $expr . " LIKE '%\"sharedId\":\"" . $id . "\"%'";
    }

    return $likes ? '(' . implode(' OR ', $likes) . ')' : '';
}

/**
 * Walks the searchable texts of a tree in document order, by reference.
 * $visit($field, $value, $format) answers null to keep a text or a string to write
 * in its place.
 *
 * @param mixed    $node
 * @param callable $visit
 */
function pg_tree_search_walk(&$node, $visit)
{
    if (!is_array($node)) {
        return;
    }

    if (!isset($node['type'])) {
        foreach ($node as $key => $child) {
            if (is_array($child)) {
                pg_tree_search_walk($node[$key], $visit);
            }
        }
        return;
    }

    if (!empty($node['props']) && is_array($node['props'])) {
        foreach (pg_tree_search_node_formats($node['type'], $node['props']) as $field => $format) {
            $value = pg_tr_field_get($node['props'], $field);
            if ($value === '') {
                continue;
            }
            $new = call_user_func($visit, $field, $value, $format);
            if ($new !== null && $new !== $value) {
                pg_tr_field_set($node['props'], $field, $new);
            }
        }
    }

    if (($node['type'] !== 'shared_ref') && !empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $key => $child) {
            pg_tree_search_walk($node['children'][$key], $visit);
        }
    }
}

/**
 * Whether a plain search term may pre-select tree rows with a LIKE over the
 * stored JSON: the JSON writes a text as typed but for a double quote, a
 * backslash and control characters, which it escapes, and an inline text
 * holds an ampersand, an angle bracket and a no-break space as entities. A regular expression
 * or such a term reads every tree and lets the PHP count decide.
 *
 * @param string $find
 * @param bool   $is_regex
 * @return bool
 */
function pg_tree_search_like_safe($find, $is_regex)
{
    return !$is_regex && !preg_match('/["\\\\\x00-\x1F&<>]|\xC2\xA0/', (string) $find);
}

/**
 * The forms of a site search term a LIKE over stored trees looks for: the
 * term as typed, and as an inline text stores it when it holds & < or >
 * ("R&D" is stored "R&amp;D").
 *
 * @param string $query
 * @return string[]
 */
function pg_tree_search_like_terms($query)
{
    $query = (string) $query;
    $stored = htmlspecialchars($query, ENT_NOQUOTES, 'UTF-8');

    return ($stored !== $query) ? array($query, $stored) : array($query);
}

/**
 * Writes a page tree a replace changed, as a designer save without other
 * changes would: the tree, the body drawn again, the modified time and
 * author, a stale SEO score, a revision (the state before seeded when the
 * page has none) and the translated texts marked. False when the page is
 * gone, has no tree of its own or the body could not be drawn.
 *
 * @param int   $page_id
 * @param array $tree
 * @param int   $user_id
 * @return bool
 */
function pg_tree_search_save_page($page_id, $tree, $user_id)
{
    $page_id = (int) $page_id;
    $row = db_item("SELECT page_id, page_name, page_style FROM page
                    WHERE page_id = '$page_id' AND page_tree_json IS NOT NULL AND page_tree_json <> '' LIMIT 1");
    $tree_json = function_exists('pg_designer_tree_encode') ? pg_designer_tree_encode($tree) : '';

    if (!is_array($row) || $tree_json === '') {
        return false;
    }

    $style_id = (int) $row['page_style'];
    $body_classes = (string) db_value("SELECT additional_body_classes FROM style WHERE style_id = '$style_id' LIMIT 1");

    // The messages node shows the session's pending form messages and uses
    // them up; they belong to the screen this request answers.
    $has_liveforms = isset($_SESSION['software']['liveforms']);
    $liveforms = $has_liveforms ? $_SESSION['software']['liveforms'] : null;
    unset($_SESSION['software']['liveforms']);
    $code = generate_style_code_from_tree($tree, (string) $row['page_name'], $body_classes);
    if ($has_liveforms) {
        $_SESSION['software']['liveforms'] = $liveforms;
    }

    if ($code === '') {
        return false;
    }

    if (function_exists('pg_page_revision_seed')) {
        pg_page_revision_seed($page_id);
    }

    db_q("UPDATE page SET page_tree_json = ?, page_tree_code = ?, page_timestamp = UNIX_TIMESTAMP(),
            page_user = ?, seo_analysis_current = '0'
          WHERE page_id = ?", array($tree_json, $code, (int) $user_id, $page_id));

    if (function_exists('pg_page_revision_record')) {
        pg_page_revision_record($page_id, $style_id, $tree_json, $code, (int) $user_id, 'replace');
    }

    if (function_exists('pg_tr_owner_saved')) {
        pg_tr_owner_saved('page', $page_id);
    }

    return true;
}

/**
 * Writes a shared component tree a replace changed; every page placing it
 * draws it from the row on its next request.
 *
 * @param int   $component_id
 * @param array $tree
 * @return bool
 */
function pg_tree_search_save_component($component_id, $tree)
{
    $component_id = (int) $component_id;
    $tree_json = function_exists('pg_designer_tree_encode') ? pg_designer_tree_encode($tree) : '';

    if ($component_id <= 0 || $tree_json === '') {
        return false;
    }

    // Traced in the audit trail as the designer's own saves of a component are.
    $before = function_exists('pg_audit_fetch') ? pg_audit_fetch('shared_components', $component_id) : array();

    db_q("UPDATE shared_components SET tree_json = ?, updated_at = ? WHERE id = ? LIMIT 1",
        array($tree_json, time(), $component_id));

    if (function_exists('pg_audit_record')) {
        pg_audit_record('update', 'shared_components', $component_id, $before);
    }

    if (function_exists('pg_tr_owner_saved')) {
        pg_tr_owner_saved('shared', $component_id);
    }

    return true;
}

/**
 * The condition of the Find & Replace scope over visual designs' own trees
 * (`style.style_tree_json`): a design with a tree that at least one page,
 * outside the Recycle Bin, draws because it has no tree of its own
 * (pg_page_tree_sql_expr()). A design whose pages all hold their own trees
 * shows its tree nowhere and is not listed.
 *
 * @param string $bin_sql pg_pages_bin_sql() for the page table, '' for none
 * @return string SQL for a query over `style`
 */
function pg_tree_search_design_where($bin_sql = '')
{
    return "(style.style_layout = 'visual_designer')"
        . " AND (style.style_tree_json IS NOT NULL) AND (style.style_tree_json <> '')"
        . " AND EXISTS (SELECT 1 FROM page WHERE page.page_style = style.style_id"
        . " AND (page.page_tree_json IS NULL OR page.page_tree_json = '')" . (string) $bin_sql . ")";
}

/**
 * The pages a design's own tree is drawn on: the rows without a tree of
 * their own. A page with its own tree is searched and written under
 * Designer Pages.
 *
 * @param array $rows page rows with page_tree_json
 * @return array the rows, in order
 */
function pg_tree_search_design_pages(array $rows)
{
    $pages = array();

    foreach ($rows as $row) {
        if (trim(isset($row['page_tree_json']) ? (string) $row['page_tree_json'] : '') === '') {
            $pages[] = $row;
        }
    }

    return $pages;
}

/**
 * Writes a visual design's own tree a replace changed, as the designer's
 * save writes the design (save_system_style(): the tree and its style_code
 * drawn again, the stored settings kept, one audit line), and draws again
 * each page shown from that tree, with a revision, as a save of the page
 * would. A replace in style_code alone was lost on the next save, which
 * draws it from the tree.
 *
 * Nothing is written when one of those pages is open in the designer
 * (pg_collab_may_edit_page()): its editor's next save would write the old
 * words as the page's own tree.
 *
 * @param int   $style_id
 * @param array $tree
 * @param int   $user_id
 * @return bool
 */
function pg_tree_search_save_design($style_id, $tree, $user_id)
{
    $style_id = (int) $style_id;
    $row = db_item("SELECT style_id, style_name, style_tree_json, theme_id, additional_body_classes, collection,
                        style_head, style_empty_cell_width_percentage
                    FROM style
                    WHERE style_id = '$style_id' AND style_layout = 'visual_designer'
                        AND style_tree_json IS NOT NULL AND style_tree_json <> '' LIMIT 1");
    $tree_json = function_exists('pg_designer_tree_encode') ? pg_designer_tree_encode($tree) : '';

    if (!is_array($row) || $tree_json === '' || !function_exists('save_system_style')) {
        return false;
    }

    $pages = pg_tree_search_design_pages((array) db_items("SELECT page_id, page_name, page_tree_json FROM page
                                                           WHERE page_style = '$style_id' ORDER BY page_id"));

    foreach ($pages as $page) {
        if (function_exists('pg_collab_may_edit_page') && !pg_collab_may_edit_page('', (int) $page['page_id'])) {
            return false;
        }
    }

    // The pages' state before the replace, while they still read the old
    // tree (a page without a revision is seeded from its design's tree).
    if (function_exists('pg_page_revision_seed')) {
        foreach ($pages as $page) {
            pg_page_revision_seed((int) $page['page_id']);
        }
    }

    $before = function_exists('pg_audit_fetch') ? pg_audit_fetch('style', $style_id) : array();

    // The design's own settings go back as stored; the keys left out
    // (assets, look, meta tags, social position) keep their stored values.
    $saved = (int) save_system_style(array(
        'style_id'                          => $style_id,
        'user_id'                           => (int) $user_id,
        'name'                              => (string) $row['style_name'],
        'style_tree_json'                   => $tree_json,
        'theme_id'                          => $row['theme_id'],
        'additional_body_classes'           => (string) $row['additional_body_classes'],
        'collection'                        => (string) $row['collection'],
        'style_head'                        => (string) $row['style_head'],
        'style_empty_cell_width_percentage' => (string) $row['style_empty_cell_width_percentage'],
    ));

    if ($saved !== $style_id) {
        return false;
    }

    if (function_exists('pg_audit_record')) {
        pg_audit_record('update', 'style', $style_id, $before);
    }

    // The messages node shows the session's pending form messages and uses
    // them up; they belong to the screen this request answers.
    $has_liveforms = isset($_SESSION['software']['liveforms']);
    $liveforms = $has_liveforms ? $_SESSION['software']['liveforms'] : null;
    if ($has_liveforms) {
        unset($_SESSION['software']['liveforms']);
    }

    foreach ($pages as $page) {
        $page_id = (int) $page['page_id'];
        $code = generate_style_code_from_tree($tree, (string) $page['page_name'], (string) $row['additional_body_classes']);

        if ($code === '') {
            continue;
        }

        // The page keeps no tree of its own: it is still drawn from the design.
        db_q("UPDATE page SET page_tree_code = ?, page_timestamp = UNIX_TIMESTAMP(), page_user = ?, seo_analysis_current = '0'
              WHERE page_id = ?", array($code, (int) $user_id, $page_id));

        if (function_exists('pg_page_revision_record')) {
            pg_page_revision_record($page_id, $style_id, $tree_json, $code, (int) $user_id, 'replace');
        }

        if (function_exists('pg_tr_owner_saved')) {
            pg_tr_owner_saved('page', $page_id);
        }
    }

    if ($has_liveforms) {
        $_SESSION['software']['liveforms'] = $liveforms;
    }

    return true;
}

/**
 * The decoded trees of the shared components, id => tree, read once per
 * request for site search (system widgets left out: their words come from
 * their settings and records).
 *
 * @return array
 */
function pg_tree_search_components()
{
    static $trees = null;

    if ($trees !== null) {
        return $trees;
    }

    $trees = array();

    if (!function_exists('pg_schema_has') || !pg_schema_has('shared_components', 'system_region_config')) {
        return $trees;
    }

    $rows = db_items("SELECT id, tree_json FROM shared_components WHERE system_region_config IS NULL");

    foreach ((array) $rows as $row) {
        $tree = json_decode((string) $row['tree_json'], true);
        if (is_array($tree)) {
            $trees[(int) $row['id']] = $tree;
        }
    }

    return $trees;
}
