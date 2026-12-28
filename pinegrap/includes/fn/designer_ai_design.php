<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The design a "Whole design" request of the Studio's Assistant is about, on
 * a site with several: which pages and shared components are the open
 * design's, what the assistant is told of it, and the refusal of a change
 * outside it that the person did not name.
 *
 * Memory: docs/memory/designer/designer-assistant-open-design.md
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most pages and the most components of the open design named at once. */
define('PG_DESIGN_AI_OWN_NAMED', 30);

/**
 * The components each stored tree places: the rows' own columns with the ids
 * in place of the tree. One query, read a row at a time, so the trees of a
 * whole site never stand in memory together. A read that breaks off ends the
 * request: a component whose pages were not read would pass for one no design
 * shows.
 *
 * @param string $sql its column `tree` is a tree's JSON
 * @return array[] rows, with `parts` (component ids) for `tree`
 */
if (!function_exists('pg_design_ai_placing_rows')) {
    function pg_design_ai_placing_rows($sql)
    {
        $rows = array();
        $result = mysqli_query(db::$con, $sql, MYSQLI_USE_RESULT);

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            preg_match_all('/"sharedId":\s*"?(\d+)/', (string) $row['tree'], $found);
            unset($row['tree']);
            $rows[] = $row + array('parts' => array_map('intval', array_keys(array_flip($found[1]))));
        }

        if (mysqli_errno(db::$con)) {
            pg_db_failed();
        }

        mysqli_free_result($result);

        return $rows;
    }
}

/**
 * Which component stands in which: a held component's id => the ids of the
 * components and widgets whose own tree places it. One query.
 *
 * @return array
 */
function pg_design_ai_component_holders()
{
    $holders = array();

    foreach (pg_design_ai_placing_rows("SELECT id, tree_json AS tree FROM shared_components WHERE tree_json LIKE '%\"sharedId\":%'") as $row) {
        foreach ($row['parts'] as $part) {
            $holders[$part][] = (int) $row['id'];
        }
    }

    return $holders;
}

/**
 * The pages that place each component directly, by design: component id =>
 * design id => number of pages. One query.
 *
 * @return array
 */
function pg_design_ai_component_places()
{
    $bin = function_exists('pg_recycle_bin_folder_ids') ? array_map('intval', (array) pg_recycle_bin_folder_ids()) : array();
    $places = array();

    foreach (pg_design_ai_placing_rows("SELECT page_style, page_tree_json AS tree FROM page
        WHERE page_style > 0 AND page_tree_json LIKE '%\"sharedId\":%' AND " . pg_page_visual_design_sql('page.')
        . (!empty($bin) ? " AND page_folder NOT IN (" . implode(',', $bin) . ")" : '')) as $row) {
        foreach ($row['parts'] as $part) {
            $places[$part][(int) $row['page_style']] = ($places[$part][(int) $row['page_style']] ?? 0) + 1;
        }
    }

    return $places;
}

/**
 * The designs each component shows in: those of the pages that place it and
 * of the components it stands in. Pure.
 *
 * @param array $places  pg_design_ai_component_places()
 * @param array $holders pg_design_ai_component_holders()
 * @return array component id => design ids
 */
function pg_design_ai_component_designs($places, $holders)
{
    $out = array();

    foreach (array_unique(array_merge(array_keys($places), array_keys($holders))) as $id) {
        $seen = array($id => true);
        $todo = array($id);
        $designs = array();

        while ($todo) {
            $one = array_pop($todo);
            $designs += (array) ($places[$one] ?? array());

            foreach ((array) ($holders[$one] ?? array()) as $holder) {
                if (empty($seen[$holder])) {
                    $seen[$holder] = true;
                    $todo[] = $holder;
                }
            }
        }

        $out[$id] = array_keys($designs);
        sort($out[$id]);
    }

    return $out;
}

/**
 * The design a request for the whole site is about, or null when the site's
 * pages are all of one design: there is nothing to keep apart then.
 *
 * @param array|null   $row
 * @param array|null   $pages      pg_design_ai_site_page_rows()
 * @param array[]|null $components pg_design_ai_site_components()
 * @param array|null   $places     pg_design_ai_component_places()
 * @return array|null id, name, page_id, designs (id => name), pages (id =>
 *                    name), components (id => name, those of the open page
 *                    first), here (ids the open page shows), shown
 *                    (component id => design ids)
 */
function pg_design_ai_open_design($row, $pages = null, $components = null, $places = null)
{
    if (!is_array($row) || !pg_design_ai_is_site_request($row)) {
        return null;
    }

    $pages = ($pages === null) ? pg_design_ai_site_page_rows() : $pages;

    if (count(array_unique(array_map('intval', array_column($pages, 'page_style')))) < 2) {
        return null;
    }

    $page = pg_design_ai_page((int) $row['page_id']);

    if (!$page) {
        return null;
    }

    $tree = pg_design_ai_base_tree($row, $page);
    $on_page = array();
    _vt_collect_shared_ids($tree, $on_page);

    return pg_design_ai_open_design_of($page, $pages, ($components === null) ? pg_design_ai_site_components() : $components,
        ($places === null) ? pg_design_ai_component_places() : $places, pg_design_ai_component_holders(), array_keys($on_page));
}

/**
 * pg_design_ai_open_design() from what was read. Pure.
 *
 * @param array   $page       the open page
 * @param array[] $pages
 * @param array[] $components
 * @param array   $places
 * @param array   $holders
 * @param int[]   $on_page    the components the open page places, as its
 *                            editor tab holds it
 * @return array
 */
function pg_design_ai_open_design_of($page, $pages, $components, $places, $holders, $on_page)
{
    $id = (int) $page['style_id'];
    $out = array('id' => $id, 'name' => (string) $page['style_name'], 'page_id' => (int) $page['page_id'], 'designs' => array(), 'pages' => array(), 'components' => array(), 'here' => array());
    $here = array_fill_keys(array_map('intval', $on_page), true);

    // Placed in the tab and not saved yet: the open design's all the same.
    foreach (array_keys($here) as $part) {
        $places[$part][$id] = $places[$part][$id] ?? 0;
    }

    foreach ($pages as $one) {
        $design = (int) $one['page_style'];
        $out['designs'][$design] = ((string) ($one['style_name'] ?? '') !== '') ? (string) $one['style_name'] : '#' . $design;

        if ($design === $id) {
            $out['pages'][(int) $one['page_id']] = (string) $one['page_name'];
        }
    }

    $out['shown'] = pg_design_ai_component_designs($places, $holders);
    $on_here = pg_design_ai_component_designs(array_fill_keys(array_keys($here), array($id => 1)), $holders);
    $rest = array();

    foreach ($components as $component) {
        $part = (int) $component['id'];

        if (!empty($on_here[$part])) {
            $out['here'][] = $part;
            $out['components'][$part] = (string) $component['name'];
        } elseif (in_array($id, $out['shown'][$part] ?? array(), true)) {
            $rest[$part] = (string) $component['name'];
        }
    }

    $out['components'] += $rest;

    return $out;
}

/**
 * The names of the designs a component shows in, the open one first. Pure.
 *
 * @param array $open pg_design_ai_open_design()
 * @param int   $component_id
 * @return string[]
 */
function pg_design_ai_design_names($open, $component_id)
{
    $names = array();

    foreach ($open['shown'][(int) $component_id] ?? array() as $design) {
        $names[$design] = $open['designs'][$design] ?? '#' . $design;
    }

    return array_values((isset($names[$open['id']]) ? array($open['id'] => $names[$open['id']]) : array()) + $names);
}

/**
 * The lines of a request's first message on the open design: its name and
 * the shared components its pages place. Pure.
 *
 * @param array|null $open
 * @return string[]
 */
function pg_design_ai_open_design_lines($open)
{
    if (!$open) {
        return array();
    }

    $said = array('design ' . $open['id'] . ': ' . $open['name'], count($open['pages']) . ' pages');

    foreach (array_slice($open['components'], 0, PG_DESIGN_AI_OWN_NAMED, true) as $id => $name) {
        $said[] = 'component_id ' . $id . ': ' . $name . (in_array($id, $open['here'], true) ? ' (on the open page)' : '');
    }

    $more = count($open['components']) - PG_DESIGN_AI_OWN_NAMED;

    if ($more > 0) {
        $said[] = $more . ' more; list_pages names them';
    }

    return array(
        'The site has ' . count($open['designs']) . ' designs. The request is about the one that is open, with the shared components its pages show:',
        pg_ai_data_block('open design', implode("\n", $said)),
        '',
    );
}

/**
 * What list_pages and find_text say of where a page or a component belongs.
 * Pure.
 *
 * @param array|null $open
 * @param int        $style_id     of a page
 * @param int        $component_id in place of a page
 * @return array empty with one design on the site
 */
function pg_design_ai_design_facts($open, $style_id, $component_id = 0)
{
    if (!$open) {
        return array();
    }

    if ((int) $component_id > 0) {
        return array('designs' => pg_design_ai_design_names($open, $component_id), 'open_design' => in_array($open['id'], $open['shown'][(int) $component_id] ?? array(), true));
    }

    return array('design' => $open['designs'][(int) $style_id] ?? '#' . (int) $style_id, 'open_design' => (int) $style_id === $open['id']);
}

/**
 * Page rows with the open page first, then its design's, then the others;
 * each part keeps its order. Pure.
 *
 * @param array[]    $pages
 * @param array|null $open
 * @return array[]
 */
function pg_design_ai_open_first($pages, $open)
{
    if (!$open) {
        return $pages;
    }

    $parts = array(array(), array(), array());

    foreach ($pages as $page) {
        $parts[((int) $page['page_id'] === $open['page_id']) ? 0 : (((int) $page['page_style'] === $open['id']) ? 1 : 2)][] = $page;
    }

    return array_merge($parts[0], $parts[1], $parts[2]);
}

/**
 * Component rows with the open page's first, then the open design's, then
 * the others. Pure.
 *
 * @param array[] $components
 * @param array   $open
 * @return array[]
 */
function pg_design_ai_open_components_first($components, $open)
{
    $rows = array_column($components, null, 'id');

    return array_values(array_intersect_key(array_replace($open['components'], $rows), $rows));
}

/* ---------------------------------------------------------------------------
   What the person named
   --------------------------------------------------------------------------- */

/**
 * A sentence or a name as words to compare: small letters without marks, a
 * suffix after an apostrophe left out, each with whether it stands in
 * quotation marks. Pure.
 *
 * @param string $text
 * @return array[] word, quoted
 */
function pg_design_ai_name_words($text)
{
    $text = mb_strtolower(strtr((string) $text, array('İ' => 'i', 'I' => 'i')), 'UTF-8');
    $text = strtr($text, array('ı' => 'i', 'ş' => 's', 'ğ' => 'g', 'ü' => 'u', 'ö' => 'o', 'ç' => 'c', 'â' => 'a', 'î' => 'i', 'û' => 'u'));
    $text = (string) preg_replace('/(?<=[\p{L}\p{N}])[\'’]\p{L}+/u', '', $text);
    $words = array();
    $quoted = false;

    preg_match_all('/["“”„«»\'‘’]|[\p{L}\p{N}]+/u', $text, $found);

    foreach ($found[0] as $one) {
        if (preg_match('/^["“”„«»\'‘’]$/u', $one)) {
            $quoted = !$quoted;
        } else {
            $words[] = array('word' => $one, 'quoted' => $quoted);
        }
    }

    return $words;
}

/**
 * Where a name stands in a sentence: the first word's place => the last
 * one's. The last word of a longer name may carry a suffix. Pure.
 *
 * @param array[] $words pg_design_ai_name_words()
 * @param string  $name
 * @return array
 */
function pg_design_ai_name_spans($words, $name)
{
    $name = array_column(pg_design_ai_name_words($name), 'word');
    $size = count($name);
    $spans = array();

    for ($at = 0; ($size > 0) && ($at + $size <= count($words)); $at++) {
        foreach ($name as $i => $word) {
            $said = $words[$at + $i]['word'];
            $suffix = ($size > 1) && ($i === $size - 1) && (strlen($word) > 3) && (strpos($said, $word) === 0);

            if (($said !== $word) && !$suffix) {
                continue 2;
            }
        }

        $spans[$at] = $at + $size - 1;
    }

    return $spans;
}

/**
 * Whether the person's sentence names a design or a component: its name
 * beside the word design or component, or a name of two words or more
 * outside quotation marks. A part of a longer name the open design has
 * names that one. Pure.
 *
 * @param string   $sentence
 * @param string   $name
 * @param string[] $own      the names the open design has
 * @return bool
 */
function pg_design_ai_named_in($sentence, $name, $own)
{
    $words = pg_design_ai_name_words($sentence);
    $spans = pg_design_ai_name_spans($words, $name);
    $taken = array();

    foreach ($spans ? $own : array() as $one) {
        foreach (pg_design_ai_name_spans($words, $one) as $from => $to) {
            $taken[] = array($from, $to);
        }
    }

    $kind = function ($at) use ($words) {
        return isset($words[$at]) && preg_match('/^(design|tasarim|component|bilesen|parca)/', $words[$at]['word']);
    };

    foreach ($spans as $from => $to) {
        foreach ($taken as $span) {
            if (($span[0] <= $from) && ($span[1] >= $to)) {
                continue 2;
            }
        }

        if ($kind($from - 1) || $kind($to + 1) || (($to > $from) && !$words[$from]['quoted'])) {
            return true;
        }
    }

    return false;
}

/**
 * The other designs a change would stand in: none when the open design
 * shows it too, or when no design does. Pure.
 *
 * @param array $open
 * @param int   $style_id     of the page
 * @param int   $component_id in place of a page
 * @return string[] their names
 */
function pg_design_ai_outside($open, $style_id, $component_id)
{
    if ((int) $component_id > 0) {
        return in_array($open['id'], $open['shown'][(int) $component_id] ?? array(), true) ? array() : pg_design_ai_design_names($open, $component_id);
    }

    return ((int) $style_id === $open['id']) ? array() : array($open['designs'][(int) $style_id] ?? '#' . (int) $style_id);
}

/**
 * Why a change outside the open design is not proposed, '' when it is: the
 * person's own sentence has to name the design or the component. Pure.
 *
 * @param array|null $open
 * @param array      $target   page_name, style_id, component_id
 * @param string     $sentence what the person wrote
 * @return string for the assistant
 */
function pg_design_ai_design_refusal($open, $target, $sentence)
{
    $component_id = (int) ($target['component_id'] ?? 0);
    $outside = $open ? pg_design_ai_outside($open, (int) $target['style_id'], $component_id) : array();

    if (!$outside) {
        return '';
    }

    $own = array_merge(array($open['name']), $open['pages'], $open['components']);

    foreach (($component_id > 0) ? array_merge($outside, array($target['page_name'])) : $outside as $name) {
        if (pg_design_ai_named_in($sentence, $name, $own)) {
            return '';
        }
    }

    $named = array();

    foreach (array_slice($open['components'], 0, PG_DESIGN_AI_OWN_NAMED, true) as $id => $name) {
        $named[] = '"' . $name . '" (component_id ' . $id . (in_array($id, $open['here'], true) ? ', on the open page' : '') . ')';
    }

    $pages = array();

    foreach (array_slice($open['pages'], 0, PG_DESIGN_AI_OWN_NAMED, true) as $id => $name) {
        $pages[] = '"' . $name . '" (page_id ' . $id . ')';
    }

    return (($component_id > 0) ? 'The shared component "' : 'The page "') . $target['page_name'] . '" belongs to the design "' . implode('", "', $outside) . '", not to "' . $open['name'] . '", the one that is open, and the person named neither. Nothing was changed.'
        . ' The open design\'s own shared components: ' . ($named ? implode(', ', $named) : 'none') . '. Its pages: ' . implode(', ', $pages) . '.'
        . ' Make the change there. Where the open design has no such place, change nothing: say so in your answer, name the other design where it stands, and that the person can ask for it by that design\'s name ("in the design ...").';
}

/**
 * What a proposal keeps of the designs for its card: names of the designs
 * it shows in, and whether the open one is not among them. null when there
 * is nothing to say. Pure.
 *
 * @param array|null $open
 * @param int        $style_id
 * @param int        $component_id
 * @return array|null in, outside, page (1 for a page's own card)
 */
function pg_design_ai_design_step($open, $style_id, $component_id)
{
    if (!$open) {
        return null;
    }

    $outside = pg_design_ai_outside($open, $style_id, $component_id);

    if ($outside) {
        return array('in' => $outside, 'outside' => true, 'page' => ((int) $component_id > 0) ? 0 : 1);
    }

    $in = ((int) $component_id > 0) ? pg_design_ai_design_names($open, $component_id) : array();

    return (count($in) > 1) ? array('in' => $in, 'outside' => false) : null;
}

/**
 * The card's words on the designs.
 *
 * @param mixed $step pg_design_ai_design_step()
 * @return string
 */
function pg_design_ai_design_told($step)
{
    if (!is_array($step) || empty($step['in'])) {
        return '';
    }

    $names = implode(', ', array_map('strval', (array) $step['in']));

    if (empty($step['outside'])) {
        return lang(array('string' => 'Used in the designs {var:1}', 'vars' => $names));
    }

    if (!empty($step['page'])) {
        return lang(array('string' => 'In the design {var:1}, not in the one that is open', 'vars' => $names));
    }

    return (count($step['in']) > 1) ? lang(array('string' => 'Used in the designs {var:1}, not in the one that is open', 'vars' => $names))
        : lang(array('string' => 'Used in the design {var:1}, not in the one that is open', 'vars' => $names));
}
