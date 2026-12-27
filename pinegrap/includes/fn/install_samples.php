<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "Sample pictures" folder of a new site installed from the baseline (a
 * design template or "later"): thirteen photos copied from the classic
 * sample site's own folder (data/backups/english_default/files), each a
 * files row with a name that says what it shows, and two posters made as
 * Artifact Canvas documents ("Opening" on the city at night, "Sale" of
 * shapes alone) whose texts are written in the site's language. A poster is
 * drawn by the server (includes/fn/image_draw.php); where the server cannot
 * draw it, it is left out and the photos still come. A missing source file
 * is skipped, and nothing here ever stops an installation.
 *
 * The folder is an ordinary one: nothing refers to its files, and the user
 * may delete it. The classic sample site and running sites are not touched.
 * Loaded by install/index.php; run as one of the installation's owed last
 * steps (includes/fn/install_owed.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The folder the photos are copied from: the classic sample site's files.
function pg_install_samples_source_dir()
{
    return PG_FUNCTIONS_DIR . '/data/backups/english_default/files';
}

// The photos, in the folder's order: the source file, the name it takes (an
// address, never translated) and its description as a lang() entry. Pure.
function pg_install_samples_photos()
{
    return array(
        array('source' => 'cover1.jpg', 'name' => 'sample-bridge-in-fog.jpg', 'description' => array('string' => 'A bridge in fog')),
        array('source' => 'cover10.jpg', 'name' => 'sample-above-the-clouds.jpg', 'description' => array('string' => 'A man standing above the clouds')),
        array('source' => 'cover8.jpg', 'name' => 'sample-city-at-night.jpg', 'description' => array('string' => 'A city at night')),
        array('source' => 'cover12.jpg', 'name' => 'sample-team-at-work.jpg', 'description' => array('string' => 'People working together at a table')),
        array('source' => 'cover11.jpg', 'name' => 'sample-writing-by-laptop.jpg', 'description' => array('string' => 'A hand writing beside a laptop')),
        array('source' => 'cover19.jpg', 'name' => 'sample-laptop-on-table.jpg', 'description' => array('string' => 'A laptop on a wooden table')),
        array('source' => 'cover4.jpg', 'name' => 'sample-bicycle-yellow-wall.jpg', 'description' => array('string' => 'A bicycle by a yellow wall')),
        array('source' => 'cover7.jpg', 'name' => 'sample-headphones.jpg', 'description' => array('string' => 'Headphones in black and white')),
        array('source' => 'cover21.jpg', 'name' => 'sample-wooden-wall.jpg', 'description' => array('string' => 'A wooden wall, for a background')),
        array('source' => 'photo-gallery-album-3-photo-5.jpg', 'name' => 'sample-cupcakes.jpg', 'description' => array('string' => 'Cupcakes')),
        array('source' => 'photo-gallery-album-3-photo-3.jpg', 'name' => 'sample-coffee-beans.jpg', 'description' => array('string' => 'Coffee beans')),
        array('source' => 'photo-gallery-album-2-photo-6.jpg', 'name' => 'sample-wooden-houses.jpg', 'description' => array('string' => 'Wooden houses in a row')),
        array('source' => 'photo-gallery-album-2-photo-1.jpg', 'name' => 'sample-pier-at-sunset.jpg', 'description' => array('string' => 'A pier at sunset')),
    );
}

// The photos whose source file is there ($exists: a source name => bool);
// a missing one is skipped. Pure but for $exists.
function pg_install_samples_present(array $photos, $exists)
{
    $present = array();

    foreach ($photos as $photo) {
        if (call_user_func($exists, $photo['source'])) {
            $present[] = $photo;
        }
    }

    return $present;
}

// The posters: their file name, description, size, the photo they lie on
// (a photo's name, '' for none) and their texts as lang() entries. Pure.
function pg_install_samples_posters()
{
    return array(
        'opening' => array(
            'name' => 'sample-poster-opening.png',
            'description' => array('string' => 'An opening poster: open it in the Artifact Canvas to change its words'),
            'width' => 1200,
            'height' => 630,
            'photo' => 'sample-city-at-night.jpg',
            'texts' => array(
                'heading' => array('string' => 'Grand opening'),
                'line' => array('string' => 'Saturday at 10:00'),
                'small' => array('string' => 'Your address here'),
            ),
        ),
        'sale' => array(
            'name' => 'sample-poster-sale.png',
            'description' => array('string' => 'A sale poster: open it in the Artifact Canvas to change its words'),
            'width' => 1080,
            'height' => 1080,
            'photo' => '',
            'texts' => array(
                'heading' => array('string' => 'Season sale'),
                'line' => array('string' => 'Up to 30% off'),
                'small' => array('string' => 'Shop now'),
            ),
        ),
    );
}

// A text layer of the editor's shape at x, y: its box is the laid-out text
// (the widest line, the lines times the line height, the padding round a
// background), as M.textLayout() makes it. $measure: (text, size, weight)
// => width in pixels. Pure but for $measure.
function pg_install_samples_text_layer($id, $text, $size, $weight, $color, $x, $y, $measure, $extra = array())
{
    $line_height = 1.25;
    $pad = isset($extra['bg']) ? (isset($extra['pad']) ? (float) $extra['pad'] : 0.0) * $size : 0.0;
    $width = max((float) call_user_func($measure, $text, $size, $weight), $size * 0.6);

    return array_merge(array(
        'id' => $id, 'type' => 'text', 'text' => (string) $text, 'font' => 'g:Roboto', 'weight' => (int) $weight, 'italic' => false,
        'size' => $size, 'align' => 'left', 'lineHeight' => $line_height, 'spacing' => 0, 'color' => $color,
        'x' => round($x, 2), 'y' => round($y, 2), 'w' => round($width + 2 * $pad, 2), 'h' => round($size * $line_height + 2 * $pad, 2),
        'rot' => 0, 'opacity' => 1,
    ), $extra);
}

// A canvas document of the editor's shape: an artboard, no source picture,
// the geometry and adjustments of an untouched canvas (M.canvasOpenDoc()
// opens only a document with them). Pure.
function pg_install_samples_doc($width, $height, $background, array $layers)
{
    return array(
        'v' => 1,
        'source' => null,
        'artboard' => array('width' => $width, 'height' => $height, 'background' => $background),
        'geometry' => array('rot' => 0, 'flipX' => false, 'flipY' => false, 'straighten' => 0, 'crop' => null, 'cropShape' => 'rect', 'output' => null),
        'adjust' => new stdClass(),
        'filter' => 'none',
        'frame' => null,
        'layers' => $layers,
    );
}

// The canvas document of a poster ($kind of pg_install_samples_posters()),
// its texts already in the site's language ($texts: heading, line, small).
// $photo: array(src, id, name, width, height) of the photo it lies on, or
// null; $measure as pg_install_samples_text_layer(). Null when the poster
// needs a photo it was not given. Pure but for $measure.
function pg_install_samples_poster_doc($kind, array $texts, $photo, $measure)
{
    $posters = pg_install_samples_posters();

    if (!isset($posters[$kind])) {
        return null;
    }

    $w = $posters[$kind]['width'];
    $h = $posters[$kind]['height'];

    if ($kind === 'opening') {
        if (!is_array($photo) || ((int) $photo['width'] <= 0) || ((int) $photo['height'] <= 0)) {
            return null;
        }

        // The photo covers the artboard, centred; a dark veil keeps the words
        // readable on any part of it.
        $scale = max($w / (int) $photo['width'], $h / (int) $photo['height']);
        $pw = round((int) $photo['width'] * $scale, 2);
        $ph = round((int) $photo['height'] * $scale, 2);
        $left = 80;

        $layers = array(
            array('id' => 'l1', 'type' => 'image', 'src' => (string) $photo['src'], 'fileId' => (int) $photo['id'], 'fileName' => (string) $photo['name'],
                'x' => round(($w - $pw) / 2, 2), 'y' => round(($h - $ph) / 2, 2), 'w' => $pw, 'h' => $ph, 'rot' => 0, 'opacity' => 1),
            array('id' => 'l2', 'type' => 'rect', 'color' => '#000000', 'fill' => 'solid', 'stroke' => 0, 'x' => 0, 'y' => 0, 'w' => $w, 'h' => $h, 'rot' => 0, 'opacity' => 0.45),
            array('id' => 'l3', 'type' => 'rect', 'color' => '#f2b134', 'fill' => 'solid', 'stroke' => 0, 'x' => $left, 'y' => 200, 'w' => 96, 'h' => 8, 'rot' => 0, 'opacity' => 1),
            pg_install_samples_text_layer('l4', $texts['heading'], 88, 700, '#ffffff', $left, 236, $measure),
            pg_install_samples_text_layer('l5', $texts['line'], 44, 400, '#ffffff', $left, 360, $measure),
            pg_install_samples_text_layer('l6', $texts['small'], 28, 400, '#f2b134', $left, 470, $measure),
        );

        return pg_install_samples_doc($w, $h, '#101820', $layers);
    }

    // Sale: shapes in two colours on a deep blue ground, no photo.
    $left = 96;
    $layers = array(
        array('id' => 'l1', 'type' => 'ellipse', 'color' => '#f2b134', 'fill' => 'solid', 'stroke' => 0, 'x' => 720, 'y' => -280, 'w' => 640, 'h' => 640, 'rot' => 0, 'opacity' => 1),
        array('id' => 'l2', 'type' => 'ellipse', 'color' => '#ffffff', 'fill' => 'solid', 'stroke' => 0, 'x' => -160, 'y' => 820, 'w' => 420, 'h' => 420, 'rot' => 0, 'opacity' => 0.12),
        array('id' => 'l3', 'type' => 'rect', 'color' => '#f2b134', 'fill' => 'solid', 'stroke' => 0, 'x' => $left, 'y' => 470, 'w' => 120, 'h' => 10, 'rot' => 0, 'opacity' => 1),
        pg_install_samples_text_layer('l4', $texts['heading'], 104, 700, '#ffffff', $left, 320, $measure),
        pg_install_samples_text_layer('l5', $texts['line'], 64, 400, '#ffffff', $left, 520, $measure),
        pg_install_samples_text_layer('l6', $texts['small'], 40, 700, '#1d3557', $left, 700, $measure, array('bg' => '#f2b134', 'pad' => 0.6, 'radius' => 0.4)),
    );

    return pg_install_samples_doc($w, $h, '#1d3557', $layers);
}

// The folder's id under the top folder, made when it is not there yet (a
// step run again after a cut finds it). 0 when there is no top folder.
function pg_install_samples_folder($name, $user_id)
{
    $top = (int) db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");

    if ($top <= 0) {
        return 0;
    }

    $existing = (int) db_value("SELECT folder_id FROM folder WHERE folder_parent = '" . $top . "' AND folder_name = '" . e($name) . "' ORDER BY folder_id LIMIT 1");

    if ($existing > 0) {
        return $existing;
    }

    $level = (int) db_value("SELECT folder_level FROM folder WHERE folder_id = '" . $top . "'");

    db("INSERT INTO folder (folder_name, folder_parent, folder_level, folder_order, folder_access_control_type, folder_archived, folder_timestamp, folder_user)
        VALUES ('" . e($name) . "', '" . $top . "', '" . ($level + 1) . "', '0', 'public', '0', UNIX_TIMESTAMP(), '" . (int) $user_id . "')");

    return (int) mysqli_insert_id(db::$con);
}

// A files row for a file already written to the files folder; its id, 0
// when the row could not be written.
function pg_install_samples_file_row($name, $folder_id, $description, $user_id)
{
    $path = FILE_DIRECTORY_PATH . '/' . $name;
    $size = @getimagesize($path);
    $values = array($name, (int) $folder_id, strtolower(pathinfo($name, PATHINFO_EXTENSION)), (int) @filesize($path), (string) $description, (int) $user_id);

    $saved = pg_schema_has('files', 'image_width')
        ? db_q("INSERT INTO files (name, folder, type, size, description, image_width, image_height, user, design, optimized, timestamp) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 0, UNIX_TIMESTAMP())",
            array($values[0], $values[1], $values[2], $values[3], $values[4], $size ? (int) $size[0] : 0, $size ? (int) $size[1] : 0, $values[5]))
        : db_q("INSERT INTO files (name, folder, type, size, description, user, design, optimized, timestamp) VALUES (?, ?, ?, ?, ?, ?, 0, 0, UNIX_TIMESTAMP())", $values);

    return $saved ? (int) mysqli_insert_id(db::$con) : 0;
}

// The id of a file of this name already in the folder (a step run again),
// else 0.
function pg_install_samples_file_in($name, $folder_id)
{
    return (int) db_value("SELECT id FROM files WHERE name = '" . e($name) . "' AND folder = '" . (int) $folder_id . "' LIMIT 1");
}

// Draws one poster on the server and keeps it as a canvas file of the
// folder with its document. Whether it was made.
function pg_install_samples_poster_write($kind, $language, $folder_id, $photo, $user_id)
{
    $poster = pg_install_samples_posters()[$kind];

    if (pg_install_samples_file_in($poster['name'], $folder_id) > 0) {
        return true;
    }

    $texts = array();

    foreach ($poster['texts'] as $key => $entry) {
        $texts[$key] = lang($entry + array('language' => $language));
    }

    $fonts = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');
    $measure = function ($text, $size, $weight) use (&$fonts) {
        if (!isset($fonts[$weight])) {
            $file = pg_image_draw_font_file('g:Roboto', $weight, false);
            $fonts[$weight] = ($file !== '') ? pg_image_draw_font_read($file) : null;
        }

        $font = $fonts[$weight];
        $width = 0.0;

        foreach ((array) preg_split('//u', (string) $text, -1, PREG_SPLIT_NO_EMPTY) as $letter) {
            $advance = $font ? pg_image_draw_font_advance($font, $letter) : null;
            $width += ($advance === null) ? $size : $advance * $size / $font['upem'];
        }

        return $width;
    };

    $doc = pg_install_samples_poster_doc($kind, $texts, $photo, $measure);

    if ($doc === null) {
        return false;
    }

    $png = pg_image_draw_document($doc, function ($src) use ($photo) {
        return (is_array($photo) && ($src === $photo['src'])) ? $photo['path'] : '';
    });

    if ($png === '') {
        return false;
    }

    $name = get_unique_name(array('name' => $poster['name'], 'type' => 'file'));

    if (@file_put_contents(FILE_DIRECTORY_PATH . '/' . $name, $png) !== strlen($png)) {
        @unlink(FILE_DIRECTORY_PATH . '/' . $name);
        return false;
    }

    $id = pg_install_samples_file_row($name, $folder_id, lang($poster['description'] + array('language' => $language)), $user_id);

    if ($id <= 0) {
        @unlink(FILE_DIRECTORY_PATH . '/' . $name);
        return false;
    }

    pg_picture_load();

    // Kept as the file's first version, so the Artifact Canvas opens the
    // poster with its layers and its words enter the translation store.
    pg_image_editor_canvas_keep($id, json_decode(json_encode($doc)), $user_id, 'new', true);

    return true;
}

// Fills the "Sample pictures" folder of a new site: the photos whose source
// is there, then the posters the server can draw. Never throws.
// Returns array('folder' => name, 'photos' => count, 'posters' => count).
function pg_install_samples_write($language, $user_id)
{
    $language = function_exists('pg_install_seed_language') ? pg_install_seed_language($language) : 'en';
    $folder_name = lang(array('string' => 'Sample pictures', 'language' => $language));
    $answer = array('folder' => $folder_name, 'photos' => 0, 'posters' => 0);

    try {
        $source_dir = pg_install_samples_source_dir();
        $photos = pg_install_samples_present(pg_install_samples_photos(), function ($source) use ($source_dir) {
            return is_file($source_dir . '/' . $source);
        });

        if (!$photos || !defined('FILE_DIRECTORY_PATH')) {
            return $answer;
        }

        $folder_id = pg_install_samples_folder($folder_name, $user_id);

        if ($folder_id <= 0) {
            return $answer;
        }

        $written = array();

        foreach ($photos as $photo) {
            $id = pg_install_samples_file_in($photo['name'], $folder_id);
            $name = $photo['name'];

            if ($id <= 0) {
                $name = get_unique_name(array('name' => $photo['name'], 'type' => 'file'));

                if (!pg_file_copy_new($source_dir . '/' . $photo['source'], FILE_DIRECTORY_PATH . '/' . $name)) {
                    continue;
                }

                $id = pg_install_samples_file_row($name, $folder_id, lang($photo['description'] + array('language' => $language)), $user_id);

                if ($id <= 0) {
                    @unlink(FILE_DIRECTORY_PATH . '/' . $name);
                    continue;
                }
            }

            $written[$photo['name']] = array('id' => $id, 'name' => $name);
            $answer['photos']++;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');

        if (!class_exists('Imagick') || empty(pg_image_draw_can()['text'])) {
            return $answer;
        }

        foreach (pg_install_samples_posters() as $kind => $poster) {
            $photo = null;

            if ($poster['photo'] !== '') {
                if (!isset($written[$poster['photo']])) {
                    continue;
                }

                $file = $written[$poster['photo']];
                $path = FILE_DIRECTORY_PATH . '/' . $file['name'];
                $size = @getimagesize($path);

                if (!$size) {
                    continue;
                }

                $photo = array('src' => PATH . encode_url_path($file['name']), 'id' => $file['id'], 'name' => $file['name'], 'path' => $path,
                    'width' => (int) $size[0], 'height' => (int) $size[1]);
            }

            if (pg_install_samples_poster_write($kind, $language, $folder_id, $photo, $user_id)) {
                $answer['posters']++;
            }
        }
    } catch (Throwable $e) {
        // A sample picture never stops an installation: what was made stays.
    }

    return $answer;
}
