<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the empty picture frames of a canvas: which ones would be
 * drawn as a grey shape with the words "Your picture", as the image editor
 * counts them before a save (M.framesEmpty() in
 * assets/js/pg_image_editor_model.js), and the warning an agent's or an
 * assistant's answer carries about them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_board.php');

/**
 * Whether a layer is a frame that comes out empty on a board of $w x $h:
 * no picture in it, not hidden, some of its turned box on the board. Pure.
 *
 * @param mixed $layer decoded as arrays
 * @param float $w
 * @param float $h
 * @return bool
 */
function ws_canvas_frame_empty($layer, $w, $h)
{
    if (!is_array($layer) || (($layer['type'] ?? '') !== 'frame') || !empty($layer['hidden'])) {
        return false;
    }

    $number = function ($key) use ($layer) {
        return is_numeric($layer[$key] ?? null) ? (float) $layer[$key] : 0.0;
    };

    if (!empty($layer['src']) && ($number('pw') > 0) && ($number('ph') > 0)) {
        return false;
    }

    $turn = deg2rad($number('rot'));
    $half_w = (abs(cos($turn)) * $number('w') + abs(sin($turn)) * $number('h')) / 2;
    $half_h = (abs(sin($turn)) * $number('w') + abs(cos($turn)) * $number('h')) / 2;
    $x = $number('x') + $number('w') / 2;
    $y = $number('y') + $number('h') / 2;

    return ($x - $half_w < $w) && ($x + $half_w > 0) && ($y - $half_h < $h) && ($y + $half_h > 0);
}

/**
 * The empty frames of a canvas, scene by scene in playing order. Pure.
 *
 * @param mixed $doc decoded as arrays, or the document as an object
 * @return array[] layer (its id), name (null without one), scene (its id,
 *                 null for a canvas of one scene)
 */
function ws_canvas_empty_frames($doc)
{
    $doc = is_object($doc) ? json_decode((string) json_encode($doc), true) : $doc;

    if (!is_array($doc)) {
        return array();
    }

    $w = (float) ($doc['artboard']['width'] ?? 0);
    $h = (float) ($doc['artboard']['height'] ?? 0);
    $scenes = array(array('id' => null, 'layers' => $doc['layers'] ?? null));

    if (ws_canvas_board_scene_count($doc) >= 2) {
        $scenes = array();

        foreach (array_filter($doc['scenes'], 'is_array') as $scene) {
            $open = (($scene['id'] ?? null) === ($doc['scene'] ?? null));
            $scenes[] = array('id' => (string) ($scene['id'] ?? ''), 'layers' => $open ? ($doc['layers'] ?? null) : ($scene['layers'] ?? null));
        }
    }

    $empty = array();

    foreach ($scenes as $scene) {
        foreach (is_array($scene['layers']) ? $scene['layers'] : array() as $layer) {
            if (ws_canvas_frame_empty($layer, $w, $h)) {
                $empty[] = array(
                    'layer' => (string) ($layer['id'] ?? ''),
                    'name'  => (is_string($layer['name'] ?? null) && ($layer['name'] !== '')) ? $layer['name'] : null,
                    'scene' => $scene['id'],
                );
            }
        }
    }

    return $empty;
}

/**
 * How many empty frames an assistant's checked steps lay on a person's open
 * canvas: a layout's cells and a device; no step fills one. Pure.
 *
 * @param array[] $operations ws_talk_canvas_ops_check()'s operations
 * @return int
 */
function ws_canvas_empty_frames_laid($operations)
{
    $n = 0;

    foreach ($operations as $op) {
        $type = (($op['op'] ?? '') === 'add') ? ($op['type'] ?? '') : '';
        $n += ($type === 'layout') ? count((array) ($op['cells'] ?? array())) : (($type === 'device') ? 1 : 0);
    }

    return $n;
}

/**
 * The warnings an API answer carries about a canvas's empty frames.
 *
 * @param array[] $empty ws_canvas_empty_frames()'s answer
 * @return string[]
 */
function ws_canvas_empty_frames_warnings($empty)
{
    $n = count($empty);

    if ($n === 0) {
        return array();
    }

    return array(($n === 1)
        ? lang('One picture frame is still empty: it comes out as a grey shape with the words "Your picture".')
        : lang(array('string' => '{var:1} picture frames are still empty: they come out as grey shapes with the words "Your picture".', 'vars' => $n)));
}

/**
 * The warning an assistant's tool answer carries (empty when no frame is
 * empty): the model tells the person, who fills them or takes them out.
 * Pure.
 *
 * @param int $n how many frames are empty
 * @return array warning, or empty
 */
function ws_canvas_empty_frames_told($n)
{
    if ($n < 1) {
        return array();
    }

    return array('warning' => (($n === 1) ? 'One picture frame is empty' : $n . ' picture frames are empty')
        . ': an empty frame is saved and exported as a grey shape with the words "Your picture". Say in your answer how many still need a picture.');
}
