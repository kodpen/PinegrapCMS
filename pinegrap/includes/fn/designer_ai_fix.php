<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Fix what is found": the Studio's own findings asked of the Assistant as
 * one request. The Studio sends what its checks found on the canvas (the
 * Accessibility view's faults, the Publish check's canvas audit); the site
 * adds its own (the check of links, files, bound data and unfinished
 * components, the contrast pairs of the design's colours, the browser
 * check of the page's last proposal). Each finding gets an id (F1, F2, …),
 * the brief lists them, every operation names the one it fixes, and the
 * proposal's card names each finding it fixes in its lines.
 *
 * A request may name a screen size: the proposal then writes that size's
 * values only, inside the size's @media rule of the page CSS, never an
 * inline style, which every size would take.
 *
 * The request's findings and size are kept in its work file
 * (designer_ai_work.php) under fix; no table, no column.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most findings one request carries; the rest are counted. */
define('PG_DESIGN_AI_FIX_MAX', 30);

/** The longest text of one finding, in characters. */
define('PG_DESIGN_AI_FIX_TEXT', 200);

/**
 * The screen sizes a request can name, as the canvas bar has them: label
 * and the @media condition holding that size alone. '' (Full width) names
 * none: the proposal writes for every size.
 *
 * @return array key => array(label, media)
 */
function pg_design_ai_fix_sizes()
{
    return array(
        'xs'  => array(lang('Mobile (XS)'), '(max-width: 575.98px)'),
        'sm'  => array(lang('Small (SM)'), '(min-width: 576px) and (max-width: 767.98px)'),
        'md'  => array(lang('Tablet (MD)'), '(min-width: 768px) and (max-width: 991.98px)'),
        'lg'  => array(lang('Laptop (LG)'), '(min-width: 992px) and (max-width: 1199.98px)'),
        'xl'  => array(lang('Desktop (XL)'), '(min-width: 1200px) and (max-width: 1399.98px)'),
        'xxl' => array(lang('Wide (XXL)'), '(min-width: 1400px)'),
    );
}

/**
 * A size key as asked: one of pg_design_ai_fix_sizes(), else '' (every
 * size). Pure.
 *
 * @param mixed $size
 * @return string
 */
function pg_design_ai_fix_size($size)
{
    $size = strtolower(trim((string) $size));

    return in_array($size, array('xs', 'sm', 'md', 'lg', 'xl', 'xxl'), true) ? $size : '';
}

/**
 * The findings the Studio sent, cleaned: a known source, a code of letters,
 * digits and _ - :, a text cut to PG_DESIGN_AI_FIX_TEXT, an element id; the
 * same finding (source, code, element, text) once. Pure.
 *
 * @param mixed $input a JSON string or a list
 * @return array[] source, code, text, node
 */
function pg_design_ai_fix_clean($input)
{
    $list = is_string($input) ? json_decode($input, true) : $input;
    $out = array();
    $seen = array();

    if (!is_array($list)) {
        return $out;
    }

    $sources = array('access', 'audit', 'check', 'contrast', 'browser');

    // A list sent where a word belongs is no value.
    $word = function ($value) {
        return is_scalar($value) ? (string) $value : '';
    };

    foreach ($list as $one) {
        if (!is_array($one) || !in_array($word($one['source'] ?? ''), $sources, true)) {
            continue;
        }

        $text = trim(preg_replace('/\s+/u', ' ', str_replace("\0", '', $word($one['text'] ?? ''))));
        $code = preg_replace('/[^a-z0-9_:\-]/i', '', $word($one['code'] ?? ''));
        $node = preg_replace('/[^a-z0-9_\-]/i', '', $word($one['node'] ?? ''));

        if ($text === '') {
            continue;
        }

        $finding = array(
            'source' => (string) $one['source'],
            'code'   => substr($code, 0, 48),
            'text'   => mb_substr($text, 0, PG_DESIGN_AI_FIX_TEXT),
            'node'   => substr($node, 0, 64),
        );
        $key = implode("\n", $finding);

        if (isset($seen[$key])) {
            continue;
        }

        $seen[$key] = true;
        $out[] = $finding;
    }

    return $out;
}

/**
 * The findings in the brief's order (by source, as found within one), each
 * with its id F1, F2, …; past PG_DESIGN_AI_FIX_MAX they are counted. Pure.
 *
 * @param array[] $list pg_design_ai_fix_clean()
 * @return array findings (with id), more
 */
function pg_design_ai_fix_number($list)
{
    $order = array_flip(array_keys(array('access' => 1, 'audit' => 1, 'check' => 1, 'contrast' => 1, 'browser' => 1)));
    $sorted = array();

    foreach (array_values((array) $list) as $i => $one) {
        $sorted[] = array($order[$one['source']] ?? 9, $i, $one);
    }

    usort($sorted, function ($a, $b) {
        return ($a[0] === $b[0]) ? ($a[1] - $b[1]) : ($a[0] - $b[0]);
    });

    $out = array();

    foreach (array_slice($sorted, 0, PG_DESIGN_AI_FIX_MAX) as $i => $row) {
        $out[] = array('id' => 'F' . ($i + 1)) + $row[2];
    }

    return array('findings' => $out, 'more' => max(0, count($sorted) - PG_DESIGN_AI_FIX_MAX));
}

/**
 * What the site finds on a page itself: the check of links, files, bound
 * data and unfinished components on the tree as it is (SA7), the design's
 * contrast pairs under 4.5:1, and the browser check of the proposal the page
 * is now (SA8, pg_design_ai_fix_browser_of()).
 *
 * @param array $tree the tab's tree
 * @param array $page pg_design_ai_page()
 * @return array[] as pg_design_ai_fix_clean()
 */
function pg_design_ai_fix_site_findings($tree, $page)
{
    $out = array();
    $empty = array('type' => 'root', '_id' => (string) ($tree['_id'] ?? 'root'), 'props' => array(), 'children' => array());

    // Against an empty page, every problem of the page is new.
    $check = pg_design_ai_check($empty, $tree, (int) ($page['page_id'] ?? 0));

    foreach ((array) ($check['problems'] ?? array()) as $one) {
        $out[] = array('source' => 'check', 'code' => (string) $one['code'], 'text' => pg_design_ai_check_problem_text($one), 'node' => (string) ($one['node'] ?? ''));
    }

    $out = array_merge($out, pg_design_ai_fix_contrast((int) ($page['style_id'] ?? 0)));

    $browser = pg_design_ai_fix_browser_of(db_items(
        "SELECT status, steps FROM design_proposals WHERE page_id = '" . (int) $page['page_id'] . "' AND status = 'applied' ORDER BY decided_at DESC, id DESC LIMIT 1"));

    if ($browser !== null) {
        foreach (pg_design_ai_browser_problems($browser) as $text) {
            $out[] = array('source' => 'browser', 'code' => 'browser', 'text' => (string) $text, 'node' => '');
        }
    }

    return pg_design_ai_fix_clean($out);
}

/**
 * The browser check of the page as it is: the result kept on the newest
 * applied proposal, null when that one was never checked. A dismissed, open,
 * stale or taken back proposal was checked on a page that is not there, and
 * an older applied one on the page before the newest change. Pure.
 *
 * @param array[] $rows design_proposals (status, steps), newest decided first
 * @return array|null pg_design_ai_browser_clean()
 */
function pg_design_ai_fix_browser_of($rows)
{
    foreach ((array) $rows as $row) {
        if (!is_array($row) || (($row['status'] ?? '') !== 'applied')) {
            continue;
        }

        $steps = json_decode((string) ($row['steps'] ?? ''), true);

        return (is_array($steps) && is_array($steps['browser'] ?? null)) ? $steps['browser'] : null;
    }

    return null;
}

/**
 * The design's contrast pairs under 4.5:1 (designer/design-style-guide-
 * model.md), from its variables file; none without one: the look's own
 * colours are not the designer's to fix.
 *
 * @param int $style_id
 * @return array[]
 */
function pg_design_ai_fix_contrast($style_id)
{
    if ($style_id <= 0) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_variables.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_style_guide.php');

    $stored = pg_design_variables_stored($style_id);

    if (!is_array($stored)) {
        return array();
    }

    $state = pg_design_variables_state($stored, '', '');

    return pg_design_ai_fix_contrast_rows(pg_style_guide_colours($state['model']), pg_style_guide_contrast_pairs($state['model']));
}

/**
 * The failing pairs as findings. Pure but for lang().
 *
 * @param array[] $colours pg_style_guide_colours() (key, name)
 * @param array[] $pairs   pg_style_guide_contrast_pairs()
 * @return array[]
 */
function pg_design_ai_fix_contrast_rows($colours, $pairs)
{
    $names = array();
    $out = array();

    foreach ((array) $colours as $row) {
        $names[(string) $row['key']] = (string) $row['name'];
    }

    foreach ((array) $pairs as $pair) {
        if (!empty($pair['ok'])) {
            continue;
        }

        $out[] = array(
            'source' => 'contrast',
            'code'   => 'contrast:' . $pair['text'] . ':' . $pair['surface'] . ':' . $pair['mode'],
            'text'   => lang(array('string' => '{var:1} on {var:2} ({var:3}): {var:4}:1, under 4.5:1', 'vars' => array(
                $names[$pair['text']] ?? $pair['text'], $names[$pair['surface']] ?? $pair['surface'],
                ($pair['mode'] === 'dark') ? lang('dark') : lang('light'), pg_format_number((float) $pair['ratio'], 2),
            ))),
            'node'   => '',
        );
    }

    return $out;
}

/**
 * The fix of a request, from its work file: findings (with ids), more,
 * size; null for a request that was not asked as one.
 *
 * @param array|null $row ws_ai_requests
 * @return array|null
 */
function pg_design_ai_fix_of($row)
{
    if (!is_array($row) || ((int) ($row['id'] ?? 0) <= 0) || !function_exists('pg_design_ai_work_read')) {
        return null;
    }

    $work = pg_design_ai_work_read((int) $row['id']);

    return (isset($work['fix']) && is_array($work['fix'])) ? $work['fix'] : null;
}

/**
 * The lines the request's first message gives its findings: the list in a
 * data block, then how to answer. Pure.
 *
 * @param array|null $fix pg_design_ai_fix_of()
 * @return string[]
 */
function pg_design_ai_fix_brief($fix)
{
    if (!is_array($fix) || empty($fix['findings'])) {
        return array();
    }

    $labels = array('access' => 'Accessibility view', 'audit' => 'Publish check', 'check' => 'site check', 'contrast' => 'contrast of the design\'s colours', 'browser' => 'browser check');
    $lines = array();

    foreach ((array) $fix['findings'] as $one) {
        $lines[] = $one['id'] . ' [' . ($labels[$one['source']] ?? $one['source']) . '] ' . $one['text'] . (($one['node'] !== '') ? ' (element ' . $one['node'] . ')' : '');
    }

    if ((int) ($fix['more'] ?? 0) > 0) {
        $lines[] = (int) $fix['more'] . ' more, not listed.';
    }

    $out = array(
        'The Studio\'s own checks found these on the page. Fix each one you can; a finding you leave, say why in one line.',
        pg_ai_data_block('findings', implode("\n", $lines)),
        'Make one proposal for each page. Give every change the finding it fixes (the field finding, such as F2). A contrast finding is fixed on the page, where the colour is used.',
    );

    $size = pg_design_ai_fix_size($fix['size'] ?? '');

    if ($size !== '') {
        $media = pg_design_ai_fix_sizes()[$size][1];
        $out[] = 'The request is for the ' . strtoupper($size) . ' screen size alone: write sizes, spacing and other values for that size only, in the page CSS inside @media ' . $media . ', on a class the element has. No style attribute (every size takes it) and no change to CSS outside that @media rule. A fix of words, a picture\'s text or a name is for every size.';
    }

    $out[] = '';

    return $out;
}

/**
 * The ids of the findings an operation list names, each once, in the
 * order first named. Pure.
 *
 * @param array $ops
 * @return string[]
 */
function pg_design_ai_fix_named($ops)
{
    $out = array();

    foreach ((array) $ops as $op) {
        $id = (is_array($op) && is_scalar($op['finding'] ?? null)) ? strtoupper(trim((string) $op['finding'])) : '';

        if (preg_match('/^F[1-9][0-9]{0,2}$/', $id) && !in_array($id, $out, true)) {
            $out[] = $id;
        }
    }

    return $out;
}

/**
 * Why a request for one screen size refuses a proposal: an operation with
 * a style attribute (every size takes it), or page CSS changed outside the
 * size's @media rule. '' when it keeps to the size or no size is named.
 * Pure.
 *
 * @param array  $ops
 * @param string $size     pg_design_ai_fix_size()
 * @param string $css_then the page's CSS before the change
 * @return string
 */
function pg_design_ai_fix_size_refusal($ops, $size, $css_then)
{
    $size = pg_design_ai_fix_size($size);

    if ($size === '') {
        return '';
    }

    $media = pg_design_ai_fix_sizes()[$size][1];

    foreach ((array) $ops as $op) {
        if (!is_array($op)) {
            continue;
        }

        if (isset($op['style']) && (trim((string) $op['style']) !== '')) {
            return 'This request is for the ' . strtoupper($size) . ' size alone: a style attribute changes every size. Write the value in the page CSS inside @media ' . $media . '.';
        }

        if ((strtolower((string) ($op['op'] ?? '')) === 'css_add') && (pg_design_ai_fix_css_outside((string) ($op['css'] ?? ''), $media) !== '')) {
            return 'This request is for the ' . strtoupper($size) . ' size alone: write the added rules inside @media ' . $media . '.';
        }

        if ((strtolower((string) ($op['op'] ?? '')) === 'css') && (pg_design_ai_fix_css_outside((string) ($op['css'] ?? ''), $media) !== pg_design_ai_fix_css_outside((string) $css_then, $media))) {
            return 'This request is for the ' . strtoupper($size) . ' size alone: keep the page CSS outside @media ' . $media . ' as it is and write the change inside that rule.';
        }
    }

    return '';
}

/**
 * Page CSS without its @media blocks and comments, its white space made
 * one: what every size takes. Given $media, only the blocks of that
 * condition are left out (case and white space aside) and every other
 * @media block stays: what the sizes other than $media's take. Pure.
 *
 * @param string      $css
 * @param string|null $media an @media condition (pg_design_ai_fix_sizes()), or null for every block
 * @return string
 */
function pg_design_ai_fix_css_outside($css, $media = null)
{
    $own = ($media === null) ? null : strtolower(preg_replace('/\s+/', '', (string) $media));
    $css = preg_replace('~/\*.*?\*/~s', '', (string) $css);
    $out = '';
    $len = strlen($css);
    $i = 0;

    while ($i < $len) {
        $at = stripos($css, '@media', $i);

        if ($at === false) {
            $out .= substr($css, $i);
            break;
        }

        $out .= substr($css, $i, $at - $i);
        $open = strpos($css, '{', $at);

        if ($open === false) {
            break;
        }

        // A block of another condition is kept whole, as the sizes it
        // holds take it.
        if (($own !== null) && (strtolower(preg_replace('/\s+/', '', substr($css, $at + 6, $open - $at - 6))) !== $own)) {
            $out .= substr($css, $at, $open - $at + 1);
            $i = $open + 1;
            continue;
        }

        // Skip to the brace that closes the @media block.
        $depth = 0;

        for ($j = $open; $j < $len; $j++) {
            if ($css[$j] === '{') {
                $depth++;
            } elseif ($css[$j] === '}') {
                $depth--;

                if ($depth === 0) {
                    break;
                }
            }
        }

        $i = $j + 1;
    }

    return trim(preg_replace('/\s+/', ' ', $out));
}

/**
 * The card's lines of what a proposal fixes: one a finding it names, its
 * source and text, then the size it writes for. Pure but for lang().
 *
 * @param array|null $fixes steps.fixes: findings (id, source, text), size
 * @return array[] line, values (as pg_design_ai_details_present())
 */
function pg_design_ai_fix_present($fixes)
{
    if (!is_array($fixes)) {
        return array();
    }

    $out = array();

    foreach ((array) ($fixes['findings'] ?? array()) as $one) {
        $out[] = array('line' => lang(array('string' => 'Fixes {var:1}: {var:2}', 'vars' => array($one['id'], $one['text']))),
            'values' => array());
    }

    $size = pg_design_ai_fix_size($fixes['size'] ?? '');

    if ($size !== '') {
        $out[] = array('line' => lang(array('string' => 'Only the {var:1} size', 'vars' => array(pg_design_ai_fix_sizes()[$size][0]))), 'values' => array());
    }

    return $out;
}

/**
 * The findings a proposal names, as kept on it (steps.fixes): each named
 * id with its source and text, and the size. Null when the request was not
 * asked as a fix. Pure.
 *
 * @param array|null $fix pg_design_ai_fix_of()
 * @param array      $ops
 * @return array|null
 */
function pg_design_ai_fix_steps($fix, $ops)
{
    if (!is_array($fix)) {
        return null;
    }

    $by_id = array();

    foreach ((array) ($fix['findings'] ?? array()) as $one) {
        $by_id[$one['id']] = $one;
    }

    $named = array();

    foreach (pg_design_ai_fix_named($ops) as $id) {
        if (isset($by_id[$id])) {
            $named[] = array('id' => $id, 'source' => $by_id[$id]['source'], 'text' => $by_id[$id]['text']);
        }
    }

    return array('findings' => $named, 'size' => pg_design_ai_fix_size($fix['size'] ?? ''));
}

/**
 * Adds the field finding to the page tools of a request asked as a fix, so
 * a call names the finding it fixes.
 *
 * @param array $tools pg_design_ai_tools()
 * @return array
 */
function pg_design_ai_fix_tools($tools)
{
    $named = array('page_set', 'page_replace', 'page_insert', 'page_remove', 'page_css', 'page_details', 'replace_text_many', 'place_component', 'bind_list');

    foreach ($tools as &$item) {
        if (in_array($item['function']['name'] ?? '', $named, true)) {
            $props = (array) $item['function']['parameters']['properties'];
            $props['finding'] = array('type' => 'string', 'description' => 'The id of the finding this change fixes, such as F2.');
            $item['function']['parameters']['properties'] = (object) $props;
        }
    }

    unset($item);

    return $tools;
}
