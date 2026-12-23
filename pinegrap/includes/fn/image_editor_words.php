<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The words of a drawing in the Artifact Canvas: the action svg_words, which
 * answers an SVG as text layers and the drawings between them. Which text can
 * be a layer is decided in one place, ws_canvas_words_svg()
 * (includes/workspace/canvas_split_words.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The ids a request says the document already has. Pure.
 *
 * @param mixed $value
 * @return string[]
 */
function pg_image_editor_svg_taken($value)
{
    $taken = array();

    foreach (is_array($value) ? array_slice($value, 0, 20000) : array() as $id) {
        if (is_string($id) && ($id !== '') && (strlen($id) <= 200)) {
            $taken[] = $id;
        }
    }

    return $taken;
}

/**
 * Action svg_words: the layers of the SVG in svg, in drawing order, and the
 * texts that stay in the drawings, each with its reason. taken holds the ids
 * the document already has. Like svg_import it reads and writes nothing: the
 * markup comes from the browser and is cleaned here. A picture written inside
 * the drawing stays in it, as on an import.
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_svg_words($request, $user)
{
    $svg = (isset($request['svg']) && is_string($request['svg'])) ? $request['svg'] : '';
    $taken = pg_image_editor_svg_taken(isset($request['taken']) ? $request['taken'] : null);
    $got = null;

    if (($svg !== '') && (strlen($svg) <= pg_svg_sanitize_max_bytes())) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split_words.php');

        $got = ws_canvas_words_svg($svg, $taken);
    }

    if (!$got) {
        return pg_image_editor_refusal(lang('This SVG file cannot be imported.'));
    }

    return array(array(
        'status' => 'success',
        'w'      => $got['w'],
        'h'      => $got['h'],
        'layers' => $got['layers'],
        'texts'  => $got['report']['texts'],
        'left'   => $got['report']['texts_left'],
    ), 200);
}
