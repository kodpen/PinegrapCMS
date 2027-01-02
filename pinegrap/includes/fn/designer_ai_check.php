<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Page Design Studio - the server's check after every Assistant proposal:
 * the page as the proposal leaves it is read for links that lead nowhere,
 * pictures and files that are not there, data bound to a page that is gone
 * and components left unfinished (a shared component that no longer
 * exists, a place's values no field takes, sample text left in, a tab with
 * no pane).
 *
 * Only what the proposal brings is held against it: a problem the page
 * already had before the change is not its problem. The check is a script,
 * never the model; its result goes to the assistant once (it may answer
 * it), then it stands as the proposal's line on its card.
 *
 * The walk over a tree and the verdicts are pure; pg_design_ai_check() reads
 * the names the links reach, the pages bound by id and the shared
 * components placed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/link_resolve.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/component_overrides.php');

/** The most problems one check keeps. */
define('PG_DESIGN_AI_CHECK_KEPT', 12);

/** The four kinds the check reads, in the order its line names them. */
function pg_design_ai_check_kinds()
{
    return array('links', 'files', 'data', 'components');
}

/**
 * What a tree holds that the check reads: links (href, bound page id),
 * files (pictures' sources, file addresses in the page CSS), data (bound
 * elements), components (shared components placed, sample text), tabs
 * (pg_design_ai_check_tab()) and the element ids an anchor can reach. The
 * inside of a shared_ref is the component's, never the page's.
 *
 * @param array $tree
 * @return array links, files, data, components, texts, anchors, tabs,
 *               scripted (a raw HTML element brings a script)
 */
function pg_design_ai_check_collect($tree)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

    $out = array('links' => array(), 'files' => array(), 'data' => array(), 'components' => array(), 'texts' => array(), 'anchors' => array(),
        'tabs' => array(), 'scripted' => false);
    // $in: '' | tabs (inside a .nav-tabs list) | island (a widget's inside).
    $walk = function ($node, $in = '') use (&$walk, &$out) {
        if (!is_array($node)) {
            return;
        }

        $id = pg_design_ai_check_word($node['_id'] ?? '');
        $type = pg_design_ai_check_word($node['type'] ?? '');
        $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
        $attrs = pg_design_ai_check_attrs($props);
        $bindings = (isset($props['_bindings']) && is_array($props['_bindings'])) ? $props['_bindings'] : array();

        $anchor = isset($props['id']) && is_scalar($props['id']) ? trim((string) $props['id']) : '';
        $anchor = ($anchor !== '') ? $anchor : (isset($attrs['id']) ? trim($attrs['id']) : '');

        if ($anchor !== '') {
            $out['anchors'][$anchor] = true;
        }

        if ($type === 'shared_ref') {
            $shared = $props['sharedId'] ?? 0;
            $out['components'][] = array('node' => $id, 'id' => is_scalar($shared) ? (int) $shared : 0, 'name' => pg_design_ai_check_word($props['sharedName'] ?? ''), 'place' => pg_co_place_values($node));

            return;
        }

        $bound = array();

        foreach ($bindings as $key => $value) {
            if (is_scalar($value) && ((string) $value !== '')) {
                $bound[(string) $key] = (string) $value;
            }
        }

        if (!empty($bound)) {
            $page_id = 0;

            if (($bound['href'] ?? '') === '__page_link') {
                $raw = $props['_bindParams']['href']['page_id'] ?? 0;
                $page_id = (is_int($raw) || (is_string($raw) && ctype_digit($raw))) ? (int) $raw : 0;
            }

            $out['data'][] = array('node' => $id, 'keys' => array_keys($bound), 'page_id' => $page_id);
        }

        $island = function_exists('pg_design_ai_island_kind') && (pg_design_ai_island_kind($node) !== '');
        $in = $island ? 'island' : ((($in === '') && preg_match('/(^|\s)nav-tabs(\s|$)/', pg_design_ai_check_word($props['cssClass'] ?? ''))) ? 'tabs' : $in); /* @pg-site-output */
        $tab = (($in !== 'island') && !isset($bound['href'])) ? pg_design_ai_check_tab($type, $props, $attrs, $in === 'tabs') : null;

        if ($tab) {
            $out['tabs'][] = array('node' => $id, 'words' => pg_design_ai_check_tree_words($node) ?: ($attrs['aria-label'] ?? '')) + $tab;
        }

        // A link's address: its own prop, else the one in its attributes. A
        // Bootstrap toggle opens a part of the page, never an address; one
        // bound to the data gets its address from there.
        $href = isset($props['href']) && is_scalar($props['href']) ? (string) $props['href'] : '';
        $href = (trim($href) !== '') ? $href : (isset($attrs['href']) ? $attrs['href'] : null);

        if (!$tab && ($href !== null || pg_design_ai_check_is_link($type, $props)) && !isset($attrs['data-bs-toggle']) && !isset($bound['href']) && !isset($bound['action'])) {
            $out['links'][] = array('node' => $id, 'href' => (string) $href);
        }

        // A picture's source, unless the data gives it.
        if (pg_design_ai_check_is_picture($type, $props) && !isset($bound['src'])) {
            $src = isset($props['src']) && is_scalar($props['src']) ? (string) $props['src'] : (isset($attrs['src']) ? $attrs['src'] : '');
            $out['files'][] = array('node' => $id, 'src' => $src, 'css' => false);
        }

        // The links written in a text, and the element ids its markup
        // gives (<h2 id="faq">), which a #name link reaches.
        foreach (array('text', 'html') as $key) {
            if (isset($props[$key]) && is_string($props[$key]) && (stripos($props[$key], '<script') !== false)) {
                $out['scripted'] = true;
            }

            if (isset($props[$key]) && is_string($props[$key]) && (stripos($props[$key], '<a') !== false)) {
                foreach (pg_design_ai_check_text_links($props[$key]) as $one) {
                    $out['links'][] = array('node' => $id, 'href' => $one);
                }
            }

            if (isset($props[$key]) && is_string($props[$key]) && preg_match_all('/<(?:[a-z][^>]*?[\s"\']id|a\b[^>]*?[\s"\']name)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $props[$key], $ids, PREG_SET_ORDER)) {
                foreach ($ids as $m) {
                    $name = trim(html_entity_decode($m[3] ?? (($m[2] ?? '') !== '' ? $m[2] : $m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

                    if ($name !== '') {
                        $out['anchors'][$name] = true;
                    }
                }
            }
        }

        // The page CSS (the block page_css writes) names its files with url().
        if (!empty($props['_aiCss']) && function_exists('pg_design_ai_css_of_node')) {
            foreach (pg_design_ai_check_css_urls(pg_design_ai_css_of_node($node)) as $url) {
                $out['files'][] = array('node' => $id, 'src' => $url, 'css' => true);
            }
        }

        // The words a visitor reads, for sample text left in; an island's
        // words are the widget's or the component's.
        $words = $island ? '' : pg_design_ai_check_words($props);

        if ($words !== '') {
            $out['texts'][] = array('node' => $id, 'text' => $words);
        }

        foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
            $walk($child, $in);
        }
    };

    $walk($tree);
    $out['anchors'] = array_keys($out['anchors']);

    return $out;
}

/**
 * A value a tree gives as a word: a scalar as text, anything else (a list
 * a model wrote where a word belongs) as ''. Pure.
 *
 * @param mixed $value
 * @return string
 */
function pg_design_ai_check_word($value)
{
    return is_scalar($value) ? (string) $value : '';
}

/**
 * The words of a node's own text props, tags taken off.
 *
 * @param array $props
 * @return string
 */
function pg_design_ai_check_words($props)
{
    $words = array();

    foreach (array('text', 'label', 'alt', 'placeholder', 'title') as $key) {
        if (isset($props[$key]) && is_string($props[$key]) && ($props[$key] !== '')) {
            $words[] = html_entity_decode(strip_tags(preg_replace('/\{var:[1-9][0-9]?\}/', ' ', $props[$key])), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
    }

    return trim(preg_replace('/\s+/u', ' ', implode(' ', $words)));
}

/**
 * A node's attributes (props._attrs) as name => value, names in lower case.
 *
 * @param array $props
 * @return array
 */
function pg_design_ai_check_attrs($props)
{
    $out = array();

    foreach ((isset($props['_attrs']) && is_array($props['_attrs'])) ? $props['_attrs'] : array() as $attr) {
        if (is_array($attr) && isset($attr['name']) && is_scalar($attr['name'])) {
            $out[strtolower(trim((string) $attr['name']))] = isset($attr['value']) && is_scalar($attr['value']) ? (string) $attr['value'] : '';
        }
    }

    return $out;
}

/**
 * A tab of the page: a role="tab" element, a Bootstrap tab toggle or a button
 * of a .nav-tabs list. None is a control that opens something else, one that
 * is switched off, one with a script of its own, and a link that leads to a
 * page or to an anchor (it is read as a link). Pure.
 *
 * @param string $type
 * @param array  $props
 * @param array  $attrs pg_design_ai_check_attrs()
 * @param bool   $listed inside a .nav-tabs list
 * @return array|null pane (the element id it shows, '' for none), toggle
 *                    (Bootstrap works it: its target is all it goes by)
 */
function pg_design_ai_check_tab($type, $props, $attrs, $listed)
{
    $toggle = strtolower(trim($attrs['data-bs-toggle'] ?? ''));
    $tag = ($type === 'semantic') ? strtolower(pg_design_ai_check_word($props['tag'] ?? '')) : '';

    if (($toggle !== '') ? !in_array($toggle, array('tab', 'pill', 'list'), true)
        : ((strtolower(trim($attrs['role'] ?? '')) !== 'tab') && !($listed && ($tag === 'button')))) {
        return null;
    }

    if (isset($attrs['disabled']) || isset($attrs['data-bs-slide-to']) || preg_match('/(^|\s)disabled(\s|$)/', pg_design_ai_check_word($props['cssClass'] ?? ''))
        || preg_grep('/^on[a-z]+$/', array_keys($attrs))) {
        return null;
    }

    $href = trim(pg_design_ai_check_word($props['href'] ?? ''));
    $href = ($href !== '') ? $href : trim($attrs['href'] ?? '');
    $target = trim($attrs['data-bs-target'] ?? '');

    if (($target === '') && ($href !== '') && ($href !== '#')) {
        if ($toggle === '') {
            return null;
        }

        $target = $href;
    }

    // Any other selector than an id may name an element of a widget.
    if (($target !== '') && ($target !== '#') && !preg_match('/^#[^\s.:>\[#]+$/', $target)) {
        return null;
    }

    $pane = ltrim($target, '#');

    if (($pane === '') && ($toggle === '')) {
        $pane = trim($attrs['aria-controls'] ?? '');
    }

    return array('pane' => $pane, 'toggle' => ($toggle !== ''));
}

/**
 * The words of an element with those of what it holds. Pure.
 *
 * @param array $node
 * @return string
 */
function pg_design_ai_check_tree_words($node)
{
    $words = array(pg_design_ai_check_words(is_array($node['props'] ?? null) ? $node['props'] : array()));

    foreach (is_array($node['children'] ?? null) ? $node['children'] : array() as $child) {
        $words[] = is_array($child) ? pg_design_ai_check_tree_words($child) : '';
    }

    return trim(preg_replace('/\s+/u', ' ', implode(' ', $words)));
}

/**
 * Is the node a link, even with no address yet: a content link, a
 * semantic <a>, a button drawn as a link.
 *
 * @param string $type
 * @param array  $props
 * @return bool
 */
function pg_design_ai_check_is_link($type, $props)
{
    if ($type === 'content') {
        return (($props['contentType'] ?? '') === 'link');
    }

    if ($type === 'semantic') {
        return (strtolower(pg_design_ai_check_word($props['tag'] ?? '')) === 'a');
    }

    return false;
}

/**
 * Is the node a picture: a content image or a semantic <img>.
 *
 * @param string $type
 * @param array  $props
 * @return bool
 */
function pg_design_ai_check_is_picture($type, $props)
{
    if ($type === 'content') {
        return (($props['contentType'] ?? '') === 'image');
    }

    if ($type === 'semantic') {
        return (strtolower(pg_design_ai_check_word($props['tag'] ?? '')) === 'img');
    }

    return false;
}

/**
 * The addresses of the <a> tags in a text.
 *
 * @param string $html
 * @return string[]
 */
function pg_design_ai_check_text_links($html)
{
    $out = array();

    if (!preg_match_all('/<a\b([^>]*)>/i', (string) $html, $tags)) {
        return $out;
    }

    foreach ($tags[1] as $inside) {
        if (preg_match('/\bdata-bs-toggle\s*=/i', $inside)) {
            continue;
        }

        // The attribute href itself, never data-href and the like.
        if (preg_match('/(?<![\w\-])href\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $inside, $m)) {
            $out[] = html_entity_decode(isset($m[4]) ? $m[4] : (isset($m[3]) && ($m[3] !== '') ? $m[3] : $m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        } elseif (!preg_match('/(?<![\w\-])(?:id|name)\s*=/i', $inside)) {
            // <a id="top"> with no href is where a link lands, not a link.
            $out[] = '';
        }
    }

    return $out;
}

/**
 * The addresses a stylesheet names with url(), data: addresses left out.
 *
 * @param string $css
 * @return string[]
 */
function pg_design_ai_check_css_urls($css)
{
    $out = array();

    if (preg_match_all('/url\(\s*(["\']?)([^"\')]*)\1\s*\)/i', (string) $css, $m)) {
        foreach ($m[2] as $url) {
            $url = trim($url);

            if (($url !== '') && (stripos($url, 'data:') !== 0)) {
                $out[] = $url;
            }
        }
    }

    return $out;
}

/**
 * An address as the page prints it: {path} and {software_directory} filled
 * in any letter case, as get_page_content.php fills them last, so a file
 * kept as "{path}team.jpg" is looked up by its name. Pure.
 *
 * @param string $address
 * @param array  $env pg_link_resolve_env()
 * @return string
 */
function pg_design_ai_check_address($address, $env)
{
    return str_ireplace(
        array('{path}', '{software_directory}'),
        array((string) ($env['path'] ?? '/'), (string) ($env['software_directory'] ?? '')),
        (string) $address
    );
}

/**
 * The names a collection's links and files are looked up by.
 *
 * @param array $found pg_design_ai_check_collect()
 * @param array $env   pg_link_resolve_env()
 * @return string[]
 */
function pg_design_ai_check_items($found, $env)
{
    $items = array();

    foreach (array_merge($found['links'], $found['files']) as $one) {
        $parsed = pg_link_parse(pg_design_ai_check_address($one[isset($one['href']) ? 'href' : 'src'], $env), $env);

        if (($parsed['result'] === null) && ($parsed['item'] !== '')) {
            $items[$parsed['item']] = true;
        }
    }

    return array_map('strval', array_keys($items));
}

/**
 * The short link patterns the router tries at a 404, in its order, from
 * the stored rows (pg_link_short_link_answers()): a link to a name one of
 * them matches is redirected, not broken. Pure.
 *
 * @param array $rows short_links.* with page_name and file_name joined
 * @param int   $now
 * @return string[]
 */
function pg_design_ai_check_patterns($rows, $now)
{
    $out = array();

    foreach ((array) $rows as $row) {
        if (is_array($row) && (pg_link_short_link_answers($row, $now) === 'pattern')) {
            $out[] = (string) $row['name'];
        }
    }

    return $out;
}

/**
 * The verdicts on what a tree holds, read against what the site has.
 *
 * @param array $found pg_design_ai_check_collect()
 * @param array $known maps (pg_link_maps_for_items(), with gone_pages and
 *                     gone_files as pg_link_seo_verdict() reads them), env
 *                     (pg_link_resolve_env()), languages (prefix =>
 *                     code), pages (page id => true: the pages a link by id
 *                     may name), components (shared component id => its
 *                     tree; a missing id is gone), scripted (the page or its
 *                     design brings a script of its own)
 * @return array counts (kind => how many were read), problems (kind,
 *               code, value, node)
 */
function pg_design_ai_check_findings($found, $known)
{
    $maps = (array) ($known['maps'] ?? array());
    $env = (array) ($known['env'] ?? array());
    $languages = (array) ($known['languages'] ?? array());
    $anchors = array_flip((array) $found['anchors']);

    // A placed shared component is drawn on the page: its element ids are
    // the page's too.
    foreach ($found['components'] as $one) {
        if (isset($known['components'][$one['id']]) && is_array($known['components'][$one['id']])) {
            $anchors += array_flip(pg_design_ai_check_collect($known['components'][$one['id']])['anchors']);
        }
    }
    $problems = array();
    $add = function ($kind, $code, $value, $node) use (&$problems) {
        $problems[] = array('kind' => $kind, 'code' => $code, 'value' => mb_substr((string) $value, 0, 120), 'node' => (string) $node);
    };

    // Resolved as the router answers a visitor: a page in the Recycle Bin
    // or an archived folder, a file in the Recycle Bin, or a product or
    // product group off sale leads nowhere (pg_link_seo_verdict()).
    $resolve = function ($address) use ($maps, $env, $languages) {
        $parsed = pg_link_parse(pg_design_ai_check_address($address, $env), $env);

        if ($parsed['result'] !== null) {
            return $parsed['result'];
        }

        $item = pg_link_split_language($parsed['item'], $languages)['item'];

        // The records of submitted forms a form list view page shows by
        // name (pg_link_maps_for_items() reads them with the slugs).
        return pg_link_seo_verdict(pg_link_resolve_item($item, $maps, (array) ($maps['form_names'] ?? array())), $item, $maps);
    };

    foreach ($found['links'] as $one) {
        $href = trim($one['href']);

        if (($href === '') || ($href === '#')) {
            $add('links', 'no_target', $href, $one['node']);
            continue;
        }

        if ($href[0] === '#') {
            $name = rawurldecode(substr($href, 1));

            // #top and the like scroll without an element of that name.
            if (!isset($anchors[$name]) && !in_array(strtolower($name), array('top', 'main', 'content'), true)) {
                $add('links', 'no_anchor', $href, $one['node']);
            }

            continue;
        }

        $result = $resolve($href);

        if ($result['type'] === 'unknown') {
            $add('links', 'no_page', $href, $one['node']);
        }
    }

    foreach ($found['files'] as $one) {
        $src = trim($one['src']);

        if ($src === '') {
            $add('files', 'no_file', '', $one['node']);
            continue;
        }

        // A file of the site, another host's, or the software's own.
        if ($resolve($src)['type'] === 'unknown') {
            $add('files', 'missing_file', $src, $one['node']);
        }
    }

    $pages = (array) ($known['pages'] ?? array());

    foreach ($found['data'] as $one) {
        if (in_array('href', $one['keys'], true) && ((int) $one['page_id'] > 0)
            && (empty($pages[(int) $one['page_id']]) || isset($maps['gone_pages'][(int) $one['page_id']]))
        ) {
            $add('data', 'page_gone', (int) $one['page_id'], $one['node']);
        }
    }

    $components = (array) ($known['components'] ?? array());

    foreach ($found['components'] as $one) {
        if (!isset($components[$one['id']]) || !is_array($components[$one['id']])) {
            $add('components', 'component_gone', ($one['name'] !== '') ? $one['name'] : (string) $one['id'], $one['node']);
            continue;
        }

        if (!empty(pg_co_leftovers($components[$one['id']], $one['place']))) {
            $add('components', 'place_left', ($one['name'] !== '') ? $one['name'] : (string) $one['id'], $one['node']);
        }
    }

    // Tabs without Bootstrap's toggle may be worked by a script of the page:
    // only the browser sees whether they are.
    foreach ($found['tabs'] as $one) {
        if ((($one['pane'] === '') || !isset($anchors[$one['pane']])) && ($one['toggle'] || (!$found['scripted'] && empty($known['scripted'])))) {
            $add('components', 'tab_no_pane', pg_design_ai_cut_words($one['words'], 60), $one['node']);
        }
    }

    foreach ($found['texts'] as $one) {
        if (pg_design_ai_check_sample_text($one['text'])) {
            $add('components', 'sample_text', pg_design_ai_cut_words($one['text'], 60), $one['node']);
        }
    }

    return array(
        'counts' => array(
            'links' => count($found['links']),
            'files' => count($found['files']),
            'data' => count($found['data']),
            'components' => count($found['components']),
        ),
        'problems' => $problems,
    );
}

/**
 * Is this a text a block brings as a sample, left for the real one?
 *
 * @param string $text
 * @return bool
 */
function pg_design_ai_check_sample_text($text)
{
    return (bool) preg_match('/\blorem ipsum\b|\bdolor sit amet\b/i', (string) $text);
}

/**
 * A text cut at a number of characters, on a word, with an ellipsis.
 *
 * @param string $text
 * @param int    $max
 * @return string
 */
function pg_design_ai_cut_words($text, $max)
{
    $text = trim(preg_replace('/\s+/u', ' ', (string) $text));

    if (mb_strlen($text) <= $max) {
        return $text;
    }

    $cut = mb_substr($text, 0, $max);
    $space = mb_strrpos($cut, ' ');

    return rtrim(($space > $max / 2) ? mb_substr($cut, 0, $space) : $cut, " ,.;:") . '…';
}

/**
 * The problems of the page after a change that it did not have before: a
 * problem is the same when its kind, code and value are (its element may
 * have moved). Counted, so a second broken link to the same address is new.
 *
 * @param array $before problems before the change
 * @param array $after  problems after it
 * @return array the new ones, in the order of $after
 */
function pg_design_ai_check_new($before, $after)
{
    $had = array();

    foreach ((array) $before as $one) {
        $key = $one['kind'] . '|' . $one['code'] . '|' . $one['value'];
        $had[$key] = ($had[$key] ?? 0) + 1;
    }

    $out = array();

    foreach ((array) $after as $one) {
        $key = $one['kind'] . '|' . $one['code'] . '|' . $one['value'];

        if (!empty($had[$key])) {
            $had[$key]--;
            continue;
        }

        $out[] = $one;
    }

    return $out;
}

/**
 * The check of a proposal as it is kept: what the page holds after it,
 * and the problems it brings, at most PG_DESIGN_AI_CHECK_KEPT.
 *
 * @param array $before findings of the page before (pg_design_ai_check_findings())
 * @param array $after  findings of the page after
 * @return array counts, problems, more (problems not kept)
 */
function pg_design_ai_check_result($before, $after)
{
    $new = pg_design_ai_check_new($before['problems'], $after['problems']);

    return array(
        'counts' => $after['counts'],
        'problems' => array_slice($new, 0, PG_DESIGN_AI_CHECK_KEPT),
        'more' => max(0, count($new) - PG_DESIGN_AI_CHECK_KEPT),
    );
}

/**
 * The server's check of a change of a page: both trees read, the names
 * their links and files reach looked up once, the pages bound by id and
 * the shared components placed read.
 *
 * @param array $before the page's tree
 * @param array $after  the tree with the change made
 * @param int   $page_id the page, for whether it brings a script of its own
 * @return array see pg_design_ai_check_result()
 */
function pg_design_ai_check($before, $after, $page_id = 0)
{
    $env = pg_link_resolve_env();
    $found_before = pg_design_ai_check_collect($before);
    $found_after = pg_design_ai_check_collect($after);
    $items = array_values(array_unique(array_merge(pg_design_ai_check_items($found_before, $env), pg_design_ai_check_items($found_after, $env))));

    $known = array(
        'maps' => $items ? pg_link_maps_for_items($items) : array('pages' => array(), 'files' => array()),
        'env' => $env,
        'languages' => function_exists('pg_tr_prefix_map') ? (array) pg_tr_prefix_map() : array(),
        'pages' => array(),
        'components' => array(),
        'scripted' => in_array(false, array_column($found_after['tabs'], 'toggle'), true) && pg_design_ai_check_scripted($page_id),
    );

    $page_ids = array();
    $component_ids = array();

    foreach (array($found_before, $found_after) as $found) {
        foreach ($found['data'] as $one) {
            if ($one['page_id'] > 0) {
                $page_ids[$one['page_id']] = $one['page_id'];
            }
        }

        foreach ($found['components'] as $one) {
            if ($one['id'] > 0) {
                $component_ids[$one['id']] = $one['id'];
            }
        }
    }

    $known['maps']['gone_pages'] = array();
    $known['maps']['gone_files'] = array();
    $known['maps']['gone_products'] = array();
    $known['maps']['gone_product_groups'] = array();

    // Whether a folder is in the Recycle Bin, asked once per folder.
    $binned = array();
    $in_bin = function ($folder_id) use (&$binned) {
        if (!isset($binned[$folder_id])) {
            $binned[$folder_id] = function_exists('pg_folder_binned') && pg_folder_binned($folder_id);
        }

        return $binned[$folder_id];
    };

    foreach ((array) ($known['maps']['pages'] ?? array()) as $page) {
        $page_ids[(int) $page['id']] = (int) $page['id'];
    }

    if ($page_ids) {
        foreach (db_items(
            "SELECT page.page_id, page.page_folder, folder.folder_archived FROM page
            LEFT JOIN folder ON page.page_folder = folder.folder_id
            WHERE page.page_id IN (" . implode(',', array_map('intval', $page_ids)) . ")") as $row
        ) {
            $known['pages'][(int) $row['page_id']] = true;

            if ((((string) $row['folder_archived']) === '1') || $in_bin((int) $row['page_folder'])) {
                $known['maps']['gone_pages'][(int) $row['page_id']] = true;
            }
        }
    }

    // Only a link no name answers can be redirected by a pattern; a pattern
    // holds a *, as many as the router tries (PG_SHORT_LINK_PATTERN_LIMIT).
    $known['maps']['short_link_patterns'] = $items ? pg_design_ai_check_patterns(db_items(
        "SELECT short_links.*, page.page_name, files.name AS file_name
        FROM short_links
        LEFT JOIN page ON short_links.page_id = page.page_id
        LEFT JOIN files ON short_links.file_id = files.id
        WHERE short_links.name LIKE '%*%'
        ORDER BY short_links.id
        LIMIT 5000"), time()) : array();

    $file_ids = array_map('intval', array_values((array) ($known['maps']['files'] ?? array())));

    if ($file_ids) {
        foreach (db_items("SELECT id, folder FROM files WHERE id IN (" . implode(',', $file_ids) . ")") as $row) {
            if ($in_bin((int) $row['folder'])) {
                $known['maps']['gone_files'][(int) $row['id']] = true;
            }
        }
    }

    // Switched off or in the Recycle Bin: the shop's pages answer 410.
    foreach (array('products', 'product_groups') as $table) {
        $ids = array_map('intval', array_values((array) ($known['maps'][$table] ?? array())));

        if ($ids) {
            foreach (db_items("SELECT id FROM " . $table . " WHERE enabled <> '1' AND id IN (" . implode(',', $ids) . ")") as $row) {
                $known['maps']['gone_' . $table][(int) $row['id']] = true;
            }
        }
    }

    if ($component_ids) {
        foreach (db_items("SELECT id, tree_json FROM shared_components WHERE id IN (" . implode(',', array_map('intval', $component_ids)) . ")") as $row) {
            $tree = json_decode((string) $row['tree_json'], true);
            $known['components'][(int) $row['id']] = is_array($tree) ? $tree : array();
        }
    }

    return pg_design_ai_check_result(pg_design_ai_check_findings($found_before, $known), pg_design_ai_check_findings($found_after, $known));
}

/**
 * Does a page or its design bring a script of its own, beside Bootstrap's?
 *
 * @param int $page_id
 * @return bool
 */
function pg_design_ai_check_scripted($page_id)
{
    $row = ($page_id > 0) ? db_item("SELECT page.page_custom_js, style.style_custom_js FROM page LEFT JOIN style ON page.page_style = style.style_id
        WHERE page.page_id = '" . (int) $page_id . "' LIMIT 1") : null;

    foreach (is_array($row) ? $row : array() as $text) {
        foreach ((array) pg_design_asset_list((string) $text) as $entry) {
            if (is_array($entry) && (($entry['enabled'] ?? true) !== false) && !pg_design_asset_is_sentinel($entry) && (($entry['type'] ?? 'js') !== 'json') && (trim(pg_design_ai_check_word($entry['content'] ?? '')) !== '')) {
                return true;
            }
        }
    }

    return false;
}

/**
 * One problem in a person's words.
 *
 * @param array $problem kind, code, value
 * @return string
 */
function pg_design_ai_check_problem_text($problem)
{
    $value = (string) $problem['value'];

    switch ($problem['code']) {
        case 'no_target':
            return lang('A link has no address');
        case 'no_anchor':
            return lang(array('string' => 'The link “{var:1}” leads to no element of the page', 'vars' => array($value)));
        case 'no_page':
            return lang(array('string' => 'The link “{var:1}” leads to no page', 'vars' => array($value)));
        case 'no_file':
            return lang('A picture has no file');
        case 'missing_file':
            return lang(array('string' => 'The file “{var:1}” is not there', 'vars' => array($value)));
        case 'page_gone':
            return lang(array('string' => 'A link kept by page id names page {var:1}, which is gone', 'vars' => array($value)));
        case 'component_gone':
            return lang(array('string' => 'The shared component “{var:1}” no longer exists', 'vars' => array($value)));
        case 'place_left':
            return lang(array('string' => 'The shared component “{var:1}” has values no field takes', 'vars' => array($value)));
        case 'tab_no_pane':
            return lang(array('string' => 'The tab “{var:1}” shows nothing', 'vars' => array($value)));
        case 'sample_text':
            return lang(array('string' => 'A sample text is left: “{var:1}”', 'vars' => array($value)));
    }

    return $value;
}

/**
 * The check as a proposal's card shows it: its line, green with no
 * problem, amber with them listed under it. None for a proposal made
 * before the check was kept.
 *
 * @param mixed $check the kept check (steps.check)
 * @return array|null tone (ok, warn), line, problems (texts)
 */
function pg_design_ai_check_present($check)
{
    if (!is_array($check) || !isset($check['counts']) || !is_array($check['counts'])) {
        return null;
    }

    $problems = array();

    foreach ((array) ($check['problems'] ?? array()) as $one) {
        if (is_array($one) && isset($one['code'], $one['kind'], $one['value'])) {
            $problems[] = pg_design_ai_check_problem_text($one);
        }
    }

    $total = count($problems) + (int) ($check['more'] ?? 0);

    if ($total === 0) {
        $counts = $check['counts'];
        $read = array();

        if ((int) ($counts['links'] ?? 0) > 0) {
            $read[] = ((int) $counts['links'] === 1) ? lang('1 link') : lang(array('string' => '{var:1} links', 'vars' => array((int) $counts['links'])));
        }

        if ((int) ($counts['files'] ?? 0) > 0) {
            $read[] = lang(array('string' => '{var:1} file{suffix:1}', 'vars' => array((int) $counts['files']), 'suffix' => ((int) $counts['files'] === 1) ? '' : 's'));
        }

        $line = $read ? lang(array('string' => 'Checked on the page · {var:1}, no problems', 'vars' => array(implode(', ', $read)))) : lang('Checked on the page · no problems');

        return array('tone' => 'ok', 'line' => $line, 'problems' => array());
    }

    if ((int) ($check['more'] ?? 0) > 0) {
        $problems[] = lang(array('string' => '{var:1} more', 'vars' => array((int) $check['more'])));
    }

    return array(
        'tone' => 'warn',
        'line' => ($total === 1) ? lang('Checked on the page · 1 thing to look at') : lang(array('string' => 'Checked on the page · {var:1} things to look at', 'vars' => array($total))),
        'problems' => $problems,
    );
}

/**
 * The check's result as the assistant reads it, in English: one line a
 * problem with its element, or '' when there is none.
 *
 * @param array $check pg_design_ai_check_result()
 * @return string
 */
function pg_design_ai_check_brief($check)
{
    $words = array(
        'no_target' => 'a link has no address (empty or #)',
        'no_anchor' => 'the link "%s" leads to no element id of the page',
        'no_page' => 'the link "%s" leads to no page of the site',
        'no_file' => 'a picture has no file (empty src)',
        'missing_file' => 'the file "%s" is not on the site',
        'page_gone' => 'a link kept by page id names page %s, which is gone',
        'component_gone' => 'the shared component "%s" no longer exists',
        'place_left' => 'the shared component "%s" has place values no open field takes',
        'tab_no_pane' => 'the tab "%s" has no pane on the page, so pressing it shows nothing: give it a pane and point data-bs-target at its id, with data-bs-toggle="tab"',
        'sample_text' => 'a sample text is left: "%s"',
    );

    $lines = array();

    foreach ((array) ($check['problems'] ?? array()) as $one) {
        if (isset($words[$one['code']])) {
            $lines[] = sprintf($words[$one['code']], $one['value']) . (($one['node'] !== '') ? ' (element ' . $one['node'] . ')' : '');
        }
    }

    if ((int) ($check['more'] ?? 0) > 0) {
        $lines[] = (int) $check['more'] . ' more';
    }

    return implode('; ', $lines);
}
