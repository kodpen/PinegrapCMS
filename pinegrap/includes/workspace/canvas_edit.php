<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - an agent's edits to a canvas, in place: operations on the
 * newest version's document (add an SVG as a layer, replace an svg layer's
 * markup, remove a layer, change a text layer's words or a layer's box, or
 * draw the whole canvas anew). Each edit is a new version (source agent),
 * its picture pending again until a member's browser draws it. The person
 * whose canvas an agent edited is told.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_svg.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_layer_write.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_board.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_groups.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_chart.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_data_write.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_keys.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_look_fields.php');

/**
 * The operations an edit takes.
 *
 * @return string[]
 */
function ws_canvas_edit_ops()
{
    return array('add', 'replace', 'remove', 'text', 'box', 'svg', 'style', 'order', 'name', 'lock', 'size', 'background', 'scene', 'chart', 'data', 'group', 'ungroup', 'key', 'key_move', 'key_remove', 'attach', 'detach', 'follow', 'detach_sound');
}

/**
 * The most operations one edit carries.
 *
 * @return int
 */
function ws_canvas_edit_max_ops()
{
    return 20;
}

/**
 * Every id a document's svg layers and definitions hold, which a new layer
 * must not take again (takenIds() of pg_image_editor_svg.js). Pure.
 *
 * @param array  $doc        decoded as arrays
 * @param string $except_id  a layer left out (the one being replaced)
 * @return string[]
 */
function ws_canvas_taken_ids($doc, $except_id = '')
{
    $text = (string) ($doc['svgDefs'] ?? '');

    foreach ((array) ($doc['layers'] ?? array()) as $layer) {
        if (is_array($layer) && (($layer['type'] ?? '') === 'svg') && ((string) ($layer['id'] ?? '') !== $except_id)) {
            $text .= (string) ($layer['markup'] ?? '');
        }
    }

    preg_match_all('/\sid="([^"]*)"/', $text, $m);
    $ids = $m[1];

    if (!empty($doc['svgRootId']) && is_string($doc['svgRootId'])) {
        $ids[] = $doc['svgRootId'];
    }

    return $ids;
}

/**
 * A layer id not yet in the document (M.newId()). Pure.
 *
 * @param array $doc decoded as arrays
 * @return string
 */
function ws_canvas_new_layer_id($doc)
{
    $taken = array();

    foreach ((array) ($doc['layers'] ?? array()) as $layer) {
        if (is_array($layer) && isset($layer['id'])) {
            $taken[(string) $layer['id']] = true;
        }
    }

    $n = count((array) ($doc['layers'] ?? array()));

    while (isset($taken['l' . $n])) {
        $n++;
    }

    return 'l' . $n;
}

/**
 * The index of a layer in the document by its id, else by its name when
 * one layer alone has it; -1 when none. Pure.
 *
 * @param array $doc
 * @param mixed $id
 * @return int
 */
function ws_canvas_layer_index($doc, $id)
{
    if (!is_string($id) || ($id === '')) {
        return -1;
    }

    $named = array();

    foreach ((array) ($doc['layers'] ?? array()) as $i => $layer) {
        if (is_array($layer) && ((string) ($layer['id'] ?? '') === $id)) {
            return (int) $i;
        }

        if (is_array($layer) && isset($layer['name']) && ((string) $layer['name'] === $id)) {
            $named[] = (int) $i;
        }
    }

    // A name two layers share names neither.
    return (count($named) === 1) ? $named[0] : -1;
}

/**
 * A box an operation gives (x, y, w, h, rot; each optional), checked onto a
 * layer: numbers, a width and height above 0, nothing beyond 100000. Pure.
 *
 * @param array $layer
 * @param array $op
 * @return array|null the layer with its new box, null when a value is refused
 */
function ws_canvas_box_apply($layer, $op)
{
    foreach (array('x', 'y', 'w', 'h', 'rot') as $key) {
        if (!array_key_exists($key, $op)) {
            continue;
        }

        $value = $op[$key];

        if (!is_int($value) && !is_float($value)) {
            return null;
        }

        if ((abs($value) > 100000) || ((($key === 'w') || ($key === 'h')) && ($value <= 0))) {
            return null;
        }

        $layer[$key] = $value + 0;
    }

    return $layer;
}

/**
 * The box operation of a new picture layer with one side only completed
 * from the picture's own ratio (the layer's default box), rounded to a
 * whole pixel as the open canvas does; a derived side past the 100000 limit
 * takes the limit and the given side shrinks with it; with both sides, neither, or a side
 * that is no number above 0, the operation is returned as given and
 * ws_canvas_box_apply() checks it. Pure.
 *
 * @param array $layer the new layer with its default box
 * @param array $op
 * @return array the operation
 */
function ws_canvas_box_keep_ratio($layer, $op)
{
    if ((($layer['type'] ?? '') !== 'image') || (array_key_exists('w', $op) === array_key_exists('h', $op))) {
        return $op;
    }

    $lw = (float) ($layer['w'] ?? 0);
    $lh = (float) ($layer['h'] ?? 0);
    $given = array_key_exists('w', $op) ? 'w' : 'h';
    $value = $op[$given];

    if (($lw <= 0) || ($lh <= 0) || (!is_int($value) && !is_float($value)) || ($value <= 0) || ($value > 100000)) {
        return $op;
    }

    $other = ($given === 'w') ? $value * $lh / $lw : $value * $lw / $lh;

    // A derived side past the limit would be cut to it and lose the ratio:
    // that side takes the limit and the given side shrinks with it.
    if (round($other) > 100000) {
        $op[$given] = (int) max(1, round($value * 100000 / $other));
        $other = 100000;
    }

    $op[($given === 'w') ? 'h' : 'w'] = (int) max(1, round($other));

    return $op;
}

/**
 * The box a new svg layer takes when the operation gives none: its own size,
 * made smaller to fit the artboard, centred. Pure.
 *
 * @param int   $w the SVG's size
 * @param int   $h
 * @param array $board width, height
 * @return array x, y, w, h
 */
function ws_canvas_fit_box($w, $h, $board)
{
    $bw = max(1, (int) ($board['width'] ?? 1));
    $bh = max(1, (int) ($board['height'] ?? 1));
    $k = min(1, $bw / max(1, $w), $bh / max(1, $h));
    $number = function ($n) {
        $n = round($n, 2);

        return ($n == floor($n)) ? (int) $n : $n;
    };
    $fw = $number($w * $k);
    $fh = $number($h * $k);

    return array('x' => $number(($bw - $fw) / 2), 'y' => $number(($bh - $fh) / 2), 'w' => $fw, 'h' => $fh);
}

/**
 * The box a drawing of w x h takes when it draws one scene of a canvas of
 * several anew: as large as the board holds it, larger or smaller, and
 * centred. Pure.
 *
 * @param int|float $w the drawing's size
 * @param int|float $h
 * @param array     $board width, height
 * @return array x, y, w, h
 */
function ws_canvas_edit_scene_box($w, $h, $board)
{
    $bw = max(1, (int) ($board['width'] ?? 1));
    $bh = max(1, (int) ($board['height'] ?? 1));
    $k = min($bw / max(1, $w), $bh / max(1, $h));
    $number = function ($n) {
        $n = round($n, 2);

        return ($n == floor($n)) ? (int) $n : $n;
    };
    $fw = $number($w * $k);
    $fh = $number($h * $k);

    return array('x' => $number(($bw - $fw) / 2), 'y' => $number(($bh - $fh) / 2), 'w' => $fw, 'h' => $fh);
}

/**
 * The open scene of a canvas of several scenes drawn anew from an SVG: its
 * layers become the drawing's, fitted to the board and centred
 * (ws_canvas_edit_scene_box()), its background the one given; the board,
 * the other scenes and which one is open are kept. The drawing's ids keep
 * clear of those every scene uses. Pure but for parsing.
 *
 * @param array         $doc        decoded as arrays, with doc.scenes
 * @param string        $svg        checked by ws_canvas_from_svg() already
 * @param string        $background #rrggbb or transparent
 * @param bool|string   $split      a layer per top-level element; words for the
 *                                  texts and pictures alone
 * @param callable|null $resolve    ws_canvas_split_file()
 * @return array|string the document, or the refusal (empty)
 */
function ws_canvas_edit_scene_redraw($doc, $svg, $background, $split, $resolve = null)
{
    $doc['layers'] = array();
    $doc['artboard']['background'] = $background;
    $board = (array) $doc['artboard'];

    $every = $doc;

    foreach ((array) ($doc['scenes'] ?? array()) as $scene) {
        if (isset($scene['layers']) && is_array($scene['layers'])) {
            $every['layers'] = array_merge($every['layers'], array_values($scene['layers']));
        }
    }

    $taken = ws_canvas_taken_ids($every);

    if ($split) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split_words.php');
        $parts = ($split === 'words') ? ws_canvas_words_svg($svg, $taken, $resolve) : ws_canvas_split_svg($svg, $taken, $resolve);

        if ($parts === null) {
            return 'empty';
        }

        return ws_canvas_split_into($doc, $parts, ws_canvas_edit_scene_box($parts['w'], $parts['h'], $board) + array('rot' => 0));
    }

    $clean = pg_svg_sanitize($svg);
    $made = ($clean === '') ? null : ws_canvas_svg_layer($clean, $taken);

    if ($made === null) {
        return 'empty';
    }

    $doc['layers'][] = array_merge(array('id' => ws_canvas_new_layer_id($doc)), $made['layer'], ws_canvas_edit_scene_box($made['w'], $made['h'], $board));

    return $doc;
}

/**
 * The layers word of an add or svg operation; null when it is none of
 * split, words and one. Pure.
 *
 * @param array $op
 * @return string|null
 */
function ws_canvas_edit_split_mode($op)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split.php');

    return ws_canvas_split_mode($op['layers'] ?? null);
}

/**
 * Applies an agent's operations to a canvas document, in order; all or
 * none. Pure but for the sanitizer.
 *
 *   add      svg; x, y, w, h, rot optional: a new imported svg layer on top
 *   replace  layer, svg: an svg layer's markup, its box kept
 *   remove   layer
 *   text     layer, text; color #rrggbb optional: a text layer's words
 *   box      layer; x, y, w, h, rot: move, resize or turn a layer
 *   svg      svg; background optional: the whole canvas anew, or on a
 *            canvas of two scenes or more the open scene alone, fitted
 *            to its board and centred
 *
 *   style    layer; a text's, shape's or icon's look, any layer's opacity
 *   order    layer, to (front, back, above, below), target
 *   name     layer, name
 *   lock     layer, locked (true or false; also on a locked layer)
 *
 *   size       preset, or width and height: the board, around its middle
 *   background background: the open scene's, #rrggbb or transparent
 *   scene      action add, choose, remove, transition or duration
 *              (canvas_board.php); the layer operations work on the open
 *              scene
 *
 * add takes type: svg (the default), text, picture, shape or icon
 * (canvas_layer_write.php), and name, lock, the style and the looks of its
 * type for any single layer. A field it does not know is refused by name.
 * add and svg take layers: split for a layer per top-level element
 * (canvas_split.php), words for its texts and pictures apart from the art
 * (canvas_split_words.php), one (the default) for one imported layer.
 * A locked layer is not changed. The result is marked picture: pending.
 *
 * @param array $doc        the newest version's document, decoded as arrays
 * @param mixed $operations list of operation objects, decoded as arrays
 * @param callable|null $resolve with layers split: a picture's href => the
 *                               file it names (ws_canvas_split_file())
 * @param callable|null $file    a picture add's file or file_id => the file
 *                               (ws_canvas_write_file_resolver())
 * @param string        $tone    the channel's colour (#rrggbb, '' for none),
 *                               which a one-series chart takes
 * @param callable|null $tables  a data layer's table id => its column ids,
 *                               or null when it may not be read
 *                               (ws_canvas_data_table_resolver()); none
 *                               refuses every data layer
 * @param array|null    $drawings the answer's 3D drafts
 *                               (ws_canvas_design3d_known()); without them
 *                               redraw, type drawing3d and on are unknown
 * @return array error ('' or the refusal), index (of the refused operation, -1), doc (array);
 *               words (ws_canvas_words_report()) when an operation took layers words
 */
function ws_canvas_edit_apply($doc, $operations, $resolve = null, $file = null, $tone = '', $tables = null, $drawings = null)
{
    $fail = function ($error, $index = -1) {
        return array('error' => $error, 'index' => $index, 'doc' => null);
    };

    if (!is_array($operations) || ($operations === array()) || (array_values($operations) !== $operations)) {
        return $fail('operations');
    }

    if (count($operations) > ws_canvas_edit_max_ops()) {
        return $fail('too_many');
    }

    $before = null;
    $words = null;

    foreach ($operations as $i => $op) {
        // Each operation is a change of its own, as in the editor: after it
        // a layer attached to a moved target goes with it (Attach to).
        if ($before !== null) {
            $doc = ws_canvas_attach_keep($before, $doc);

            // A carry or a follow on geometry near the float limit gives
            // INF or NAN, which no JSON holds: the operation is refused.
            if (!ws_canvas_edit_finite($doc)) {
                return $fail('finite', $i - 1);
            }
        }

        $before = $doc;
        $on = null;

        // A 3D drawing, and what stands on its things (canvas_ai_design3d.php).
        if ($drawings !== null) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_design3d.php');
            $step = ws_canvas_design3d_step($doc, $op, array_slice($operations, 0, $i), $drawings);

            if (!is_array($step)) {
                return $fail($step, $i);
            }

            if (isset($step['doc'])) {
                $doc = $step['doc'];
                continue;
            }

            $op = $step['op'];
            $on = $step['on'];
        }

        $kind = is_array($op) ? (string) ($op['op'] ?? '') : '';

        if (!in_array($kind, ws_canvas_edit_ops(), true)) {
            return $fail('op', $i);
        }

        $mode = in_array($kind, array('svg', 'add'), true) ? ws_canvas_edit_split_mode($op) : 'one';

        if ($mode === null) {
            return $fail('layers', $i);
        }

        // A chart is drawn by the guide and laid in as the whole canvas anew,
        // its layers split; an svg likewise. On a canvas of two scenes or
        // more only the open scene is drawn anew, on the board it has.
        if (in_array($kind, array('chart', 'svg'), true)) {
            if ($kind === 'chart') {
                $checked = ws_canvas_chart_check($op);

                if ($checked['error'] !== '') {
                    return $fail($checked['error'], $i);
                }

                $drawn = ws_canvas_chart_svg($checked['chart'], $tone);
                $svg = $drawn['svg'];
                $split = true;
                $made = ws_canvas_from_svg($svg, $drawn['background'], true, $resolve);
            } else {
                $current = (string) ($doc['artboard']['background'] ?? '#ffffff');
                $svg = $op['svg'] ?? '';
                $split = ($mode === 'words') ? 'words' : ($mode === 'split');
                $made = ws_canvas_from_svg($svg, array_key_exists('background', $op) ? $op['background'] : $current, $split, $resolve);
            }

            if ($made['error'] !== '') {
                return $fail($made['error'], $i);
            }

            if (isset($made['words'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split_words.php');
                $words = ws_canvas_words_join($words, $made['words']);
            }

            $made = json_decode(json_encode($made['doc']), true);

            if (ws_canvas_board_scene_count($doc) < 2) {
                $doc = $made;
                continue;
            }

            $redrawn = ws_canvas_edit_scene_redraw($doc, $svg, $made['artboard']['background'], $split, $resolve);

            if (!is_array($redrawn)) {
                return $fail($redrawn, $i);
            }

            $doc = $redrawn;
            continue;
        }

        if (in_array($kind, array('size', 'background', 'scene'), true)) {
            $changed = ($kind === 'size') ? ws_canvas_board_size($doc, $op) : (($kind === 'background') ? ws_canvas_board_background($doc, $op) : ws_canvas_board_scene($doc, $op));

            if (!is_array($changed)) {
                return $fail($changed, $i);
            }

            $doc = $changed;
            continue;
        }

        if (in_array($kind, array('group', 'ungroup'), true)) {
            $changed = ws_canvas_group_op($doc, $op);

            if (!is_array($changed)) {
                return $fail($changed, $i);
            }

            $doc = $changed;
            continue;
        }

        if (in_array($kind, ws_canvas_motion_ops(), true)) {
            $changed = ws_canvas_motion_op($doc, $op);

            if (!is_array($changed)) {
                return $fail($changed, $i);
            }

            $doc = $changed;
            continue;
        }

        if (($kind === 'add') && array_key_exists('type', $op) && ($op['type'] !== 'svg')) {
            if (!in_array($op['type'], array_merge(ws_canvas_write_types(), array('data')), true)) {
                return $fail('type', $i);
            }

            $unknown = ws_canvas_write_add_unknown($op);

            if ($unknown !== '') {
                return $fail('field:' . $unknown, $i);
            }

            $catalog = ws_canvas_split_google_fonts() + ws_canvas_split_site_fonts();
            $layer = ($op['type'] === 'data') ? ws_canvas_data_write_layer($doc, $op, $tables) : ws_canvas_write_layer($doc, $op, $file, $catalog);

            if (is_array($layer)) {
                $layer = ws_canvas_write_add_look($layer, $op, $catalog);
            }

            if (!is_array($layer)) {
                return $fail($layer, $i);
            }

            $layer = ws_canvas_box_apply($layer, ($layer['type'] === 'line') ? array_intersect_key($op, array('rot' => 0)) : ws_canvas_box_keep_ratio($layer, $op));

            if ($layer === null) {
                return $fail('box', $i);
            }

            $made = ws_canvas_edit_named(array('id' => ws_canvas_new_layer_id($doc)) + $layer, $doc, $op);

            if (!is_array($made)) {
                return $fail($made, $i);
            }

            $doc['layers'][] = $made;

            if ($on !== null) {
                $doc = ws_canvas_design3d_lay($doc, $on, $op, $drawings['layout']);

                if (!is_array($doc)) {
                    return $fail($doc, $i);
                }
            }

            continue;
        }

        if ($kind === 'add') {
            $unknown = ws_canvas_write_add_unknown($op, $mode);

            if ($unknown !== '') {
                return $fail('field:' . $unknown, $i);
            }

            $svg = $op['svg'] ?? '';

            if (!is_string($svg) || (strlen($svg) > ws_canvas_svg_max_bytes())) {
                return $fail(is_string($svg) ? 'too_large' : 'empty', $i);
            }

            if ($mode !== 'one') {
                // The layers go where the one imported layer would have
                // gone, as Break apart leaves them.
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split_words.php');
                $parts = ($mode === 'words') ? ws_canvas_words_svg($svg, ws_canvas_taken_ids($doc), $resolve) : ws_canvas_split_svg($svg, ws_canvas_taken_ids($doc), $resolve);

                if ($parts === null) {
                    return $fail('empty', $i);
                }

                $frame = ws_canvas_box_apply(ws_canvas_fit_box($parts['w'], $parts['h'], (array) ($doc['artboard'] ?? array())) + array('rot' => 0), $op);

                if ($frame === null) {
                    return $fail('box', $i);
                }

                $doc = ws_canvas_split_into($doc, $parts, $frame);
                $words = ws_canvas_words_join($words, $parts['report'] ?? null);
                continue;
            }

            $clean = pg_svg_sanitize($svg);

            $made = ($clean === '') ? null : ws_canvas_svg_layer($clean, ws_canvas_taken_ids($doc));

            if ($made === null) {
                return $fail('empty', $i);
            }

            $layer = array_merge(array('id' => ws_canvas_new_layer_id($doc)), $made['layer'], ws_canvas_fit_box($made['w'], $made['h'], (array) ($doc['artboard'] ?? array())));
            $layer = ws_canvas_box_apply($layer, $op);

            if ($layer === null) {
                return $fail('box', $i);
            }

            $layer = ws_canvas_write_add_look($layer, $op, ws_canvas_split_google_fonts() + ws_canvas_split_site_fonts());

            if (is_array($layer)) {
                $layer = ws_canvas_edit_named($layer, $doc, $op);
            }

            if (!is_array($layer)) {
                return $fail($layer, $i);
            }

            $doc['layers'][] = $layer;
            continue;
        }

        $at = ws_canvas_layer_index($doc, $op['layer'] ?? null);

        if ($at < 0) {
            return $fail('layer', $i);
        }

        $layer = $doc['layers'][$at];

        // Naming and unlocking a locked layer draw nothing.
        if (!empty($layer['locked']) && !in_array($kind, array('lock', 'name'), true)) {
            return $fail('locked', $i);
        }

        if ($kind === 'lock') {
            if (!isset($op['locked']) || !is_bool($op['locked'])) {
                return $fail('lock', $i);
            }

            if ($op['locked']) {
                $doc['layers'][$at]['locked'] = true;
            } else {
                unset($doc['layers'][$at]['locked']);
            }

            continue;
        }

        if ($kind === 'name') {
            $named = ws_canvas_edit_named($layer, $doc, $op);

            if (!is_array($named) || !array_key_exists('name', $op)) {
                return $fail(is_array($named) ? 'name' : $named, $i);
            }

            $doc['layers'][$at] = $named;
            continue;
        }

        if ($kind === 'order') {
            $ordered = ws_canvas_write_order($doc, $at, $op);

            if (!is_array($ordered)) {
                return $fail($ordered, $i);
            }

            // A group's members stay next to each other, as the editor
            // keeps them (M.groupTidy()).
            $ordered['layers'] = ws_canvas_group_tidy($ordered['layers']);
            $doc = $ordered;
            continue;
        }

        if ($kind === 'style') {
            // The modern looks (canvas_look_fields.php) beside the plain style.
            $looks = ws_canvas_look_fields($op, (string) ($layer['type'] ?? ''));

            if (!$looks['ok']) {
                return $fail('look', $i);
            }

            $fields = ws_canvas_write_style_fields($layer, $op, ws_canvas_split_google_fonts() + ws_canvas_split_site_fonts());

            if (!is_array($fields) || (($fields === array()) && ($looks['looks'] === array()))) {
                return $fail(is_array($fields) ? 'style' : $fields, $i);
            }

            $styled = ws_canvas_edit_text_refit(ws_canvas_look_patch(array_merge($layer, $fields), $looks['looks']));
            $doc['layers'][$at] = array_key_exists('stroke', $fields) ? ws_canvas_write_line_refit($styled) : $styled;
            continue;
        }

        if ($kind === 'remove') {
            array_splice($doc['layers'], $at, 1);
            // A group left with one layer ends, as after a delete in the editor.
            $doc['layers'] = ws_canvas_group_tidy($doc['layers']);
            continue;
        }

        if ($kind === 'data') {
            $changed = ws_canvas_data_write_change($layer, $op, $tables);

            if (!is_array($changed)) {
                return $fail($changed, $i);
            }

            $doc['layers'][$at] = $changed;
            continue;
        }

        if ($kind === 'box') {
            $layer = ws_canvas_box_apply($layer, $op);

            if ($layer === null) {
                return $fail('box', $i);
            }
        } elseif ($kind === 'text') {
            $text = $op['text'] ?? null;
            $color = $op['color'] ?? null;

            if ((($layer['type'] ?? '') !== 'text') || !is_string($text) || (mb_strlen($text) > 2000)) {
                return $fail('text', $i);
            }

            if (($color !== null) && (!is_string($color) || !preg_match('/^#[0-9a-fA-F]{6}$/', $color))) {
                return $fail('color', $i);
            }

            $layer['text'] = $text;

            if ($color !== null) {
                $layer['color'] = strtolower($color);
            }

            // New words take a new box, the aligned side kept, as the editor
            // and the server's picture lay them out.
            $layer = ws_canvas_edit_text_refit($layer);
        } else {
            // replace: an svg layer's drawing, where it was.
            $svg = $op['svg'] ?? '';

            if (($layer['type'] ?? '') !== 'svg') {
                return $fail('not_svg', $i);
            }

            if (!is_string($svg) || (strlen($svg) > ws_canvas_svg_max_bytes())) {
                return $fail(is_string($svg) ? 'too_large' : 'empty', $i);
            }

            $clean = pg_svg_sanitize($svg);
            $made = ($clean === '') ? null : ws_canvas_svg_layer($clean, ws_canvas_taken_ids($doc, (string) $layer['id']));

            if ($made === null) {
                return $fail('empty', $i);
            }

            $layer['markup'] = $made['layer']['markup'];
            $layer['vb'] = $made['layer']['vb'];
            $layer['kind'] = 'g';
            $layer['imported'] = true;
        }

        $doc['layers'][$at] = $layer;
    }

    $doc = ws_canvas_attach_keep($before, $doc);

    if (!ws_canvas_edit_finite($doc)) {
        return $fail('finite', count($operations) - 1);
    }

    $doc['picture'] = 'pending';

    return array('error' => '', 'index' => -1, 'doc' => $doc) + ($words ? array('words' => $words) : array());
}

/**
 * A layer with the name and lock an add or a name operation gives: a name
 * no other layer has as its name or id. Pure.
 *
 * @param array $layer
 * @param array $doc
 * @param array $op
 * @return array|string the layer, or the refusal (name, lock)
 */
function ws_canvas_edit_named($layer, $doc, $op)
{
    if (array_key_exists('name', $op)) {
        $name = ws_canvas_write_name($op['name']);

        if (($name === null) || !ws_canvas_write_name_free($doc, $name, (string) ($layer['id'] ?? ''))) {
            return 'name';
        }

        $layer['name'] = $name;
    }

    if (($op['op'] ?? '') === 'add' && array_key_exists('lock', $op)) {
        if (!is_bool($op['lock'])) {
            return 'lock';
        }

        if ($op['lock']) {
            $layer['locked'] = true;
        }
    }

    return $layer;
}

/**
 * A text layer's box after its style changed, by the estimated layout,
 * the side it is aligned to kept where it was (M.textFit()); any other
 * layer as it is. Pure.
 *
 * @param array $layer
 * @return array
 */
function ws_canvas_edit_text_refit($layer)
{
    if (($layer['type'] ?? '') !== 'text') {
        return $layer;
    }

    $fields = array_merge(array('text' => '', 'size' => 16, 'lineHeight' => 1.25, 'spacing' => 0, 'bg' => '', 'pad' => 0.3), $layer);
    $box = ws_canvas_write_text_box($fields);
    $w0 = (float) ($layer['w'] ?? 0);
    $x = (float) ($layer['x'] ?? 0);

    if ($w0 && (($layer['align'] ?? '') === 'center')) {
        $x += ($w0 - $box['w']) / 2;
    } elseif ($w0 && (($layer['align'] ?? '') === 'right')) {
        $x += $w0 - $box['w'];
    }

    $layer['x'] = ws_canvas_split_round(floor($x * 100 + 0.5) / 100);

    return array_merge($layer, $box);
}

/**
 * Whether every number in a value is finite (no INF or NAN, which
 * json_encode() refuses). Pure.
 *
 * @param mixed $value
 * @return bool
 */
function ws_canvas_edit_finite($value)
{
    if (is_float($value)) {
        return is_finite($value);
    }

    if (!is_array($value)) {
        return true;
    }

    foreach ($value as $v) {
        if (!ws_canvas_edit_finite($v)) {
            return false;
        }
    }

    return true;
}

/**
 * An edited document (decoded as arrays) as the object a canvas version
 * keeps, or null when it cannot be written as JSON. Pure.
 *
 * @param array $edited
 * @return object|null
 */
function ws_canvas_edit_doc_object($edited)
{
    $json = json_encode($edited);
    $doc = ($json === false) ? null : json_decode($json);

    return is_object($doc) ? $doc : null;
}

/**
 * The words of a refusal of ws_canvas_edit_apply().
 *
 * @param string $error
 * @return string
 */
function ws_canvas_edit_error_text($error)
{
    // The field's name is the caller's own word: a few letters of it do.
    if (strncmp($error, 'field:', 6) === 0) {
        return lang(array('string' => 'This add does not take the field {var:1}.', 'vars' => mb_substr(substr($error, 6), 0, 60)));
    }

    // Said in full already (canvas_ai_design3d.php).
    if (strncmp($error, 'say:', 4) === 0) {
        return substr($error, 4);
    }

    switch ($error) {
        case 'operations':
            return lang('Send the changes as a list of operations.');
        case 'too_many':
            return lang(array('string' => 'At most {var:1} operations at once.', 'vars' => ws_canvas_edit_max_ops()));
        case 'op':
            return lang('Operations are add, replace, remove, text, box, svg, style, order, name, lock, size, background, scene, chart, data, group, ungroup, key, key_move, key_remove, attach, detach, follow and detach_sound.');
        case 'layer':
            return lang('That layer is not on the canvas.');
        case 'locked':
            return lang('That layer is locked.');
        case 'box':
            return lang('A box is numbers: x, y, w and h, w and h above 0, rot in degrees.');
        case 'text':
            return lang('Only a text layer takes text, at most 2000 letters.');
        case 'color':
            return lang('A colour is written as #rrggbb.');
        case 'not_svg':
            return lang('Only an svg layer takes new SVG.');
        case 'type':
            return lang('A layer to add is of type svg, text, picture, shape, icon or data.');
        case 'picture':
            return lang('The picture is a file of this channel, or with files:read a public file of the site, named by file_id or its address.');
        case 'shape':
            return lang('A shape is rectangle, ellipse or line.');
        case 'line':
            return lang('A line takes x1, y1, x2 and y2.');
        case 'icon':
            return lang('There is no Bootstrap or Tabler icon of that name.');
        case 'preset':
            return lang('A text style is heading, subheading or body: see GET /workspace/canvas/styles.');
        case 'font':
            return lang('That font is not offered: see GET /workspace/canvas/fonts.');
        case 'style':
            return lang('That style does not fit this layer, or a value is out of its range.');
        case 'look':
            return lang('That look does not fit this layer, or a value is out of its range: see Looks in GET /workspace/canvas/guide.');
        case 'order':
            return lang('to is front, back, above or below; above and below take a target layer.');
        case 'name':
            return lang('A name is 1 to 80 letters that no other layer has as its name or id.');
        case 'lock':
            return lang('locked is true or false.');
        case 'size':
            return lang('A size is a preset (square, portrait, story, share or banner), or a width and a height of 16 to 8000 pixels.');
        case 'background':
            return lang('A background is #rrggbb or transparent.');
        case 'scene':
            return lang('A scene operation is add, choose, remove, transition, duration, rename or move, its scene named by its id or its name; a name is up to 80 letters no other scene has, a position counts from 1; duration is 1000 to 60000 whole ms, on a canvas of one scene too; a transition is none, fade, slide, zoom or wipe, its ms 100 to 2000; a canvas of one scene has none to choose, remove, rename, move or give a transition.');
        case 'group':
            return lang('group takes members, two layers or more of the open scene named by their id or name, not all in one group already; ungroup takes group, the id of a group of the open scene (grp in the read).');
        case 'key':
            return lang('Key operations name a layer or a group (its id from grp), t in ms from 0 to the animation\'s length (motion.duration in the read; {"op":"scene","action":"duration","duration":10000} as an edit makes it 10 seconds), and only values in range: x and y -16000 to 16000, scale 0.05 to 10, rot -3600 to 3600 degrees, opacity 0 to 1, ease linear, out, in, in-out, back or bounce; key_move also takes new_t.');
        case 'key_none':
            return lang('There is no key at that time: see keys in the read.');
        case 'key_group':
            return lang('That group is not on the open scene: give its id as grp in the read shows it.');
        case 'still':
            return lang('Redactions never move.');
        case 'fixed':
            return lang('Erased and adjusted areas move with the picture: they are not attached and follow nothing.');
        case 'attach':
            return lang('Only a layer of the open scene (by its id or name) or a group (group:<id>, the id from grp) can be a target: not the layer itself, a group it is in, or one that follows it.');
        case 'follow':
            return lang('Follow takes layer (not a video), video (a visible video layer) and points: 2 to 1800 objects of t (whole ms, rising), x and y (the video\'s own pixels).');
        case 'follow_span':
            return lang('Follow starts where the video shows (the first point\'s t) and covers at least 200 ms before the first of the video\'s, the layer\'s and the scene\'s end; no point lies past it.');
        case 'sound':
            return lang('Only a video layer with a sound track has a sound to detach.');
        case 'sound_speed':
            return lang('Detach sound needs the clip at 1x speed: off it, the sound would not match the pictures.');
        case 'sound_done':
            return lang('Detached already: this clip\'s sound is one of sounds in the read.');
        case 'sound_full':
            return lang(array('string' => 'Detach sound is refused: a canvas holds at most {var:1} sounds.', 'vars' => ws_canvas_sound_max()));
        case 'scenes':
            return lang(array('string' => 'A canvas holds at most {var:1} scenes.', 'vars' => ws_canvas_board_scene_max()));
        case 'chart_kind':
            return lang('A chart kind is bar, stacked_bar, line, area, donut, sparkline or figure_tile.');
        case 'chart_theme':
            return lang('theme is dark or light, and format en or tr.');
        case 'chart_board':
            return lang('A board is card, slide, square, portrait or story; a sparkline and a figure tile have their own.');
        case 'chart_words':
            return lang('A chart needs a title (a figure tile and a sparkline a label and a value); titles and words have to be short text.');
        case 'chart_data':
            return lang('The data does not fit the chart: labels, and series of at most five each with a value of 0 or more per label (a donut one series of at most six, a line or an area at least two labels).');
        case 'finite':
            return lang('The change would put a layer beyond the numbers a canvas can hold: give the layers a smaller place and size.');
        case 'layers':
            return ws_canvas_from_svg_error_text('layers');
        default:
            $data = ws_canvas_data_write_error_text($error);

            return ($data !== '') ? $data : ws_canvas_from_svg_error_text($error);
    }
}

/**
 * The inbox line of an agent's edit to one's canvas (notify.php).
 *
 * @param array  $row          ws_inbox row
 * @param string $channel_name
 * @param string $base         the panel's address
 * @return array title, body, url, icon
 */
function ws_canvas_inbox_describe($row, $channel_name, $base)
{
    $message = ((int) $row['message_id'] > 0) ? ws_message($row['message_id']) : null;
    $agent = '';

    pg_picture_load();

    if ($message && ((int) $message['file_id'] > 0) && pg_file_versions_ready()) {
        // Only an agent's edit is told: a later version through the person's
        // own connection is no agent's.
        foreach ((array) db_values("SELECT SUBSTRING(doc_json, LOCATE('\"by\":{', doc_json), 300) FROM file_versions
            WHERE file_id = '" . (int) $message['file_id'] . "' AND source = 'agent' ORDER BY version_no DESC") as $part) {
            if (!ws_canvas_by_person((string) $part)) {
                $agent = ws_canvas_by_handle((string) $part);
                break;
            }
        }
    }

    return array(
        'title' => ($agent !== '')
            ? lang(array('string' => '@{var:1} edited your canvas in {var:2}', 'vars' => array($agent, $channel_name)))
            : lang(array('string' => 'An agent edited your canvas in {var:1}', 'vars' => $channel_name)),
        'body'  => $message ? (string) $message['file_name'] : '',
        'url'   => $base . 'workspace.php?channel=' . (int) $row['channel_id'] . '&message=' . (int) $row['message_id'],
        'icon'  => 'bi-brush',
    );
}
