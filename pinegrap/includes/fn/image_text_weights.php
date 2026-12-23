<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The weights a text layer of the image editor may have, for every list the
 * server keeps of them: an agent's write, an SVG taken apart, font pairs,
 * the drawing guide, the server's own drawing. The editor's twin is
 * TEXT_WEIGHTS in assets/js/pg_image_editor_model.js, which its font link
 * asks for; tests/image_text_weights_test.php holds the two alike.
 *
 * Loaded where it is used, not by functions.php.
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
 * The upright weights. Pure.
 *
 * @return int[] ascending
 */
function pg_image_text_weights()
{
    return array(300, 400, 500, 600, 700, 800, 900);
}

/**
 * A weight snapped to the nearest of the list; one in the middle of two
 * takes the lighter, but 350 the regular one. Pure.
 *
 * @param int|float $weight
 * @return int
 */
function pg_image_text_weight_near($weight)
{
    $best = 400;

    foreach (pg_image_text_weights() as $w) {
        if (abs($w - $weight) < abs($best - $weight)) {
            $best = $w;
        }
    }

    return $best;
}
