<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Page Design Studio - a page's own CSS as an assistant changes it.
 *
 * Rules are added (the operation css_add): what stood there stays byte for
 * byte, and a rule with the selector and the @media of a standing one
 * changes that rule. A whole replacement or a removal (the operation css)
 * needs css_hash, the hash of the CSS it was written against: the page tools
 * keep it from the request's own reading (pg_design_ai_css_read_note()), an
 * application gets it from GET /design/pages/{id}. The card names the rules
 * a proposal takes away, changes and adds (pg_design_ai_css_diff()).
 *
 * Loaded by its callers, only where a page's CSS is changed or shown.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most rule names a proposal keeps of each kind for its card. */
define('PG_DESIGN_AI_CSS_NAMES', 100);

/* ---------------------------------------------------------------------------
   Reading CSS as rules
   ------------------------------------------------------------------------ */

/**
 * The first of some characters outside a comment, a string and a pair of
 * parentheses. Pure.
 *
 * @param string $css
 * @param int    $i   from here
 * @param int    $to  up to here
 * @param string $stops
 * @return int $to when there is none
 */
function _pg_dai_css_find($css, $i, $to, $stops)
{
    while ($i < $to) {
        $i += strcspn($css, '/"\'(\\' . $stops, $i, $to - $i);

        if ($i >= $to) {
            break;
        }

        $c = $css[$i];

        if (strpos($stops, $c) !== false) {
            return $i;
        }

        if ($c === '\\') {
            $i += 2;
        } elseif ($c === '/') {
            $end = (($i + 1 < $to) && ($css[$i + 1] === '*')) ? strpos($css, '*/', $i + 2) : -1;
            $i = ($end === false) ? $to : (($end < 0) ? $i + 1 : $end + 2);
        } elseif ($c === '(') {
            $i = _pg_dai_css_find($css, $i + 1, $to, ')') + 1;
        } else {
            // A string ends at its quote.
            for ($i++; ($i < $to) && ($css[$i] !== $c); $i++) {
                if ($css[$i] === '\\') {
                    $i++;
                }
            }

            $i++;
        }
    }

    return $to;
}

/**
 * Past the white space and the comments. Pure.
 *
 * @param string $css
 * @param int    $i
 * @param int    $to
 * @return int
 */
function _pg_dai_css_gap($css, $i, $to)
{
    while ($i < $to) {
        $i += strspn($css, " \t\r\n\f", $i, $to - $i);

        if (($i + 1 >= $to) || ($css[$i] !== '/') || ($css[$i + 1] !== '*')) {
            break;
        }

        $end = strpos($css, '*/', $i + 2);
        $i = ($end === false) ? $to : $end + 2;
    }

    return min($i, $to);
}

/**
 * CSS as one line: its comments gone, its white space made one. Pure.
 *
 * @param string $css
 * @return string
 */
function _pg_dai_css_line($css)
{
    return trim(preg_replace(array('~/\*.*?(\*/|$)~s', '/\s+/', '/\s*,\s*/'), array(' ', ' ', ', '), (string) $css));
}

/**
 * CSS as its rules, in order. Written back with _pg_dai_css_text() it is
 * byte for byte what it was. Pure.
 *
 * An item: kind (rule; group for @media, @supports and the like, which hold
 * rules; block for @keyframes, @font-face and the like; statement), lead
 * (the white space and comments before it), head (up to its "{"), key (its
 * selector or condition as one line), body, tail (the "}" or ";") and
 * inside (the items of a group; its body is what is left after them).
 *
 * @param string $css
 * @return object items, end (what stands after the last one), whole (no
 *                rule is left open, no "}" too many)
 */
function _pg_dai_css_read($css)
{
    $css = (string) $css;
    $out = (object) array('items' => array(), 'end' => '', 'whole' => true);
    $to = strlen($css);
    $i = 0;

    while (true) {
        $start = _pg_dai_css_gap($css, $i, $to);

        if ($start >= $to) {
            $out->end = (string) substr($css, $i);
            return $out;
        }

        $at = _pg_dai_css_find($css, $start, $to, '{};');
        $item = (object) array('kind' => 'statement', 'lead' => (string) substr($css, $i, $start - $i), 'head' => (string) substr($css, $start, $at - $start), 'key' => '',
            'body' => '', 'tail' => '', 'inside' => array());
        $item->key = _pg_dai_css_line($item->head);
        $out->items[] = $item;

        if ($at >= $to) {
            $out->whole = false;
            return $out;
        }

        $item->tail = $css[$at];
        $i = $at + 1;

        if ($css[$at] === '}') {
            $out->whole = false;
            continue;
        }

        if ($css[$at] === ';') {
            continue;
        }

        $item->head .= '{';
        $depth = 0;

        for ($close = $i; ($close = _pg_dai_css_find($css, $close, $to, '{}')) < $to; $close++) {
            if ($css[$close] === '{') {
                $depth++;
            } elseif ($depth-- === 0) {
                break;
            }
        }

        $item->body = (string) substr($css, $i, $close - $i);
        $item->tail = ($close < $to) ? '}' : '';
        $out->whole = $out->whole && ($close < $to);
        $item->kind = 'rule';

        if ($item->key !== '' && $item->key[0] === '@') {
            $item->kind = 'block';

            if (preg_match('/^@(media|supports|container|layer|scope|starting-style|-moz-document)\b/i', $item->key)) {
                $inside = _pg_dai_css_read($item->body);
                $item->kind = 'group';
                // A condition reads alike however it is spaced.
                $item->key = preg_replace(array('/\s*([:(),])\s*/', '/([:,])/', '/([^\s(])\(/', '/\)(?=[^\s),])/'), array('$1', '$1 ', '$1 (', ') '), $item->key);
                $item->key = (stripos($item->key, '@media') === 0) ? strtolower($item->key) : $item->key;
                $item->inside = $inside->items;
                $item->body = $inside->end;
                $out->whole = $out->whole && $inside->whole;
            }
        }

        $i = min($close + 1, $to);
    }
}

/**
 * The items as CSS again. Pure.
 *
 * @param object[] $items
 * @param string   $end
 * @return string
 */
function _pg_dai_css_text($items, $end = '')
{
    $out = '';

    foreach ($items as $item) {
        // A rule that lost its last value goes, a comment before it stays.
        $out .= !_pg_dai_css_gone($item) ? $item->lead . $item->head . _pg_dai_css_text($item->inside) . $item->body . $item->tail
            : ((trim($item->lead) !== '') ? $item->lead : '');
    }

    return $out . $end;
}

/**
 * Has a change left this item with nothing in it? Pure.
 *
 * @param object $item
 * @return bool
 */
function _pg_dai_css_gone($item)
{
    if (trim($item->body) !== '') {
        return false;
    }

    return ($item->kind === 'group') ? ($item->inside && (count(array_filter($item->inside, '_pg_dai_css_gone')) === count($item->inside))) : !empty($item->emptied);
}

/**
 * Every item that is no group, in the order the browser reads them. Pure.
 *
 * @param object[] $items
 * @param string   $within the groups around them, as one key
 * @param object   $top    the outermost of them
 * @return array[] within, item, top (itself when no group is around it)
 */
function _pg_dai_css_flat($items, $within = '', $top = null)
{
    $out = array();

    foreach ($items as $item) {
        if ($item->kind === 'group') {
            $out = array_merge($out, _pg_dai_css_flat($item->inside, $within . (($within !== '') ? ' ' : '') . $item->key, $top ?: $item));
        } else {
            $out[] = array('within' => $within, 'item' => $item, 'top' => $top ?: $item);
        }
    }

    return $out;
}

/**
 * The declarations of a rule. Pure.
 *
 * @param string $body
 * @return array|null list of name, value (one line), text (with the white
 *                    space and comments before it, its ";" too); the last
 *                    has no name and holds what stands after them; null for
 *                    a rule that holds rules
 */
function _pg_dai_css_declarations($body)
{
    $to = strlen($body);

    if (_pg_dai_css_find($body, 0, $to, '{}') < $to) {
        return null;
    }

    $out = array();

    for ($i = 0; ($start = _pg_dai_css_gap($body, $i, $to)) < $to; $i = $end) {
        $end = min(_pg_dai_css_find($body, $start, $to, ';') + 1, $to);
        $parts = explode(':', _pg_dai_css_line(rtrim(substr($body, $start, $end - $start), "; \t\r\n")), 2);
        $name = trim($parts[0]);
        $out[] = array('name' => (strpos($name, '--') === 0) ? $name : strtolower($name), 'value' => preg_replace('/\s*!\s*important$/i', ' !important', trim($parts[1] ?? '')), 'text' => (string) substr($body, $i, $end - $i));
    }

    $out[] = array('name' => '', 'value' => '', 'text' => (string) substr($body, $i));

    return $out;
}

/**
 * The family of a property: a shorthand and what it sets are of one, and
 * others beside them (_pg_dai_css_meet() tells). Pure.
 *
 * @param string $name
 * @return string
 */
function _pg_dai_css_family($name)
{
    if (strpos($name, '--') === 0) {
        return $name;
    }

    $first = explode('-', preg_replace('/^-(webkit|moz|ms|o)-/', '', $name))[0];
    $same = array('top' => 'inset', 'right' => 'inset', 'bottom' => 'inset', 'left' => 'inset', 'line' => 'font', 'row' => 'gap', 'column' => 'gap', 'columns' => 'gap', 'grid' => 'gap',
        'align' => 'place', 'justify' => 'place', 'min' => 'size', 'max' => 'size', 'width' => 'size', 'height' => 'size', 'inline' => 'size', 'block' => 'size');

    return isset($same[$first]) ? $same[$first] : $first;
}

/**
 * Do two properties set the same thing: one property, a shorthand and what
 * it sets, a side by its two names? Pure.
 *
 * @param string $a
 * @param string $b
 * @return bool
 */
function _pg_dai_css_meet($a, $b)
{
    if (($a === $b) || (strpos($a, '--') === 0) || (strpos($b, '--') === 0)) {
        return $a === $b;
    }

    $a = preg_replace('/^-(webkit|moz|ms|o)-/', '', $a);
    $b = preg_replace('/^-(webkit|moz|ms|o)-/', '', $b);

    if (($a === $b) || ($a === 'all') || ($b === 'all')) {
        return true;
    }

    $side = '/^(?:(margin|padding|scroll-margin|scroll-padding|border|inset)(?=-|$))?-?(top|right|bottom|left|inline|block|)(-start|-end|)(?:-?(width|style|color)|)$/';

    if (preg_match($side, $a, $one) && preg_match($side, $b, $two) && ($one[1] . $one[2] !== '') && ($two[1] . $two[2] !== '')) {
        $axis = array('left' => 'inline', 'right' => 'inline', 'top' => 'block', 'bottom' => 'block');
        $near = ($one[2] === '') || ($two[2] === '') || ($one[2] === $two[2]) || (($axis[$one[2]] ?? '') === $two[2]) || (($axis[$two[2]] ?? '') === $one[2]);
        $ends = ($one[3] === '') || ($two[3] === '') || ($one[3] === $two[3]);
        $parts = (($one[4] ?? '') === '') || (($two[4] ?? '') === '') || ($one[4] === $two[4]);

        return (($one[1] ?: 'inset') === ($two[1] ?: 'inset')) && $near && $ends && $parts;
    }

    return _pg_dai_css_holds($a, $b) || _pg_dai_css_holds($b, $a);
}

/**
 * Does a shorthand set a property? Most are the start of its name. Pure.
 *
 * @param string $short
 * @param string $name
 * @return bool
 */
function _pg_dai_css_holds($short, $name)
{
    static $other = array(
        'border' => 'border-image.*', 'border-radius' => 'border-.*-radius', 'outline' => 'outline-(color|style|width)', 'font' => 'font-.*|line-height',
        'flex' => 'flex-(grow|shrink|basis)', 'flex-flow' => 'flex-(direction|wrap)', 'columns' => 'column-(width|count)',
        'grid' => 'grid-(template|auto).*', 'grid-area' => 'grid-(row|column)(-start|-end)?', 'grid-row' => 'grid-row-(start|end)', 'grid-column' => 'grid-column-(start|end)',
        'gap' => '(grid-)?((row|column)-)?gap', 'grid-gap' => '(grid-)?((row|column)-)?gap', 'grid-row-gap' => 'row-gap', 'grid-column-gap' => 'column-gap',
        'place-content' => '(align|justify)-content', 'place-items' => '(align|justify)-items', 'place-self' => '(align|justify)-self',
        'width' => 'inline-size', 'height' => 'block-size', 'min-width' => 'min-inline-size', 'max-width' => 'max-inline-size', 'min-height' => 'min-block-size', 'max-height' => 'max-block-size',
        // Their names start others that they do not set.
        'transform' => '-', 'color' => '-', 'position' => '-', 'contain' => '-',
    );

    return isset($other[$short]) ? (bool) preg_match('/^(' . $other[$short] . ')$/', $name) : (strpos($name, $short . '-') === 0);
}

/**
 * Does a rule set what a property sets, with the same importance? One whose
 * declarations cannot be told does not. Pure but for what the item keeps.
 *
 * @param object    $item
 * @param string    $name
 * @param bool|null $important null for either
 * @return bool
 */
function _pg_dai_css_sets($item, $name, $important = null)
{
    if ($item->kind !== 'rule') {
        return false;
    }

    // Read once for all the rules added after it.
    if (!isset($item->sets) || ($item->sets_of !== $item->body)) {
        $item->sets = array();
        $item->sets_of = $item->body;

        foreach ((array) _pg_dai_css_declarations($item->body) as $one) {
            if ($one['name'] !== '') {
                $item->sets[_pg_dai_css_family($one['name'])][] = $one;
            }
        }
    }

    $family = _pg_dai_css_family($name);
    $near = ($family === 'all') ? ($item->sets ? array_merge(...array_values($item->sets)) : array()) : array_merge($item->sets[$family] ?? array(), $item->sets['all'] ?? array());

    foreach ($near as $one) {
        if ((($important === null) || ($important === _pg_dai_css_important($one['value']))) && _pg_dai_css_meet($one['name'], $name)) {
            return true;
        }
    }

    return false;
}

/**
 * Is a value marked !important? Pure.
 *
 * @param string $value
 * @return bool
 */
function _pg_dai_css_important($value)
{
    return substr($value, -11) === ' !important';
}

/* ---------------------------------------------------------------------------
   Which rule wins
   ------------------------------------------------------------------------ */

/**
 * The selectors of a rule's list. Pure.
 *
 * @param string $key
 * @return string[]
 */
function _pg_dai_css_members($key)
{
    $out = array();

    for ($i = 0, $to = strlen($key); $i < $to; $i = $end + 1) {
        $end = _pg_dai_css_find($key, $i, $to, ',');
        $out[] = trim(substr($key, $i, $end - $i));
    }

    return $out;
}

/**
 * What the cascade asks of one selector. Pure.
 *
 * @param string $selector
 * @return array|null weight (its specificity), states (:hover and the like,
 *                    on any element of it), box (its pseudo-element), and of
 *                    the element it is for: tag, id, classes; null when it is
 *                    not read (:is(), :not(), &)
 */
function _pg_dai_css_selector($selector)
{
    $text = preg_replace(array('/\[(?:[^\]"\']|"[^"]*"|\'[^\']*\')*\]/', '/:(nth-[a-z-]+|lang|dir)\([^().#:]*\)/i'), array('[]', ':$1'), $selector);
    $name = '(?:[\w-]|\\\\.|[^\x00-\x7f])+';

    if (!preg_match_all('/(::?|[.#])?(' . $name . ')|\[\]|\*|[\s>+~]+/', $text, $parts, PREG_SET_ORDER) || (implode('', array_column($parts, 0)) !== $text)) {
        return null;
    }

    $weight = array(0, 0, 0);
    $out = array('weight' => '', 'states' => array(), 'box' => '', 'tag' => '', 'id' => '', 'classes' => array());

    foreach ($parts as $part) {
        $mark = $part[1] ?? '';
        $word = $part[2] ?? '';

        if ($word === '') {
            $weight[1] += ($part[0] === '[]') ? 1 : 0;

            // After a combinator another element begins.
            if (($part[0] !== '[]') && ($part[0] !== '*')) {
                $out = array('tag' => '', 'id' => '', 'classes' => array()) + $out;
            }
        } elseif ($mark === '#') {
            $weight[0]++;
            $out['id'] = $word;
        } elseif ($mark === '.') {
            $weight[1]++;
            $out['classes'][] = $word;
        } elseif ($mark === '') {
            $weight[2]++;
            $out['tag'] = strtolower($word);
        } elseif (($mark === '::') || preg_match('/^(before|after|first-line|first-letter)$/i', $word)) {
            $weight[2]++;
            $out['box'] .= '::' . strtolower($word);
        } else {
            $weight[1]++;

            if (!preg_match('/^((nth|first|last|only)-.*|root|empty|link|any-link|lang|dir)$/i', $word)) {
                $out['states'][] = strtolower($word);
            }
        }
    }

    $out['weight'] = implode(',', $weight);

    return $out;
}

/**
 * Would a later rule win over another on the same element in every state
 * of it, only because it is later? A more specific one wins from anywhere,
 * a less specific one never. Pure but for what the items keep.
 *
 * @param object $item
 * @param object $later
 * @return bool
 */
function _pg_dai_css_outweighs($item, $later)
{
    foreach (array($item, $later) as $one) {
        if (!isset($one->members)) {
            $one->members = array();

            foreach (_pg_dai_css_members($one->key) as $member) {
                $one->members[$member] = _pg_dai_css_selector($member);
            }
        }
    }

    if (array_intersect_key($item->members, $later->members)) {
        return true;
    }

    foreach ($item->members as $a) {
        foreach ($later->members as $b) {
            if (!$a || !$b || ($a['weight'] !== $b['weight']) || ($a['box'] !== $b['box']) || array_diff($b['states'], $a['states'])
                || (($a['tag'] !== '') && ($b['tag'] !== '') && ($a['tag'] !== $b['tag'])) || (($a['id'] !== '') && ($b['id'] !== '') && ($a['id'] !== $b['id']))) {
                continue;
            }

            // .card-dark and .card__title are a variant and a part of .card,
            // written to win over it.
            foreach ($a['classes'] as $class) {
                foreach ($b['classes'] as $other) {
                    if (preg_match('/^' . preg_quote($class, '/') . '[-_]/', $other)) {
                        continue 3;
                    }
                }
            }

            return true;
        }
    }

    return false;
}

/* ---------------------------------------------------------------------------
   Adding rules
   ------------------------------------------------------------------------ */

/**
 * Adds rules to a page's CSS. What stood there stays byte for byte, but for
 * a rule the new CSS changes: one with the same selector in the same @media
 * takes the values that differ in its place, and an animation of the same
 * name its new steps. A value a later rule would win over is written after
 * that rule, in front of the selector's own @media, and goes from the older
 * rule, so no value stands twice however many proposals are applied. Pure.
 *
 * @param string $css what stands
 * @param string $new cleaned, its braces match
 * @return array css, moved (the rules whose new values stand elsewhere than
 *               the rule did), error (for the model, '' when it was added)
 */
function pg_design_ai_css_add($css, $new)
{
    $css = (string) $css;
    $page = _pg_dai_css_read($css);
    $added = _pg_dai_css_read($new);

    if (!$page->whole) {
        return array('css' => $css, 'moved' => array(), 'error' => 'css: a rule of the page\'s CSS is not closed, so nothing can be added after it. Read the page\'s CSS and send all of it, mended, with css.');
    }

    if (!$added->whole || !$added->items) {
        return array('css' => $css, 'moved' => array(), 'error' => 'css: give whole rules, such as ".neon-nav{color:#0ff}".');
    }

    $page->flat = _pg_dai_css_flat($page->items);
    $page->moved = array();
    $left = _pg_dai_css_settle($page, $added->items, '');

    if ($left) {
        // Rules of the @media the page's CSS ends with go into it.
        $last = end($page->items);

        if ($last && ($last->kind === 'group') && ($left[0]->kind === 'group') && ($last->key === $left[0]->key) && (trim($page->end) === '')) {
            $first = array_shift($left);
            $first->inside[0]->lead = _pg_dai_css_lead($last->inside, $first->inside[0]->lead);
            $last->inside = array_merge($last->inside, $first->inside);
        }

        if ($left) {
            $left[0]->lead = ((trim($css) === '') ? '' : "\n") . ltrim($left[0]->lead);
        }
    }

    return array('css' => ltrim(_pg_dai_css_text($page->items, $page->end) . _pg_dai_css_text($left)), 'moved' => array_map('strval', array_keys($page->moved)), 'error' => '');
}

/**
 * The white space before a rule put after others: theirs. Pure.
 *
 * @param object[] $items
 * @param string   $lead its own
 * @return string
 */
function _pg_dai_css_lead($items, $lead)
{
    $space = $items ? (string) preg_replace('~/\*.*?\*/~s', '', end($items)->lead) : '';

    return ((strpos($space, "\n") === false) ? $space : substr($space, strrpos($space, "\n"))) . ltrim($lead);
}

/**
 * Puts new items where the page's CSS has them already. Pure but for the
 * page.
 *
 * @param object   $page   items; flat: them all (_pg_dai_css_flat()), the
 *                         new ones left for the end after them; moved
 * @param object[] $items
 * @param string   $within the groups around them
 * @return object[] those still to be put at the end
 */
function _pg_dai_css_settle($page, $items, $within)
{
    $left = array();

    foreach ($items as $item) {
        if ($item->kind === 'group') {
            $item->inside = _pg_dai_css_settle($page, $item->inside, $within . (($within !== '') ? ' ' : '') . $item->key);

            if ($item->inside) {
                $left[] = $item;
            }

            continue;
        }

        if (!_pg_dai_css_put($page, $item, $within)) {
            $left[] = $item;
            $page->flat[] = array('within' => $within, 'item' => $item, 'top' => null);
        }
    }

    return $left;
}

/**
 * Puts one new item into the page's own. Pure but for the page and the
 * item, which keeps what is to go to the end.
 *
 * @param object $page
 * @param object $item
 * @param string $within
 * @return bool false when it goes to the end
 */
function _pg_dai_css_put($page, $item, $within)
{
    $same = array();
    $line = _pg_dai_css_line($item->body);
    $new = ($item->kind === 'rule') ? _pg_dai_css_declarations($item->body) : null;

    foreach ($page->flat as $at => $one) {
        if (($one['within'] === $within) && ($one['item']->kind === $item->kind) && ($one['item']->key === $item->key)) {
            $same[$at] = $one['item'];

            if (($new === null) && (_pg_dai_css_line($one['item']->body) === $line)) {
                return true;
            }
        }
    }

    // An animation of a name: the last one is the one that runs.
    if ($same && ($item->kind === 'block') && !preg_match('/^@(font-face|page)\b/i', $item->key)) {
        end($same)->head = $item->head;
        end($same)->body = $item->body;
        return true;
    }

    if ($new === null) {
        return false;
    }

    $members = _pg_dai_css_members($item->key);
    $standing = array();
    $covers = array();
    $own = false;

    foreach ($page->flat as $at => $one) {
        if (($one['within'] === $within) && ($one['item']->kind === 'rule') && !array_diff($members, _pg_dai_css_members($one['item']->key))) {
            $list = _pg_dai_css_declarations($one['item']->body);
            $covers[$at] = $one['item'];
            $own = $own || ($one['top'] !== null);

            foreach ((array) $list as $said) {
                $standing[] = $said + array('at' => $at);
            }

            // One that holds rules is not written into.
            if ($list === null) {
                unset($same[$at]);
            }
        }
    }

    $values = _pg_dai_css_unsaid($standing, $new);

    if (!$values) {
        return (bool) $standing;
    }

    $places = _pg_dai_css_places($page, $item, $within, $values, $same, $covers);
    $like = array();

    foreach ($same as $at => $one) {
        $like[$at] = _pg_dai_css_declarations($one->body);
        _pg_dai_css_without($one, $values);
    }

    // From the last to the first: a rule put in moves those behind it.
    $by_place = array();

    foreach ($values as $name => $list) {
        $by_place[$places[$name]][$name] = $list;
    }

    krsort($by_place, SORT_NUMERIC);
    $end = false;

    foreach ($by_place as $place => $some) {
        if (($place !== PHP_INT_MAX) && ($place % 2 === 1)) {
            $at = ($place - 1) / 2;

            foreach ($some as $name => $list) {
                foreach ($list as $value) {
                    _pg_dai_css_append($same[$at], $name . ': ' . $value, $like[$at]);
                }
            }

            continue;
        }

        if ($own) {
            $page->moved[$item->key . (($within !== '') ? ' (' . $within . ')' : '')] = 1;
        }

        $part = clone $item;
        _pg_dai_css_without($part, array_diff_key(array_flip(array_column($new, 'name')), $some, array('' => 1)));

        if ($place === PHP_INT_MAX) {
            $end = $part->body;
        } else {
            _pg_dai_css_before($page, $place / 2, $part);
        }
    }

    if ($end === false) {
        return true;
    }

    $item->body = $end;

    return false;
}

/**
 * Where each changed value of a rule is written: into a standing rule of
 * its selector, in front of an item, or at the end. After every rule that
 * outweighs it, and in front of the selector's own rule of a narrower
 * @media, which is meant to win there; where both cannot be had, it stays
 * in its place. Pure.
 *
 * @param object   $page
 * @param object   $item
 * @param string   $within
 * @param array    $values name => values, in the order they are sent
 * @param object[] $same   at => the page's rules of this selector and @media
 * @param object[] $covers at => those and the ones of a list that holds it
 * @return array name => 2 * at + 1 for that rule, 2 * at for in front of
 *               that item, PHP_INT_MAX for the end
 */
function _pg_dai_css_places($page, $item, $within, $values, $same, $covers)
{
    $out = array();
    $after = array();

    foreach ($values as $name => $list) {
        $important = _pg_dai_css_important((string) end($list));
        $own = -1;
        $low = -1;

        // What stands before the selector's last rule here is covered already.
        foreach ($covers as $at => $one) {
            if (_pg_dai_css_sets($one, $name)) {
                $own = isset($same[$at]) ? $at : $own;
                $low = isset($same[$at]) ? $low : $at;
            }
        }

        $high = null;

        for ($at = max($own, $low) + 1; $at < count($page->flat); $at++) {
            $one = $page->flat[$at];

            if (isset($same[$at]) || ($one['item']->kind !== 'rule')) {
                continue;
            }

            // The groups of the one are around the other as well.
            $around = ($one['within'] === '') || (strpos($within . ' @', $one['within'] . ' @') === 0);

            if ($around && ($one['within'] === $within) && ($one['item']->key === $item->key)) {
                // It holds rules, so what it sets is not read.
                $low = $at;
            } elseif (!_pg_dai_css_sets($one['item'], $name, $important)) {
                continue;
            } elseif (!$around) {
                if (($one['top'] !== null) && array_intersect(_pg_dai_css_members($item->key), _pg_dai_css_members($one['item']->key))) {
                    $high = $at;
                    break;
                }
            } elseif (!preg_match('/@(layer|scope)\b/i', substr($within, strlen($one['within']))) && _pg_dai_css_outweighs($item, $one['item'])) {
                $low = $at;
            }
        }

        $place = ($own > $low) ? 2 * $own + 1 : null;

        foreach (($place === null) ? $same : array() as $at => $one) {
            $place = (($at > $low) && (($high === null) || ($at < $high))) ? 2 * $at + 1 : $place;
        }

        if (($place === null) && ($high !== null) && ($within === '')) {
            for ($at = $high; ($at > 0) && ($page->flat[$at - 1]['top'] === $page->flat[$high]['top']); $at--);
            $place = 2 * $at;
        } elseif (($place === null) && ($high !== null) && $same) {
            $place = 2 * (($own >= 0) ? $own : max(array_keys($same))) + 1;
        }

        $out[$name] = ($place === null) ? PHP_INT_MAX : $place;
        $after[$name] = $low;
    }

    // What goes in front of an @media stays one rule where it can.
    $before = array_filter($out, function ($place) {
        return $place % 2 === 0;
    });

    foreach ($out as $name => $place) {
        if ($before && (($place === PHP_INT_MAX) || isset($before[$name])) && (min($before) > 2 * $after[$name])) {
            $out[$name] = min($before);
        }
    }

    // A value sent after its shorthand stays after it.
    foreach (array_keys($out) as $i => $name) {
        foreach (array_slice($out, 0, $i, true) as $short => $place) {
            if (($place > $out[$name]) && _pg_dai_css_meet((string) $short, (string) $name)) {
                $out[$name] = $place;
            }
        }
    }

    return $out;
}

/**
 * Puts a rule in front of an item of the page. Pure but for the page.
 *
 * @param object $page
 * @param int    $at   the item's first place in flat
 * @param object $rule
 */
function _pg_dai_css_before($page, $at, $rule)
{
    $top = $page->flat[$at]['top'];
    $rule->lead = _pg_dai_css_lead(array($top), $rule->lead);

    if (strpos($top->lead, "\n") === false) {
        $top->lead = "\n" . $top->lead;
    }

    array_splice($page->items, (int) array_search($top, $page->items, true), 0, array($rule));
    array_splice($page->flat, $at, 0, array(array('within' => '', 'item' => $rule, 'top' => $rule)));
}

/**
 * The values of a rule that do not stand yet, or stand before one that
 * wins over them; with a shorthand its longhands sent after it. Pure.
 *
 * @param array[] $standing what the selector says now, in order: name,
 *                          value, at (its rule)
 * @param array[] $new      _pg_dai_css_declarations()
 * @return array name => values, by the place of the last
 */
function _pg_dai_css_unsaid($standing, $new)
{
    $values = array();

    foreach ($new as $one) {
        if ($one['name'] !== '') {
            $list = array_merge($values[$one['name']] ?? array(), array($one['value']));
            unset($values[$one['name']]);
            $values[$one['name']] = $list;
        }
    }

    $sent = array_flip(array_keys($values));
    $out = array();

    foreach ($values as $name => $list) {
        $said = array();
        $from = null;
        $covered = false;

        foreach ($standing as $one) {
            if ($one['name'] === (string) $name) {
                $said = ($one['at'] === $from) ? array_merge($said, array($one['value'])) : array($one['value']);
                $from = $one['at'];
                $covered = false;
            } elseif (($one['name'] !== '') && _pg_dai_css_meet($one['name'], (string) $name)) {
                $covered = $covered || (($sent[$one['name']] ?? -1) < $sent[$name]);
            }
        }

        foreach ($out as $short => $again) {
            $covered = $covered || _pg_dai_css_meet((string) $short, (string) $name);
        }

        if (($said !== $list) || $covered) {
            $out[$name] = $list;
        }
    }

    return $out;
}

/**
 * Takes some properties out of a rule; a rule left with nothing goes, the
 * comment before it stays. Pure but for the item.
 *
 * @param object $item
 * @param array  $values name => anything
 */
function _pg_dai_css_without($item, $values)
{
    $list = _pg_dai_css_declarations($item->body);

    if ($list === null) {
        return;
    }

    $kept = array_filter($list, function ($one) use ($values) {
        return !isset($values[$one['name']]);
    });

    if (count($kept) === count($list)) {
        return;
    }

    $item->body = implode('', array_column($kept, 'text'));
    $item->emptied = (trim($item->body) === '');
}

/**
 * Puts a declaration at the end of a rule, written as its others are. Pure
 * but for the item.
 *
 * @param object  $item
 * @param string  $text
 * @param array[] $like the rule's declarations as they stood
 */
function _pg_dai_css_append($item, $text, $like)
{
    $space = (count($like) > 1) ? (string) preg_replace('~/\*.*?\*/~s', '', $like[count($like) - 2]['text']) : '';
    $space = substr($space, 0, strspn($space, " \t\r\n"));
    $body = rtrim($item->body);
    $end = substr($item->body, strlen($body));

    // Written close, the rule stays close.
    if ((count($like) > 1) && !preg_match('/:\s/', $like[0]['text'])) {
        $text = preg_replace('/^([^:]+): /', '$1:', $text);
    }

    if (($body !== '') && (substr($body, -1) !== ';') && (substr($body, -2) !== '*/')) {
        $body .= ';';
    }

    $semicolon = (count($like) > 1) && (substr(rtrim($like[count($like) - 2]['text']), -1) !== ';') ? '' : ';';
    $item->body = $body . $space . $text . $semicolon . $end;
}

/* ---------------------------------------------------------------------------
   A whole replacement
   ------------------------------------------------------------------------ */

/**
 * Why the operation css may not take the place of the CSS that stands, or
 * null when it may: nothing stands there, it carries the hash of what
 * stands, or it says the same. Pure.
 *
 * @param array  $op
 * @param string $standing the page's CSS before the proposal
 * @return array|null error, code
 */
function pg_design_ai_css_refusal($op, $standing)
{
    $hash = (string) ($op['css_hash'] ?? '');

    if (($standing === '') || (($hash !== '') && hash_equals(pg_design_ai_css_hash($standing), $hash))
        || (($hash !== '') && (pg_design_ai_clean_css((string) ($op['css'] ?? ''))['css'] === $standing))) {
        return null;
    }

    return ($hash === '')
        ? array('code' => 'design_op_invalid', 'error' => 'css: the page has CSS of its own, and css takes the place of all of it. To add rules or change some, send {"op":"css_add","css":"…"}. To replace or remove it, read the page first and send the css_hash it answers with this operation.')
        : array('code' => 'design_page_changed', 'error' => 'css: the page\'s CSS has changed since it was read (css_hash). Read the page again and repeat the change, or add rules with css_add.');
}

/**
 * The operations with css_hash on each css that names none, for a caller
 * known to have written them against this very tree: an application whose
 * page hash is the one of now, a proposal kept before css_hash was, applied
 * to the page it was made for. Pure.
 *
 * @param array $ops
 * @param array $tree
 * @return array
 */
function pg_design_ai_css_ops_read($ops, $tree)
{
    foreach ((array) $ops as $i => $op) {
        if (is_array($op) && is_string($op['op'] ?? null) && (strtolower($op['op']) === 'css') && empty($op['css_hash'])) {
            $node = pg_design_ai_css_node_find($tree);
            $ops[$i]['css_hash'] = pg_design_ai_css_hash($node ? pg_design_ai_css_of_node($node) : '');
        }
    }

    return $ops;
}

/* ---------------------------------------------------------------------------
   What a request read
   ------------------------------------------------------------------------ */

/**
 * Keeps what a reading gave of a page's CSS: whole, or part after part up
 * to its end. A start, or its size alone, is no reading of it. Pure but for
 * the state.
 *
 * @param array  $state by reference: css_read (place => hash), css_parts
 * @param mixed  $key   pg_design_ai_place_key()
 * @param string $now   the CSS the reading was of, the request's own changes
 *                      in it
 * @param string $page  the page's CSS without them
 * @param array  $shown what the reader is given
 */
function pg_design_ai_css_read_note(&$state, $key, $now, $page, $shown)
{
    $hash = pg_design_ai_css_hash($page);

    if (isset($shown['css']) && ((string) $shown['css'] === (string) $now) && !isset($shown['part'])) {
        $state['css_read'][$key] = $hash;
        return;
    }

    $part = $shown['part'] ?? null;

    if (!is_array($part) || (($part['name'] ?? '') !== 'css') || !isset($part['text'])) {
        return;
    }

    $of = pg_design_ai_css_hash($now);
    $known = $state['css_parts'][$key] ?? array('hash' => '', 'to' => 0);
    $to = ($known['hash'] === $of) ? (int) $known['to'] : 0;

    if ((int) $part['from'] > $to + 1) {
        return;
    }

    $to = max($to, (int) $part['to']);
    $state['css_parts'][$key] = array('hash' => $of, 'to' => $to);

    if ($to >= (int) $part['of']) {
        $state['css_read'][$key] = $hash;
    }
}

/**
 * The hash of the page CSS a request read whole, '' when it did not. Pure.
 *
 * @param array $state
 * @param mixed $key
 * @return string
 */
function pg_design_ai_css_read_hash($state, $key)
{
    return (string) ($state['css_read'][$key] ?? '');
}

/**
 * The operation a page_css call stands for: rules added, or with replace
 * the whole CSS, which the request has to have read. Pure.
 *
 * @param array $state
 * @param mixed $key  pg_design_ai_place_key()
 * @param array $tree the page without the request's changes
 * @param array $args css, replace
 * @return array the operation, or error
 */
function pg_design_ai_css_tool_op($state, $key, $tree, $args)
{
    $css = (string) (is_scalar($args['css'] ?? null) ? $args['css'] : '');

    if (!pg_design_ai_flag(is_scalar($args['replace'] ?? null) ? $args['replace'] : false)) {
        return (trim($css) !== '') ? array('op' => 'css_add', 'css' => $css)
            : array('error' => 'css is empty, so there is no rule to add. replace true with an empty css removes the page\'s CSS. Nothing was changed.');
    }

    $node = pg_design_ai_css_node_find($tree);
    $standing = $node ? pg_design_ai_css_of_node($node) : '';
    $op = array('op' => 'css', 'css' => $css);

    if ($standing === '') {
        return $op;
    }

    $read = pg_design_ai_css_read_hash($state, $key);

    if ($read === '') {
        return array('error' => 'The page has CSS of its own (' . mb_strlen($standing, 'UTF-8') . ' characters) that you have not read whole in this request, and replace takes the place of all of it. Leave replace out to add rules or change some, or read it whole first: read_page, its css, and with rest "css" what was left out. Nothing was changed.');
    }

    if ($read !== pg_design_ai_css_hash($standing)) {
        return array('error' => 'The page\'s CSS has changed since you read it. Read it again with read_page and repeat the change, or leave replace out to add rules. Nothing was changed.');
    }

    return $op + array('css_hash' => $read);
}

/**
 * The start of a page's CSS as a brief shows it, a cut one saying so. Pure.
 *
 * @param string $css
 * @param int    $max characters
 * @return string
 */
function pg_design_ai_css_extract($css, $max)
{
    $length = mb_strlen($css, 'UTF-8');

    if ($length === 0) {
        return '(none yet)';
    }

    return ($length <= $max) ? $css : mb_substr($css, 0, $max, 'UTF-8') . "\n… (" . $max . ' of ' . $length . ' characters; the rest: read_page with rest "css")';
}

/* ---------------------------------------------------------------------------
   The card
   ------------------------------------------------------------------------ */

/**
 * The rules of a page's CSS by name, a selector of a list each on its own.
 * Pure.
 *
 * @param string $css
 * @return array name => what it says
 */
function _pg_dai_css_names($css)
{
    $out = array();

    foreach (_pg_dai_css_flat(_pg_dai_css_read($css)->items) as $one) {
        $item = $one['item'];
        $names = array($item->key);

        if ($item->kind === 'rule') {
            $names = _pg_dai_css_members($item->key);
        }

        $list = ($item->kind === 'rule') ? _pg_dai_css_declarations($item->body) : null;

        foreach ($names as $name) {
            $name .= ($one['within'] !== '') ? ' (' . $one['within'] . ')' : '';

            if (!isset($out[$name])) {
                $out[$name] = array();
            }

            if ($list === null) {
                $out[$name][] = _pg_dai_css_line($item->body);
                continue;
            }

            foreach ($list as $said) {
                if ($said['name'] !== '') {
                    $out[$name][$said['name']] = $said['value'];
                }
            }
        }
    }

    return $out;
}

/**
 * The rules a change of a page's CSS takes away, changes and adds, by
 * their selectors. Pure.
 *
 * @param string $before
 * @param string $after
 * @return array lost, changed, added (names)
 */
function pg_design_ai_css_diff($before, $after)
{
    $before = _pg_dai_css_names($before);
    $after = _pg_dai_css_names($after);
    $changed = array();

    foreach (array_intersect_key($before, $after) as $name => $said) {
        if ($said != $after[$name]) {
            $changed[] = (string) $name;
        }
    }

    return array(
        'lost'    => array_map('strval', array_keys(array_diff_key($before, $after))),
        'changed' => $changed,
        'added'   => array_map('strval', array_keys(array_diff_key($after, $before))),
    );
}

/**
 * What a proposal keeps of its change of the page's CSS (steps.css). Pure.
 *
 * @param string   $before
 * @param string   $after
 * @param string[] $moved the rules whose new values stand elsewhere
 *                        (pg_design_ai_css_add())
 * @return array|null lost, changed, added, moved: n and the first names of
 *                    each; null when the CSS stays
 */
function pg_design_ai_css_steps($before, $after, $moved = array())
{
    if ($before === $after) {
        return null;
    }

    return array_map(function ($names) {
        return array('n' => count($names), 'names' => array_map(function ($name) {
            return (mb_strlen($name) > 120) ? mb_substr($name, 0, 119) . '…' : $name;
        }, array_slice($names, 0, PG_DESIGN_AI_CSS_NAMES)));
    }, pg_design_ai_css_diff($before, $after) + array('moved' => $moved));
}

/**
 * The card's lines of it: what goes first, then what changes and what is
 * added, and whose new values stand elsewhere, each with its rules. Pure but
 * for lang().
 *
 * @param array|null $css steps.css
 * @return array[] kind (lost, changed, added, moved), line, rules
 */
function pg_design_ai_css_present($css)
{
    $out = array();

    foreach (array('lost', 'changed', 'added', 'moved') as $kind) {
        $n = (int) ($css[$kind]['n'] ?? 0);

        if ($n === 0) {
            continue;
        }

        if ($kind === 'lost') {
            $line = ($n === 1) ? lang('1 rule goes from the page\'s CSS') : lang(array('string' => '{var:1} rules go from the page\'s CSS', 'vars' => array($n)));
        } elseif ($kind === 'changed') {
            $line = ($n === 1) ? lang('1 rule of the page\'s CSS changes') : lang(array('string' => '{var:1} rules of the page\'s CSS change', 'vars' => array($n)));
        } elseif ($kind === 'moved') {
            $line = ($n === 1) ? lang('1 rule is written in another place of the page\'s CSS, where its new values show') : lang(array('string' => '{var:1} rules are written in another place of the page\'s CSS, where their new values show', 'vars' => array($n)));
        } else {
            $line = ($n === 1) ? lang('1 rule is added to the page\'s CSS') : lang(array('string' => '{var:1} rules are added to the page\'s CSS', 'vars' => array($n)));
        }

        $rules = array_values((array) $css[$kind]['names']);

        if ($n > count($rules)) {
            $rules[] = lang(array('string' => 'and {var:1} more', 'vars' => array($n - count($rules))));
        }

        $out[] = array('kind' => $kind, 'line' => $line, 'rules' => $rules);
    }

    return $out;
}
