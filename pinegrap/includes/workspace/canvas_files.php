<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what reads, draws, edits and saves a canvas on the server.
 * canvas.php alone answers what a message shows of one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_svg.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_layer_write.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_save.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_template_fill.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_draw.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_layouts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_design.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_photos.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_keys.php');
