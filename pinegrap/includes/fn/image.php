<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: image settings and the helpers around the image
// engine. The engine itself (pg_process_image_file() and the GD / Imagick
// halves) and the responsive derivatives are in includes/image_engine.php,
// which get_file.php loads as well; functions.php requires it at the top.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}


/**
 * The bytes of a phone photo with its EXIF turn made into pixels, for a
 * reader that does not know the tag (the PDF renderer), at most $edge pixels
 * on its longest side. '' for a picture that needs no turn, or that cannot
 * be turned here: the caller then uses the file as it is.
 *
 * @param string $path
 * @param int    $edge
 * @return string JPEG bytes, or ''
 */
function pg_image_upright_bytes($path, $edge = 1600)
{
    $path = (string) $path;

    if (!is_file($path) || (pg_image_jpeg_exif_orientation($path) < 2)) {
        return '';
    }

    $report = pg_process_image_file($path, array('write' => false, 'quality' => 90, 'max_dimension' => (int) $edge));

    return (($report['status'] === 'success') && is_string($report['data'])) ? $report['data'] : '';
}

/**
 * Whether a file's first bytes say it is a HEIC or HEIF photo: the format
 * phones take pictures in, which no browser but Safari shows and the image
 * engine does not read. Read from the ftyp box, never from the name. An AVIF
 * picture names mif1 among its brands too and is not one. Pure.
 *
 * @param string $head the file's first bytes, 64 are enough
 * @return bool
 */
function pg_image_bytes_heic($head)
{
    $head = (string) $head;

    if ((strlen($head) < 12) || (substr($head, 4, 4) !== 'ftyp')) {
        return false;
    }

    // The box: its size, 'ftyp', the main brand, a version, then the brands
    // it is compatible with, four letters each.
    $box = unpack('N', substr($head, 0, 4));
    $brands = str_split(substr($head, 16, max(0, min(strlen($head), (int) $box[1]) - 16)), 4);
    array_unshift($brands, substr($head, 8, 4));

    if (array_intersect($brands, array('avif', 'avis'))) {
        return false;
    }

    return (bool) array_intersect($brands, array('heic', 'heix', 'heim', 'heis', 'hevc', 'hevx', 'hevm', 'hevs', 'mif1', 'msf1'));
}

/**
 * pg_image_bytes_heic() for a file on the disk; false for one that cannot be
 * read.
 *
 * @param string $path
 * @return bool
 */
function pg_image_file_heic($path)
{
    $path = (string) $path;

    return ($path !== '') && is_file($path) && pg_image_bytes_heic((string) @file_get_contents($path, false, null, 0, 64));
}

/**
 * What a door that takes pictures says of a HEIC photo: why it is refused
 * and what to do.
 *
 * @param string $name the file's name as sent
 * @return string plain text
 */
function pg_image_heic_refusal($name)
{
    return lang(array(
        'string' => '{var:1} is a HEIC photo, which most browsers cannot show. Save it as a JPEG and add it again. On an iPhone, "Most Compatible" in the Camera settings takes new photos as JPEG.',
        'vars'   => array(pg_basename((string) $name))));
}

/**
 * Whether a picture's bytes stop before its format says the picture ends: an
 * upload that was cut off, which still tells its width and height and opens
 * half empty. What stands after the end is not looked at. False for bytes of
 * another kind. Pure.
 *
 * @param string $bytes the whole file
 * @return bool
 */
function pg_image_bytes_cut($bytes)
{
    $bytes = (string) $bytes;
    $length = strlen($bytes);

    if (strncmp($bytes, "\x89PNG\r\n\x1A\n", 8) === 0) {
        $at = strrpos($bytes, 'IEND');

        // The checksum of the last chunk follows its name.
        return ($at === false) || ($at + 8 > $length);
    }

    if ((strncmp($bytes, 'RIFF', 4) === 0) && (substr($bytes, 8, 4) === 'WEBP')) {
        $size = unpack('V', substr($bytes, 4, 4));

        return $size[1] + 8 > $length;
    }

    if (strncmp($bytes, "\xFF\xD8\xFF", 3) === 0) {
        // Past the segments before the picture, one of which may hold a
        // thumbnail with an end of its own.
        $at = 2;

        while ($at + 4 <= $length) {

            if ($bytes[$at] !== "\xFF") {
                return false;
            }

            $marker = ord($bytes[$at + 1]);

            if ($marker === 0xFF) {
                $at++;
                continue;
            }

            if ($marker === 0xDA) {
                return strpos($bytes, "\xFF\xD9", $at) === false;
            }

            $size = unpack('n', substr($bytes, $at + 2, 2));
            $at += 2 + $size[1];
        }

        return true;
    }

    if ((strncmp($bytes, 'GIF8', 4) === 0) && ($length >= 13)) {
        $colors = function ($flags) {
            return ($flags & 0x80) ? 3 * (2 << ($flags & 7)) : 0;
        };
        $at = 13 + $colors(ord($bytes[10]));

        while ($at < $length) {

            if ($bytes[$at] === "\x21") {
                $at += 2;
            } elseif (($bytes[$at] === "\x2C") && ($at + 10 <= $length)) {
                $at += 11 + $colors(ord($bytes[$at + 9]));
            } else {
                // The end mark, or something this does not know.
                return $bytes[$at] === "\x2C";
            }

            // The blocks of data, each after its length, a zero closing them.
            while (($at < $length) && ($bytes[$at] !== "\0")) {
                $at += 1 + ord($bytes[$at]);
            }

            if ($at >= $length) {
                return true;
            }

            $at++;
        }

        // Only the end mark is missing, which some programs leave out.
        return $at > $length;
    }

    return false;
}

/**
 * What an application that sent such a picture is told.
 *
 * @return string plain text
 */
function pg_image_cut_refusal()
{
    return lang('The picture was cut off: its bytes end before the picture does. Send the whole file again.');
}

/**
 * Takes the HEIC photos out of a multipart file[] field, so the rest of a
 * batch is stored and each of them is named with its reason.
 *
 * @param array $files $_FILES['file'] (name, tmp_name, size, error lists)
 * @return array files (the same lists without them), failed (name, message,
 *               final: sending the same file again cannot help)
 */
function pg_image_heic_split($files)
{
    $failed = array();

    foreach ((array) ($files['tmp_name'] ?? array()) as $index => $path) {

        if (!is_string($path) || !pg_image_file_heic($path)) {
            continue;
        }

        $name = (string) ($files['name'][$index] ?? '');
        $failed[] = array('name' => $name, 'message' => pg_image_heic_refusal($name), 'final' => true);

        foreach (array_keys($files) as $list) {
            if (is_array($files[$list])) {
                unset($files[$list][$index]);
            }
        }
    }

    return array('files' => $files, 'failed' => $failed);
}

/**
 * A GD image from a picture's bytes, or false.
 *
 * WebP bytes GD cannot decode (animated, cut short) are not handed to it
 * (pg_image_webp_gd_readable()), on every PHP version: before 8.2 they are a
 * fatal error, and from 8.6 the bundled GD decodes an animation's first
 * frame, which would give an animated WebP a still's answer.
 * imagecreatefromstring() reads WebP only from PHP 7.3; before it a WebP is
 * decoded with imagecreatefromwebp(), from $path when the bytes are that
 * file's, else from a temporary copy.
 *
 * @param string $binary
 * @param string $path the file the bytes were read from, if any
 * @return resource|\GdImage|false
 */
function pg_image_from_string($binary, $path = '')
{
    $binary = (string) $binary;

    if (($binary === '') || !function_exists('imagecreatefromstring')) {
        return false;
    }

    $webp = (substr($binary, 0, 4) === 'RIFF') && (substr($binary, 8, 4) === 'WEBP');

    if ($webp && !pg_image_webp_gd_readable($binary)) {
        return false;
    }

    $image = @imagecreatefromstring($binary);

    if (($image !== false) || !$webp || (PHP_VERSION_ID >= 70300) || !function_exists('imagecreatefromwebp')) {
        return $image;
    }

    if (($path !== '') && is_file($path)) {
        return @imagecreatefromwebp($path);
    }

    $copy = @tempnam(sys_get_temp_dir(), 'pg_webp_');

    if ($copy === false) {
        return false;
    }

    $image = (@file_put_contents($copy, $binary) === strlen($binary)) ? @imagecreatefromwebp($copy) : false;

    @unlink($copy);

    return $image;
}


/**
 * Get the dominant color area of an image file.
 * Works for raster formats (jpg, png, gif, webp).
 * Returns the most frequent color in hex format (e.g. "#aabbcc").
 *
 * @param string $file_path Full path to the image file.
 * @return string Hex color code.
 */
function get_dominant_area_color($file_path)
{
    // Fallback color if image is unreadable
    $fallback = '#9696968e';

    // Load image from file
    $image_data = @file_get_contents($file_path);
    if ($image_data === false) {
        return $fallback;
    }

    $image = pg_image_from_string($image_data, $file_path);
    if ($image === false) {
        return $fallback;
    }

    $width = imagesx($image);
    $height = imagesy($image);

    // Sampling resolution (lower = faster, less accurate)
    $sample_step = max(1, round(min($width, $height) / 50));
    $color_count = array();

    // A palette image (GIF, 8-bit PNG) answers imagecolorat() with a palette
    // index, not a colour: its colour is looked up in the palette.
    $palette = !imageistruecolor($image);
    $transparent = $palette ? imagecolortransparent($image) : -1;

    // Loop through pixels with sampling
    for ($x = 0; $x < $width; $x += $sample_step) {
        for ($y = 0; $y < $height; $y += $sample_step) {
            $rgb = imagecolorat($image, $x, $y);

            if ($palette) {
                if ($rgb === $transparent) {
                    continue;
                }

                $c = imagecolorsforindex($image, $rgb);
                $r = $c['red'];
                $g = $c['green'];
                $b = $c['blue'];
                $alpha = $c['alpha'];
            } else {
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $alpha = ($rgb >> 24) & 0x7F;
            }

            // A fully transparent pixel shows what is behind the picture
            // (the background of a logo), not the picture's colour.
            if ($alpha >= 127) {
                continue;
            }

            // Round color to reduce noise (group similar tones). Rounding pushes
            // values from 240 up to 256, which is one past a byte, so clamp.
            $r = min(255, round($r / 32) * 32);
            $g = min(255, round($g / 32) * 32);
            $b = min(255, round($b / 32) * 32);

            $hex = sprintf("#%02x%02x%02x", $r, $g, $b);

            if (!isset($color_count[$hex])) {
                $color_count[$hex] = 0;
            }
            $color_count[$hex]++;
        }
    }

    if (!$color_count) {
        return $fallback;
    }

    // Sort by frequency
    arsort($color_count);
    reset($color_count);

    // Return most frequent color
    return key($color_count);
}


/**
 * Whether the config row carries the image limit columns (2026.4.4).
 *
 * Same pattern as pg_page_noindex_ready(): an install that took the code but
 * not the database upgrade keeps working on the shipped defaults, and the
 * settings screen hides the block rather than saving into columns that are
 * not there.
 *
 * All six columns are probed, because the upgrade runs six separate ALTERs and
 * a run that stopped half way would otherwise look complete.
 *
 * @param bool $recheck skip the static cache (the installer creates the
 *                      columns inside a request that already loaded this file)
 * @return bool
 */
function pg_image_settings_ready($recheck = false)
{
    static $cached = null;

    if ($cached !== null && !$recheck) {
        return $cached;
    }

    $cached = false;

    if (!isset(db::$con) || !db::$con) {
        return false;
    }

    $result = @mysqli_query(
        db::$con,
        "SHOW COLUMNS FROM config
         WHERE Field IN (
            'image_product_optimize',
            'image_product_max_dimension',
            'image_product_min_dimension',
            'image_file_resize_trigger',
            'image_file_max_dimension',
            'image_resize_quality')");

    $cached = ($result && @mysqli_num_rows($result) == 6);

    return $cached;
}


/**
 * Whether the config row carries the image delivery columns (2026.11.0,
 * 11.0.9): which modern formats are offered and the quality of each.
 *
 * Probed apart from pg_image_settings_ready(): an install that has the
 * 2026.4.4 columns and not these keeps its image limits, and the delivery
 * part of the card is hidden until the upgrade has run.
 *
 * @param bool $recheck skip the static cache
 * @return bool
 */
function pg_image_delivery_ready($recheck = false)
{
    static $cached = null;

    if ($cached !== null && !$recheck) {
        return $cached;
    }

    $cached = false;

    if (!isset(db::$con) || !db::$con) {
        return false;
    }

    $result = @mysqli_query(
        db::$con,
        "SHOW COLUMNS FROM config
         WHERE Field IN (
            'image_derivative_formats',
            'image_quality_webp',
            'image_quality_avif')");

    $cached = ($result && @mysqli_num_rows($result) == 3);

    return $cached;
}


/**
 * The image limits the operator set on the settings screen.
 *
 * Read once per request. Every value is clamped here rather than at the call
 * sites: a ceiling of zero would scale every photo to nothing, and a minimum
 * above the ceiling would warn about every image the software just produced.
 *
 * @param bool $recheck skip the static cache
 * @return array
 */
function pg_image_settings($recheck = false)
{
    static $cached = null;

    if ($cached !== null && !$recheck) {
        return $cached;
    }

    // Shipped defaults, used as-is until the upgrade has run.
    //
    // 2400 px on the long edge is well above what a product page displays and
    // still leaves room to zoom, while taking a typical 8 MP camera photo from
    // megabytes to a few hundred kilobytes. 500 px is the floor Google
    // Merchant Center announced for 2027, so an image under it is worth
    // saying something about even though nothing here can invent detail.
    $settings = array(
        'product_optimize'      => 1,
        'product_max_dimension' => 2400,
        'product_min_dimension' => 500,
        'file_resize_trigger'   => 2560,
        'file_max_dimension'    => 1920,
        'resize_quality'        => 82,
        'derivative_formats'    => 3,
        'quality_webp'          => 80,
        'quality_avif'          => 50,
        'upload_max_dimension'  => 0);

    if (pg_image_settings_ready($recheck)) {

        $row = db_item(
            "SELECT
                image_product_optimize,
                image_product_max_dimension,
                image_product_min_dimension,
                image_file_resize_trigger,
                image_file_max_dimension,
                image_resize_quality
            FROM config
            LIMIT 1");

        if ($row) {
            $settings['product_optimize']      = (int) $row['image_product_optimize'];
            $settings['product_max_dimension'] = (int) $row['image_product_max_dimension'];
            $settings['product_min_dimension'] = (int) $row['image_product_min_dimension'];
            $settings['file_resize_trigger']   = (int) $row['image_file_resize_trigger'];
            $settings['file_max_dimension']    = (int) $row['image_file_max_dimension'];
            $settings['resize_quality']        = (int) $row['image_resize_quality'];
        }
    }

    $settings['product_optimize']      = $settings['product_optimize'] ? 1 : 0;
    $settings['product_max_dimension'] = max(200, min(20000, $settings['product_max_dimension']));
    $settings['product_min_dimension'] = max(0,   min($settings['product_max_dimension'], $settings['product_min_dimension']));
    $settings['file_max_dimension']    = max(200, min(20000, $settings['file_max_dimension']));
    $settings['resize_quality']        = max(40,  min(100,   $settings['resize_quality']));

    // The trigger is what decides whether the shrink button appears at all, so
    // it can never sit below the ceiling: that would offer to "shrink" an
    // image the shrink would leave exactly as it is.
    $settings['file_resize_trigger'] = max($settings['file_max_dimension'], min(20000, $settings['file_resize_trigger']));

    // How derivatives are delivered (includes/image_engine.php). Clamped by
    // the same function get_file.php uses on its own read of the row, so the
    // markup and the files it asks for never disagree.
    if (pg_image_delivery_ready($recheck)) {

        $row = db_item(
            "SELECT
                image_derivative_formats,
                image_quality_webp,
                image_quality_avif
            FROM config
            LIMIT 1");

        if ($row) {
            $settings['derivative_formats'] = (int) $row['image_derivative_formats'];
            $settings['quality_webp']       = (int) $row['image_quality_webp'];
            $settings['quality_avif']       = (int) $row['image_quality_avif'];
        }
    }

    // The upload size cap (2026.11.0, 11.0.142): off until the column exists
    // and the operator sets it.
    if (pg_schema_has('config', 'image_upload_max_dimension')) {

        $row = db_item("SELECT image_upload_max_dimension FROM config LIMIT 1");

        if ($row) {
            $settings['upload_max_dimension'] = (int) $row['image_upload_max_dimension'];
        }
    }

    $settings['upload_max_dimension'] = pg_image_upload_cap_clamp($settings['upload_max_dimension']);

    $delivery = pg_image_delivery_settings(array(
        'image_derivative_formats' => $settings['derivative_formats'],
        'image_quality_webp'       => $settings['quality_webp'],
        'image_quality_avif'       => $settings['quality_avif'],
        'image_resize_quality'     => $settings['resize_quality']));

    $settings['derivative_formats'] = pg_image_delivery_bits($delivery);
    $settings['quality_webp']       = $delivery['quality']['webp'];
    $settings['quality_avif']       = $delivery['quality']['avif'];
    $settings['delivery']           = $delivery;

    $cached = $settings;

    return $cached;
}


/**
 * The delivery settings of derivatives (pg_image_delivery_settings()) as the
 * operator set them: formats offered, quality of each.
 *
 * @return array formats, quality
 */
function pg_image_delivery()
{
    $settings = pg_image_settings();

    return $settings['delivery'];
}


/**
 * The modern formats the responsive markup offers: written by this server
 * and switched on by the operator.
 *
 * @return array webp, avif => bool
 */
function pg_image_delivery_formats()
{
    return pg_image_derivative_offered(pg_image_derivative_formats(pg_image_derivative_directory()), pg_image_delivery());
}


/**
 * The upload size cap as stored (config.image_upload_max_dimension, 2026.11.0,
 * 11.0.142) held to what the engine can use: 0 (or anything that is not a
 * positive number) is off; otherwise the longest edge, between 200 and 20000
 * px like the other image ceilings.
 *
 * @param mixed $value
 * @return int
 */
function pg_image_upload_cap_clamp($value)
{
    $value = is_numeric($value) ? (int) $value : 0;

    if ($value <= 0) {
        return 0;
    }

    return max(200, min(20000, $value));
}


/**
 * Whether a picture of this size is shrunk by the cap: only when its longest
 * edge is above it. A picture at or under the cap is stored byte for byte,
 * so the cap never recompresses what it does not make smaller.
 *
 * @param int $cap    pg_image_upload_cap_clamp()
 * @param int $width
 * @param int $height
 * @return bool
 */
function pg_image_upload_cap_wanted($cap, $width, $height)
{
    return ((int) $cap > 0) && (max((int) $width, (int) $height) > (int) $cap);
}


/**
 * Shrinks an uploaded picture whose longest edge is above the cap, in place,
 * in its own format, through the image engine (EXIF orientation turned into
 * pixels, the result written only when it is lighter). The uploaded file
 * stays the master that derivatives are made from; the cap only keeps a
 * phone or camera original from becoming that master at full size.
 *
 * @param string $file_path the stored file
 * @param int    $cap       pg_image_upload_cap_clamp(); 0 does nothing
 * @param int    $quality   resize quality (pg_image_settings() resize_quality)
 * @return array|null the engine's report, null when nothing was asked of it
 *                    (cap off, not a picture, not above the cap)
 */
function pg_image_upload_cap_apply($file_path, $cap, $quality)
{
    $cap = pg_image_upload_cap_clamp($cap);

    if ($cap === 0) {
        return null;
    }

    $size = @getimagesize($file_path);

    if (!is_array($size) || !pg_image_upload_cap_wanted($cap, $size[0] ?? 0, $size[1] ?? 0)) {
        return null;
    }

    // A 24 megapixel photo takes a couple of seconds to resample.
    pg_time_limit(120);

    $report = pg_process_image_file($file_path, array(
        'max_dimension' => $cap,
        'quality'       => (int) $quality));

    @clearstatcache(true, $file_path);

    return $report;
}


/**
 * What an upload's answer says of the cap's work, so the person who sent the
 * picture is told that the stored one is smaller. Pure.
 *
 * @param array|null $report pg_image_upload_cap_apply()
 * @param int        $cap    pg_image_settings() upload_max_dimension
 * @return array shrunk (whether the stored picture was made smaller),
 *               shrunk_to (the cap in px, 0 when it was not)
 */
function pg_image_upload_cap_answer($report, $cap)
{
    $shrunk = is_array($report) && ($report['status'] === 'success') && !empty($report['resized']);

    return array('shrunk' => $shrunk, 'shrunk_to' => $shrunk ? pg_image_upload_cap_clamp($cap) : 0);
}


/**
 * Store a picture converted to another format under its new name and remove
 * the file it was made from: the bytes go to a temporary name beside the
 * target and are renamed over it, and the source is deleted only once the
 * target is there. A failed write leaves the source as it was and no target,
 * so a file's bytes always match its name's extension (a JPEG name never
 * holds WebP bytes, docs/memory/platform/image-same-address-why.md).
 *
 * @param string $source_path the file the bytes were made from
 * @param string $target_path where the converted picture is stored
 * @param string $data        the converted bytes
 * @return bool whether the target holds the bytes and the source is gone
 */
function pg_image_store_converted($source_path, $target_path, $data)
{
    $data = (string) $data;

    if (($data === '') || ((string) $target_path === '') || ($target_path === $source_path)) {
        return false;
    }

    if (!pg_image_derivative_put($target_path, $data)) {
        return false;
    }

    @unlink($source_path);
    @clearstatcache(true, $source_path);
    @clearstatcache(true, $target_path);

    return true;
}


/**
 * The pixel size of a file row, from the cached columns when they are filled
 * and from the file itself when they are not.
 *
 * files.image_width / image_height were added as a cache in 2026.1.25: reading
 * a JPEG header per row turns a file list into hundreds of disk seeks, which
 * on a network-mounted or synced folder is the difference between a screen
 * that opens and one that does not. A row measured here is written back, so
 * each file is opened once ever.
 *
 * @param array $file row with id, name and the two cached columns
 * @return array width, height — zeros when the file cannot be measured
 */
function pg_file_image_dimensions($file)
{
    if (isset($file['image_width'], $file['image_height'])
        && ($file['image_width'] !== null) && ($file['image_width'] !== '')
        && ($file['image_height'] !== null) && ($file['image_height'] !== '')
    ) {
        return array((int) $file['image_width'], (int) $file['image_height']);
    }

    // Never fetched from the object store here: a list measures many files.
    // The displayed size, EXIF orientation applied, as every writer of the
    // pixels reports it (pg_image_display_size()).
    $path = function_exists('pg_file_present_path') ? pg_file_present_path($file) : FILE_DIRECTORY_PATH . '/' . $file['name'];

    list($width, $height) = ($path !== '') ? pg_image_display_size($path) : array(0, 0);

    if (($width > 0) && ($height > 0) && isset($file['id'])) {
        db("UPDATE files
            SET image_width = '" . $width . "', image_height = '" . $height . "'
            WHERE id = '" . e($file['id']) . "'");
    }

    return array($width, $height);
}


/**
 * Whether the file screens should offer to shrink this image.
 *
 * Dimensions decide it, not bytes. A 6000 px photo saved at low quality can be
 * under a megabyte and is still six times wider than any page that shows it,
 * while a 1200 px PNG screenshot can be heavy and has nothing to gain from
 * losing pixels.
 *
 * @param int $width
 * @param int $height
 * @return bool
 */
function pg_image_can_be_resized($width, $height)
{
    $settings = pg_image_settings();

    return (max((int) $width, (int) $height) > $settings['file_resize_trigger']);
}


/**
 * Calculate how much an image file can be optimizeable.
 *
 * Estimates the saving by compressing the file without writing it, and
 * returns the percent as an integer (10 for 10%); the file screens print it
 * through lang('{var:1}%') so the sign sits where the panel language puts it.
 *
 * Expensive — it decodes and recompresses the whole image.
 * files.optimization_percent keeps an answer once one is known; nothing
 * should call it in a loop over many files.
 *
 * @param string $file_path Full path to the image file
 * @return int Percentage, 0 when the image cannot be processed
 */
function calculate_optimizable_percent($file_path)
{
    $report = pg_process_image_file($file_path, array('write' => false));

    if ($report['status'] !== 'success') {
        return 0;
    }

    return (int) $report['percent'];
}


/**
 * Optimize an image and hand back the bytes without touching the file.
 *
 * Kept for callers written before pg_process_image_file() existed. New code
 * calls the engine directly, so that it can also ask for a resize and read
 * what actually happened.
 *
 * @param string $file_path Full path to the image file
 * @return string|false Optimized binary image data or false on failure
 */
function optimize_this_image($file_path)
{
    $report = pg_process_image_file($file_path, array('write' => false));

    if ($report['status'] !== 'success') {
        return false;
    }

    return $report['data'];
}


/* ---------------------------------------------------------------------------
 * Responsive <img> markup
 *
 * An image the visual designer places is written with the derivatives
 * get_file.php makes (includes/image_engine.php): a srcset of the fixed widths
 * in the file's own format on the <img>, and, for the designer's Image
 * element, AVIF and WebP <source>s in a <picture> around it. The browser picks
 * the smallest file that fills the slot, in the best format it reads.
 *
 * Only a file of this site's file manager is described: its address is read
 * back to a files row and its pixel width from the file. Anything else (an
 * external picture, a bound ^^token^^, an SVG, a GIF, an animated PNG or
 * WebP) is left as it was.
 *
 * The page's first image is fetched first (fetchpriority="high") and every
 * later one waits until it is near the viewport (loading="lazy"), unless the
 * node says how it loads. That part only runs while a page body is written
 * (generate_style_code_from_tree()), where "first" means first on the page.
 * ------------------------------------------------------------------------- */

/**
 * The file manager file an image address points at, or '' for anything else.
 *
 * Accepted: the name relative to the site ("photo.jpg", "{path}photo.jpg"),
 * under the site's path ("/photo.jpg", "/site/photo.jpg"), and the same as a
 * full address on one of this site's host names. A file has no folder in its
 * address, so a second path segment is somewhere else. A query string is
 * allowed (a cache buster), a fragment is ignored. An address whose query
 * asks for a derivative (w or f, get_file.php) is that copy, not the file:
 * the file's widths would make a picture chosen at 480 px as wide as the
 * window.
 *
 * @param string $src   the address as the node holds it
 * @param string $path  the site's path, PATH ('/' or '/site/')
 * @param array  $hosts the site's host names, lower case
 * @return string the file name, decoded
 */
function pg_img_local_file_name($src, $path, $hosts)
{
    $src = trim((string) $src);

    // A token, a template placeholder or anything that could not be a plain
    // address.
    if (($src === '') || preg_match('/\^\^|\{\{|[<>"\s,\\\\]/', $src)) {
        return '';
    }

    $hash = strpos($src, '#');

    if ($hash !== false) {
        $src = substr($src, 0, $hash);
    }

    $question = strpos($src, '?');
    $address = ($question !== false) ? substr($src, 0, $question) : $src;

    if (($question !== false) && preg_match('/(?:^|&|&amp;)(?:w|f)=/i', substr($src, $question + 1))) {
        return '';
    }

    $path = '/' . trim((string) $path, '/') . '/';
    $path = ($path === '//') ? '/' : $path;

    if (stripos($address, '{path}') === 0) {
        $address = $path . substr($address, 6);
    }

    if (preg_match('#^(?:https?:)?//([^/]+)(/.*)?$#i', $address, $match)) {

        $host = strtolower(preg_replace('/:\d+$/', '', $match[1]));

        if (!in_array($host, $hosts, true)) {
            return '';
        }

        $address = isset($match[2]) ? $match[2] : '/';

    } elseif (preg_match('#^[a-z][a-z0-9+.-]*:#i', $address)) {
        // data:, mailto: and the like.
        return '';
    }

    if (substr($address, 0, 1) === '/') {

        if (strpos($address, $path) !== 0) {
            return '';
        }

        $address = substr($address, strlen($path));
    }

    if (($address === '') || (strpos($address, '/') !== false)) {
        return '';
    }

    return rawurldecode($address);
}


/**
 * One derivative's address: the image's own address with w and f added.
 *
 * @param string $src          the image's address, without a fragment
 * @param int    $width        the derivative's width
 * @param int    $source_width the file's own width; at it, no w is asked
 * @param string $format       webp, avif or '' for the file's own format
 * @return string
 */
function pg_img_derivative_url($src, $width, $source_width, $format)
{
    $query = array();

    if ((int) $width < (int) $source_width) {
        $query[] = 'w=' . (int) $width;
    }

    if ($format !== '') {
        $query[] = 'f=' . $format;
    }

    if (!$query) {
        return $src;
    }

    return $src . ((strpos($src, '?') === false) ? '?' : '&') . implode('&', $query);
}


/**
 * The srcset of an image in its own format and of each <source>.
 *
 * Every fixed width below the file's own is a candidate, and the file itself
 * at its full width closes the <img>'s list: never larger than what was there
 * before. A <source> stops at the widest fixed width, because a format change
 * of a 6000 px photo is a long encode for a picture no screen shows whole; a
 * file at most that wide is offered whole in the new format.
 *
 * A format is offered only when this server writes it and the operator has
 * it switched on (pg_image_delivery_formats()), and the file is not in it
 * already.
 *
 * @param string $src              the image's address, without a fragment
 * @param int    $source_width     the file's displayed width
 * @param string $source_extension lower case
 * @param array  $formats          webp, avif => bool
 * @param bool   $whole            the file itself closes the <img>'s list;
 *                                 false ends it at the widest fixed width when
 *                                 the file is wider (a photo sent through a
 *                                 form is a camera's own file: a window of
 *                                 2880 device pixels asked for every tile of
 *                                 a list as it was sent)
 * @return array srcset ('' when the file is no wider than the narrowest
 *               width), sources (MIME type => srcset, AVIF first), width
 */
function pg_img_responsive_sets($src, $source_width, $source_extension, $formats, $whole = true)
{
    $source_width = (int) $source_width;
    $widths = array();

    foreach (pg_image_derivative_page_widths() as $width) {
        if ($width < $source_width) {
            $widths[] = $width;
        }
    }

    $sets = array('srcset' => '', 'sources' => array(), 'width' => $source_width);

    if ($source_width < 1) {
        return $sets;
    }

    if ($widths) {
        $own = array();

        foreach ($widths as $width) {
            $own[] = pg_img_derivative_url($src, $width, $source_width, '') . ' ' . $width . 'w';
        }

        if ($whole || ($source_width <= max(pg_image_derivative_widths()))) {
            $own[] = $src . ' ' . $source_width . 'w';
        }

        $sets['srcset'] = implode(', ', $own);
    }

    $widest = max(pg_image_derivative_widths());

    foreach (array('avif' => 'image/avif', 'webp' => 'image/webp') as $format => $type) {

        if (empty($formats[$format]) || ($format === $source_extension)) {
            continue;
        }

        $candidates = array();

        foreach ($widths as $width) {
            $candidates[] = pg_img_derivative_url($src, $width, $source_width, $format) . ' ' . $width . 'w';
        }

        if ($source_width <= $widest) {
            $candidates[] = pg_img_derivative_url($src, $source_width, $source_width, $format) . ' ' . $source_width . 'w';
        }

        $sets['sources'][$type] = implode(', ', $candidates);
    }

    return $sets;
}


/**
 * The sizes attribute: how wide the image is drawn.
 *
 * A width set on the node in pixels is the answer. Without one the image is
 * at most as wide as the window and at most as wide as the file: the browser
 * picks a file no larger than the one it fetched before.
 *
 * It also keeps the layout as it was. With w descriptors the browser lays out
 * an image that has no CSS width at the size sizes names, not at the file's
 * own size; naming the file's width as the ceiling keeps that size wherever
 * the window is wider than the file.
 *
 * auto (the width the layout gives the image, where the browser knows it)
 * comes first only for a lazy image whose CSS width fills its box
 * (pg_img_fills_width()) and whose height is set by its markup or its own
 * ratio box (pg_img_height_given()): there the layout does not depend on
 * the file, and a catalog card 300 px wide is sent a 480 px file instead of
 * one as wide as the window. The browser lays an auto-sized image out at
 * 300 x 150 px (contain-intrinsic-size), ignoring the file's size: without
 * a CSS width it is 300 px wide, without a height 150 px tall, so auto is
 * never used there.
 *
 * A pixel width on an image that shrinks to its box (pg_img_shrinks():
 * img-fluid, the Image element's default) is drawn at most that wide and
 * at most as wide as the window: a phone draws it at the column's width,
 * and "Npx" alone sent it the file for N px at its pixel density.
 *
 * @param string $width         the node's width ('48', '48px', '50%', '')
 * @param int    $natural_width the file's displayed width
 * @param bool   $auto          lazy, its CSS width fills its box, and its
 *                              height is given
 * @param bool   $shrinks       its CSS max-width is its box (pg_img_shrinks())
 * @param int    $spill         pixels a box may be wider than the window: a
 *                              classic theme's row stands 15 px out on each
 *                              side, and a box as wide as its photo (a
 *                              masonry tile) came out that much narrower
 * @return string
 */
function pg_img_sizes($width, $natural_width, $auto = false, $shrinks = false, $spill = 0)
{
    $width = trim((string) $width);

    if (preg_match('/^([0-9]{1,5})(?:px)?$/i', $width, $match) && ((int) $match[1] > 0)) {
        $pixels = (int) $match[1];

        return $shrinks ? '(max-width: ' . $pixels . 'px) 100vw, ' . $pixels . 'px' : $pixels . 'px';
    }

    $natural_width = (int) $natural_width;

    if ($spill > 0 && $natural_width > 0) {
        return ($auto ? 'auto, ' : '') . '(max-width: ' . max(0, $natural_width - $spill) . 'px) calc(100vw + ' . (int) $spill . 'px), ' . $natural_width . 'px';
    }

    $sizes = ($natural_width < 1) ? '100vw' : '(max-width: ' . $natural_width . 'px) 100vw, ' . $natural_width . 'px';

    return $auto ? 'auto, ' . $sizes : $sizes;
}


/**
 * The most pixels an image can be drawn wide: its file's width, or the
 * max-width in pixels its style attribute sets when that is less. A photo of
 * 4000 px shown at 160 px at most (a comment's) was sent a copy as wide as
 * the window. Pure.
 *
 * @param string $tag           the <img> tag
 * @param int    $natural_width the file's displayed width
 * @return int
 */
function pg_img_tag_drawn_width($tag, $natural_width)
{
    $natural_width = (int) $natural_width;

    if (preg_match('/(?:^|;)\s*max-width\s*:\s*([0-9]{1,5})px\s*(?:;|$)/i', pg_img_tag_attr($tag, 'style'), $match) && ((int) $match[1] > 0)) {
        return ($natural_width < 1) ? (int) $match[1] : min($natural_width, (int) $match[1]);
    }

    return $natural_width;
}


/**
 * How a designer image's width or height prop is written. A whole number is
 * the width / height attribute: it is in pixels and keeps the image's layout
 * box before the file arrives. Anything else is CSS with its own unit
 * ('50%', '12rem', '120px', 'auto'); a bare decimal is taken as pixels
 * (pg_designer_css_length()), so a style never carries a number without a
 * unit (a browser drops that).
 * A prop the editor takes as false (the number 0, false, no value) is no
 * size; the string '0' is one (pg_designer_prop_text()).
 * The editor writes the same (_sdImgDim() in style_designer.js).
 *
 * @param mixed $value the node's width or height prop
 * @return array{attr: string, css: string} at most one of them is not ''
 */
function pg_img_dimension($value)
{
    $value = pg_designer_prop_text($value);

    if ($value === '') {
        return array('attr' => '', 'css' => '');
    }

    if (preg_match('/^[0-9]+$/', $value)) {
        return array('attr' => $value, 'css' => '');
    }

    return array('attr' => '', 'css' => pg_designer_css_length($value));
}


/**
 * The address of the no-image placeholder (assets/images/no-image.svg), the
 * picture a missing or failed image shows on the page.
 *
 * @return string
 */
function pg_img_no_image_url()
{
    return (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/')
        . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software')
        . '/assets/images/no-image.svg';
}


/**
 * Give every <img> of a piece of HTML whose src is empty and which carries
 * a data-pg-fallback its fallback as the address. A bound picture's token
 * is filled in after the page is drawn; a cart line of a product with no
 * image fills it in empty, and an empty src showed the browser's broken
 * glyph. The used data-pg-fallback is removed, so the handler does not try
 * it a second time.
 *
 * @param string $html
 * @return string
 */
function pg_img_empty_src_fallback($html)
{
    if (!is_string($html) || (strpos($html, 'data-pg-fallback') === false)) {
        return $html;
    }

    return preg_replace_callback('~<img\b[^>]*>~i', function ($match) {

        $tag = $match[0];

        if (!pg_img_tag_quotes_closed($tag) || !preg_match('~\ssrc\s*=\s*(?:""|\'\')~i', $tag)) {
            return $tag;
        }

        if (!preg_match('~\sdata-pg-fallback\s*=\s*"([^"]+)"~i', $tag, $fallback)) {
            return $tag;
        }

        $tag = str_replace($fallback[0], '', $tag);

        $address = $fallback[1];

        return preg_replace_callback('~(\ssrc\s*=\s*)(?:""|\'\')~i', function ($src) use ($address) {
            return $src[1] . '"' . $address . '"';
        }, $tag, 1);

    }, $html);
}


/**
 * The onerror code of a designer image: it swaps the image to the address
 * in its data-pg-fallback attribute (the no-image placeholder) and
 * removes that attribute first, so a placeholder that fails as well is not
 * tried again. The code carries no address and never writes "onerror=":
 * crawlers request a path-like handler value as a relative URL, and an
 * "onerror=" in a URL is a cross-site scripting signature for the firewall
 * (waf.php, xss-handler).
 *
 * @param bool $responsive true when a srcset or <picture> <source>s may
 *                         outrank src: they are removed before the swap
 * @return string JavaScript, not yet escaped for the attribute
 */
function pg_img_fallback_handler($responsive)
{
    $code = "var f=this.getAttribute('data-pg-fallback');if(!f)return;this.removeAttribute('data-pg-fallback');";

    if ($responsive) {
        $code .= "var p=this.parentNode;if(p&&p.nodeName==='PICTURE'){var s;while((s=p.querySelector('source')))p.removeChild(s);}this.removeAttribute('srcset');";
    }

    return $code . 'this.src=f';
}


/**
 * Whether an image's classes keep it no wider than its box: Bootstrap's
 * img-fluid and img-thumbnail (max-width: 100%) and mw-100.
 *
 * @param string $class the class attribute
 * @return bool
 */
function pg_img_shrinks($class)
{
    return (bool) preg_match('/(?:^|\s)(?:img-fluid|img-thumbnail|mw-100)(?:\s|$)/', (string) $class);
}


/**
 * Whether an image's classes give it a CSS width that fills its box:
 * Bootstrap's w-100 and the card image classes (width: 100%). img-fluid is
 * only a max-width, and the image's own size still decides below it.
 *
 * @param string $class the class attribute
 * @return bool
 */
function pg_img_fills_width($class)
{
    return (bool) preg_match('/(?:^|\s)(?:w-100|card-img|card-img-top|card-img-bottom)(?:\s|$)/', (string) $class);
}


/**
 * Whether an <img> tag's own markup gives it a height: a height attribute
 * that is a whole number above 0, or a style declaring height or
 * aspect-ratio with a value other than auto. A declaration counts only at
 * its start, so max-height, min-height and line-height do not.
 *
 * sizes="auto" needs it: the browser's stylesheet gives such an image
 * contain: size and contain-intrinsic-size 300px 150px (both !important),
 * so the file's own size and ratio are ignored and an image with no height
 * of its own is drawn 150 px tall. Heights from a stylesheet are not seen.
 * Bootstrap's img-fluid and img-thumbnail set height: auto, which outranks
 * the height attribute (a presentational hint), so with one of them in the
 * tag's class only an inline style gives a height.
 *
 * @param string $tag the <img> tag, with its class
 * @return bool
 */
function pg_img_height_given($tag)
{
    $tag = (string) $tag;
    $auto_height = (bool) preg_match('/(?:^|\s)(?:img-fluid|img-thumbnail)(?:\s|$)/', pg_img_tag_attr($tag, 'class'));

    if (!$auto_height && preg_match('/^[0-9]+$/', trim(pg_img_tag_attr($tag, 'height'))) && ((int) pg_img_tag_attr($tag, 'height') > 0)) {
        return true;
    }

    if (!preg_match_all('/(?:^|;)\s*(?:height|aspect-ratio)\s*:\s*([^;]*)/i', pg_img_tag_attr($tag, 'style'), $matches)) {
        return false;
    }

    foreach ($matches[1] as $value) {
        $value = strtolower(trim(preg_replace('/\s*!important\s*$/i', '', $value)));

        if (($value !== '') && ($value !== 'auto')) {
            return true;
        }
    }

    return false;
}


/**
 * The file manager file an image address points at, when it is one that can
 * have derivatives: a JPEG, PNG or WebP that is not an ERP document. '' for
 * anything else. Host names and path come from this request.
 *
 * @param string $src        the address as written, without a fragment
 * @param array  $extensions the formats asked for
 * @return string
 */
function pg_img_file_name($src, $extensions = array('jpg', 'jpeg', 'png', 'webp'))
{
    $hosts = array();

    foreach (array('HOSTNAME_SETTING', 'HOSTNAME') as $constant) {
        if (defined($constant) && (constant($constant) !== '')) {
            $hosts[] = strtolower(preg_replace('/:\d+$/', '', (string) constant($constant)));
        }
    }

    $name = pg_img_local_file_name($src, defined('PATH') ? PATH : '/', array_values(array_unique($hosts)));

    if ($name === '') {
        return '';
    }

    $extension = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));

    // ERP documents get no derivatives (get_file.php); a GIF
    // may be animated, which the engine leaves as it is. An animated PNG or
    // WebP is told by its bytes in pg_img_responsive().
    if (!in_array($extension, $extensions, true) || (strncasecmp($name, 'erp-', 4) === 0)) {
        return '';
    }

    return $name;
}


/**
 * The files rows of these names, read with one query for the names not
 * asked about before in this request: name => row, or false when there is
 * no such file. form_photo tells a photo of a form's image field or of a
 * comment from the other attachments (pg_record_file_photo_ids(), one query more when there
 * is an attachment among them).
 *
 * @param array $names
 * @return array
 */
function pg_img_file_rows($names)
{
    static $rows = array();

    $connected = class_exists('db', false) && isset(db::$con) && db::$con;
    $missing = array();

    foreach ($names as $name) {
        if (!array_key_exists($name, $rows)) {
            $rows[$name] = false;

            if ($connected) {
                $missing[] = "'" . e($name) . "'";
            }
        }
    }

    if ($missing) {
        $attachments = array();

        foreach (array_chunk($missing, 200) as $chunk) {
            $found = db_items("SELECT id, name, type, attachment, image_width, image_height FROM files WHERE name IN (" . implode(', ', $chunk) . ")");

            foreach ((array) $found as $row) {
                if (array_key_exists($row['name'], $rows)) {
                    $rows[$row['name']] = $row + array('form_photo' => false);

                    if (!empty($row['attachment'])) {
                        $attachments[(int) $row['id']] = $row['name'];
                    }
                }
            }
        }

        // The attachments that have smaller copies: photos of a form's image
        // field and of comments.
        if ($attachments) {
            require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');

            foreach (pg_record_file_photo_ids(array_keys($attachments)) as $id) {
                if (isset($attachments[$id])) {
                    $rows[$attachments[$id]]['form_photo'] = true;
                }
            }
        }
    }

    $out = array();

    foreach ($names as $name) {
        $out[$name] = $rows[$name];
    }

    return $out;
}


/**
 * Read the files rows of many image addresses at once, so the
 * pg_img_responsive() calls that follow ask the database nothing more: a
 * catalog page of 24 products is one query, not 24.
 *
 * @param array $srcs       addresses as written
 * @param array $extensions the formats asked for (pg_img_file_name())
 * @return void
 */
function pg_img_prefetch($srcs, $extensions = array('jpg', 'jpeg', 'png', 'webp'))
{
    $names = array();

    foreach ($srcs as $src) {
        $name = pg_img_file_name(preg_replace('/#.*$/s', '', trim((string) $src)), $extensions);

        if ($name !== '') {
            $names[$name] = true;
        }
    }

    if ($names) {
        pg_img_file_rows(array_keys($names));
    }
}


/**
 * The delivery formats the markup may offer for one picture, given its colour
 * profile.
 *
 * The engine makes no derivative where GD would write it and cannot carry
 * the picture's profile (pg_image_gd_icc_plan(): an unreadable or non-RGB
 * profile, or AVIF output), and every such candidate would be the full-size
 * original. Without Imagick a refused original means no derivative at all;
 * otherwise each modern format GD would write and refuse is left out.
 *
 * @param array $formats webp, avif => bool (pg_image_delivery_formats())
 * @param array $refuse  original, webp, avif => bool: GD would refuse the
 *                       picture's profile for that output
 * @param bool $imagick Imagick is loaded
 * @param array $writers webp, avif => 'imagick', 'gd' or '' (pg_image_format_writer())
 * @return array|null the formats to offer, or null when the picture gets no
 *                    responsive markup at all
 */
function pg_img_profile_formats($formats, $refuse, $imagick, $writers)
{
    if (!$imagick && !empty($refuse['original'])) {
        return null;
    }

    foreach ($formats as $format => $on) {
        if ($on && !empty($refuse[$format]) && (!isset($writers[$format]) || ($writers[$format] !== 'imagick'))) {
            $formats[$format] = false;
        }
    }

    return $formats;
}


/**
 * The responsive sets of an image address, read from the file it points at:
 * null when it is not a file of this site that can have derivatives.
 *
 * One files row (pg_img_file_rows(), shared with pg_img_prefetch()) and one
 * header read per address per request.
 *
 * @param string $src the address as the node holds it
 * @return array|null srcset, sources, width (see pg_img_responsive_sets())
 */
function pg_img_responsive($src)
{
    static $cache = array();

    $src = trim((string) $src);
    $hash = strpos($src, '#');

    if ($hash !== false) {
        $src = substr($src, 0, $hash);
    }

    if (array_key_exists($src, $cache)) {
        return $cache[$src];
    }

    $cache[$src] = null;

    if (!defined('FILE_DIRECTORY_PATH') || !class_exists('db', false) || !isset(db::$con) || !db::$con) {
        return null;
    }

    $name = pg_img_file_name($src);

    if ($name === '') {
        return null;
    }

    // The views of a turning object lie in one picture several times as wide
    // as its box: a copy as wide as the box would show each view in a sixth
    // of it.
    if (stripos($name, '-turn') !== false) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/turning_object.php');

        if (pg_turning_object_set($name)) {
            return null;
        }
    }

    $rows = pg_img_file_rows(array($name));
    $row = $rows[$name];

    // A copy of a form's photo is asked for on the photo's own address, so
    // the visitor who may not open the photo gets no copy either.
    if (!$row || (!empty($row['attachment']) && !$row['form_photo'])) {
        return null;
    }

    $cache[$src] = pg_img_file_sets($src, FILE_DIRECTORY_PATH . '/' . $name, !$row['form_photo']);

    return $cache[$src];
}


/**
 * The responsive sets of a picture in a file of this server, whatever address
 * it is sent at: pg_img_responsive() for a file at its own address, the
 * scoring screen for an entry's photo at the review's.
 *
 * @param string $src   the address, which answers ?w= and ?f= beside what it
 *                      carries
 * @param string $path  the file on disk
 * @param bool   $whole pg_img_responsive_sets(); false for a form's photo
 * @return array|null pg_img_responsive_sets(); null when it gets no copies
 */
function pg_img_file_sets($src, $path, $whole = true)
{
    // An APNG or animated WebP: every derivative would be one still frame
    // (the engine refuses to make them), and a <source> or srcset would send
    // the browser after it instead of the animation.
    if (pg_image_is_animated($path)) {
        return null;
    }

    // A colour profile GD cannot carry (pg_image_gd_icc_plan()): the engine
    // makes no derivative where GD would write it, and those candidates
    // would be the full-size original. Without Imagick a refused original
    // means no responsive markup; otherwise the formats GD would refuse are
    // left out (pg_img_profile_formats()). The file is read only when GD
    // would write something.
    $formats = pg_image_delivery_formats();
    $imagick = class_exists('Imagick');
    $writers = array();
    $gd_writes = !$imagick;

    foreach ($formats as $format => $on) {
        $writers[$format] = ($on && $imagick) ? pg_image_format_writer($format) : '';
        $gd_writes = $gd_writes || ($on && ($writers[$format] !== 'imagick'));
    }

    $refuse = array();

    if ($gd_writes) {

        $icc = pg_image_icc_profile($path);
        $refuse['original'] = (pg_image_gd_icc_plan($icc, (string) pathinfo($path, PATHINFO_EXTENSION)) === 'refuse');

        foreach ($formats as $format => $on) {
            $refuse[$format] = (pg_image_gd_icc_plan($icc, $format) === 'refuse');
        }
    }

    $formats = pg_img_profile_formats($formats, $refuse, $imagick, $writers);

    if ($formats === null) {
        return null;
    }

    list($width, $height) = pg_image_oriented_size($path);

    if (($width < 1) || ($height < 1)) {
        return null;
    }

    $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
    $sets = pg_img_responsive_sets($src, $width, $extension, $formats, $whole);

    if (($sets['srcset'] === '') && !$sets['sources']) {
        return null;
    }

    return $sets;
}


/**
 * The <picture> around an <img> that has <source>s.
 *
 * display:contents takes the <picture> out of the layout: the <img> is laid
 * out as the child of the element around it, as it was before, so flex and
 * grid placement, widths and Bootstrap's utilities on the <img> act as
 * before. Inside a .ratio box (inside=true) the <picture> is the box's child
 * instead, and the <img> must carry w-100 h-100 to fill it.
 *
 * @param string $img     the finished <img> tag
 * @param array  $sources MIME type => srcset
 * @param string $sizes
 * @param string $pad     indentation
 * @param bool   $inside  the <picture> is the child of a .ratio box
 * @return string
 */
function pg_img_picture($img, $sources, $sizes, $pad = '', $inside = false)
{
    $html = '<picture data-pg-picture' . ($inside ? '' : ' style="display:contents"') . '>' . "\n";

    foreach ($sources as $type => $srcset) {
        $html .= $pad . '    <source type="' . h($type) . '" srcset="' . h($srcset) . '" sizes="' . h($sizes) . '">' . "\n";
    }

    return $html . $pad . '    ' . $img . "\n" . $pad . '</picture>';
}


/**
 * The page-wide state of the loading rule: whether a page body is being
 * written, and whether its first image has been met.
 *
 * @return array
 */
function &pg_img_page_state()
{
    static $state = array('active' => false, 'first_seen' => false);

    return $state;
}


/**
 * How an image loads: the attributes to add to its <img>.
 *
 * The node's own choice wins (the multi-select Options "Loading attribute",
 * or a loading attribute written in the Attributes panel, which is printed
 * there and needs nothing here). Otherwise, while a page body is written, the
 * page's first image gets fetchpriority="high" and every later one
 * loading="lazy" and decoding="async". An attribute the node already carries
 * is never written twice.
 *
 * @param string $chosen  props.loading
 * @param array  $written attribute names the node's Attributes panel carries,
 *                        lower case
 * @return array name => value, in order
 */
function pg_img_loading_attrs($chosen, $written)
{
    $state = &pg_img_page_state();

    $first = false;

    if ($state['active'] && !$state['first_seen']) {
        $state['first_seen'] = true;
        $first = true;
    }

    $attrs = array();
    $chosen = strtolower(trim((string) $chosen));

    if (in_array('loading', $written, true)) {
        return $attrs;
    }

    if (($chosen === 'lazy') || ($chosen === 'eager')) {
        $attrs['loading'] = $chosen;
        return $attrs;
    }

    if (!$state['active']) {
        return $attrs;
    }

    if ($first) {
        if (!in_array('fetchpriority', $written, true)) {
            $attrs['fetchpriority'] = 'high';
        }

        return $attrs;
    }

    $attrs['loading'] = 'lazy';

    if (!in_array('decoding', $written, true)) {
        $attrs['decoding'] = 'async';
    }

    return $attrs;
}


/**
 * The attributes of an attribute list as one string: ' a="1" b="2"'.
 *
 * @param array $attrs name => value
 * @return string
 */
function pg_img_attr_string($attrs)
{
    $out = '';

    foreach ($attrs as $name => $value) {
        $out .= ' ' . $name . '="' . h($value) . '"';
    }

    return $out;
}


/**
 * One attribute of an HTML tag, entities decoded; '' when it is not there.
 *
 * @param string $tag  the tag as written
 * @param string $name
 * @return string
 */
function pg_img_tag_attr($tag, $name)
{
    if (!preg_match('~\s' . preg_quote($name, '~') . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~i', $tag, $match)) {
        return '';
    }

    $value = isset($match[3]) ? $match[3] : (isset($match[2]) && $match[2] !== '' ? $match[2] : $match[1]);

    return html_entity_decode($value, ENT_QUOTES, 'UTF-8');
}


/**
 * Whether every quoted attribute value of a tag is closed. Outside a value a
 * " or ' opens one; inside it only the same quote closes it, so an
 * apostrophe in a double-quoted alt (alt="Men's") is part of the value. A
 * tag matched up to a > inside a value ends inside the quotes.
 *
 * @param string $tag
 * @return bool
 */
function pg_img_tag_quotes_closed($tag)
{
    $open = '';
    $length = strlen($tag);

    for ($i = 0; $i < $length; $i++) {
        $char = $tag[$i];

        if ($open === '') {
            if (($char === '"') || ($char === "'")) {
                $open = $char;
            }
        } elseif ($char === $open) {
            $open = '';
        }
    }

    return $open === '';
}


/**
 * Give every <img> of a piece of HTML that shows a file of this site its
 * srcset and sizes, in the file's own format.
 *
 * For HTML no renderer of the designer writes image by image: a system
 * widget's records (catalog cards, a product's photos, a cart line), a
 * carousel's slides, an image inside a text or a custom HTML block. The tag
 * keeps everything it has and gains two attributes; no <picture> is put
 * around it, because scripts swap these images (the variant chooser) and
 * CSS may expect the <img> where it is. An <img> that already has a srcset,
 * a ^^token^^ or an address elsewhere is left as it is, and so is one in the
 * text of a script, a style, a textarea or a comment (a custom HTML block's
 * script building markup in a double-quoted string): that text is no markup,
 * and a quoted srcset written into it ends the string.
 *
 * @param string   $html
 * @param callable $resolve address => sets or null; pg_img_responsive()
 * @return string
 */
function pg_img_responsive_html($html, $resolve = 'pg_img_responsive')
{
    $pattern = '~<script\b.*?</script\s*>|<style\b.*?</style\s*>|<textarea\b.*?</textarea\s*>|<!--.*?-->|<img\b[^>]*>~is';

    if (!is_string($html) || (stripos($html, '<img') === false) || !preg_match_all($pattern, $html, $tags)) {
        return $html;
    }

    $srcs = array();

    foreach ($tags[0] as $tag) {
        if ((strncasecmp($tag, '<img', 4) === 0) && !preg_match('~\ssrcset\s*=~i', $tag)) {
            $srcs[] = pg_img_tag_attr($tag, 'src');
        }
    }

    pg_img_prefetch($srcs);

    $out = preg_replace_callback($pattern, function ($match) use ($resolve) {

        $tag = $match[0];

        // Not an image tag, already described, or a tag whose > sits inside
        // an attribute value (the match ended early): left as written.
        if ((strncasecmp($tag, '<img', 4) !== 0) || preg_match('~\ssrcset\s*=~i', $tag) || !pg_img_tag_quotes_closed($tag)) {
            return $tag;
        }

        $sets = call_user_func($resolve, pg_img_tag_attr($tag, 'src'));

        if (!$sets || ($sets['srcset'] === '')) {
            return $tag;
        }

        $add = ' srcset="' . h($sets['srcset']) . '"';

        if (!preg_match('~\ssizes\s*=~i', $tag)) {
            $auto = (strtolower(pg_img_tag_attr($tag, 'loading')) === 'lazy') && pg_img_fills_width(pg_img_tag_attr($tag, 'class')) && pg_img_height_given($tag);
            $add .= ' sizes="' . h(pg_img_sizes(pg_img_tag_attr($tag, 'width'), pg_img_tag_drawn_width($tag, $sets['width']), $auto, pg_img_shrinks(pg_img_tag_attr($tag, 'class')))) . '"';
        }

        // Before the closing > or />, keeping the space a self-closing tag
        // has in front of its slash.
        $close = (substr($tag, -2) === '/>') ? 2 : 1;
        $body = substr($tag, 0, -$close);
        $kept = rtrim($body);

        return $kept . $add . substr($body, strlen($kept)) . substr($tag, -$close);

    }, $html);

    // A body past the regular expression limits is served as written.
    return is_string($out) ? $out : $html;
}


/* ---------------------------------------------------------------------------
 * The place of a picture that has no width and height
 *
 * A picture without them is 0 px tall until its file arrives, and then moves
 * the text under it. width and height attributes would keep the place, but
 * they stay after the load and change the layout wherever the site's CSS sets
 * only one side. Here the file's size stands in custom properties of the tag,
 * read by two rules of a stylesheet of the page's head:
 *   - aspect-ratio: auto W / H keeps the place of a picture whose width the
 *     CSS gives; "auto" means the picture's own ratio once it is loaded;
 *   - contain-intrinsic-size gives a picture of automatic width the size its
 *     file has. It needs size containment, which must end with the load, so
 *     it is on only while the head's script runs, and the script takes both
 *     properties off a picture when it has loaded or failed.
 * The rules stand in the first cascade layer of the page and have no
 * specificity: every rule of the site outranks them.
 *
 * Done on the finished page, not where a picture's markup is drawn: a classic
 * page's HTML and lists pass no picture writer, a designed page's body is
 * stored, and a replaced file's new size counts at once.
 * ------------------------------------------------------------------------- */

/**
 * The stylesheet and the script that read --pg-ratio and --pg-size, for the
 * start of the page's head. The script takes the properties out of the
 * attribute's text, so what the site wrote in it stays letter for letter.
 *
 * After the window's load only lazy pictures still wait: a copy a slider
 * made and loaded outside the document fires no event the script hears, so
 * the size rule stops for every other picture then.
 *
 * @return string
 */
function pg_img_place_head()
{
    return '<style data-pg-place>@layer pg-place{'
        . ':where(img[style*="--pg-ratio"]){aspect-ratio:auto var(--pg-ratio)}'
        . '@supports (contain-intrinsic-size:1px 1px){'
        . ':where(html[data-pg-place=""] img[style*="--pg-size"],html[data-pg-place="lazy"] img[loading="lazy"][style*="--pg-size"])'
        . '{contain:size;contain-intrinsic-size:var(--pg-size)}}}</style>'
        . '<script data-pg-place>(function(d,h){'
        . 'function done(i){if(!i||i.nodeName!=="IMG"||!i.style.getPropertyValue("--pg-ratio"))return;'
        . 'var s=i.getAttribute("style").replace(/--pg-(ratio|size):[^;]*;?\\s*/g,"");'
        . 'if(s)i.setAttribute("style",s);else i.removeAttribute("style");}'
        . 'function heard(e){done(e.target);}'
        . 'h.setAttribute("data-pg-place","");'
        . 'd.addEventListener("load",heard,true);d.addEventListener("error",heard,true);'
        . 'window.addEventListener("load",function(){for(var a=d.images,n=a.length;n--;)if(a[n].complete)done(a[n]);h.setAttribute("data-pg-place","lazy");});'
        . '})(document,document.documentElement);</script>';
}


/**
 * The attributes of a tag in order, the first of a name winning as in a
 * browser: name (lower case) => value as written, its quote and the offset
 * of the value in the tag. An attribute name inside another one's value is
 * not one.
 *
 * @param string $tag
 * @return array name => array(value, quote, offset)
 */
function pg_img_tag_attrs($tag)
{
    $attrs = array();

    preg_match_all('~([^\s"\'<>/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?~', $tag, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE, 4);

    foreach ($matches as $match) {

        $name = strtolower($match[1][0]);

        if (isset($attrs[$name])) {
            continue;
        }

        $attrs[$name] = array('', '', 0);

        foreach (array(2 => '"', 3 => "'", 4 => '') as $group => $quote) {
            if (isset($match[$group]) && ($match[$group][1] >= 0)) {
                $attrs[$name] = array($match[$group][0], $quote, $match[$group][1]);
            }
        }
    }

    return $attrs;
}


/**
 * The displayed size of the file an image address shows, or null: a JPEG,
 * PNG, WebP or GIF of this site whose size is known. The files row comes from
 * pg_img_file_rows(), which pg_img_place_html() fills with one query; a row
 * never measured is read from the file and not written back, so a page view
 * writes nothing.
 *
 * @param string $src the address as written, entities decoded
 * @return array|null width, height
 */
function pg_img_place_size($src)
{
    static $sizes = array();

    $name = pg_img_file_name($src, array('jpg', 'jpeg', 'png', 'webp', 'gif'));

    if ($name === '') {
        return null;
    }

    if (!array_key_exists($name, $sizes)) {

        $rows = pg_img_file_rows(array($name));
        $row = $rows[$name];
        $sizes[$name] = null;

        if ($row) {
            unset($row['id']);
            list($width, $height) = pg_file_image_dimensions($row);

            if (($width > 0) && ($height > 0)) {
                $sizes[$name] = array((int) $width, (int) $height);
            }
        }
    }

    return $sizes[$name];
}


/**
 * The custom properties that keep a picture's place, or '' when its markup
 * or its file says nothing sure.
 *
 * With a srcset of w descriptors the browser takes the width sizes names as
 * the picture's own: of the lists pg_img_sizes() writes that width is known,
 * of any other list only the ratio is.
 *
 * @param array    $attrs   pg_img_tag_attrs()
 * @param callable $size_of address => array(width, height) or null
 * @return string
 */
function pg_img_place_style($attrs, $size_of)
{
    if (!isset($attrs['src']) || isset($attrs['width']) || isset($attrs['height'])) {
        return '';
    }

    if (isset($attrs['style']) && (($attrs['style'][1] === '') || preg_match('/aspect-ratio|contain|--pg-ratio/i', $attrs['style'][0]))) {
        return '';
    }

    $sizes = '';

    if (isset($attrs['srcset'])) {

        // Another file's candidates may have another ratio.
        $file = preg_replace('/[?#].*$/s', '', trim($attrs['src'][0]));

        foreach (preg_split('/,\s+/', trim($attrs['srcset'][0])) as $candidate) {
            if (!preg_match('/^([^\s?]+)(?:\?\S*)?\s+[0-9]+w$/', trim($candidate), $match) || ($match[1] !== $file)) {
                return '';
            }
        }

        $sizes = isset($attrs['sizes']) ? strtolower(trim($attrs['sizes'][0])) : '100vw';

        // auto has size containment of its own.
        if (strpos($sizes, 'auto') === 0) {
            return '';
        }
    }

    $size = call_user_func($size_of, html_entity_decode($attrs['src'][0], ENT_QUOTES, 'UTF-8'));

    if (!$size) {
        return '';
    }

    list($width, $height) = $size;
    $style = '--pg-ratio:' . $width . '/' . $height;

    if ($sizes === '') {
        return $style . ';--pg-size:' . $width . 'px ' . $height . 'px';
    }

    if (preg_match('/^\(max-width:\s*([0-9]+)px\)\s*100vw,\s*\1px$/', $sizes, $match)) {
        $own = 'min(100vw,' . $match[1] . 'px)';
    } elseif (preg_match('/^(?:[0-9]+px|100vw)$/', $sizes)) {
        $own = $sizes;
    } else {
        return $style;
    }

    return $style . ';--pg-size:' . $own . ' calc(' . $own . '*' . $height . '/' . $width . ')';
}


/**
 * Whether pg_img_place_html() keeps the place of a picture of a finished
 * page, read from the picture's style attribute.
 *
 * @param string $style
 * @return bool
 */
function pg_img_place_kept($style)
{
    return strpos((string) $style, '--pg-ratio:') !== false;
}


/**
 * The custom properties Pinegrap writes into a style attribute of a site
 * page by itself: the place of a picture (pg_img_place_style()) and the
 * frame colour of a carousel's current thumbnail (designer.php). They hand a
 * value to a stylesheet and style nothing alone. The one list of them: a
 * check that reads style attributes asks pg_style_only_own_marks().
 *
 * @return array
 */
function pg_style_own_marks()
{
    return array('--pg-ratio', '--pg-size', '--pg-carousel-active-border');
}


/**
 * Whether a style attribute holds Pinegrap's own marks and nothing else, in
 * any order and spacing. An empty style holds none. Pure.
 *
 * @param string $style
 * @return bool
 */
function pg_style_only_own_marks($style)
{
    $found = false;

    foreach (explode(';', (string) $style) as $declaration) {
        if (trim($declaration) === '') {
            continue;
        }

        if (!in_array(trim(explode(':', $declaration, 2)[0]), pg_style_own_marks(), true)) {
            return false;
        }

        $found = true;
    }

    return $found;
}


/**
 * A finished page whose pictures keep their place before their files arrive.
 *
 * Every <img> of a file of this site gets the file's size as custom
 * properties in its style; the head gets the rules and the script that use
 * them, when at least one picture does. A tag that has a width or height, an
 * SVG, a file of unknown size, a ^^token^^, an address elsewhere, a <picture>
 * written by hand and the text of a script, style, textarea or comment stay
 * as they are, and so does HTML without a head.
 *
 * @param string   $html
 * @param callable $size_of address => array(width, height) or null
 * @return string
 */
function pg_img_place_html($html, $size_of = 'pg_img_place_size')
{
    $head = '~<!--.*?-->(*SKIP)(*F)|<head\b[^>]*>(?:\s*<meta\s[^>]*charset[^>]*>)?~is';

    if (!is_string($html) || (stripos($html, '<img') === false) || !preg_match($head, $html)) {
        return $html;
    }

    $pattern = '~<script\b.*?</script\s*>|<style\b.*?</style\s*>|<textarea\b.*?</textarea\s*>|<!--.*?-->|<picture\b(?![^>]*\bdata-pg-picture\b).*?</picture\s*>|<img\b[^>]*>~is';

    if (!preg_match_all($pattern, $html, $tags)) {
        return $html;
    }

    $srcs = array();

    foreach ($tags[0] as $tag) {
        if (strncasecmp($tag, '<img', 4) === 0) {
            $srcs[] = pg_img_tag_attr($tag, 'src');
        }
    }

    pg_img_prefetch($srcs, array('jpg', 'jpeg', 'png', 'webp', 'gif'));

    $kept = 0;

    $out = preg_replace_callback($pattern, function ($match) use ($size_of, &$kept) {

        $tag = $match[0];

        if ((strncasecmp($tag, '<img', 4) !== 0) || !pg_img_tag_quotes_closed($tag)) {
            return $tag;
        }

        $attrs = pg_img_tag_attrs($tag);
        $style = pg_img_place_style($attrs, $size_of);

        if ($style === '') {
            return $tag;
        }

        $kept++;

        if (isset($attrs['style'])) {
            return substr_replace($tag, $style . ((trim($attrs['style'][0]) === '') ? '' : ';'), $attrs['style'][2], 0);
        }

        return substr($tag, 0, 4) . ' style="' . $style . '"' . substr($tag, 4);

    }, $html);

    // A page past the regular expression limits is served as written.
    if (!is_string($out) || ($kept === 0)) {
        return $html;
    }

    $placed = preg_replace_callback($head, function ($match) {
        return $match[0] . pg_img_place_head();
    }, $out, 1);

    return is_string($placed) ? $placed : $html;
}


/**
 * Give every <img> of a piece of HTML that carries the Bootstrap 3 class
 * img-responsive the Bootstrap 5 class img-fluid as well.
 *
 * Rich text written for the classic theme (a form's text area, a product's
 * description) scales its pictures with img-responsive, which only the
 * classic theme's stylesheet defines. A system widget prints that text on a
 * visual-designer page, where the picture would keep its natural width and
 * push the page sideways; img-fluid is the same rule there. The stored text
 * is not changed.
 *
 * @param string $html
 * @return string
 */
function pg_img_fluid_alias($html)
{
    if (!is_string($html) || (stripos($html, 'img-responsive') === false)) {
        return $html;
    }

    return preg_replace_callback('~<img\b[^>]*>~i', function ($match) {

        $tag = $match[0];

        return preg_replace_callback('~(\sclass\s*=\s*)(?:"([^"]*)"|\'([^\']*)\')~i', function ($attr) {

            $double = !isset($attr[3]);
            $value = $double ? $attr[2] : $attr[3];
            $classes = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY);

            if (!in_array('img-responsive', $classes, true) || in_array('img-fluid', $classes, true)) {
                return $attr[0];
            }

            $value = preg_replace('/(^|\s)img-responsive(?=\s|$)/', '$1img-responsive img-fluid', $value, 1);
            $quote = $double ? '"' : "'";

            return $attr[1] . $quote . $value . $quote;

        }, $tag, 1);

    }, $html);
}


/**
 * The page HTML with the responsive markup taken out, for an e-mail.
 *
 * Mail programs do not choose between candidates the way a browser does, and
 * the e-mail pass makes only src addresses absolute: a <source> or a srcset
 * would send a reader's mail program after a relative address. The <img> in a
 * <picture> written here stays, and every srcset and sizes goes, and so do
 * the custom properties of pg_img_place_html().
 *
 * @param string $html
 * @return string
 */
function pg_img_strip_responsive($html)
{
    if ((stripos($html, 'srcset') === false) && (stripos($html, 'data-pg-picture') === false) && (strpos($html, '--pg-ratio') === false)) {
        return $html;
    }

    $html = preg_replace_callback('~<picture\b[^>]*\bdata-pg-picture\b[^>]*>(.*?)</picture>~is', function ($match) {
        return trim(preg_replace('~\s*<source\b[^>]*>~i', '', $match[1]));
    }, $html);

    return preg_replace_callback('~<img\b[^>]*>~i', function ($match) {
        $tag = preg_replace('~\s(?:srcset|sizes)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $match[0]);
        return preg_replace(array('~--pg-(?:ratio|size)\s*:[^;"\']*;?\s*~', '~\sstyle\s*=\s*(?:""|\'\')~i'), '', $tag);
    }, $html);
}


/* ---------------------------------------------------------------------------
 * A replaced file's stored srcset
 *
 * page_tree_code keeps the srcset drawn at publish (pg_img_responsive_sets()):
 * its widths are the file's widths then. A file replaced by a narrower one
 * (Edit File, the Artifact Canvas, Optimize/Resize, an upload under the same
 * name, FTP) kept candidates wider than itself: get_file.php answers such a
 * width with the whole file, and the browser lays the picture out at the
 * candidate's width, so a 2x phone drew a 600 px file that had been 1200 px
 * at 244 px instead of the column's width. The pass below fits every such
 * list to the file at output time (pg_version_assets()), where every door
 * that changes a file is covered and no page has to be drawn again.
 * ------------------------------------------------------------------------- */

/**
 * A srcset of one file fitted to the file's width now.
 *
 * Only a list this software writes is touched: every candidate has a w
 * descriptor and the same address, and none carries its own v=. A
 * derivative (w= in its query) at or above the file's width goes; the whole
 * file (no w=, in its own or another format) takes the file's width. A file
 * that became wider keeps its list: the cap in sizes keeps its old layout.
 *
 * @param string   $value    the srcset attribute as written (&amp; in queries)
 * @param callable $width_of address (no query, decoded) => displayed width,
 *                           0 when it is not a file of this site
 * @return array|null srcset, from (the widest width written), to (the
 *                    file's width); null when nothing changes
 */
function pg_img_fit_srcset($value, $width_of)
{
    $value = trim((string) $value);

    if ($value === '') {
        return null;
    }

    $base = null;
    $candidates = array();

    foreach (preg_split('/,\s+/', $value) as $candidate) {

        if (!preg_match('/^(\S+)\s+([0-9]{1,5})w$/', trim($candidate), $match)) {
            return null;
        }

        $question = strpos($match[1], '?');
        $address = ($question === false) ? $match[1] : substr($match[1], 0, $question);
        $query = ($question === false) ? '' : substr($match[1], $question + 1);

        if (($base !== null) && ($address !== $base)) {
            return null;
        }

        if (preg_match('/(?:^|&amp;|&)v=/', $query)) {
            return null;
        }

        $base = $address;
        $candidates[] = array(
            'url' => $match[1],
            'width' => (int) $match[2],
            'derivative' => (bool) preg_match('/(?:^|&amp;|&)w=/', $query),
        );
    }

    $from = 0;

    foreach ($candidates as $candidate) {
        $from = max($from, $candidate['width']);
    }

    $to = (int) call_user_func($width_of, html_entity_decode($base, ENT_QUOTES, 'UTF-8'));

    if (($to < 1) || ($from <= $to)) {
        return null;
    }

    $out = array();

    foreach ($candidates as $candidate) {

        if ($candidate['derivative']) {
            if ($candidate['width'] < $to) {
                $out[] = $candidate['url'] . ' ' . $candidate['width'] . 'w';
            }
            continue;
        }

        $out[] = $candidate['url'] . ' ' . min($candidate['width'], $to) . 'w';
    }

    return array('srcset' => implode(', ', $out), 'from' => $from, 'to' => $to);
}


/**
 * Every <img> and <source> of the HTML with its srcset fitted to its file
 * (pg_img_fit_srcset()) and the file's width cap in sizes
 * ("(max-width: Npx) 100vw, Npx", pg_img_sizes()) lowered to the file's
 * width: the browser lays an image without a CSS width out at that cap.
 * A sizes in pixels alone is the node's own width and stays.
 *
 * @param string   $html
 * @param callable $width_of see pg_img_fit_srcset()
 * @return string
 */
function pg_img_fit_tags($html, $width_of)
{
    if (!is_string($html) || (stripos($html, 'srcset') === false)) {
        return $html;
    }

    return preg_replace_callback('~<(?:img|source)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~i', function ($match) use ($width_of) {

        $tag = $match[0];

        if (!preg_match('~(\ssrcset\s*=\s*)(["\'])([^"\']*)\2~i', $tag, $srcset, PREG_OFFSET_CAPTURE)) {
            return $tag;
        }

        $fit = pg_img_fit_srcset($srcset[3][0], $width_of);

        if ($fit === null) {
            return $tag;
        }

        $tag = substr_replace($tag, $fit['srcset'], $srcset[3][1], strlen($srcset[3][0]));
        $to = $fit['to'];

        return preg_replace_callback('~(\ssizes\s*=\s*)(["\'])([^"\']*)\2~i', function ($sizes) use ($to) {
            $value = preg_replace_callback('/\(max-width:\s*([0-9]+)px\)\s*100vw,\s*([0-9]+)px/i', function ($cap) use ($to) {
                if (((int) $cap[1] !== (int) $cap[2]) || ((int) $cap[1] <= $to)) {
                    return $cap[0];
                }
                return '(max-width: ' . $to . 'px) 100vw, ' . $to . 'px';
            }, $sizes[3]);

            return $sizes[1] . $sizes[2] . $value . $sizes[2];
        }, $tag, 1);
    }, $html);
}


/**
 * The displayed width (EXIF-oriented) of a local image address now, for
 * pg_img_fit_tags() at output: 0 for anything that is not a JPEG, PNG or
 * WebP file of this site. One header read per address per request.
 *
 * @param string $url without a query string, decoded
 * @return int
 */
function pg_img_current_width($url)
{
    static $widths = array();

    if (array_key_exists($url, $widths)) {
        return $widths[$url];
    }

    $widths[$url] = 0;

    if (!preg_match('/\.(?:jpe?g|png|webp)$/i', $url) || !function_exists('pg_asset_path') || !function_exists('pg_image_oriented_size')) {
        return 0;
    }

    $file = pg_asset_path($url);

    if ($file !== '') {
        list($width) = pg_image_oriented_size($file);
        $widths[$url] = max(0, (int) $width);
    }

    return $widths[$url];
}


/* ---------------------------------------------------------------------------
 * Derivative cache upkeep
 *
 * A derivative is replaced on its own when its source changes (the signature
 * in its name, includes/image_engine.php), but the old file of a width nobody
 * asks for again, and the folder of a file that was deleted, stay on the
 * disk. A daily pass of the general job takes them away
 * (pg_image_derivative_sweep_run()); it reads the files table, so every
 * door that deletes a file is covered without a hook in each. Nothing is
 * deleted for being old: a current derivative of an existing file is the
 * cache working, and there are at most a dozen per file.
 * ------------------------------------------------------------------------- */

/**
 * Which entries of one file's derivative folder are no longer of use.
 *
 * A derivative or a .skip marker whose signature is not the one its source
 * has now (the source was optimized, rotated or replaced), every entry when
 * the source is gone, a .lock or temporary file older than an hour (its
 * request died), and a .try marker of an old signature. Names this software
 * does not write are left alone.
 *
 * The signature carries the encoding quality, so a quality changed in the
 * settings makes every derivative of that format stale. So does a format
 * switched off: nothing asks for it any more (get_file.php answers such a
 * request in another format). A resized copy in the source's own format is
 * not a conversion and stays.
 *
 * A video's folder holds its frames and facts instead
 * (includes/fn/video_frame.php), signed by their own recipe: they are
 * judged by pg_video_cache_stale().
 *
 * @param array      $entries  name => modification time
 * @param array|null $source   mtime, size and extension (lower case) of the
 *                             file now; null when it is gone
 * @param int        $now
 * @param array|null $settings pg_image_delivery_settings(); null for the defaults
 * @return array names
 */
function pg_image_derivative_stale_entries($entries, $source, $now, $settings = null)
{
    if (!is_array($settings) || !isset($settings['formats'], $settings['quality'])) {
        $settings = pg_image_delivery_settings(null);
    }

    $source_extension = (is_array($source) && isset($source['extension'])) ? strtolower((string) $source['extension']) : '';

    if ($source !== null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/video_frame.php');

        if (pg_video_frame_source_ok($source_extension)) {
            return pg_video_cache_stale($entries, $source, $now);
        }
    }

    $stale = array();

    foreach ($entries as $name => $mtime) {

        if ($source === null) {
            $stale[] = $name;
            continue;
        }

        if (!preg_match('/^(\d+)-([0-9a-f]{12})\.([a-z]+)(\.skip|\.try|\.lock|\.tmp[0-9a-z]*)?$/', $name, $match)) {
            continue;
        }

        $suffix = isset($match[4]) ? $match[4] : '';

        if (($suffix === '.lock') || (strpos($suffix, '.tmp') === 0)) {
            if (($now - (int) $mtime) > 3600) {
                $stale[] = $name;
            }
            continue;
        }

        $extension = $match[3];

        if (isset($settings['formats'][$extension]) && empty($settings['formats'][$extension]) && ($extension !== $source_extension)) {
            $stale[] = $name;
            continue;
        }

        $current = pg_image_derivative_signature($source['mtime'], $source['size'], pg_image_derivative_quality($extension, $settings));

        if ($match[2] !== $current) {
            $stale[] = $name;
        }
    }

    return $stale;
}


/**
 * Delete a folder and everything in it, until a deadline.
 *
 * @param string $path
 * @param float  $deadline microtime(true) to stop at
 * @return array finished (bool), files, bytes
 */
function pg_image_derivative_remove_tree($path, $deadline)
{
    $result = array('finished' => true, 'files' => 0, 'bytes' => 0);
    $entries = @scandir($path);

    if (!is_array($entries)) {
        return $result;
    }

    foreach ($entries as $entry) {

        if (($entry === '.') || ($entry === '..')) {
            continue;
        }

        if (microtime(true) > $deadline) {
            $result['finished'] = false;
            return $result;
        }

        $item = $path . '/' . $entry;

        if (is_dir($item) && !is_link($item)) {
            $inner = pg_image_derivative_remove_tree($item, $deadline);
            $result['files'] += $inner['files'];
            $result['bytes'] += $inner['bytes'];

            if (!$inner['finished']) {
                $result['finished'] = false;
                return $result;
            }

            continue;
        }

        $bytes = (int) @filesize($item);

        if (@unlink($item)) {
            $result['files']++;
            $result['bytes'] += $bytes;
        }
    }

    @rmdir($path);

    return $result;
}


/**
 * Empty the derivative cache, for the cache purge.
 *
 * The folder is renamed out of the way first, which is instant whatever it
 * holds, so the next request starts from an empty cache (and tests the
 * formats again, formats.json going with it). What can be deleted in two
 * seconds is deleted now; the rest of the renamed folder goes with the next
 * pass of the general job.
 *
 * @param string $directory pg_image_derivative_directory()
 * @return bool whether there was a cache to empty
 */
function pg_image_derivative_purge($directory)
{
    $directory = rtrim((string) $directory, '/\\');

    if (($directory === '') || !is_dir($directory)) {
        return false;
    }

    $aside = $directory . '.old-' . time() . '-' . (function_exists('getmypid') ? getmypid() : mt_rand());

    if (!@rename($directory, $aside)) {
        return false;
    }

    pg_image_derivative_remove_tree($aside, microtime(true) + 2);

    return true;
}


/**
 * Delete every copy of these files now, those a purge set aside included.
 *
 * The daily sweep finds the folder of a file that is gone, whoever deleted
 * it. A photo somebody sent through a form does not wait for it: every door
 * that deletes such a file calls this once the file itself is off the disk,
 * in that order, so that a copy being made at that moment is either removed
 * here or by the request that made it (pg_image_derivative()).
 *
 * @param array       $file_ids  files.id
 * @param string|null $directory pg_image_derivative_directory() when null
 * @return void
 */
function pg_image_derivative_forget($file_ids, $directory = null)
{
    $directory = rtrim(($directory === null) ? pg_image_derivative_directory() : (string) $directory, '/\\');

    if ($directory === '') {
        return;
    }

    $caches = array_merge(array($directory), pg_image_derivative_set_aside($directory));

    foreach ($file_ids as $file_id) {
        if ((int) $file_id < 1) {
            continue;
        }

        foreach ($caches as $cache) {
            if (is_dir($cache . '/' . (int) $file_id)) {
                pg_image_derivative_remove_tree($cache . '/' . (int) $file_id, microtime(true) + 5);
            }
        }
    }
}


/**
 * Where the daily pass stands: last_id (the file id it got to, 0 between
 * passes) and done_at (when the last pass finished).
 *
 * @param string $directory
 * @return array
 */
function pg_image_derivative_sweep_state($directory)
{
    $state = @json_decode((string) @file_get_contents(rtrim((string) $directory, '/\\') . '/sweep.json'), true);

    return array(
        'last_id' => (is_array($state) && isset($state['last_id'])) ? (int) $state['last_id'] : 0,
        'done_at' => (is_array($state) && isset($state['done_at'])) ? (int) $state['done_at'] : 0,
    );
}


/**
 * The folders a purge set aside next to the cache, still to be deleted.
 *
 * @param string $directory
 * @return array paths
 */
function pg_image_derivative_set_aside($directory)
{
    $directory = rtrim((string) $directory, '/\\');
    $parent = dirname($directory);
    $prefix = basename($directory) . '.old-';
    $found = array();

    foreach ((array) @scandir($parent) as $entry) {
        if ((strpos((string) $entry, $prefix) === 0) && is_dir($parent . '/' . $entry)) {
            $found[] = $parent . '/' . $entry;
        }
    }

    return $found;
}


/**
 * Whether the general job should run a pass now: a pass under way, a purged
 * cache still to delete, or a day since the last pass finished.
 *
 * @param string $directory
 * @return bool
 */
function pg_image_derivative_sweep_due($directory)
{
    if ($directory === '') {
        return false;
    }

    if (pg_image_derivative_set_aside($directory)) {
        return true;
    }

    if (!is_dir($directory)) {
        return false;
    }

    $state = pg_image_derivative_sweep_state($directory);

    return ($state['last_id'] > 0) || ($state['done_at'] < (time() - 86400));
}


/**
 * One pass over the derivative cache, for as many seconds as it is given:
 * what a purge set aside, then the folder of every file id in turn. A pass
 * that runs out of time remembers the id it got to and goes on from there on
 * the next tick.
 *
 * @param string $directory pg_image_derivative_directory()
 * @param int    $seconds
 * @return array state ('done' or 'more'), folders, files, bytes
 */
function pg_image_derivative_sweep_run($directory, $seconds = 10)
{
    $directory = rtrim((string) $directory, '/\\');
    $deadline = microtime(true) + max(1, (int) $seconds);
    $result = array('state' => 'done', 'folders' => 0, 'files' => 0, 'bytes' => 0);

    foreach (pg_image_derivative_set_aside($directory) as $aside) {

        $removed = pg_image_derivative_remove_tree($aside, $deadline);
        $result['files'] += $removed['files'];
        $result['bytes'] += $removed['bytes'];

        if (!$removed['finished']) {
            $result['state'] = 'more';
            return $result;
        }
    }

    if (!is_dir($directory) || !defined('FILE_DIRECTORY_PATH')) {
        return $result;
    }

    $state = pg_image_derivative_sweep_state($directory);
    $delivery = pg_image_delivery();
    $ids = array();

    foreach ((array) @scandir($directory) as $entry) {

        $entry = (string) $entry;

        if (preg_match('/^[1-9][0-9]{0,9}$/', $entry) && ((int) $entry > $state['last_id']) && is_dir($directory . '/' . $entry)) {
            $ids[] = (int) $entry;

        // The source of a format test whose request died
        // (pg_image_format_probe()).
        } elseif (preg_match('/^probe-[0-9a-z]+\.png$/', $entry) && ((time() - (int) @filemtime($directory . '/' . $entry)) > 3600)) {
            @unlink($directory . '/' . $entry);
        }
    }

    sort($ids);

    foreach (array_chunk($ids, 200) as $chunk) {

        $names = array();

        $rows = array();

        foreach ((array) db_items("SELECT id, name, type FROM files WHERE id IN (" . implode(',', $chunk) . ")") as $row) {
            $names[(int) $row['id']] = (string) $row['name'];
            $rows[(int) $row['id']] = $row;
        }

        foreach ($chunk as $id) {

            if (microtime(true) > $deadline) {
                $result['state'] = 'more';
                @file_put_contents($directory . '/sweep.json', json_encode(array('last_id' => $state['last_id'], 'done_at' => $state['done_at'])));
                return $result;
            }

            $folder = $directory . '/' . $id;
            $source = null;

            if (isset($names[$id])) {
                // A stored file's derivatives were made from its cached copy
                // and are signed with the copy's time; without the copy they
                // cannot be matched, and a new copy signs anew.
                $path = function_exists('pg_file_present_path') ? pg_file_present_path($rows[$id]) : FILE_DIRECTORY_PATH . '/' . $names[$id];
                $mtime = ($path !== '') ? @filemtime($path) : false;
                $size = @filesize($path);

                if (($mtime !== false) && ($size !== false)) {
                    $source = array('mtime' => $mtime, 'size' => $size, 'extension' => strtolower((string) pathinfo($names[$id], PATHINFO_EXTENSION)));
                }
            }

            $entries = array();

            foreach ((array) @scandir($folder) as $entry) {
                if (($entry !== '.') && ($entry !== '..') && is_file($folder . '/' . $entry)) {
                    $entries[$entry] = (int) @filemtime($folder . '/' . $entry);
                }
            }

            foreach (pg_image_derivative_stale_entries($entries, $source, time(), $delivery) as $entry) {
                $bytes = (int) @filesize($folder . '/' . $entry);

                if (@unlink($folder . '/' . $entry)) {
                    $result['files']++;
                    $result['bytes'] += $bytes;
                }
            }

            // Empty now: the file is gone, or none of its derivatives was current.
            if (@rmdir($folder)) {
                $result['folders']++;
            }

            $state['last_id'] = $id;
        }
    }

    @file_put_contents($directory . '/sweep.json', json_encode(array('last_id' => 0, 'done_at' => time())));

    return $result;
}


/* ---------------------------------------------------------------------------
 * Derivative warm-up
 *
 * With a JPEG or PNG served as WebP at its own address (bit 4 of
 * config.image_derivative_formats), the first visitor of every picture would
 * otherwise wait for its encode, and a page of new pictures would queue up
 * behind the encode slots (pg_image_encode_slot_take()). The general job
 * makes those copies ahead: the largest files first, because they gain the
 * most bytes and cost the most to make inside a visitor's request, a few
 * seconds a tick, through the same pg_image_derivative() a request uses, so
 * slots, locks, skip markers and the cache are shared. Where it got to is kept
 * in warmup.json beside sweep.json; a pass that is through starts again after
 * a day, finding most copies made and stepping over them.
 *
 * A second pass, 'thumbs', makes the 320 px WebP copies panel lists ask for
 * (pg_image_panel_thumb_url()), newest files first, since those are the ones
 * a File Manager opens on; its cursor is warmup-thumbs.json. It runs while
 * WebP is offered, whatever the own-address switch says.
 * ------------------------------------------------------------------------- */

/**
 * Whether the warm-up has anything to make: WebP offered (bit 1) and served
 * at the picture's own address (bit 4).
 *
 * @param int $bits config.image_derivative_formats as stored
 * @return bool
 */
function pg_image_warmup_wanted($bits)
{
    return (((int) $bits) & 5) === 5;
}


/**
 * config.image_derivative_formats as stored, before the clamp of
 * pg_image_delivery_settings(): 3 until the column exists.
 *
 * @return int
 */
function pg_image_derivative_formats_bits()
{
    if (!pg_image_delivery_ready()) {
        return 3;
    }

    $bits = db_value("SELECT image_derivative_formats FROM config LIMIT 1");

    return is_numeric($bits) ? (int) $bits : 3;
}


/**
 * The file a warm-up pass keeps its cursor in, beside sweep.json.
 *
 * @param string $pass own (the WebP copy at the picture's own width) or
 *                     thumbs (the 320 px copy of panel lists)
 * @return string
 */
function pg_image_warmup_file($pass)
{
    return ($pass === 'thumbs') ? 'warmup-thumbs.json' : 'warmup.json';
}


/**
 * Where the warm-up stands: size and id of the last file it went through (id
 * 0 between passes), and done_at, when the last pass finished.
 *
 * @param string $directory pg_image_derivative_directory()
 * @return array size, id, done_at
 */
function pg_image_warmup_state($directory, $pass = 'own')
{
    $state = @json_decode((string) @file_get_contents(rtrim((string) $directory, '/\\') . '/' . pg_image_warmup_file($pass)), true);

    $read = function ($key) use ($state) {
        return (is_array($state) && isset($state[$key]) && is_numeric($state[$key])) ? max(0, (int) $state[$key]) : 0;
    };

    return array('size' => $read('size'), 'id' => $read('id'), 'done_at' => $read('done_at'));
}


/**
 * Keep where the warm-up stands.
 *
 * @param string $directory
 * @param array  $state pg_image_warmup_state()
 * @param string $pass  own or thumbs (pg_image_warmup_file())
 * @return void
 */
function pg_image_warmup_save($directory, $state, $pass = 'own')
{
    pg_image_derivative_put(rtrim((string) $directory, '/\\') . '/' . pg_image_warmup_file($pass), json_encode(array(
        'size'    => (int) $state['size'],
        'id'      => (int) $state['id'],
        'done_at' => (int) $state['done_at'])));
}


/**
 * Whether a warm-up pass should run now: one under way, or a day since the
 * last one finished.
 *
 * @param array $state pg_image_warmup_state()
 * @param int   $now
 * @return bool
 */
function pg_image_warmup_due($state, $now)
{
    return ((int) $state['id'] > 0) || ((int) $state['done_at'] < ((int) $now - 86400));
}


/**
 * The SQL condition for the files after the cursor, in the pass's order
 * (own: largest first, then the newest of the same size; thumbs: newest
 * first): '' at the start of a pass.
 *
 * @param array  $state pg_image_warmup_state()
 * @param string $pass  own or thumbs
 * @return string
 */
function pg_image_warmup_after_sql($state, $pass = 'own')
{
    $id = (int) $state['id'];

    if ($id < 1) {
        return '';
    }

    if ($pass === 'thumbs') {
        return "(files.id < " . $id . ")";
    }

    $size = (int) $state['size'];

    return "((IFNULL(files.size, 0) < " . $size . ") OR ((IFNULL(files.size, 0) = " . $size . ") AND (files.id < " . $id . ")))";
}


/**
 * The next pictures of the pass from the files table: JPEG and PNG that are
 * not form or comment attachments, ERP documents or workspace files (none of
 * those gets a derivative, docs/memory/platform/image-derivatives.md).
 *
 * @param array  $state pg_image_warmup_state()
 * @param int    $limit
 * @param string $pass  own or thumbs, which sets the order
 * @return array rows of id, name, size
 */
function pg_image_warmup_fetch($state, $limit, $pass = 'own')
{
    $where = array(
        "LOWER(files.type) IN ('jpg', 'jpeg', 'jpe', 'png')",
        "files.attachment = 0",
        "files.name NOT LIKE 'erp-%'",
        "files.name NOT LIKE 'ws-%'");

    $after = pg_image_warmup_after_sql($state, $pass);

    if ($after !== '') {
        $where[] = $after;
    }

    // Workspace channel and note folders (includes/workspace/), when the
    // workspace tables are there.
    $folders = array();

    if (pg_schema_has('ws_channels', 'folder_id')) {
        $folders = array_merge($folders, db_values("SELECT folder_id FROM ws_channels WHERE folder_id > 0"));
    }

    if (pg_schema_has('ws_notes', 'folder_id')) {
        $folders = array_merge($folders, db_values("SELECT folder_id FROM ws_notes WHERE folder_id > 0"));
    }

    $folders = array_unique(array_map('intval', $folders));

    if ($folders) {
        $where[] = "files.folder NOT IN (" . implode(',', $folders) . ")";
    }

    return db_items(
        "SELECT files.id, files.name, IFNULL(files.size, 0) AS size
        FROM files
        WHERE " . implode(' AND ', $where) . "
        ORDER BY " . (($pass === 'thumbs') ? "files.id DESC" : "size DESC, files.id DESC") . "
        LIMIT " . max(1, (int) $limit));
}


/**
 * One tick of the warm-up: the WebP copy at its own width of each picture in
 * turn, for as many seconds as it is given (at least one picture a tick, so a
 * picture that takes longer still moves the pass on).
 *
 * Stops early, keeping the cursor before the picture, when every encode slot
 * is taken: visitors' requests come first, and the next tick tries again.
 *
 * @param string        $directory      pg_image_derivative_directory()
 * @param int           $seconds
 * @param array|null    $settings       pg_image_delivery_settings(); pg_image_delivery() when null
 * @param callable|null $fetch          function ($state, $limit, $pass): rows of
 *                                      id, name, size; pg_image_warmup_fetch() when null
 * @param string|null   $file_directory where the files are; FILE_DIRECTORY_PATH when null
 * @param string        $pass           own (WebP at the picture's own width) or
 *                                      thumbs (320 px WebP, newest first)
 * @return array state ('done', 'more' or 'busy'), files (gone through), made
 */
function pg_image_warmup_run($directory, $seconds = 10, $settings = null, $fetch = null, $file_directory = null, $pass = 'own')
{
    $directory = rtrim((string) $directory, '/\\');
    $result = array('state' => 'done', 'files' => 0, 'made' => 0);

    if ($file_directory === null) {
        $file_directory = defined('FILE_DIRECTORY_PATH') ? FILE_DIRECTORY_PATH : '';
    }

    if (($directory === '') || ((string) $file_directory === '')) {
        return $result;
    }

    if (!@is_dir($directory) && !@mkdir($directory, 0755, true) && !@is_dir($directory)) {
        return $result;
    }

    if ($settings === null) {
        $settings = pg_image_delivery();
    }

    if ($fetch === null) {
        $fetch = 'pg_image_warmup_fetch';
    }

    $deadline = microtime(true) + max(0, (int) $seconds);
    $pass = ($pass === 'thumbs') ? 'thumbs' : 'own';
    $state = pg_image_warmup_state($directory, $pass);
    $request = array('width' => ($pass === 'thumbs') ? 320 : 0, 'format' => 'webp');

    while (true) {

        $rows = call_user_func($fetch, $state, 20, $pass);

        if (!is_array($rows) || !$rows) {
            break;
        }

        foreach ($rows as $row) {

            if (($result['files'] > 0) && (microtime(true) > $deadline)) {
                $result['state'] = 'more';
                pg_image_warmup_save($directory, $state, $pass);
                return $result;
            }

            $id = (int) $row['id'];
            $name = (string) $row['name'];
            $path = rtrim((string) $file_directory, '/\\') . '/' . $name;

            if (($id > 0) && ($name !== '') && pg_image_derivative_source_ok(strtolower((string) pathinfo($name, PATHINFO_EXTENSION))) && @is_file($path)) {

                $answer = pg_image_derivative($id, $path, $request, $directory, $settings);

                if ($answer['status'] === 'busy') {
                    $result['state'] = 'busy';
                    pg_image_warmup_save($directory, $state, $pass);
                    return $result;
                }

                if (!empty($answer['made'])) {
                    $result['made']++;
                }
            }

            $result['files']++;
            $state['size'] = max(0, (int) $row['size']);
            $state['id'] = $id;
        }
    }

    pg_image_warmup_save($directory, array('size' => 0, 'id' => 0, 'done_at' => time()), $pass);

    return $result;
}

/**
 * The file types optimize_image() (optimize_image.php) compresses or resizes.
 * 'tif' is not among them: the optimizer has never taken that spelling.
 *
 * @return array lower-case extensions
 */
function pg_optimizable_image_types()
{
    return array('jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'webp');
}

/**
 * The answer for a file the image optimizer does not take: the file's name,
 * its type and the list of the types it does take.
 *
 * @param string $name the file name
 * @param string $type its extension as stored in files.type
 * @return string plain text
 */
function pg_optimize_unsupported_message($name, $type)
{
    return lang(array(
        'string' => 'Sorry, {var:1} cannot be optimized: its file type ({var:2}) is not supported. The following types are supported: {var:3}.',
        'vars'   => array((string) $name, mb_strtolower((string) $type), implode(', ', pg_optimizable_image_types())),
    ));
}

/**
 * Why optimize_image() may not write over a file at all: a document the ERP
 * module keeps (pg_files_include_erp_document()) or a file waiting in the
 * Recycle Bin, a folder inside it included.
 *
 * @param array $file   the files row: id, name
 * @param bool  $erp    the row is an ERP document
 * @param bool  $binned the row is in the Recycle Bin
 * @return string plain text, '' when the file may be written
 */
function pg_optimize_refusal($file, $erp, $binned)
{
    if ($erp) {
        return lang('ERP documents are read-only in the file manager.');
    }

    if ($binned) {
        require_once(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_names.php');

        return pg_recycle_binned_message($file['name'], $file['id']);
    }

    return '';
}

/**
 * Whether Resize has nothing to do: the picture is optimized and its longer
 * edge is within the trigger, the engine's own test
 * (pg_process_image_file()'s resize_trigger). Encoding it again would only
 * cost another generation of compression. A size that could not be read
 * leaves the answer to the engine. Pure.
 *
 * @param mixed $optimized files.optimized
 * @param int   $width     pixels, as the file on the disk has them
 * @param int   $height
 * @param int   $trigger   the longest edge that is left as it is
 * @return bool
 */
function pg_optimize_resize_done($optimized, $width, $height, $trigger)
{
    if (!$optimized || ((int) $width < 1) || ((int) $height < 1)) {
        return false;
    }

    return max((int) $width, (int) $height) <= max(1, (int) $trigger);
}

/**
 * The answer for a picture the image optimizer left alone, by the reason
 * pg_process_image_file() gave. Each reason is a different thing to do
 * about it, so each gets its own sentence; one catch-all sentence sends
 * the operator looking for a fault that is not there. The picture is
 * processed on this server, so no sentence speaks of a service, and a
 * reason without a sentence of its own says only that the file could not
 * be optimized.
 *
 * @param string $reason the report's reason
 * @param string $name   the file name
 * @return string plain text
 */
function pg_optimize_failure_message($reason, $name)
{
    $name = (string) $name;

    switch ((string) $reason) {

        case 'unsupported':
            return lang(array(
                'string' => 'Sorry, {var:1} could not be read as a picture. It may be damaged, or not the type its name says, so it was left alone.',
                'vars'   => $name));

        case 'animated':
            return lang(array(
                'string' => 'Sorry, {var:1} is an animated image. Optimizing it would leave only the first frame, so it was left alone.',
                'vars'   => $name));

        case 'orientation_unreadable':
            return lang(array(
                'string' => 'Sorry, {var:1} has a rotation tag this server cannot read. Changing it here could leave the picture on its side, so it was left alone.',
                'vars'   => $name));

        case 'color_profile':
            return lang(array(
                'string' => 'Sorry, {var:1} has a colour profile this server cannot carry over. Changing it here would wash out its colours, so it was left alone.',
                'vars'   => $name));

        case 'too_large_to_process':
            return lang(array(
                'string' => 'Sorry, {var:1} needs more memory than this server allows. Please resize it on your computer and upload it again.',
                'vars'   => $name));

        case 'no_library':
            return lang('No image library (Imagick or GD) is installed on this server, so images cannot be optimized or resized.');

        case 'missing':
            return lang(array(
                'string' => 'Sorry, {var:1} is recorded here but is not on the disk.',
                'vars'   => $name));

        case 'failed':
            return lang(array(
                'string' => 'Sorry, the image library on this server could not process {var:1}, so it was left alone. The file may be damaged.',
                'vars'   => $name));

        case 'write_failed':
            return lang(array(
                'string' => 'Sorry, we could not save the optimized image to the file system, so the image has not been optimized ({var:1}).',
                'vars'   => $name));
    }

    return lang(array(
        'string' => 'Sorry, {var:1} could not be optimized, so it was left alone.',
        'vars'   => $name));
}

/**
 * The quality a JPEG was saved at, on the 1-100 scale of the IJG encoder
 * (libjpeg, GD, Imagick, most cameras' and browsers' encoders), read from
 * its luminance quantisation table. Pure.
 *
 * Each candidate quality scales the standard luminance table as libjpeg
 * does; the one whose sum is closest to the file's table wins. The sum is
 * the same in natural and zigzag order, so the order a table is stored in
 * does not matter. A table another encoder wrote gets the nearest IJG
 * quality.
 *
 * @param string $data the file's bytes (the first segments are enough)
 * @return int 1-100, or 0 when the bytes are not a JPEG or hold no table
 */
function pg_image_jpeg_quality($data)
{
    $data = (string) $data;
    $length = strlen($data);

    if (($length < 4) || (substr($data, 0, 2) !== "\xFF\xD8")) {
        return 0;
    }

    $table = null;
    $at = 2;

    // Walk the segments up to the start of the scan for a DQT (0xDB) that
    // holds table 0, the luminance one.
    while (($table === null) && ($at + 4 <= $length)) {
        if (ord($data[$at]) !== 0xFF) {
            return 0;
        }

        $marker = ord($data[$at + 1]);

        // Fill bytes before a marker.
        if ($marker === 0xFF) {
            $at++;
            continue;
        }

        // Markers with no length: TEM and the restart markers.
        if (($marker === 0x01) || (($marker >= 0xD0) && ($marker <= 0xD7))) {
            $at += 2;
            continue;
        }

        if (($marker === 0xDA) || ($marker === 0xD9)) {
            break;
        }

        $size = (ord($data[$at + 2]) << 8) | ord($data[$at + 3]);

        if (($size < 2) || ($at + 2 + $size > $length)) {
            return 0;
        }

        if ($marker === 0xDB) {
            $pos = $at + 4;
            $end = $at + 2 + $size;

            while ($pos < $end) {
                $precision = ord($data[$pos]) >> 4;
                $id = ord($data[$pos]) & 0x0F;
                $bytes = $precision ? 128 : 64;

                if ($pos + 1 + $bytes > $end) {
                    return 0;
                }

                if ($id === 0) {
                    $table = array();

                    for ($i = 0; $i < 64; $i++) {
                        $table[] = $precision
                            ? ((ord($data[$pos + 1 + 2 * $i]) << 8) | ord($data[$pos + 2 + 2 * $i]))
                            : ord($data[$pos + 1 + $i]);
                    }

                    break;
                }

                $pos += 1 + $bytes;
            }
        }

        $at += 2 + $size;
    }

    if ($table === null) {
        return 0;
    }

    // The standard luminance table (ITU-T T.81, Annex K.1).
    $standard = array(
        16, 11, 10, 16, 24, 40, 51, 61, 12, 12, 14, 19, 26, 58, 60, 55,
        14, 13, 16, 24, 40, 57, 69, 56, 14, 17, 22, 29, 51, 87, 80, 62,
        18, 22, 37, 56, 68, 109, 103, 77, 24, 35, 55, 64, 81, 104, 113, 92,
        49, 64, 78, 87, 103, 121, 120, 101, 72, 92, 95, 98, 112, 100, 103, 99,
    );
    $sum = array_sum($table);
    $best = 0;
    $distance = PHP_INT_MAX;

    for ($quality = 1; $quality <= 100; $quality++) {
        $scale = ($quality < 50) ? intdiv(5000, $quality) : (200 - 2 * $quality);
        $scaled = 0;

        foreach ($standard as $value) {
            $scaled += max(1, min(255, intdiv($value * $scale + 50, 100)));
        }

        if (abs($scaled - $sum) <= $distance) {
            // On a tie the higher quality wins: the tables of 98-100 are
            // all ones, and a file saved at 100 reads as 100.
            $distance = abs($scaled - $sum);
            $best = $quality;
        }
    }

    return $best;
}

/**
 * The quality a save of a picture starts at: the lower of $ceiling and the
 * quality the JPEG at $path was saved at, so a turn, a flip or a crop is not
 * heavier than its original unless the user raises it. $ceiling for a file
 * that is not a JPEG or whose quality cannot be read; never below 40, the
 * export panel's lowest.
 *
 * @param string $path
 * @param int    $ceiling
 * @return int
 */
function pg_image_jpeg_start_quality($path, $ceiling = 92)
{
    $handle = @fopen((string) $path, 'rb');

    if (!$handle) {
        return (int) $ceiling;
    }

    // The tables come before the scan; Exif and colour profiles before them
    // rarely pass 256 KB.
    $head = (string) @fread($handle, 262144);
    fclose($handle);

    $quality = pg_image_jpeg_quality($head);

    return ($quality > 0) ? max(40, min((int) $ceiling, $quality)) : (int) $ceiling;
}
