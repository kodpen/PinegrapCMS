<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Page Design Studio - the Assistant's pictures for a page: place_photo (a
 * free photo found with find_photos) and draw_illustration (a picture
 * Pinegrap AI draws as an SVG on the Artifact Canvas).
 *
 * Each is a proposal a person applies, and nothing is written before it is:
 * the operation leaves the page's tree as it is, but for the empty picture
 * element it adds when it names a place beside or inside an element; its
 * card shows the photo or the drawing, and at Apply the Studio has the server keep it as a file
 * in the public folder "Photos" (pg_design_ai_photo_keep()) and puts the
 * file in the page's picture element. A photo is kept as a "Describe it"
 * run keeps its own (pg_site_photos_keep()), a drawing as its banner
 * (pg_site_banner_keep()), under the same right.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_banner.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/photo_route.php');

/** The most free photos one proposal places. */
define('PG_DESIGN_AI_PHOTOS', 6);

/** The largest drawing one operation carries, in bytes. */
define('PG_DESIGN_AI_DRAWING_MAX', 60000);

/**
 * The operations of this file, in the order their tools are offered.
 *
 * @return string[]
 */
function pg_design_ai_photo_op_names()
{
    return array('place_photo', 'draw_illustration');
}

/**
 * The operations of this file among a list: how many of one name, or of any.
 *
 * @param mixed  $ops
 * @param string $name
 * @return int
 */
function pg_design_ai_photo_count($ops, $name = '')
{
    $names = ($name !== '') ? array($name) : pg_design_ai_photo_op_names();

    return count(array_filter((array) pg_design_ai_ops_in($ops), function ($op) use ($names) {
        return is_array($op) && in_array(strtolower((string) ($op['op'] ?? '')), $names, true);
    }));
}

/**
 * An operation of this file as _pg_dai_op() runs it: the place is a
 * picture of the page, not one bound to data, and the tree stays as it
 * came; or, with before, after or parent (and index) in place of node, a new
 * picture element is added there, empty until the Studio fills it. Pure.
 *
 * @param array $tree
 * @param array $op place_photo: node (or before, after, parent), id, alt; draw_illustration: the place, svg, alt, name
 * @return array ok, error, code, tree, line, dropped, place
 */
function pg_design_ai_photo_op($tree, $op)
{
    $fail = function ($error, $code = 'design_op_invalid') {
        return array('ok' => false, 'error' => $error, 'code' => $code, 'tree' => null, 'line' => '', 'dropped' => array());
    };
    $alt = _pg_dai_site_words($op['alt'] ?? '', 250);
    $added = pg_design_ai_photo_adds($op);

    if ($added) {
        $put = _pg_dai_op($tree, array('op' => 'insert', 'html' => '<img class="img-fluid" alt="' . h($alt) . '">') + array_intersect_key($op, array_flip(array('before', 'after', 'parent', 'index'))));

        if (!$put['ok']) {
            return $fail($put['error'], $put['code']);
        }

        $new = pg_design_ai_photo_new($tree, $put['tree']);
        $tree = $put['tree'];
        $op['node'] = $new ? $new[0] : '';
    }

    $node_id = is_scalar($op['node'] ?? null) ? trim((string) $op['node']) : '';
    $nodes = array();
    _pg_dai_collect($tree, $nodes);

    if (!isset($nodes[$node_id])) {
        return $fail('node: no node ' . (($node_id !== '') ? $node_id : '(empty)') . ' on the page.', 'design_node_unknown');
    }

    if (!_pg_dai_owns_attr($nodes[$node_id], 'src')) {
        return $fail('node: ' . $node_id . ' is not a picture; give the id of an image.');
    }

    if (!empty($nodes[$node_id]['props']['_bindings']['src'])) {
        return $fail('node: the picture of ' . $node_id . ' comes from the data (bound); it stays.');
    }

    $place = array('kind' => 'picture', 'node' => $node_id, 'alt' => $alt);

    if (strtolower((string) $op['op']) === 'place_photo') {
        $place['photo'] = pg_photo_route_id($op['id'] ?? '');

        if ($place['photo'] === '') {
            return $fail('id: a photo\'s id as find_photos gives it.');
        }

        $line = 'place_photo: ' . $place['photo'] . ' in ' . $node_id;
    } else {
        $place['svg'] = pg_site_banner_svg($op['svg'] ?? '');
        $place['name'] = _pg_dai_site_words($op['name'] ?? '', 60);

        if (($place['svg'] === '') || (strlen($place['svg']) > PG_DESIGN_AI_DRAWING_MAX)) {
            return $fail('svg: one <svg> element with width and height, at most ' . PG_DESIGN_AI_DRAWING_MAX . ' bytes.');
        }

        $line = 'draw_illustration: in ' . $node_id;
    }

    return array('ok' => true, 'error' => '', 'code' => '', 'tree' => $tree, 'dropped' => array(),
        'line' => $line . ($added ? ', a new picture' : '') . ' (kept and placed in the Studio when applied)', 'place' => $place);
}

/**
 * Whether an operation of this file adds its picture element rather than
 * naming one of the page. Pure.
 *
 * @param array $op
 * @return bool
 */
function pg_design_ai_photo_adds($op)
{
    return !empty($op['before']) || !empty($op['after']) || !empty($op['parent']);
}

/**
 * The pictures of a page that were not on it before: their ids, in the
 * page's order. One bound to data is no place for a picture. Pure.
 *
 * @param array $before the tree
 * @param array $after  the tree with the changes
 * @return string[]
 */
function pg_design_ai_photo_new($before, $after)
{
    $old = array();
    $nodes = array();
    $out = array();
    _pg_dai_collect($before, $old);
    _pg_dai_collect($after, $nodes);

    foreach ($nodes as $id => $node) {
        if (!isset($old[$id]) && _pg_dai_owns_attr($node, 'src') && empty($node['props']['_bindings']['src'])) {
            $out[] = (string) $id;
        }
    }

    return $out;
}

/**
 * A changed page as the server's check reads it: the pictures the Studio
 * fills at Apply count as filled, so an empty one is not reported as a
 * picture without a file. Pure.
 *
 * @param array $tree   the tree with the changes
 * @param array $places pg_design_ai_apply_ops()'s place
 * @return array the tree
 */
function pg_design_ai_photo_filled_tree($tree, $places)
{
    $ids = array();

    foreach ((array) $places as $place) {
        if (is_array($place) && (($place['kind'] ?? '') === 'picture')) {
            $ids[(string) $place['node']] = true;
        }
    }

    if (!$ids) {
        return $tree;
    }

    $fill = function ($node) use (&$fill, $ids) {
        if (isset($ids[(string) ($node['_id'] ?? '')])) {
            $node['props']['src'] = 'https://api.openverse.org/';
        }

        foreach ((array) ($node['children'] ?? array()) as $i => $child) {
            if (is_array($child)) {
                $node['children'][$i] = $fill($child);
            }
        }

        return $node;
    };

    return $fill($tree);
}

/**
 * Whether markup is one sample picture and nothing else: put on a page by
 * itself it reads as the picture that was asked for. Pure.
 *
 * @param string $html
 * @return bool
 */
function pg_design_ai_photo_sample_alone($html)
{
    if (!preg_match('~//(?:[a-z0-9-]+\.)?(?:picsum\.photos|placehold\.co)/~i', (string) $html)) {
        return false;
    }

    $dropped = array();
    $used = array();
    $nodes = array();

    foreach (pg_design_ai_html_nodes((string) $html, array(), $dropped, $used) as $node) {
        $nodes[] = $node;
    }

    $pictures = array();

    while ($nodes) {
        $node = array_pop($nodes);
        $props = (array) ($node['props'] ?? array());

        if (_pg_dai_owns_attr($node, 'src')) {
            $pictures[] = (string) ($props['src'] ?? '');
        } elseif (($node['type'] === 'content') || (trim(strip_tags((string) ($props['text'] ?? ''))) !== '')) {
            return false;
        }

        foreach ((array) ($node['children'] ?? array()) as $child) {
            $nodes[] = $child;
        }
    }

    return (count($pictures) === 1) && preg_match('~^(?:https?:)?//(?:[a-z0-9-]+\.)?(?:picsum\.photos|placehold\.co)/~i', $pictures[0]);
}

/**
 * The line of a request's first message when Pinegrap AI may not draw for
 * the asker, '' when it may: the first answer to "draw a picture" then says
 * why, before anything is proposed for the drawing.
 *
 * @param array      $asker
 * @param array|null $state pg_site_banner_state(); null to ask it
 * @return string
 */
function pg_design_ai_photo_start_line($asker, $state = null)
{
    $refusal = pg_design_ai_photo_refusal(($state === null) ? pg_site_banner_state($asker) : $state);

    return ($refusal === '') ? '' : 'Pinegrap AI may not draw a picture here: ' . $refusal
        . ' When the request is to draw one, propose nothing for it, no image and no place for one: the answer says this reason first, in the language of the request, and offers a free photo (find_photos) instead.';
}

/**
 * A tool call of this file checked before it joins the proposal: first the
 * right to draw, so a server that cannot draw says so whatever place the
 * call names; then the place, on the page as the earlier calls leave it;
 * then the photo's source or the drawing.
 *
 * @param array      $tree    the tree the request is answered on
 * @param array      $op      pg_design_ai_photo_tool_op()
 * @param array      $earlier the page's operations so far
 * @param array      $asker
 * @param array|null $state   pg_site_banner_state(); null to ask it
 * @return array the operation, or error
 */
function pg_design_ai_photo_call($tree, $op, $earlier, $asker, $state = null)
{
    if ($op['op'] === 'draw_illustration') {
        $refusal = pg_design_ai_photo_refusal(($state === null) ? pg_site_banner_state($asker) : $state);

        if ($refusal !== '') {
            return array('error' => 'Pinegrap AI may not draw here: ' . $refusal . ' Say so to the person in these words, propose no image in its place, and offer a free photo (find_photos).');
        }
    }

    $checked = pg_design_ai_apply_ops($tree, array_merge(array_values((array) $earlier), array($op)));

    return $checked['ok'] ? pg_design_ai_photo_ready($op, $earlier) : array('error' => $checked['error']);
}

/**
 * What a call is told before it joins the proposal: a photo is read again
 * from its source, so its title, credit and size are the source's own; a
 * drawing has to be one the canvas can hold.
 *
 * @param array $op      the call's operation
 * @param array $earlier the page's operations so far
 * @return array the operation, or error
 */
function pg_design_ai_photo_ready($op, $earlier)
{
    if ($op['op'] === 'draw_illustration') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_svg.php');
        $made = ws_canvas_from_svg(pg_site_banner_svg($op['svg'] ?? ''), '', false);

        return ($made['error'] === '') ? $op : array('error' => ws_canvas_from_svg_error_text($made['error']));
    }

    if (pg_design_ai_photo_count($earlier, 'place_photo') >= PG_DESIGN_AI_PHOTOS) {
        return array('error' => 'A proposal places at most ' . PG_DESIGN_AI_PHOTOS . ' photos.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_photos.php');

    if (!ws_canvas_ai_photo_load()) {
        return array('error' => 'Free photos cannot be searched here.');
    }

    $found = ws_canvas_photo_find('openverse', pg_photo_route_id($op['id'] ?? ''), '');

    if ($found['error'] !== '') {
        return array('error' => ($found['error'] === 'missing') ? 'There is no such photo; find_photos gives the ids.' : (($found['error'] === 'busy') ? 'The photo source is busy; try again later.' : 'The photo source did not answer; try again later.'));
    }

    return pg_design_ai_photo_filled($op, $found['record']);
}

/**
 * A place_photo operation with what its source says of the photo: title,
 * credit, size, preview, and the title as the alternative text when none was
 * given. A photo that has to stand beside its credit is refused: a page has
 * no place for one. Pure but for lang().
 *
 * @param array $op
 * @param array $record ws_canvas_photo_find()'s
 * @return array the operation, or error
 */
function pg_design_ai_photo_filled($op, $record)
{
    if (!empty($record['creditRequired'])) {
        return array('error' => 'This photo may be shown only with its credit beside it, which a page has no place for; choose another one.');
    }

    $op['title'] = mb_substr($record['title'], 0, 120);
    $op['credit'] = ws_canvas_photo_credit_line(ws_canvas_photo_layer_credit('openverse', $record));
    $op['size'] = array($record['width'], $record['height']);
    $op['preview'] = $record['thumb'];

    if (trim((string) ($op['alt'] ?? '')) === '') {
        $op['alt'] = $op['title'];
    }

    return $op;
}

/**
 * Why Pinegrap AI may not draw, with the setting that allows it when one
 * does; '' when it may. Pure but for lang().
 *
 * @param array $state pg_site_banner_state()
 * @return string
 */
function pg_design_ai_photo_refusal($state)
{
    $refusal = pg_site_banner_refusal($state);

    if ($refusal === '') {
        return '';
    }

    if ((string) ($state['ai'] ?? '') !== '') {
        return $refusal . ' ' . lang('It is set up in Site Settings › Assistants and agents › Pinegrap AI.');
    }

    return empty($state['assistants']) ? $refusal . ' ' . lang('The "May use assistants" permission of your user account allows it.') : $refusal;
}

/**
 * The card's lines of the pictures a proposal places, in the person's
 * language, each with the picture: a photo's small copy at its source, a
 * drawing as it will be drawn.
 *
 * @param mixed $ops
 * @return array of line, values, preview
 */
function pg_design_ai_photo_present($ops)
{
    $out = array();

    foreach ((array) pg_design_ai_ops_in($ops) as $op) {
        $name = is_array($op) ? strtolower((string) ($op['op'] ?? '')) : '';

        if (!in_array($name, pg_design_ai_photo_op_names(), true)) {
            continue;
        }

        $values = array();
        $alt = _pg_dai_site_words($op['alt'] ?? '', 250);

        if ($name === 'place_photo') {
            $title = _pg_dai_site_words($op['title'] ?? '', 120);
            $credit = _pg_dai_site_words($op['credit'] ?? '', 250);
            $line = ($title !== '') ? lang(array('string' => 'Free photo “{var:1}”', 'vars' => array($title))) : lang('Free photo');
            $id = pg_photo_route_id($op['id'] ?? '');
            // Its small copy as the source named it, on a photo host only: an
            // operation may come from a proposal written by hand.
            $preview = pg_photo_route_host_allowed($op['preview'] ?? null) ? $op['preview'] : '';

            if (($id !== '') && (strpos($id, ':') === false)) {
                $preview = 'https://api.openverse.org/v1/images/' . $id . '/thumb/';
            }

            if ($credit !== '') {
                $values[] = array('label' => lang('Source'), 'value' => $credit);
            }
        } else {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/svg_sanitize.php');
            $line = lang('Picture drawn by Pinegrap AI');
            $svg = pg_svg_sanitize(pg_site_banner_svg($op['svg'] ?? ''));
            $preview = ($svg !== '') ? 'data:image/svg+xml;base64,' . base64_encode($svg) : '';
        }

        if ($alt !== '') {
            $values[] = array('label' => lang('Alternative text'), 'value' => $alt);
        }

        $values[] = array('label' => lang('When applied'), 'value' => lang('Saved in the Photos folder and put in the picture\'s place.'));
        $out[] = array('line' => $line, 'values' => $values, 'preview' => $preview);
    }

    return $out;
}

/**
 * A picture of an applied proposal kept as a site file, for the Studio to
 * put in its place (designer/ai_photo_keep). Checked again: what the
 * browser sends is not trusted, and the right to draw is the applier's.
 *
 * @param array $request photo (an id), or svg and name; alt
 * @param array $user
 * @return array the JSON answer: url, alt, width, height
 */
function pg_design_ai_photo_keep($request, $user)
{
    $fail = function ($message) {
        return array('status' => 'error', 'message' => $message);
    };

    if (!pg_design_ai_user_may($user)) {
        return $fail(lang('Only a designer may add pictures to a page.'));
    }

    $alt = _pg_dai_site_words($request['alt'] ?? '', 250);
    $id = pg_photo_route_id($request['photo'] ?? '');

    if ($id !== '') {
        $kept = pg_site_photos_keep($id, $user);

        if ($kept['error'] !== '') {
            return $fail($kept['error']);
        }
    } else {
        $svg = pg_site_banner_svg($request['svg'] ?? '');

        if (($svg === '') || (strlen($svg) > PG_DESIGN_AI_DRAWING_MAX)) {
            return $fail(lang('An error occurred'));
        }

        $refusal = pg_design_ai_photo_refusal(pg_site_banner_state($user));

        if ($refusal !== '') {
            return $fail($refusal);
        }

        if (function_exists('waf_rate_exceeded') && waf_rate_exceeded('site_photos|' . (int) $user['id'], 'site_photos', PG_SITE_PHOTOS_PER_MINUTE, 60)) {
            return $fail(lang('You are asking for drafts too quickly. Please wait a moment.'));
        }

        $name = pg_site_photos_words($request['name'] ?? '');
        $kept = pg_site_banner_keep($svg, ($name !== '') ? $name : lang('Picture'), $user);

        if ($kept['error'] !== '') {
            return $fail(($kept['error'] === 'folder') ? lang('The folder for the pictures could not be made.') : lang('The picture could not be kept.'));
        }
    }

    return array('status' => 'success', 'url' => $kept['url'], 'alt' => ($alt !== '') ? $alt : (string) ($kept['alt'] ?? ''),
        'width' => (int) $kept['width'], 'height' => (int) $kept['height']);
}

/* ---------------------------------------------------------------------------
   The tools
   --------------------------------------------------------------------------- */

/**
 * The tools of place_photo and draw_illustration, in the chat API's
 * function format, in pg_design_ai_photo_op_names() order.
 *
 * @return array[]
 */
function pg_design_ai_photo_tools()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_guide.php');
    $place = array(
        'page_id' => array('type' => 'integer', 'description' => 'The page id.'),
        'node'    => array('type' => 'string', 'description' => 'The data-pg id of the picture element it goes into; with where, of the element the new picture goes beside or inside.'),
        'where'   => array('type' => 'string', 'enum' => array('before', 'after', 'first_inside', 'last_inside'), 'description' => 'Only to add a new picture: where it goes, seen from node. Leave it out to fill the picture element node.'),
        'alt'     => array('type' => 'string', 'description' => 'What the picture shows, in the page\'s language, for people who cannot see it.'),
    );

    return array(
        array('type' => 'function', 'function' => array(
            'name'        => 'place_photo',
            'description' => 'Put a free photo found with find_photos into a picture element of the page, or add it as a new picture (where). The person sees it first; when applied it is saved in the site\'s Photos folder. At most ' . PG_DESIGN_AI_PHOTOS . ' a proposal.',
            'parameters'  => array('type' => 'object', 'properties' => (object) ($place + array(
                'id' => array('type' => 'string', 'description' => 'The photo\'s id, as find_photos gave it.'),
            )), 'required' => array('page_id', 'node', 'id')),
        )),
        array('type' => 'function', 'function' => array(
            'name'        => 'draw_illustration',
            'description' => 'Draw an illustration of your own for a picture element of the page, or as a new picture (where), as one SVG on the Artifact Canvas; when applied it is drawn as a picture and saved in the site\'s Photos folder. Only when a drawing is asked for or no photo fits; for a chosen file or a colour with words over it use draw_picture. Draw it by this guide:' . "\n\n" . ws_canvas_guide_illustration_text(),
            'parameters'  => array('type' => 'object', 'properties' => (object) ($place + array(
                'svg'  => array('type' => 'string', 'description' => 'One <svg xmlns="http://www.w3.org/2000/svg"> with width and height in pixels (the element\'s shape, such as 1600 by 900), shapes and gradients that fill it, no scripts, no outside addresses, no text elements, no filter, mask or blend mode (the server draws it alone), at most 120 elements.'),
                'name' => array('type' => 'string', 'description' => 'The file\'s name, a few words.'),
            )), 'required' => array('page_id', 'node', 'svg')),
        )),
    );
}

/**
 * find_photos for a request of the Studio: the free photos alone, which
 * need no credit on the page.
 *
 * @return array
 */
function pg_design_ai_photo_find_tool()
{
    return array('type' => 'function', 'function' => array(
        'name'        => 'find_photos',
        'description' => 'Search free photos (' . pg_photo_route_source_names() . '), which a page may show without a credit. Each photo has an id, its size, author and licence. Put one on the page with place_photo.',
        'parameters'  => array('type' => 'object', 'properties' => (object) array(
            'q'    => array('type' => 'string', 'description' => 'One or two common words to search for, in English for the best results: a photo has to match every word.'),
            'page' => array('type' => 'integer', 'description' => 'The page of results. Ask the next page with the q of the answer: the words that found the photos.'),
        ), 'required' => array('q')),
    ));
}

/**
 * A tool call of this file as its operation: only the fields it takes.
 *
 * @param string $name
 * @param array  $args
 * @return array
 */
function pg_design_ai_photo_tool_op($name, $args)
{
    $op = array('op' => $name);

    $node = is_scalar($args['node'] ?? null) ? trim((string) $args['node']) : '';
    $where = is_scalar($args['where'] ?? null) ? (string) $args['where'] : '';

    if (in_array($where, array('before', 'after'), true)) {
        $op[$where] = $node;
        unset($args['node']);
    } elseif (in_array($where, array('first_inside', 'last_inside'), true)) {
        $op['parent'] = $node;
        $op['index'] = ($where === 'first_inside') ? 0 : 100000;
        unset($args['node']);
    }

    foreach (($name === 'place_photo') ? array('node', 'id', 'alt') : array('node', 'svg', 'alt', 'name') as $key) {
        if (isset($args[$key]) && is_scalar($args[$key]) && ((string) $args[$key] !== '')) {
            $op[$key] = (string) $args[$key];
        }
    }

    return $op;
}
