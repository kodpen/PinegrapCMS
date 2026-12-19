<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The likeness test between design templates: a template's home page and
 * its signature pages read as the ordered run of their sections and as
 * their sentences, in three profiles (the home page alone, the signature
 * pages alone, both together), and two templates compared by the
 * three-section runs and the sentences they share in each profile. tests/design_template_likeness_test.php
 * compares every pair of the shipped templates with it, so a new template
 * made by looking at another one is refused.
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
 * The shares above which two templates are alike: of their three-section
 * runs, of their sentences, both shares of the smaller template's set
 * (pg_design_template_likeness_compare()); and the fewest runs or sentences
 * in common that can make them alike, so one chance match in a short home
 * page (three sentences, four runs) never does. The numbers and why:
 * docs/memory/designer/design-template-likeness.md.
 *
 * @return array  array('runs' => float, 'sentences' => float, 'min_shared' => int)
 */
function pg_design_template_likeness_limits()
{
    return array('runs' => 0.25, 'sentences' => 0.10, 'min_shared' => 2);
}

/**
 * The shortest sentence, in words, that counts: shorter ones ("Read more",
 * "Book a table") are the shared wording of buttons and headings, not a
 * copied text.
 *
 * @return int
 */
function pg_design_template_likeness_min_words()
{
    return 5;
}

/**
 * The page keys a template is compared by: its home page and the pages its
 * `signature_pages` names, in that order, each once. A template without the
 * key is compared by its home page alone. Pure.
 *
 * @param array $tpl  a template file's array
 * @return string[]
 */
function pg_design_template_likeness_pages($tpl)
{
    $keys = array('home');
    $named = (is_array($tpl) && isset($tpl['signature_pages']) && is_array($tpl['signature_pages'])) ? $tpl['signature_pages'] : array();
    foreach ($named as $key) {
        if (is_string($key) && $key !== '' && !in_array($key, $keys, true)) $keys[] = $key;
    }
    return $keys;
}

/**
 * The page keys of each of a template's three profiles: `home` the home
 * page alone, `signature` the pages its `signature_pages` names without
 * home (none without the key), `all` both together
 * (pg_design_template_likeness_pages()). Each profile is measured apart
 * because a share of the joined set thins out what is copied in one part:
 * a copied home page behind big signature pages, or the other way. Pure.
 *
 * @param array $tpl  a template file's array
 * @return array  array('home' => string[], 'signature' => string[], 'all' => string[])
 */
function pg_design_template_likeness_profile_keys($tpl)
{
    $all = pg_design_template_likeness_pages($tpl);
    return array('home' => array('home'), 'signature' => array_values(array_diff($all, array('home'))), 'all' => $all);
}

/**
 * A template's three profiles (pg_design_template_likeness_profile_keys()),
 * each as pg_design_template_likeness_profile() reads it. Pure when
 * $block_classes is given.
 *
 * @param array      $tpl            a template file's array
 * @param array|null $block_classes  palette block class => anything; null reads the designer's
 * @return array  array('home' => profile, 'signature' => profile, 'all' => profile)
 */
function pg_design_template_likeness_profiles($tpl, $block_classes = null)
{
    if ($block_classes === null) $block_classes = _pg_dtl_block_classes();
    $out = array();
    foreach (pg_design_template_likeness_profile_keys($tpl) as $name => $keys) {
        $out[$name] = pg_design_template_likeness_profile($tpl, $block_classes, $keys);
    }
    return $out;
}

/**
 * Whether two templates are alike in any of their three profiles: the
 * first profile, in the order home, signature, all, whose comparison is
 * alike (pg_design_template_likeness_alike()), or '' for none; and the
 * comparison of every profile. Pure.
 *
 * @param array      $a       pg_design_template_likeness_profiles()
 * @param array      $b       pg_design_template_likeness_profiles()
 * @param array|null $limits  pg_design_template_likeness_limits() when null
 * @return array  array('profile' => string, 'compared' => array(name => pg_design_template_likeness_compare()))
 */
function pg_design_template_likeness_alike_in($a, $b, $limits = null)
{
    $out = array('profile' => '', 'compared' => array());
    foreach (array('home', 'signature', 'all') as $name) {
        $left = (isset($a[$name]) && is_array($a[$name])) ? $a[$name] : array();
        $right = (isset($b[$name]) && is_array($b[$name])) ? $b[$name] : array();
        $compared = pg_design_template_likeness_compare($left, $right);
        $out['compared'][$name] = $compared;
        if ($out['profile'] === '' && pg_design_template_likeness_alike($compared, $limits)) $out['profile'] = $name;
    }
    return $out;
}

/**
 * What a template is compared by in one profile: the three-section runs of
 * the pages $keys names (pg_design_template_likeness_pages() when null) and
 * their sentences, each a sorted list without repeats. Pure when
 * $block_classes is given.
 *
 * A section is a child of the page's <main> (a shared part placed there is
 * read from the template's `shared`). It reads as the first palette block
 * class in it (`block:<class>`), else the first system widget placed in it
 * (`widget:<regionType>`), else the class families in it
 * (pg_design_template_likeness_class_family()), else `plain:<tag>`.
 *
 * @param array         $tpl            a template file's array
 * @param array|null    $block_classes  palette block class => anything; null reads the designer's
 * @param string[]|null $keys           the page keys read, in order
 * @return array  array('pages' => string[], 'runs' => string[], 'sentences' => string[])
 */
function pg_design_template_likeness_profile($tpl, $block_classes = null, $keys = null)
{
    if ($block_classes === null) $block_classes = _pg_dtl_block_classes();
    $block_classes = is_array($block_classes) ? $block_classes : array();
    // The site's name is the placeholder until Publish fills it.
    $names = array('{{site_name}}');

    $pages = array();
    foreach ((isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $page) {
        if (is_array($page) && isset($page['key']) && is_string($page['key'])) $pages[$page['key']] = $page;
    }

    $used = array();
    $runs = array();
    $sentences = array();
    foreach (is_array($keys) ? $keys : pg_design_template_likeness_pages($tpl) as $key) {
        if (!isset($pages[$key]['tree']) || !is_array($pages[$key]['tree'])) continue;
        $used[] = $key;
        $sections = _pg_dtl_sections($pages[$key]['tree'], $tpl);
        $kinds = array();
        foreach ($sections as $section) {
            $kinds[] = _pg_dtl_section_kind($section, $tpl, $block_classes);
            foreach (_pg_dtl_texts($section, $tpl) as $text) {
                foreach (pg_design_template_likeness_sentences($text, $names) as $sentence) $sentences[$sentence] = true;
            }
        }
        for ($i = 0; $i + 2 < count($kinds); $i++) {
            $runs[$kinds[$i] . ' > ' . $kinds[$i + 1] . ' > ' . $kinds[$i + 2]] = true;
        }
    }
    $runs = array_keys($runs);
    $sentences = array_keys($sentences);
    sort($runs);
    sort($sentences);
    return array('pages' => $used, 'runs' => $runs, 'sentences' => $sentences);
}

/**
 * The sentences of one text as the test compares them: tags and entities
 * gone, each name in $names taken out, split at . ! ? and line ends, lower
 * case, letters, digits and single spaces only; a sentence with fewer than
 * pg_design_template_likeness_min_words() words holding a letter is left
 * out (a telephone number is no sentence). Pure.
 *
 * @param string   $text
 * @param string[] $names  the site's name as the template writes it
 * @return string[]
 */
function pg_design_template_likeness_sentences($text, $names = array())
{
    $text = html_entity_decode(strip_tags(str_replace(array('<br>', '<br/>', '<br />', '</p>', '</li>'), "\n", (string)$text)), ENT_QUOTES, 'UTF-8');
    foreach ((array)$names as $name) {
        $name = (string)$name;
        if ($name !== '') $text = str_ireplace($name, ' ', $text);
    }
    $out = array();
    foreach (preg_split('/[.!?]+(?=\s|$)|[\r\n]+/u', $text) as $part) {
        $part = function_exists('mb_strtolower') ? mb_strtolower($part, 'UTF-8') : strtolower($part);
        $part = trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $part)));
        if ($part === '' || preg_match_all('/\S*\p{L}\S*/u', $part) < pg_design_template_likeness_min_words()) continue;
        $out[] = $part;
    }
    return $out;
}

/**
 * What two profiles share: the runs and the sentences in both, and each as
 * a share of the smaller profile's set (0 when either has none). Pure.
 *
 * @param array $a  pg_design_template_likeness_profile()
 * @param array $b  pg_design_template_likeness_profile()
 * @return array  array('runs' => string[], 'run_share' => float, 'sentences' => string[], 'sentence_share' => float)
 */
function pg_design_template_likeness_compare($a, $b)
{
    $out = array();
    foreach (array('runs' => 'run_share', 'sentences' => 'sentence_share') as $set => $share) {
        $left = (isset($a[$set]) && is_array($a[$set])) ? $a[$set] : array();
        $right = (isset($b[$set]) && is_array($b[$set])) ? $b[$set] : array();
        $both = array_values(array_intersect($left, $right));
        $smaller = min(count($left), count($right));
        $out[$set] = $both;
        $out[$share] = $smaller > 0 ? round(count($both) / $smaller, 4) : 0.0;
    }
    return $out;
}

/**
 * Whether a comparison makes two templates alike: more than the limit's
 * share of runs, or of sentences, in common, and at least `min_shared` of
 * them. Pure.
 *
 * @param array      $compared  pg_design_template_likeness_compare()
 * @param array|null $limits    pg_design_template_likeness_limits() when null
 * @return bool
 */
function pg_design_template_likeness_alike($compared, $limits = null)
{
    $limits = array_merge(pg_design_template_likeness_limits(), is_array($limits) ? $limits : array());
    $min = max(1, (int)$limits['min_shared']);
    foreach (array('runs' => 'run_share', 'sentences' => 'sentence_share') as $set => $share) {
        $count = (isset($compared[$set]) && is_array($compared[$set])) ? count($compared[$set]) : 0;
        if ($count >= $min && isset($compared[$share]) && $compared[$share] > $limits[$set]) return true;
    }
    return false;
}

/**
 * The family a class belongs to as a section is read, or '' for one that
 * says nothing of the section's make: a Bootstrap utility (spacing, colour,
 * type, flex, grid) or an icon. A Bootstrap component is its own family
 * (`card-body` is `card`, `list-group-item` is `list-group`); any other
 * class is a template's own, read without its prefix, so `pbw-eyebrow` and
 * `pcf-eyebrow` are both `eyebrow`. Pure.
 *
 * The names are Bootstrap 5.3.8's, the framework the templates' pages use.
 *
 * @param string $class
 * @return string
 */
function pg_design_template_likeness_class_family($class)
{
    static $utility = null, $component = null;
    if ($utility === null) {
        $utility = array_flip(array('active', 'align', 'bg', 'bi', 'border', 'bottom', 'clearfix', 'col', 'collapse', 'collapsed', 'column', 'container', 'd', 'display', 'end', 'fade', 'fixed', 'flex', 'float', 'focus', 'font', 'fs', 'fst', 'fw', 'g', 'gap', 'gx', 'gy', 'h', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hstack', 'icon', 'img', 'justify', 'lead', 'lh', 'link', 'm', 'mb', 'me', 'mh', 'min', 'ms', 'mt', 'mw', 'mx', 'my', 'object', 'offset', 'opacity', 'order', 'overflow', 'p', 'pb', 'pe', 'position', 'ps', 'pt', 'px', 'py', 'ratio', 'rounded', 'row', 'shadow', 'show', 'small', 'start', 'sticky', 'stretched', 'text', 'top', 'translate', 'user', 'vh', 'visually', 'vr', 'vstack', 'vw', 'w', 'z')); /* @pg-site-output */
        $component = array_flip(array('accordion', 'alert', 'badge', 'blockquote', 'breadcrumb', 'btn', 'card', 'carousel', 'dropdown', 'figure', 'form', 'input', 'list', 'modal', 'nav', 'navbar', 'pagination', 'placeholder', 'progress', 'spinner', 'tab', 'table', 'toast')); /* @pg-site-output */
    }
    $class = trim((string)$class);
    if ($class === '') return '';
    $parts = explode('-', $class);
    $head = $parts[0];
    if (isset($utility[$head])) return '';
    if (isset($component[$head])) {
        // list-group, list-inline and list-unstyled are three things.
        return ($head === 'list' && isset($parts[1])) ? 'list-' . $parts[1] : $head;
    }
    return count($parts) > 1 ? implode('-', array_slice($parts, 1)) : $class;
}

// The palette block classes the designer knows, class => its rule.
function _pg_dtl_block_classes()
{
    $source = function_exists('_pg_designer_block_css_source') ? _pg_designer_block_css_source() : array('rules' => array());
    return (isset($source['rules']) && is_array($source['rules'])) ? $source['rules'] : array();
}

// The sections of a page tree: the children of its <main> elements, a
// shared part placed there read from the template.
function _pg_dtl_sections($tree, $tpl)
{
    $sections = array();
    $stack = array($tree);
    while ($stack) {
        $node = array_shift($stack);
        if (!is_array($node)) continue;
        $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
        $children = (isset($node['children']) && is_array($node['children'])) ? $node['children'] : array();
        if (isset($props['tag']) && $props['tag'] === 'main') {
            foreach ($children as $child) $sections[] = _pg_dtl_resolve($child, $tpl);
            continue;
        }
        foreach (array_reverse($children) as $child) array_unshift($stack, $child);
    }
    return $sections;
}

// A placed shared part as its tree, any other node as it is.
function _pg_dtl_resolve($node, $tpl)
{
    $key = isset($node['props']['templateShared']) ? $node['props']['templateShared'] : null;
    if (is_string($key) && isset($tpl['shared'][$key]['tree']) && is_array($tpl['shared'][$key]['tree'])) {
        return $tpl['shared'][$key]['tree'];
    }
    return $node;
}

// The nodes of a section in document order, shared parts read from the
// template once each.
function _pg_dtl_nodes($section, $tpl)
{
    $out = array();
    $seen = array();
    $stack = array($section);
    while ($stack) {
        $node = array_shift($stack);
        if (!is_array($node)) continue;
        $key = isset($node['props']['templateShared']) ? $node['props']['templateShared'] : null;
        if (is_string($key)) {
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $node = _pg_dtl_resolve($node, $tpl);
        }
        $out[] = $node;
        $children = (isset($node['children']) && is_array($node['children'])) ? $node['children'] : array();
        foreach (array_reverse($children) as $child) array_unshift($stack, $child);
    }
    return $out;
}

// How one section reads in a run (see pg_design_template_likeness_profile()).
function _pg_dtl_section_kind($section, $tpl, $block_classes)
{
    $nodes = _pg_dtl_nodes($section, $tpl);
    $widget = null;
    $families = array();
    foreach ($nodes as $node) {
        $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
        $classes = (isset($props['cssClass']) && is_string($props['cssClass'])) ? preg_split('/\s+/', trim($props['cssClass'])) : array();
        foreach ($classes as $class) {
            if ($class === '') continue;
            if (isset($block_classes[$class])) return 'block:' . $class;
            $family = pg_design_template_likeness_class_family($class);
            if ($family !== '') $families[$family] = true;
        }
        if ($widget === null && isset($props['templateWidget']) && is_string($props['templateWidget'])) {
            $config = isset($tpl['widgets'][$props['templateWidget']]['config']) ? $tpl['widgets'][$props['templateWidget']]['config'] : array();
            $widget = (is_array($config) && isset($config['regionType']) && is_string($config['regionType'])) ? $config['regionType'] : 'widget';
        }
    }
    if ($widget !== null) return 'widget:' . $widget;
    if ($families) {
        $families = array_keys($families);
        sort($families);
        return 'class:' . implode('+', $families);
    }
    $tag = isset($section['props']['tag']) && is_string($section['props']['tag']) ? $section['props']['tag'] : (isset($section['type']) ? (string)$section['type'] : 'node');
    return 'plain:' . $tag;
}

// The texts a section shows: its nodes' `text`, `html` and `alt` values.
function _pg_dtl_texts($section, $tpl)
{
    $out = array();
    foreach (_pg_dtl_nodes($section, $tpl) as $node) {
        foreach (array('text', 'html', 'alt') as $prop) {
            if (isset($node['props'][$prop]) && is_string($node['props'][$prop]) && $node['props'][$prop] !== '') $out[] = $node['props'][$prop];
        }
    }
    return $out;
}
