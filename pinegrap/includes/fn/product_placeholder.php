<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product's placeholder picture: a plain tile with the product's name,
 * drawn by the server (image_draw.php) for a product that has no picture
 * yet, and kept as a file of one public folder, "Product placeholders",
 * under the top folder. The folder is made on first use. A picture in that
 * folder is a placeholder wherever it is read: no mark is stored, so moving
 * the file out of the folder makes it a picture as any other.
 *
 * Loaded where it is used (a bulk row of new products:
 * includes/workspace/bulk.php), not by functions.php.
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
 * The folder's name, by which it is found again: not translated, as the
 * panel's language may change.
 */
define('PG_PRODUCT_PLACEHOLDER_FOLDER', 'Product placeholders');

/**
 * Loads what draws the tile and measures its text.
 */
function pg_product_placeholder_load()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/share_card.php');
}

/**
 * The tile's measures and colours: light grey with dark letters, which
 * reads on a light and a dark design alike. Pure.
 *
 * @return array side, edge (the frame's width), pad (the text's margin),
 *               size, weight, lines, lineHeight, frame, tile, color
 */
function pg_product_placeholder_look()
{
    return array(
        'side' => 1200, 'edge' => 40, 'pad' => 140, 'size' => 88, 'weight' => 700, 'lines' => 5, 'lineHeight' => 1.2,
        'frame' => '#dee2e6', 'tile' => '#f1f3f5', 'color' => '#495057',
    );
}

/**
 * The words of the tile: the product's name, its SKU when the name is empty
 * or in letters the server does not draw (Arabic, Chinese, emoji), '' (a
 * tile without words) when neither can be drawn. Pure but for $drawable.
 *
 * @param string   $title    the Product Name
 * @param string   $code     the Product ID / SKU
 * @param callable $drawable a text => whether the server draws its letters
 * @return string
 */
function pg_product_placeholder_text($title, $code, $drawable)
{
    foreach (array($title, $code) as $text) {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $text));

        if (($text !== '') && call_user_func($drawable, $text)) {
            return $text;
        }
    }

    return '';
}

/**
 * The tile as a document of the image editor. The renderer centres lines
 * within the widest of them, so the text's box is as wide as that line and
 * is itself put in the middle. Pure.
 *
 * @param string[] $lines the words, cut to the tile's width; none for a
 *                        tile without words
 * @param float    $width the widest line's, in pixels
 * @return array
 */
function pg_product_placeholder_document($lines, $width = 0.0)
{
    $look = pg_product_placeholder_look();
    $inner = $look['side'] - 2 * $look['edge'];
    $layers = array(array('type' => 'rect', 'color' => $look['tile'], 'fill' => 'solid', 'stroke' => 0, 'x' => $look['edge'], 'y' => $look['edge'], 'w' => $inner, 'h' => $inner));

    if (!empty($lines)) {
        $height = round(count($lines) * $look['size'] * $look['lineHeight'], 2);
        $layers[] = array('type' => 'text', 'text' => implode("\n", $lines), 'font' => 'g:Roboto', 'weight' => $look['weight'], 'size' => $look['size'],
            'lineHeight' => $look['lineHeight'], 'align' => 'center', 'color' => $look['color'], 'x' => round(($look['side'] - $width) / 2, 2), 'y' => round(($look['side'] - $height) / 2, 2),
            'w' => round($width, 2), 'h' => $height);
    }

    return array('artboard' => array('width' => $look['side'], 'height' => $look['side'], 'background' => $look['frame']), 'layers' => $layers);
}

/**
 * Draws the tile of a product.
 *
 * @param string $title
 * @param string $code
 * @return string the PNG's bytes, '' when it could not be drawn
 */
function pg_product_placeholder_draw($title, $code)
{
    pg_product_placeholder_load();

    $look = pg_product_placeholder_look();
    $font = pg_image_draw_font_file('g:Roboto', $look['weight'], false);
    $text = pg_product_placeholder_text($title, $code, function ($text) use ($font, $look) {
        // The ellipsis is drawn where a long name is cut.
        return ($font !== '') && pg_image_draw_text_plain($text) && pg_image_draw_font_fits($font, $look['weight'], false, $text . '…');
    });
    $measure = pg_share_card_measure($look['size'], $look['weight']);
    $lines = ($text === '') ? array() : pg_share_card_wrap($text, $measure, $look['side'] - 2 * $look['pad'], $look['lines']);

    return pg_image_draw_document(pg_product_placeholder_document($lines, $lines ? max(array_map($measure, $lines)) : 0.0));
}

/**
 * The placeholders' folder, outside the Recycle Bin.
 *
 * @return int 0 when it was not made yet
 */
function pg_product_placeholder_folder_id()
{
    return pg_top_folder_named(PG_PRODUCT_PLACEHOLDER_FOLDER);
}

/**
 * The folder pg_product_placeholder_folder_id() finds, as a subquery: NULL
 * while it was not made. Pure but for the escaping.
 *
 * @return string SELECT of one value
 */
function pg_product_placeholder_folder_sql()
{
    return "SELECT MIN(tiles.folder_id) FROM folder AS tiles
        INNER JOIN folder AS top ON (top.folder_id = tiles.folder_parent) AND (top.folder_parent = '0')
        WHERE tiles.folder_name = '" . e(PG_PRODUCT_PLACEHOLDER_FOLDER) . "'";
}

/**
 * The names of the placeholder tiles as a subquery: the files of the folder
 * pg_product_placeholder_folder_id() finds, none while it was not made. It
 * names nothing of an outer query. Pure but for the escaping.
 *
 * @return string SELECT of one column, never NULL
 */
function pg_product_placeholder_names_sql()
{
    return 'SELECT files.name FROM files WHERE (files.name IS NOT NULL) AND (files.folder = (' . pg_product_placeholder_folder_sql() . '))';
}

/**
 * Those of some file names that are placeholder tiles.
 *
 * @param array $names
 * @return string[] as the files are named
 */
function pg_product_placeholder_names($names)
{
    $names = array_filter(array_map('strval', (array) $names), 'strlen');

    if (!$names) {
        return array();
    }

    return array_map('strval', (array) db_values(pg_product_placeholder_names_sql() . " AND (files.name IN ('" . implode("', '", array_map('e', $names)) . "'))"));
}

/**
 * Why a person gets no placeholder made here, '' when they do: the server
 * does not draw, or they may not add files to the folder (to the top
 * folder, where it is not made yet).
 *
 * @param array $viewer id, role
 * @return string
 */
function pg_product_placeholder_refusal($viewer)
{
    pg_product_placeholder_load();

    $cause = pg_share_card_server_cause(pg_image_draw_can());

    if ($cause !== '') {
        return ($cause === 'paused')
            ? lang('Drawing is paused on this server for a while, so no placeholder picture can be made now.')
            : lang('This server cannot draw pictures, so no placeholder picture can be made.');
    }

    $folder = pg_product_placeholder_folder_id();
    $folder = ($folder > 0) ? $folder : (int) db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");

    if (($folder <= 0) || !pg_folder_edit_access($folder, (int) $viewer['id'], (int) $viewer['role'])) {
        return lang(array('string' => 'You may not add files to the folder “{var:1}”, so the picture was not added.', 'vars' => PG_PRODUCT_PLACEHOLDER_FOLDER));
    }

    return '';
}

/**
 * Draws a product's placeholder and keeps it in the folder, which is made
 * when it is not there. The file is named after the SKU. The caller has
 * asked pg_product_placeholder_refusal().
 *
 * @param array  $viewer the person it is made for: id, role
 * @param string $title  the Product Name
 * @param string $code   the Product ID / SKU
 * @return array ok, error, id, name
 */
function pg_product_placeholder_make($viewer, $title, $code)
{
    $fail = array('ok' => false, 'error' => lang('The placeholder picture could not be made.'), 'id' => 0, 'name' => '');
    $png = pg_product_placeholder_draw($title, $code);

    if ($png === '') {
        return $fail;
    }

    $folder = pg_top_folder_named(PG_PRODUCT_PLACEHOLDER_FOLDER, (int) $viewer['id']);

    if ($folder <= 0) {
        return $fail;
    }

    pg_picture_load();

    $added = pg_image_editor_canvas_file_add($png, mb_substr(trim((string) $code), 0, 80) . '-placeholder.png', $folder, 'png', (int) $viewer['id']);

    if ($added['ok']) {
        log_activity(lang(array('string' => 'file ({var:1}) was created', 'vars' => array($added['name']))), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');
    }

    return $added;
}

/**
 * Takes a placeholder just made away again: its product was not made.
 *
 * @param array $made pg_product_placeholder_make()
 */
function pg_product_placeholder_drop($made)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_bin.php');

    pg_delete_file_record(array('id' => (int) $made['id'], 'name' => (string) $made['name']));
}
