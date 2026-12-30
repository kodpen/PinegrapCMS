<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A picture with words written straight into Files: one canvas document
 * drawn, saved as a new file and kept as its version, so the file opens in
 * the Artifact Canvas with its layers and its words enter the site's
 * translation. The Studio's draw_picture (designer_ai_picture.php) and
 * POST /files/drawings (includes/api/resources/file_drawings.php) both
 * write through pg_picture_drawing_write(). A font file the words lack is
 * fetched before the drawing (pg_picture_drawing_render()). A talk's picture
 * (includes/workspace/assistant_talk_picture.php) is drawn here too and
 * saved by the talk itself.
 *
 * Words laid over a photo alone stay in the photo's format: the photo is
 * the file's base version and the words are the layers of a photo's
 * document, as when a person opens the photo in the editor and saves.
 *
 * What the server cannot draw waits: the file holds a blank (or the photo
 * without its words), its document is marked picture: pending, and an open
 * panel page of a person who may edit the folder draws it
 * (assets/js/picture_auto.js, actions drawing and drawing_take).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/* ---------------------------------------------------------------------------
   The writer
   ------------------------------------------------------------------------- */

/**
 * Draws a canvas document and saves it as a new file with its layers. The
 * caller has checked the folder and writes the activity line.
 *
 * @param int   $user_id
 * @param mixed $doc     the canvas document, arrays or objects
 * @param array $options folder; name (the wanted name); paths (a picture
 *                       layer's address => the local path of a file the
 *                       picture may be drawn from, or ''); own (address =>
 *                       local path of the pictures the caller has just made
 *                       for it, whoever may open their folder); description;
 *                       photo (pg_picture_drawing_photo_of(): the layers
 *                       are laid over this photo and its format is kept);
 *                       panel (a pending picture waits for an open panel
 *                       page; without it the caller has it drawn)
 * @return array error ('' or why nothing was saved), file_id, name, pending,
 *               kept (opens with its layers), why (a code of
 *               pg_image_editor_canvas_why_text() when it does not)
 */
function pg_picture_drawing_write($user_id, $doc, $options)
{
    $fail = function ($error) {
        return array('error' => (string) $error, 'file_id' => 0, 'name' => '', 'pending' => false, 'kept' => false, 'why' => '');
    };

    $photo = $options['photo'] ?? null;
    $wanted = (string) ($options['name'] ?? '');
    $doc = json_decode(json_encode($doc));
    $made = $photo ? pg_picture_drawing_photo($doc, $photo, $wanted) : pg_picture_drawing_canvas($doc, pg_picture_drawing_paths($options));

    if ($made['error'] !== '') {
        return $fail($made['error']);
    }

    $doc = $made['doc'];

    if ($made['pending']) {
        $doc->picture = 'pending';

        if (!empty($options['panel'])) {
            $doc->by = (object) pg_picture_drawing_by();
        }
    }

    // The database may have closed the connection while the picture was
    // drawn.
    if (function_exists('pg_db_guard_wait_back')) {
        pg_db_guard_wait_back(20);
    }

    pg_picture_load();

    $saved = pg_image_editor_canvas_file_add($made['data'], $wanted, (int) ($options['folder'] ?? 0), $made['format'], (int) $user_id);

    if (!$saved['ok']) {
        return $fail($saved['error']);
    }

    $file_id = (int) $saved['id'];
    $why = '';
    $kept = $photo
        ? pg_picture_drawing_photo_keep($file_id, (string) $saved['name'], $doc, $made['base'], (int) $user_id, $why)
        : pg_image_editor_canvas_keep($file_id, $doc, (int) $user_id, 'agent', true, 0, $why);

    // A pending picture whose document was not kept is one no browser ever
    // draws: it is taken away again.
    if (!$kept && $made['pending']) {
        pg_picture_drawing_forget($file_id, (string) $saved['name']);

        return $fail(lang('Sorry, the file could not be saved.'));
    }

    if ((string) ($options['description'] ?? '') !== '') {
        db_q("UPDATE files SET description = ? WHERE id = ?", array((string) $options['description'], $file_id));
        pg_tr_owner_auto_saved('gallery_photo', $file_id, (int) $user_id);
    }

    pg_audit_record('create', 'files', $file_id);

    if ($made['pending'] && !empty($options['panel'])) {
        pg_picture_tr_mark_set(pg_picture_drawing_mark_path());
    }

    return array('error' => '', 'file_id' => $file_id, 'name' => (string) $saved['name'], 'pending' => $made['pending'], 'kept' => $kept, 'why' => $why);
}

/**
 * The writer's paths with the caller's own pictures before them. Pure.
 *
 * @param array $options pg_picture_drawing_write()'s
 * @return callable|null
 */
function pg_picture_drawing_paths($options)
{
    $own = (array) ($options['own'] ?? array());
    $paths = $options['paths'] ?? null;

    return !$own ? $paths : function ($src) use ($own, $paths) {
        return $own[(string) $src] ?? ($paths ? call_user_func($paths, $src) : '');
    };
}

/**
 * A canvas document drawn by this server, the font files its words lack
 * fetched first while the request has the time (pg_image_font_fetch_now()).
 *
 * @param object        $doc
 * @param callable|null $paths
 * @return string the PNG's bytes, '' when it waits for a browser
 */
function pg_picture_drawing_render($doc, $paths = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_font_fetch.php');

    pg_image_font_fetch_now($doc);

    return pg_image_draw_document($doc, $paths);
}

/**
 * A canvas's PNG: drawn here where this server draws every part, else a
 * blank of the board's size and colour.
 *
 * @param object        $doc
 * @param callable|null $paths
 * @return array error, doc, data, format, pending
 */
function pg_picture_drawing_canvas($doc, $paths)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_svg.php');

    $png = pg_picture_drawing_render($doc, $paths);
    $pending = ($png === '');

    if ($pending) {
        $board = $doc->artboard;
        $png = ws_canvas_blank_png($board->width, $board->height, $board->background);
    } else {
        $png = pg_picture_drawing_smaller($png);
    }

    return array('error' => '', 'doc' => $doc, 'data' => $png, 'format' => 'png', 'pending' => $pending);
}

/**
 * A PNG recompressed where that makes it smaller, as a browser's is.
 *
 * @param string $png
 * @return string
 */
function pg_picture_drawing_smaller($png)
{
    $path = PG_FUNCTIONS_DIR . '/data/picture_drawing_' . bin2hex(random_bytes(8)) . '.png';

    if (@file_put_contents($path, $png) === false) {
        @unlink($path);

        return $png;
    }

    pg_process_image_file($path);
    $data = @file_get_contents($path);
    @unlink($path);

    return (is_string($data) && ($data !== '')) ? $data : $png;
}

/**
 * A new file taken away again: its versions, its row and its bytes.
 *
 * @param int    $file_id
 * @param string $name
 */
function pg_picture_drawing_forget($file_id, $name)
{
    $name = basename((string) $name);

    if (((int) $file_id <= 0) || ($name === '')) {
        return;
    }

    pg_picture_load();

    pg_file_versions_delete_file((int) $file_id);
    db_q("DELETE FROM files WHERE id = ?", array((int) $file_id));
    @unlink(FILE_DIRECTORY_PATH . '/' . $name);
}

/* ---------------------------------------------------------------------------
   Words over a photo, in the photo's format
   ------------------------------------------------------------------------- */

/**
 * The photo words are laid over, when a save keeps its format: a still
 * picture of a format this server writes; null for any other.
 *
 * @param string $path its local copy
 * @return array|null path, type (IMAGETYPE_*), format, width and height as
 *                    it is shown
 */
function pg_picture_drawing_photo_of($path)
{
    $size = ((string) $path !== '') ? @getimagesize($path) : false;

    pg_picture_load();

    $format = $size ? pg_image_editor_export_format_of((int) $size[2]) : '';

    if (($format === '') || !in_array($format, pg_image_editor_export_formats(), true)
        || !in_array((int) $size[2], pg_image_supported_types(), true) || pg_image_is_animated($path)) {
        return null;
    }

    list($width, $height) = pg_image_display_size($path);

    return (($width > 0) && ($height > 0)) ? array('path' => (string) $path, 'type' => (int) $size[2], 'format' => $format, 'width' => $width, 'height' => $height) : null;
}

/**
 * Whether the layers of a canvas may be laid over a photo as its own
 * document: words and shapes only. An svg layer's art or another picture
 * makes the drawing a canvas. Pure.
 *
 * @param mixed $layers decoded as arrays
 * @return bool
 */
function pg_picture_drawing_over_photo($layers)
{
    foreach ((array) $layers as $layer) {
        if (!is_array($layer) || !in_array($layer['type'] ?? '', array('text', 'rect', 'ellipse', 'line'), true)) {
            return false;
        }
    }

    return true;
}

/**
 * The part of a photo that covers a board, centred, as a document's
 * geometry; null when the photo is the board's size already. Pure.
 *
 * @param int $width  the photo's, as shown
 * @param int $height
 * @param int $bw     the board's
 * @param int $bh
 * @return array|null crop (x, y, w, h), output (w, h)
 */
function pg_picture_drawing_cover($width, $height, $bw, $bh)
{
    if (((int) $width === (int) $bw) && ((int) $height === (int) $bh)) {
        return null;
    }

    $k = max($bw / $width, $bh / $height);
    $w = min($width, $bw / $k);
    $h = min($height, $bh / $k);

    return array('crop' => array('x' => ($width - $w) / 2, 'y' => ($height - $h) / 2, 'w' => $w, 'h' => $h), 'output' => array('w' => (int) $bw, 'h' => (int) $bh));
}

/**
 * A photo's document: the picture as it is, with these layers. Pure.
 *
 * @param int        $width
 * @param int        $height
 * @param array|null $cover  pg_picture_drawing_cover()
 * @param array      $layers
 * @return array
 */
function pg_picture_drawing_photo_doc($width, $height, $cover, $layers)
{
    return array(
        'v'        => 1,
        'source'   => array('fileId' => 0, 'width' => (int) $width, 'height' => (int) $height),
        'artboard' => null,
        'geometry' => array('rot' => 0, 'flipX' => false, 'flipY' => false, 'straighten' => 0, 'crop' => $cover ? $cover['crop'] : null, 'cropShape' => 'rect', 'output' => $cover ? $cover['output'] : null),
        'adjust'   => new stdClass(),
        'filter'   => 'none',
        'frame'    => null,
        'layers'   => array_values((array) $layers),
    );
}

/**
 * A photo with the canvas's layers laid over it. The photo is cut and
 * sized to the board first and kept that way as the base version, so the
 * layers' places are the board's.
 *
 * @param object $doc   the canvas document: its artboard and layers
 * @param array  $photo pg_picture_drawing_photo_of()
 * @param string $name  the wanted name, the temporary files' stem
 * @return array error, doc (the photo's document), data, format, pending,
 *               base (the photo's bytes at the board's size)
 */
function pg_picture_drawing_photo($doc, $photo, $name)
{
    $fail = function ($error) {
        return array('error' => ((string) $error !== '') ? (string) $error : lang('Sorry, the file could not be saved.'));
    };

    $bw = (int) $doc->artboard->width;
    $bh = (int) $doc->artboard->height;
    $cover = pg_picture_drawing_cover($photo['width'], $photo['height'], $bw, $bh);
    $source = $photo['path'];

    if ($cover) {
        $sized = pg_picture_drawing_bake(pg_picture_drawing_photo_doc($photo['width'], $photo['height'], $cover, array()), '', $name, $photo['type'], $source);

        if ($sized['error'] !== '') {
            return $fail($sized['error']);
        }

        $source = PG_FUNCTIONS_DIR . '/data/picture_drawing_' . bin2hex(random_bytes(8)) . '.tmp';

        if (@file_put_contents($source, $sized['data']) === false) {
            @unlink($source);

            return $fail('');
        }
    }

    $base = (string) @file_get_contents($source);
    $over = clone $doc;
    $over->artboard = clone $doc->artboard;
    $over->artboard->background = 'transparent';
    $overlay = ($base !== '') ? pg_picture_drawing_render($over) : '';
    $photo_doc = pg_picture_drawing_photo_doc($bw, $bh, null, $doc->layers);
    $made = array('error' => '', 'data' => $base);

    if ($overlay !== '') {
        $made = pg_picture_drawing_bake($photo_doc, $overlay, $name, $photo['type'], $source);
    }

    if ($cover) {
        @unlink($source);
    }

    if (($made['error'] !== '') || ($base === '')) {
        return $fail($made['error']);
    }

    return array('error' => '', 'doc' => json_decode(json_encode($photo_doc)), 'data' => $made['data'], 'format' => $photo['format'], 'pending' => ($overlay === ''), 'base' => $base);
}

/**
 * A photo's pixels from its document and the layers drawn over it, in the
 * photo's own format, as the editor's save makes them.
 *
 * @param array  $doc     pg_picture_drawing_photo_doc()
 * @param string $overlay a PNG of the output's size, '' for none
 * @param string $name
 * @param int    $type    IMAGETYPE_*
 * @param string $source  the photo's path
 * @return array error, data
 */
function pg_picture_drawing_bake($doc, $overlay, $name, $type, $source)
{
    pg_picture_load();

    $check = pg_image_edit_validate(json_decode(json_encode($doc), true));
    $refused = array('error' => lang('Sorry, the file could not be saved.'), 'data' => '');

    if ($check['error'] !== '') {
        return $refused;
    }

    pg_time_limit(120);

    $edit = $check['edit'];
    $edit['first_frame'] = true;
    $stem = prepare_file_name(basename((string) $name));
    $request = ($overlay !== '') ? array('overlay' => 'data:image/png;base64,' . base64_encode($overlay)) : array();
    $parts = pg_image_editor_photo_parts($edit, $request, $stem);

    if ($parts === false) {
        return $refused;
    }

    $file = array('row' => array('name' => $stem), 'type' => (int) $type);
    $export = pg_image_editor_export_options(null, pg_image_editor_export_format_of($type), pg_image_editor_export_formats());
    $pixels = pg_image_editor_photo_pixels($parts[0], $parts[1], $request, $file, $source, $export);

    if ($pixels['refusal']) {
        return array('error' => (string) $pixels['refusal'][0]['message'], 'data' => '');
    }

    return array('error' => '', 'data' => (string) $pixels['data']);
}

/**
 * Keeps a photo's document beside the new file: the photo without the
 * layers as version 1, the file with its document as version 2, and its
 * words in the site's translation.
 *
 * @param int    $file_id
 * @param string $name    the stored name
 * @param object $doc
 * @param string $base    the photo's bytes
 * @param int    $user_id
 * @param string $why     as pg_image_editor_canvas_keep()
 * @return bool
 */
function pg_picture_drawing_photo_keep($file_id, $name, $doc, $base, $user_id, &$why)
{
    pg_picture_load();

    $why = pg_file_versions_ready() ? 'failed' : 'no_versions';

    if ($why !== 'failed') {
        return false;
    }

    $doc->source->fileId = (int) $file_id;
    $path = PG_FUNCTIONS_DIR . '/data/picture_drawing_' . bin2hex(random_bytes(8)) . '.tmp';
    $row = (@file_put_contents($path, $base) !== false) ? pg_file_versions_add($file_id, $path, '', 'new', $user_id) : null;
    @unlink($path);

    $json = $row ? pg_file_versions_doc_json($doc, (int) $row['version_no']) : '';

    if ($row && ($json === '')) {
        $why = 'too_large';
    }

    $kept = ($json !== '') && pg_file_versions_add($file_id, FILE_DIRECTORY_PATH . '/' . basename($name), $json, 'agent', $user_id);

    if ($kept) {
        $why = '';
        pg_picture_tr_saved($file_id, json_decode($json, true), $user_id);
    }

    return (bool) $kept;
}

/* ---------------------------------------------------------------------------
   An SVG at the size asked for
   ------------------------------------------------------------------------- */

/**
 * An SVG with the width and height asked for on its root; its view box
 * (its own size when it has none) is then fitted into them. A side left
 * out follows the other by the drawing's own shape. An SVG that cannot be
 * read, or that carries a document type, is given back as it is: the
 * sanitizer refuses it. Pure but for parsing.
 *
 * @param string   $svg
 * @param int|null $width
 * @param int|null $height
 * @return string
 */
function pg_picture_drawing_svg($svg, $width, $height)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_svg.php');

    $svg = (string) $svg;

    if ((($width === null) && ($height === null)) || (strlen($svg) > ws_canvas_svg_max_bytes())
        || (stripos($svg, '<!DOCTYPE') !== false) || (stripos($svg, '<!ENTITY') !== false)) {
        return $svg;
    }

    $source = new DOMDocument();
    $errors = libxml_use_internal_errors(true);
    $loaded = $source->loadXML($svg, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($errors);
    $root = ($loaded && ($source->doctype === null)) ? $source->documentElement : null;

    if (!$root || ($root->localName !== 'svg')) {
        return $svg;
    }

    $own = ws_canvas_svg_root($root->getAttribute('width'), $root->getAttribute('height'), $root->getAttribute('viewBox'));
    $box = ws_canvas_svg_numbers($root->getAttribute('viewBox'));

    if ((count($box) !== 4) || ($box[2] <= 0) || ($box[3] <= 0)) {
        $root->setAttribute('viewBox', '0 0 ' . $own['w'] . ' ' . $own['h']);
    }

    $root->setAttribute('width', (string) (($width !== null) ? (int) $width : max(1, (int) round($height * $own['w'] / $own['h']))));
    $root->setAttribute('height', (string) (($height !== null) ? (int) $height : max(1, (int) round($width * $own['h'] / $own['w']))));

    return (string) $source->saveXML($root);
}

/* ---------------------------------------------------------------------------
   Drawings that wait for an open panel page
   ------------------------------------------------------------------------- */

/**
 * Who a waiting drawing's document names as its maker (doc.by): what tells
 * it from the pending canvas of a channel, a talk or the Studio, which
 * their own screens draw, some of them for one person only.
 *
 * @return array
 */
function pg_picture_drawing_by()
{
    return array('kind' => 'files');
}

/**
 * Whether a version is a drawing that waits for a panel page. Pure.
 *
 * @param mixed  $doc    decoded as arrays or objects
 * @param string $source the version row's source
 * @return bool
 */
function pg_picture_drawing_waits($doc, $source)
{
    $doc = is_object($doc) ? json_decode(json_encode($doc), true) : $doc;

    return ((string) $source === 'agent') && is_array($doc) && (($doc['picture'] ?? '') === 'pending') && (($doc['by'] ?? null) === pg_picture_drawing_by());
}

/**
 * Where the mark that a drawing waits is kept, beside the translated
 * pictures' own (pg_picture_tr_mark_path()).
 *
 * @return string
 */
function pg_picture_drawing_mark_path()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    return preg_replace('/\.mark$/', '_files.mark', pg_picture_tr_mark_path());
}

/**
 * The waiting drawings, oldest first. Pure.
 *
 * @param int $limit
 * @return string SQL
 */
function pg_picture_drawing_sql($limit)
{
    // The words of a text cannot spell the mark: their quotes are escaped
    // in the document.
    $by = '"by":' . json_encode(pg_picture_drawing_by());

    return "SELECT v.file_id, v.version_no, v.stored_name, f.name, f.folder
        FROM file_versions v
        INNER JOIN files f ON f.id = v.file_id
        WHERE v.source = 'agent' AND v.doc_json LIKE '%" . $by . "%'
          AND v.version_no = (SELECT MAX(n.version_no) FROM file_versions n WHERE n.file_id = v.file_id)
        ORDER BY v.file_id
        LIMIT " . max(1, (int) $limit);
}

/**
 * The waiting drawings that can still be drawn: the file is not binned and
 * holds the version's pixels. The mark is set while there is one and
 * cleared when there is none.
 *
 * @return array rows of pg_picture_drawing_sql()
 */
function pg_picture_drawing_waiting()
{
    pg_picture_load();

    if (!pg_file_versions_ready()) {
        return array();
    }

    $path = pg_picture_drawing_mark_path();
    $seen = pg_picture_tr_mark_token($path);
    $rows = array_values(array_filter((array) db_items(pg_picture_drawing_sql(50)), function ($row) {
        return !pg_folder_binned((int) $row['folder']) && pg_file_versions_matches_file($row, pg_file_local_copy((int) $row['file_id']));
    }));

    if ($rows && ($seen === '')) {
        pg_picture_tr_mark_set($path);
    } elseif (!$rows) {
        pg_picture_tr_mark_clear($seen, $path);
    }

    return $rows;
}

/**
 * The drawings the signed-in person's panel page may draw, for the
 * footer's tag. No query while nothing waits.
 *
 * @return array of array(file_id, drawing: the version to draw)
 */
function pg_picture_drawing_queue()
{
    $items = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    foreach (pg_picture_tr_marked(pg_picture_drawing_mark_path()) ? pg_picture_drawing_waiting() : array() as $row) {
        if (check_edit_access((int) $row['folder'])) {
            $items[] = array('file_id' => (int) $row['file_id'], 'drawing' => (int) $row['version_no']);
        }
    }

    return $items;
}

/**
 * A waiting drawing as the person who asks may read and draw it, through
 * the editor's own gates for the file.
 *
 * @param array $request file_id, version
 * @param array $user    validate_user()
 * @return array refusal (or null), file (pg_image_editor_file()), newest
 *               (its version row), live (pg_picture_tr_live_doc())
 */
function pg_picture_drawing_open($request, $user)
{
    pg_picture_load();

    $file = pg_image_editor_file(isset($request['file_id']) ? $request['file_id'] : 0, $user);

    if ($file['refusal']) {
        return array('refusal' => $file['refusal']);
    }

    $id = (int) $file['row']['id'];
    $version = (isset($request['version']) && is_scalar($request['version'])) ? (int) $request['version'] : 0;
    $newest = pg_file_versions_ready() ? pg_file_versions_newest($id) : null;

    $live = $newest ? pg_picture_tr_live_doc($id, (string) $file['row']['name']) : null;

    // Drawn by another tab meanwhile, or changed since.
    if (!$live || ((int) $newest['version_no'] !== $version) || !pg_picture_drawing_waits($live['doc'], $newest['source'])) {
        return array('refusal' => pg_image_editor_refusal(lang('Invalid request.'), 409));
    }

    return array('refusal' => null, 'file' => $file, 'newest' => $newest, 'live' => $live);
}

/**
 * Action drawing: a waiting drawing's document, for the browser to draw.
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing($request, $user)
{
    $open = pg_picture_drawing_open($request, $user);

    if ($open['refusal']) {
        return $open['refusal'];
    }

    return array(array(
        'status' => 'success',
        'name'   => (string) $open['file']['row']['name'],
        'kind'   => $open['live']['kind'],
        'base'   => $open['live']['base'] ? (int) $open['live']['base']['version_id'] : 0,
        'doc'    => $open['live']['doc']), 200);
}

/**
 * Action drawing_take: a waiting drawing drawn by the browser (picture, or
 * for a photo what its save sends beside the document), taken once.
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing_take($request, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');

    $open = pg_picture_drawing_open($request, $user);

    if ($open['refusal']) {
        return $open['refusal'];
    }

    $live = $open['live'];
    $doc = clone $live['doc'];
    unset($doc->picture, $doc->by);

    pg_picture_load();

    if ($live['kind'] === 'photo') {
        $drawn = pg_picture_tr_draw_photo($request, $open['file'], $live);

        if ($drawn['refusal']) {
            return $drawn['refusal'];
        }

        $data = (string) @file_get_contents($drawn['path']);
        @unlink($drawn['path']);
        $json = pg_file_versions_doc_json($doc, (int) $live['base']['version_no']);
    } else {
        $picture = ws_canvas_picture(array('doc' => json_decode(json_encode($doc), true), 'picture' => $request['picture'] ?? ''));

        if ($picture['error'] !== '') {
            return pg_image_editor_refusal($picture['error']);
        }

        $data = $picture['data'];
        $json = pg_image_editor_canvas_doc_json($doc);
    }

    $error = pg_picture_drawing_claim($open['newest'], (string) $open['file']['row']['name'], $json, $data);

    if ($error !== '') {
        return pg_image_editor_refusal($error);
    }

    pg_page_cache_mark_dirty();

    return array(array('status' => 'success'), 200);
}

/**
 * The drawn picture of a pending version put in the place of its stand-in:
 * claimed by a conditional UPDATE, so of two browsers one is taken, then
 * written over the version's copy and the file.
 *
 * @param array  $newest the version row
 * @param string $name   the file's stored name
 * @param string $json   the document without its marks
 * @param string $data   the picture's bytes
 * @return string '' when taken, else why not
 */
function pg_picture_drawing_claim($newest, $name, $json, $data)
{
    if (($json === '') || ($data === '')) {
        return lang('Invalid request.');
    }

    $claimed = db_q("UPDATE file_versions SET doc_json = ?, doc_hash = ?, size = ? WHERE version_id = ? AND doc_hash = ?", array(
        $json, sha1($json), strlen($data), (int) $newest['version_id'], (string) $newest['doc_hash']));

    if (!$claimed || (mysqli_affected_rows(db::$con) !== 1)) {
        return lang('Invalid request.');
    }

    $path = FILE_DIRECTORY_PATH . '/' . basename((string) $name);

    pg_picture_load();

    if (!pg_image_editor_put(pg_file_versions_path($newest), $data) || !pg_image_editor_put($path, $data)) {
        db_q("UPDATE file_versions SET doc_json = ?, doc_hash = ?, size = ? WHERE version_id = ?", array(
            (string) $newest['doc_json'], (string) $newest['doc_hash'], (int) $newest['size'], (int) $newest['version_id']));

        return lang('The file could not be saved.');
    }

    db_q("UPDATE files SET size = ?, timestamp = " . pg_file_next_stamp_sql() . " WHERE id = ?", array(strlen($data), (int) $newest['file_id']));

    if (function_exists('pg_file_cache_forget')) {
        pg_file_cache_forget((int) $newest['file_id']);
    }

    ws_task_files_drawn((int) $newest['file_id']);

    return '';
}
