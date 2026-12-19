<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Page Design Studio - the Assistant's draw_picture: a picture for a
 * picture place of the page, made as an Artifact Canvas document.
 *
 * The tool builds a canvas of the place's size: a chosen or attached file
 * as its picture, covering the board, or a plain background, then the text
 * and shape layers the model gives, each made as an agent's canvas write
 * makes it (ws_canvas_write_layer()). The server draws it where its Imagick
 * draws every part (includes/fn/image_draw.php); otherwise the file keeps a
 * blank picture and the document is marked pending, and the person's own
 * browser draws it with the editor's renderer when the card shows it
 * (pg_design_ai_picture_take()). The PNG is a new file in the design's
 * folder, its document kept as the file's newest version (source agent),
 * so it opens in the Artifact Canvas with its layers and its texts enter
 * the site's translation as any canvas picture's do.
 *
 * Nothing on the page changes: the tool's proposal sets the place's src to
 * the file (an update operation), and "Place" on the card applies it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most text and shape layers one picture takes. */
define('PG_DESIGN_AI_PICTURE_LAYERS', 12);

/** The shortest and longest side of a picture, in pixels. */
define('PG_DESIGN_AI_PICTURE_SIDE_MIN', 16);
define('PG_DESIGN_AI_PICTURE_SIDE_MAX', 4000);

/** The size of a place that names none. */
define('PG_DESIGN_AI_PICTURE_WIDTH', 1200);
define('PG_DESIGN_AI_PICTURE_HEIGHT', 600);

/**
 * The tool, in the chat API's function format.
 *
 * @return array
 */
function pg_design_ai_picture_tool()
{
    $layer = array('type' => 'object', 'properties' => (object) array(
        'type'   => array('type' => 'string', 'enum' => array('text', 'shape')),
        'text'   => array('type' => 'string'),
        'preset' => array('type' => 'string', 'enum' => array('heading', 'subheading', 'body')),
        'shape'  => array('type' => 'string', 'enum' => array('rectangle', 'ellipse', 'line')),
        'x'      => array('type' => 'number'),
        'y'      => array('type' => 'number'),
        'w'      => array('type' => 'number'),
        'h'      => array('type' => 'number'),
        'x1'     => array('type' => 'number', 'description' => 'A line\'s start and end (x1, y1, x2, y2), in place of x, y, w and h.'),
        'y1'     => array('type' => 'number'),
        'x2'     => array('type' => 'number'),
        'y2'     => array('type' => 'number'),
        'size'   => array('type' => 'number', 'description' => 'A text\'s size in pixels.'),
        'weight' => array('type' => 'number'),
        'align'  => array('type' => 'string', 'enum' => array('left', 'center', 'right')),
        'font'   => array('type' => 'string', 'description' => 'sans, serif, display, hand, mono or a font family.'),
        'color'  => array('type' => 'string', 'description' => '#rrggbb'),
        'fill'   => array('type' => 'string', 'enum' => array('solid', 'none')),
        'opacity' => array('type' => 'number'),
    ), 'required' => array('type'));

    return array('type' => 'function', 'function' => array(
        'name'        => 'draw_picture',
        'description' => 'Draw a picture for a picture element of the page in the Artifact Canvas: a file (attached or chosen) or a background colour, with text and shapes over it. It is saved in the design\'s folder; the proposal puts it in the element.',
        'parameters'  => array('type' => 'object', 'properties' => (object) array(
            'page_id'    => array('type' => 'integer', 'description' => 'The page id.'),
            'node'       => array('type' => 'string', 'description' => 'The data-pg id of the picture element.'),
            'file'       => array('type' => 'string', 'description' => 'The picture under the layers: a file id or its address; empty for a background colour alone.'),
            'background' => array('type' => 'string', 'description' => '#rrggbb, when there is no file.'),
            'width'      => array('type' => 'integer', 'description' => 'Pixels; the element\'s own width when left out.'),
            'height'     => array('type' => 'integer'),
            'layers'     => array('type' => 'array', 'items' => $layer, 'description' => 'From back to front; x and y are the top left corner, a layer without them is centred.'),
            'alt'        => array('type' => 'string', 'description' => 'What the picture shows, for people who cannot see it.'),
            'name'       => array('type' => 'string', 'description' => 'The file\'s name.'),
        ), 'required' => array('page_id', 'node')),
    ));
}

/**
 * A side of the picture: the asked number, else the place's own (a
 * number of pixels such as 1200 or "1200px"), else the default. Pure.
 *
 * @param mixed $asked
 * @param mixed $own
 * @param int   $default
 * @return int|null null when the asked side is out of range
 */
function pg_design_ai_picture_side($asked, $own, $default)
{
    if (($asked !== null) && ($asked !== '')) {
        if (!is_numeric($asked) || ((int) $asked < PG_DESIGN_AI_PICTURE_SIDE_MIN) || ((int) $asked > PG_DESIGN_AI_PICTURE_SIDE_MAX)) {
            return null;
        }

        return (int) $asked;
    }

    if (is_scalar($own) && preg_match('/^\s*(\d{2,4})\s*(px)?\s*$/i', (string) $own, $m)) {
        $side = (int) $m[1];

        if (($side >= PG_DESIGN_AI_PICTURE_SIDE_MIN) && ($side <= PG_DESIGN_AI_PICTURE_SIDE_MAX)) {
            return $side;
        }
    }

    return (int) $default;
}

/**
 * A place's own width or height: a content image's prop, else the
 * attribute an <img> element keeps among its _attrs. Pure.
 *
 * @param array  $props the node's props
 * @param string $key   width or height
 * @return mixed null for none
 */
function pg_design_ai_picture_own($props, $key)
{
    if (isset($props[$key]) && is_scalar($props[$key]) && ((string) $props[$key] !== '')) {
        return $props[$key];
    }

    foreach ((isset($props['_attrs']) && is_array($props['_attrs'])) ? $props['_attrs'] : array() as $attr) {
        if (is_array($attr) && isset($attr['name'], $attr['value']) && (strtolower((string) $attr['name']) === $key)) {
            return $attr['value'];
        }
    }

    return null;
}

/**
 * The picture layer that covers the board with a file, centred and cut as
 * a cover picture is. Pure.
 *
 * @param array $base id, url, width, height, name
 * @param int   $bw
 * @param int   $bh
 * @return array
 */
function pg_design_ai_picture_cover($base, $bw, $bh)
{
    $fw = max(1, (int) $base['width']);
    $fh = max(1, (int) $base['height']);
    $k = max($bw / $fw, $bh / $fh);
    $round = function ($n) {
        return floor($n * 100 + 0.5) / 100;
    };
    $w = $round($fw * $k);
    $h = $round($fh * $k);

    return array('type' => 'image', 'src' => (string) $base['url'], 'fileId' => (int) $base['id'], 'fileName' => (string) $base['name'],
        'x' => $round(($bw - $w) / 2), 'y' => $round(($bh - $h) / 2), 'w' => $w, 'h' => $h, 'rot' => 0, 'opacity' => 1);
}

/**
 * Why a layer of the tool was refused, in words a model reads, from the
 * code ws_canvas_write_layer() answers. Pure.
 *
 * @param int    $index
 * @param string $code
 * @return string
 */
function pg_design_ai_picture_layer_error($index, $code)
{
    $why = array(
        'type'   => 'type is text or shape',
        'text'   => 'a text layer takes text, 1-2000 letters',
        'box'    => 'x, y, w and h are numbers, w and h above 0',
        'shape'  => 'shape is rectangle, ellipse or line',
        'line'   => 'a line takes x1, y1, x2 and y2',
        'color'  => 'a colour is #rrggbb',
        'preset' => 'preset is heading, subheading or body',
        'font'   => 'that font is not offered; use sans, serif, display, hand or mono',
    );

    return 'layers[' . (int) $index . ']: ' . (isset($why[$code]) ? $why[$code] : 'a field is not one of the layer\'s, or its value is out of range') . '. Nothing was drawn.';
}

/**
 * A rectangle's or an ellipse's own w and h, which the layer writer leaves
 * at a third of the board; a layer given no x or y is centred again on
 * them. Any other layer as it is. Pure.
 *
 * @param array $layer ws_canvas_write_layer()
 * @param array $op
 * @param int   $bw
 * @param int   $bh
 * @return array|null null when a side is no number above 0
 */
function pg_design_ai_picture_box($layer, $op, $bw, $bh)
{
    if (!in_array($layer['type'] ?? '', array('rect', 'ellipse'), true)) {
        return $layer;
    }

    foreach (array('w', 'h') as $key) {
        if (!array_key_exists($key, $op)) {
            continue;
        }

        if ((!is_int($op[$key]) && !is_float($op[$key])) || ($op[$key] <= 0) || ($op[$key] > 100000)) {
            return null;
        }

        $layer[$key] = $op[$key] + 0;
    }

    if (!array_key_exists('x', $op)) {
        $layer['x'] = floor(($bw - $layer['w']) / 2 * 100 + 0.5) / 100;
    }

    if (!array_key_exists('y', $op)) {
        $layer['y'] = floor(($bh - $layer['h']) / 2 * 100 + 0.5) / 100;
    }

    return $layer;
}

/**
 * The canvas document of a picture: the board, the file under it or the
 * background, then each layer as an agent's canvas write makes it. Pure
 * but for the layer writer's font catalogue, which is passed in.
 *
 * @param int        $bw
 * @param int        $bh
 * @param string     $background #rrggbb
 * @param array|null $base       id, url, width, height, name
 * @param mixed      $layers     the tool's layers
 * @param array      $catalog    lower case family => family (the Google
 *                               catalogue and the site's fonts)
 * @return array error ('' or why not), doc (arrays), texts (how many)
 */
function pg_design_ai_picture_doc($bw, $bh, $background, $base, $layers, $catalog)
{
    $fail = function ($error) {
        return array('error' => $error, 'doc' => null, 'texts' => 0);
    };

    if (!preg_match('/^#[0-9a-f]{6}$/i', (string) $background)) {
        return $fail('background is a colour such as #ffffff. Nothing was drawn.');
    }

    if (($layers !== null) && !is_array($layers)) {
        return $fail('layers is a list. Nothing was drawn.');
    }

    $layers = array_values((array) $layers);

    if (count($layers) > PG_DESIGN_AI_PICTURE_LAYERS) {
        return $fail('A picture takes at most ' . PG_DESIGN_AI_PICTURE_LAYERS . ' layers. Nothing was drawn.');
    }

    $doc = array(
        'v'        => 1,
        'source'   => null,
        'artboard' => array('width' => (int) $bw, 'height' => (int) $bh, 'background' => strtolower((string) $background)),
        'geometry' => array('rot' => 0, 'flipX' => false, 'flipY' => false, 'straighten' => 0, 'crop' => null, 'cropShape' => 'rect', 'output' => null),
        'adjust'   => new stdClass(),
        'filter'   => 'none',
        'frame'    => null,
        'layers'   => array(),
    );

    if ($base) {
        $doc['layers'][] = array('id' => 'l0', 'name' => 'Picture') + pg_design_ai_picture_cover($base, $bw, $bh);
    }

    $texts = 0;

    foreach ($layers as $i => $op) {
        if (!is_array($op)) {
            return $fail(pg_design_ai_picture_layer_error($i, 'type'));
        }

        $type = (string) ($op['type'] ?? '');

        if (!in_array($type, array('text', 'shape'), true)) {
            return $fail(pg_design_ai_picture_layer_error($i, 'type'));
        }

        // A text in no named font is set in Roboto, which the server has a
        // file of: a font list (sans) differs per reader and leaves the
        // drawing to a browser.
        if (($type === 'text') && !array_key_exists('font', $op) && !array_key_exists('preset', $op) && isset($catalog['roboto'])) {
            $op['font'] = 'Roboto';
        }

        $layer = ws_canvas_write_layer($doc, $op, null, $catalog);

        if (!is_array($layer)) {
            return $fail(pg_design_ai_picture_layer_error($i, (string) $layer));
        }

        $layer = pg_design_ai_picture_box($layer, $op, $bw, $bh);

        if ($layer === null) {
            return $fail(pg_design_ai_picture_layer_error($i, 'box'));
        }

        if ($type === 'text') {
            $texts++;
        }

        $doc['layers'][] = array('id' => 'l' . ($i + 1)) + $layer;
    }

    // The document is kept as the file's canvas version, which refuses some
    // documents (a data: address in a text, too long): refused here, before
    // a blank picture is saved that no browser would ever draw.
    if (pg_image_editor_canvas_doc_json(json_decode(json_encode($doc))) === '') {
        return $fail('The layers cannot be kept as a canvas picture; a text may not hold a data: address. Nothing was drawn.');
    }

    return array('error' => '', 'doc' => $doc, 'texts' => $texts);
}

/**
 * The file under the layers: a file id, or an address or name of a file
 * of the site, that the person may attach (the picker's own check). Null
 * when it is not one, or no picture.
 *
 * @param array $user
 * @param mixed $value
 * @return array|null id, url, width, height, name
 */
function pg_design_ai_picture_base($user, $value)
{
    $value = is_scalar($value) ? trim((string) $value) : '';
    $id = ctype_digit($value) ? (int) $value : 0;

    if ($id <= 0) {
        $name = rawurldecode(basename((string) parse_url($value, PHP_URL_PATH)));
        $id = ($name !== '') ? (int) db_value("SELECT id FROM files WHERE name = '" . e($name) . "' LIMIT 1") : 0;
    }

    if ($id <= 0) {
        return null;
    }

    $attached = pg_design_ai_attach_resolve($user, array(array('kind' => 'file', 'id' => $id)));
    $entry = ($attached['ok'] && $attached['attachments']) ? $attached['attachments'][0] : null;

    if (!$entry || empty($entry['picture'])) {
        return null;
    }

    $size = @getimagesize(pg_file_local_copy($id));

    if (!$size || ((int) $size[0] <= 0) || ((int) $size[1] <= 0)) {
        return null;
    }

    return array('id' => $id, 'url' => (string) $entry['url'], 'width' => (int) $size[0], 'height' => (int) $size[1], 'name' => (string) $entry['name']);
}

/**
 * A text argument of the tool, trimmed: '' when absent or not a text or a
 * number (a model may send an object). Pure.
 *
 * @param array  $args
 * @param string $key
 * @return string
 */
function pg_design_ai_picture_arg($args, $key)
{
    $value = $args[$key] ?? null;

    return (is_string($value) || is_int($value) || is_float($value)) ? trim((string) $value) : '';
}

/**
 * The operation that puts a drawn picture in its place: the page's change
 * draw_picture proposes. Pure.
 *
 * @param array  $args the tool's arguments
 * @param string $src  the picture's address
 * @return array
 */
function pg_design_ai_picture_op($args, $src)
{
    $attrs = array('src' => (string) $src);
    $alt = mb_substr(pg_design_ai_picture_arg($args, 'alt'), 0, 250);

    if ($alt !== '') {
        $attrs['alt'] = $alt;
    }

    return array('op' => 'update', 'node' => pg_design_ai_picture_arg($args, 'node'), 'attrs' => $attrs);
}

/**
 * The call checked with the proposal's earlier operations before anything
 * is drawn: a place an earlier call removed or changed past use refuses it
 * while no file has been written. The address does not change the check,
 * so a stand-in is used. Pure.
 *
 * @param array $tree    the tree the request is answered on
 * @param array $earlier the page's proposal so far
 * @param array $args    the tool's arguments
 * @return string the refusal, '' when the call may draw
 */
function pg_design_ai_picture_precheck($tree, $earlier, $args)
{
    $ops = array_values((array) $earlier);
    $ops[] = pg_design_ai_picture_op($args, (defined('PATH') ? (string) PATH : '/') . 'picture.png');
    $result = pg_design_ai_apply_ops($tree, $ops);

    return $result['ok'] ? '' : rtrim((string) $result['error']) . ' Nothing was drawn.';
}

/**
 * A drawn picture whose call was refused afterwards is taken away again:
 * its versions, its files row and its file, all written by this call.
 *
 * @param array $drawn pg_design_ai_picture_draw()'s answer
 */
function pg_design_ai_picture_forget($drawn)
{
    $file_id = (int) ($drawn['file_id'] ?? 0);
    $name = basename((string) ($drawn['name'] ?? ''));

    if (($file_id <= 0) || ($name === '')) {
        return;
    }

    pg_file_versions_delete_file($file_id);
    db_q("DELETE FROM files WHERE id = ?", array($file_id));
    @unlink(FILE_DIRECTORY_PATH . '/' . $name);
}

/**
 * Draws a picture for a place of a page and saves it in the design's
 * folder (draw_picture). The page is not changed.
 *
 * @param array $user the person who asked
 * @param array $page pg_design_ai_page()
 * @param array $tree the tree the request is answered on
 * @param array $args the tool's arguments
 * @return array error, or ok: file_id, url, name, width, height, alt,
 *               node, pending (the browser draws it)
 */
function pg_design_ai_picture_draw($user, $page, $tree, $args)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_layer_write.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_svg.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');

    $node_id = pg_design_ai_picture_arg($args, 'node');
    $nodes = array();
    _pg_dai_collect($tree, $nodes);

    if (($node_id === '') || !isset($nodes[$node_id])) {
        return array('error' => 'There is no element ' . $node_id . ' on the page. Nothing was drawn.');
    }

    $node = $nodes[$node_id];

    if (!_pg_dai_owns_attr($node, 'src')) {
        return array('error' => $node_id . ' is not a picture; give the data-pg id of an image. Nothing was drawn.');
    }

    if (!empty($node['props']['_bindings']['src'])) {
        return array('error' => 'The picture of ' . $node_id . ' comes from the data (bound). Nothing was drawn.');
    }

    $props = (array) $node['props'];
    $bw = pg_design_ai_picture_side($args['width'] ?? null, pg_design_ai_picture_own($props, 'width'), PG_DESIGN_AI_PICTURE_WIDTH);
    $bh = pg_design_ai_picture_side($args['height'] ?? null, pg_design_ai_picture_own($props, 'height'), PG_DESIGN_AI_PICTURE_HEIGHT);

    if (($bw === null) || ($bh === null)) {
        return array('error' => 'width and height are ' . PG_DESIGN_AI_PICTURE_SIDE_MIN . ' to ' . PG_DESIGN_AI_PICTURE_SIDE_MAX . ' pixels. Nothing was drawn.');
    }

    $base = null;

    if (pg_design_ai_picture_arg($args, 'file') !== '') {
        $base = pg_design_ai_picture_base($user, $args['file']);

        if (!$base) {
            return array('error' => 'file is not a picture of the site that can be used here; give the id or address of an attached or chosen picture. Nothing was drawn.');
        }
    }

    $background = pg_design_ai_picture_arg($args, 'background');
    $made = pg_design_ai_picture_doc($bw, $bh, ($background !== '') ? $background : '#ffffff', $base, $args['layers'] ?? null, ws_canvas_split_google_fonts() + ws_canvas_split_site_fonts());

    if ($made['error'] !== '') {
        return array('error' => $made['error']);
    }

    $folder = pg_design_ai_attach_folder($user, (int) $page['page_id']);

    if (!$folder['ok']) {
        return array('error' => $folder['error']);
    }

    $doc = $made['doc'];
    $png = '';

    // Drawn here where this server draws every part; the base file is the
    // one picture it reads, from its own copy.
    if (!empty(pg_image_draw_can()['shapes'])) {
        $png = pg_image_draw_document($doc, function ($src) use ($base) {
            return ($base && ((string) $src === (string) $base['url'])) ? pg_file_local_copy($base['id']) : '';
        });
    }

    $pending = ($png === '');

    if ($pending) {
        $png = ws_canvas_blank_png($bw, $bh, $doc['artboard']['background']);
        $doc['picture'] = 'pending';
    }

    $name = get_unique_name(array('name' => prepare_file_name(pg_image_editor_canvas_file_name(mb_substr(pg_design_ai_picture_arg($args, 'name'), 0, 80), 'png', lang('Picture'))), 'type' => 'file'));

    if (pg_upload_name_blocked($name) || !pg_image_editor_put(FILE_DIRECTORY_PATH . '/' . $name, $png)) {
        return array('error' => 'The picture could not be saved.');
    }

    if (!$pending) {
        pg_process_image_file(FILE_DIRECTORY_PATH . '/' . $name);
    }

    $record = pg_image_editor_record('new', $name, (int) $folder['folder'], 'png', null, $user);

    if (($record[0]['status'] ?? '') !== 'success') {
        @unlink(FILE_DIRECTORY_PATH . '/' . $name);

        return array('error' => 'The picture could not be saved.');
    }

    $file_id = (int) $record[0]['id'];

    // Kept as an agent's version: the Artifact Canvas opens it with its
    // layers, and its texts enter the site's translation.
    // A pending picture whose document was not kept is a blank no browser
    // draws: it is taken away again rather than proposed for the page.
    if (!pg_image_editor_canvas_keep($file_id, json_decode(json_encode($doc)), (int) $user['id'], 'agent', true) && $pending) {
        db_q("DELETE FROM files WHERE id = ?", array($file_id));
        @unlink(FILE_DIRECTORY_PATH . '/' . $name);

        return array('error' => 'The picture could not be saved.');
    }

    return array(
        'ok'      => true,
        'file_id' => $file_id,
        'url'     => PATH . encode_url_path($name),
        'name'    => $name,
        'width'   => $bw,
        'height'  => $bh,
        'texts'   => $made['texts'],
        'folder'  => $folder['name'],
        'alt'     => mb_substr(pg_design_ai_picture_arg($args, 'alt'), 0, 250),
        'node'    => $node_id,
        'pending' => $pending,
    );
}

/**
 * The file of an address the page shows, by its name: an address of this
 * site only. Pure.
 *
 * @param string $url
 * @return string the stored name, '' for none
 */
function pg_design_ai_picture_file_name($url)
{
    $url = trim((string) $url);
    $path = (string) parse_url($url, PHP_URL_PATH);
    $host = parse_url($url, PHP_URL_HOST);
    $base = defined('PATH') ? (string) PATH : '/';

    // An address on another host is never a file of this site, whatever its
    // name.
    if (is_string($host) && ($host !== '') && (!defined('HOSTNAME') || (strcasecmp($host, (string) parse_url('//' . HOSTNAME, PHP_URL_HOST)) !== 0))) {
        return '';
    }

    if (($path === '') || (strpos($path, $base) !== 0)) {
        return '';
    }

    $name = rawurldecode(substr($path, strlen($base)));

    return (($name !== '') && (strpos($name, '/') === false)) ? $name : '';
}

/**
 * The src each place of a proposal ends with, newest first: a place drawn
 * twice in one request is applied with its last picture, so the card shows
 * that one. Pure.
 *
 * @param array $ops
 * @return array[] node, src
 */
function pg_design_ai_picture_placed_srcs($ops)
{
    $last = array();

    foreach (array_values((array) $ops) as $i => $op) {
        $src = (is_array($op) && (($op['op'] ?? '') === 'update') && is_array($op['attrs'] ?? null) && array_key_exists('src', $op['attrs'])) ? trim((string) $op['attrs']['src']) : null;

        if ($src !== null) {
            $node = (string) ($op['node'] ?? '');
            unset($last[$node]);

            if ($src !== '') {
                $last[$node] = $src;
            }
        }
    }

    $out = array();

    foreach (array_reverse($last, true) as $node => $src) {
        $out[] = array('node' => (string) $node, 'src' => $src);
    }

    return $out;
}

/**
 * The file of a stored name and its newest version, read for the card:
 * id, timestamp, folder_name, source, version_no, doc_json. Null for none.
 *
 * @param string $name
 * @return array|null
 */
function pg_design_ai_picture_find($name)
{
    $file = db_item("SELECT files.id, files.timestamp, folder.folder_name FROM files LEFT JOIN folder ON folder.folder_id = files.folder WHERE files.name = '" . e($name) . "' LIMIT 1");
    $newest = ($file && pg_file_versions_ready()) ? pg_file_versions_newest((int) $file['id']) : null;

    return $newest ? $file + array('source' => (string) $newest['source'], 'version_no' => (int) $newest['version_no'], 'doc_json' => (string) $newest['doc_json']) : null;
}

/**
 * Every picture a proposal places, for its cards, newest place first: each
 * place whose last src is a file whose newest version is an assistant's
 * canvas. Pure with $find given.
 *
 * @param array         $ops
 * @param callable|null $find name => pg_design_ai_picture_find()'s row
 * @return array[] file_id, url, name, node, width, height, layers, texts,
 *                 base (the file under it), folder, pending, version, doc
 */
function pg_design_ai_pictures_present($ops, $find = null)
{
    $find = $find ?: 'pg_design_ai_picture_find';
    $out = array();

    foreach (pg_design_ai_picture_placed_srcs($ops) as $op) {
        $src = $op['src'];
        $name = pg_design_ai_picture_file_name($src);
        $file = ($name !== '') ? call_user_func($find, $name) : null;
        $doc = $file ? json_decode((string) $file['doc_json'], true) : null;

        if (!$file || ((string) $file['source'] !== 'agent') || !is_array($doc) || !isset($doc['artboard'])) {
            continue;
        }

        $summary = pg_design_ai_picture_summary($doc);

        $out[] = $summary + array(
            'file_id' => (int) $file['id'],
            'url'     => $src . '?v=' . (int) $file['timestamp'],
            'name'    => $name,
            'node'    => $op['node'],
            'folder'  => (string) $file['folder_name'],
            'version' => (int) $file['version_no'],
            // What the person's browser draws while the file is blank.
            'doc'     => $summary['pending'] ? json_decode((string) $file['doc_json']) : null,
        );
    }

    return $out;
}

/**
 * The newest picture a proposal places (pg_design_ai_pictures_present()),
 * null for any other proposal.
 *
 * @param array $ops
 * @return array|null
 */
function pg_design_ai_picture_present($ops)
{
    $pictures = pg_design_ai_pictures_present($ops);

    return $pictures ? $pictures[0] : null;
}

/**
 * What a picture's document holds, for its card's lines. Pure.
 *
 * @param array $doc decoded as arrays
 * @return array width, height, layers, texts, base, pending
 */
function pg_design_ai_picture_summary($doc)
{
    $layers = (array) ($doc['layers'] ?? array());
    $texts = 0;
    $base = '';

    foreach ($layers as $layer) {
        $type = (string) ($layer['type'] ?? '');

        if ($type === 'text') {
            $texts++;
        } elseif (($type === 'image') && ($base === '')) {
            $base = (string) ($layer['fileName'] ?? basename((string) ($layer['src'] ?? '')));
        }
    }

    return array(
        'width'   => (int) ($doc['artboard']['width'] ?? 0),
        'height'  => (int) ($doc['artboard']['height'] ?? 0),
        'layers'  => count($layers),
        'texts'   => $texts,
        'base'    => $base,
        'pending' => (($doc['picture'] ?? '') === 'pending'),
    );
}

/**
 * The picture of a pending canvas, drawn by the person's browser in the
 * Studio and posted once (ai_picture_take). Taken only while the newest
 * version is the assistant's, still pending and still the file's pixels,
 * from a person who may edit the file's folder, claimed by a conditional
 * UPDATE as a Workspace canvas's is (ws_canvas_picture_take()).
 *
 * @param array $user
 * @param int   $file_id
 * @param int   $version
 * @param mixed $picture the PNG as a data: address
 * @return array ok, error
 */
function pg_design_ai_picture_take($user, $file_id, $version, $picture)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');

    $refuse = array('ok' => false, 'error' => lang('Invalid request.'));
    $file = db_item("SELECT name, folder FROM files WHERE id = '" . (int) $file_id . "'");

    if (!$file || !pg_file_versions_ready() || !check_edit_access((int) $file['folder'])) {
        return $refuse;
    }

    $newest = pg_file_versions_newest((int) $file_id);
    $doc = $newest ? json_decode((string) $newest['doc_json'], true) : null;

    if (!$newest || ((int) $newest['version_no'] !== (int) $version) || !ws_canvas_doc_pending($doc, $newest['source'])
        || !pg_file_versions_matches_file($newest, pg_file_local_copy((int) $file_id))) {
        return $refuse;
    }

    $png = ws_canvas_picture(array('doc' => $doc, 'picture' => $picture));

    if ($png['error'] !== '') {
        return array('ok' => false, 'error' => $png['error']);
    }

    $object = json_decode((string) $newest['doc_json']);
    unset($object->picture);
    $json = ws_canvas_doc_json($object);

    if ($json === '') {
        return $refuse;
    }

    $claimed = db_q("UPDATE file_versions SET doc_json = ?, doc_hash = ?, size = ? WHERE version_id = ? AND doc_hash = ?", array(
        $json, sha1($json), strlen($png['data']), (int) $newest['version_id'], (string) $newest['doc_hash']));

    if (!$claimed || (mysqli_affected_rows(db::$con) !== 1)) {
        return $refuse;
    }

    $path = FILE_DIRECTORY_PATH . '/' . basename((string) $file['name']);

    if (!pg_image_editor_put(pg_file_versions_path($newest), $png['data']) || !pg_image_editor_put($path, $png['data'])) {
        db_q("UPDATE file_versions SET doc_json = ?, doc_hash = ?, size = ? WHERE version_id = ?", array(
            (string) $newest['doc_json'], (string) $newest['doc_hash'], (int) $newest['size'], (int) $newest['version_id']));

        return array('ok' => false, 'error' => lang('The file could not be saved.'));
    }

    db_q("UPDATE files SET size = ?, timestamp = UNIX_TIMESTAMP() WHERE id = ?", array(strlen($png['data']), (int) $file_id));

    if (function_exists('pg_file_cache_forget')) {
        pg_file_cache_forget((int) $file_id);
    }

    return array('ok' => true, 'error' => '');
}
