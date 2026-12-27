<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the site's look an agent reads before it draws a canvas: the
 * site colours the image editor's colour controls start with (the action
 * site_colors, pg_image_editor_action_site_colors()), the Text panel's
 * three text styles ("Add a heading", "Add a subheading", "Add body text",
 * the model's M.textPreset()) and its font pairs (assets/canvas/font-pairs.json,
 * checked as M.fontPairs() checks it). An add of type text takes a style
 * as preset.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split_parts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_text_weights.php');

/**
 * The Text panel's styles as M.textPreset() holds them (TEXT_PRESETS): the
 * size as a share of the board's shorter side, the weight, the line
 * height. Pure.
 *
 * @return array[] preset, size_share, weight, lineHeight
 */
function ws_canvas_styles_text()
{
    return array(
        array('preset' => 'heading', 'size_share' => 0.1, 'weight' => 700, 'lineHeight' => 1.1),
        array('preset' => 'subheading', 'size_share' => 0.06, 'weight' => 600, 'lineHeight' => 1.2),
        array('preset' => 'body', 'size_share' => 0.035, 'weight' => 400, 'lineHeight' => 1.4),
    );
}

/**
 * A size from a share of the board's shorter side, never under 12 pixels
 * (presetSize()). Pure.
 *
 * @param float $share
 * @param int   $bw
 * @param int   $bh
 * @return int
 */
function ws_canvas_styles_size($share, $bw, $bh)
{
    return (int) max(12, round(min((int) $bw, (int) $bh) * (float) $share));
}

/**
 * The look of a text style on a board, plain and centred as presetBase()
 * makes it; null for a style the panel lacks. Pure.
 *
 * @param mixed $kind
 * @param int   $bw
 * @param int   $bh
 * @return array|null
 */
function ws_canvas_styles_preset($kind, $bw, $bh)
{
    foreach (ws_canvas_styles_text() as $style) {
        if ($style['preset'] === $kind) {
            return array('size' => ws_canvas_styles_size($style['size_share'], $bw, $bh), 'weight' => $style['weight'], 'lineHeight' => $style['lineHeight'],
                'align' => 'center', 'italic' => false, 'spacing' => 0, 'bg' => '', 'outline' => null, 'shadow' => null);
        }
    }

    return null;
}

/**
 * The font pairs of a decoded file, checked as M.fontPairs() checks them:
 * an id [a-z0-9-] once, a heading and a line each with a family the
 * catalogue has, a weight of the editor's (else 400) and a words key; at
 * most twelve. Each part carries its font as a canvas text takes it
 * (g:<family>) and its size share and line height (FONT_PAIR_PARTS). Pure.
 *
 * @param mixed $data
 * @param array $known lower-case family => family (ws_canvas_split_google_fonts())
 * @return array[] id, head, line
 */
function ws_canvas_styles_font_pairs($data, $known)
{
    $parts = array('head' => array(0.09, 1.1), 'line' => array(0.04, 1.3));
    $out = array();
    $seen = array();

    $part = function ($p, $key) use ($known, $parts) {
        $family = (is_array($p) && is_string($p['family'] ?? null)) ? mb_substr(trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9 _\-.]/', '', $p['family']))), 0, 60) : '';

        if (($family === '') || ($family !== $p['family']) || !isset($known[strtolower($family)]) || !is_string($p['text'] ?? null) || !preg_match('/^fontPair[A-Za-z0-9]+$/', $p['text'])) {
            return null;
        }

        $weight = in_array($p['weight'] ?? null, pg_image_text_weights(), true) ? $p['weight'] : 400;

        return array('font' => 'g:' . $family, 'weight' => $weight, 'size_share' => $parts[$key][0], 'lineHeight' => $parts[$key][1], 'text' => $p['text']);
    };

    foreach ((is_array($data) && isset($data['pairs']) && is_array($data['pairs'])) ? $data['pairs'] : array() as $pair) {
        $id = (is_array($pair) && is_string($pair['id'] ?? null)) ? $pair['id'] : '';

        if (!preg_match('/^[a-z0-9-]{1,40}$/', $id) || isset($seen[$id]) || (count($out) >= 12)) {
            continue;
        }

        $head = $part($pair['head'] ?? null, 'head');
        $line = $part($pair['line'] ?? null, 'line');

        if ($head && $line) {
            $seen[$id] = true;
            $out[] = array('id' => $id, 'head' => $head, 'line' => $line);
        }
    }

    return $out;
}

/**
 * Everything GET /workspace/canvas/styles answers: the site colours, the
 * text styles and the font pairs, each part's words in the site's language
 * (the Text panel's own sample words).
 *
 * @return array colors, text_styles, font_pairs
 */
function ws_canvas_styles_read()
{
    pg_picture_load();

    $colors = pg_image_editor_action_site_colors(array(), array());
    $words = pg_image_editor_strings_textstyles();
    $labels = array('heading' => $words['textAddHeading'], 'subheading' => $words['textAddSubheading'], 'body' => $words['textAddBody']);
    $styles = array();
    $pairs = array();

    foreach (ws_canvas_styles_text() as $style) {
        $styles[] = $style + array('label' => $labels[$style['preset']]);
    }

    foreach (ws_canvas_styles_font_pairs(json_decode((string) @file_get_contents(PG_FUNCTIONS_DIR . '/assets/canvas/font-pairs.json'), true), ws_canvas_split_google_fonts()) as $pair) {
        foreach (array('head', 'line') as $key) {
            $pair[$key]['text'] = (string) ($words[$pair[$key]['text']] ?? '');
        }

        $pairs[] = $pair;
    }

    return array(
        'colors'      => (array) ($colors[0]['colors'] ?? array()),
        'text_styles' => $styles,
        'font_pairs'  => $pairs,
    );
}
