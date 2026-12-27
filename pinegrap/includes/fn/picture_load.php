<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the one door to the files that edit a picture,
// draw one and read its words in other languages. functions.php loads this
// file and none of those: whoever names a function or a constant of theirs
// calls pg_picture_load() before that line, and never asks function_exists().
// A place many requests pass that only asks a small question requires that one
// file instead: picture_translation.php for a translated page, a mark or the
// condition that hides a language's copies, drawing_3d.php for whether 3D
// drawing is offered. The functions there that need the rest load it.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Loads the picture files, all of them: they call each other. image_editor.php
 * brings the drawing_3d_* files, the problem report and the push broker.
 */
function pg_picture_load()
{
    // Asked for each file of a list: the list is walked once.
    static $loaded = false;

    if ($loaded) {
        return;
    }

    $loaded = true;

    foreach (array(
        '/includes/fn/image_editor.php',
        '/includes/fn/image_editor_data.php',
        '/includes/fn/image_editor_design.php',
        '/includes/fn/image_editor_drop.php',
        '/includes/fn/image_editor_unkept.php',
        '/includes/fn/image_editor_words.php',
        '/includes/fn/picture_translation.php',
        '/includes/fn/picture_drawing.php',
    ) as $file) {
        require_once(PG_FUNCTIONS_DIR . $file);
    }
}
