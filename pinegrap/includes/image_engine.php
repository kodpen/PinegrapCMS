<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The image engine and the responsive derivatives built on it.
 *
 * pg_process_image_file() is the one place that touches image pixels: the
 * optimize, resize, rotate and WebP buttons, the product upload pass, the
 * workspace thumbnails and the derivatives below all go through it. It lives
 * here, outside functions.php, because get_file.php makes the derivatives on
 * the first request for them and never loads functions.php (router.php
 * dispatches it that way on purpose - a file request should not parse
 * megabytes of PHP). One copy, two includers:
 *
 *   functions.php   require_once at the top - everything ordinary
 *   get_file.php    require_once when a request asks for a derivative
 *
 * CONTRACT - the functions in this file may only call each other and PHP
 * itself: no db(), no lang(), no output_error(). Reading the operator's
 * settings belongs to includes/fn/image.php (pg_image_settings()), which only
 * the functions.php side has; anything a derivative needs is passed in or is
 * a fixed default here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR') && !defined('PG_GET_FILE')) {
    exit;
}


/**
 * A php.ini shorthand size ("8M", "128K", "1G") as bytes.
 *
 * ini_get() hands back the string the operator typed, and comparing that to a
 * file size compares "8M" to 14543599 — which in PHP is 8 against 14543599,
 * so the check passes and the upload fails anyway.
 *
 * @param string $value
 * @return int bytes; 0 for an unset value or an explicit no-limit (-1 or 0)
 */
function pg_ini_bytes($value)
{
    $value = trim((string) $value);

    if (($value === '') || ($value === '-1') || ($value === '0')) {
        return 0;
    }

    $bytes = (int) $value;
    $unit  = strtolower(substr($value, -1));

    if ($unit === 'g') {
        $bytes *= 1024 * 1024 * 1024;
    } elseif ($unit === 'm') {
        $bytes *= 1024 * 1024;
    } elseif ($unit === 'k') {
        $bytes *= 1024;
    }

    return max(0, $bytes);
}


/**
 * Whether a new file can be made in a folder. Ask this, never is_writable(),
 * before refusing a write because of the folder it goes into.
 *
 * is_writable() answers from the permission bits, which is the truth on Linux
 * and a guess on Windows: there PHP reads the folder's read-only attribute
 * first, and Windows does not enforce that attribute on folders - Explorer
 * sets it on a customised folder and OneDrive on the folders it decorates -
 * so a folder that takes files reads as closed. A folder that looks closed on
 * Windows is therefore asked the only way that settles it, by making a file
 * in it and removing it again. Elsewhere the cheap answer stands and nothing
 * is written.
 *
 * Here and not in includes/fn/files.php because get_file.php, which makes the
 * image derivatives, loads this file and never functions.php.
 *
 * @param string        $directory
 * @param bool|null     $windows   null for this server; true or false answers as that platform would
 * @param callable|null $make_file null for tempnam(); called as $make_file($directory, $prefix) and
 *                                 answering the path of the file it made, or false
 * @return bool
 */
function pg_dir_writable($directory, $windows = null, $make_file = null)
{
    $directory = (string) $directory;

    if (($directory === '') || !@is_dir($directory)) {
        return false;
    }

    if (@is_writable($directory)) {
        return true;
    }

    if ($windows === null) {
        $windows = (DIRECTORY_SEPARATOR === '\\');
    }

    if (!$windows) {
        return false;
    }

    if ($make_file === null) {
        // a host may disable tempnam(); the guess is all there is then
        if (!function_exists('tempnam')) {
            return false;
        }

        $make_file = 'tempnam';
    }

    $probe = @call_user_func($make_file, $directory, 'pgw');

    if (!is_string($probe) || ($probe === '')) {
        return false;
    }

    @unlink($probe);

    return pg_dir_probe_landed_in($probe, $directory, function_exists('realpath') ? @realpath($directory) : false);
}


/**
 * Whether the file tempnam() made for pg_dir_writable() sits directly in the
 * folder it was asked about.
 *
 * tempnam() makes its file directly in the folder it used, and falls back to
 * the system temporary folder when the asked one refuses. That folder can sit
 * anywhere, below the asked one too (sys_temp_dir or TMP set to a folder of
 * the site), so a file one level down or more is the fallback, not an answer.
 * tempnam() names its file under the folder's real path, so the folder is
 * compared both as it was asked and as realpath() answers it.
 *
 * @param string       $probe          the path tempnam() answered
 * @param string       $directory      the folder as it was asked
 * @param string|false $real_directory realpath() of that folder, false when unknown
 * @return bool
 */
function pg_dir_probe_landed_in($probe, $directory, $real_directory = false)
{
    $probe = str_replace('\\', '/', (string) $probe);
    $slash = strrpos($probe, '/');

    if ($slash === false) {
        return false;
    }

    // trimmed like the folder: a root ('/', 'C:\\') reads '' or 'C:', and a
    // folder given with a trailing separator may come back doubled
    $parent = rtrim(substr($probe, 0, $slash), '/');

    foreach (array($directory, $real_directory) as $folder) {
        if (is_string($folder) && ($folder !== '') && (rtrim(str_replace('\\', '/', $folder), '/') === $parent)) {
            return true;
        }
    }

    return false;
}


/**
 * Image types this software can rewrite, as IMAGETYPE_* constants.
 *
 * Which of them are actually usable depends on the extension present, so this
 * is the outer set and pg_process_image_file() decides per file.
 *
 * @return array
 */
function pg_image_supported_types()
{
    $types = array(IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_BMP);

    if (defined('IMAGETYPE_WEBP')) {
        $types[] = IMAGETYPE_WEBP;
    }

    // TIFF is Imagick-only; GD has no reader for it at all.
    if (class_exists('Imagick')) {
        $types[] = IMAGETYPE_TIFF_II;
        $types[] = IMAGETYPE_TIFF_MM;
    }

    return $types;
}


/**
 * Which library can write an image in this format: 'imagick', 'gd' or ''.
 *
 * Imagick is preferred, as everywhere in this engine. It is asked through
 * queryFormats(), which lists a format only when ImageMagick was built with
 * its delegate (libwebp, libheif). GD registers imagewebp() and imageavif()
 * only when it was compiled with the library, so the function's existence is
 * the answer there (imageavif() since PHP 8.1).
 *
 * The answer says the library claims the format, not that an encode will
 * succeed: a libheif without an AV1 encoder is listed and still fails to
 * write. pg_process_image_file() reports that as a failed write.
 *
 * Asked once per request per format.
 *
 * @param string $format webp or avif
 * @return string
 */
function pg_image_format_writer($format)
{
    static $cache = array();

    $format = strtolower((string) $format);

    if (isset($cache[$format])) {
        return $cache[$format];
    }

    $gd_writers = array('webp' => 'imagewebp', 'avif' => 'imageavif');

    $writer = '';

    if (isset($gd_writers[$format])) {

        if (class_exists('Imagick')) {
            try {
                if (count(Imagick::queryFormats(strtoupper($format))) > 0) {
                    $writer = 'imagick';
                }
            } catch (\Exception $exception) {
                $writer = '';
            }
        }

        if (($writer === '') && function_exists($gd_writers[$format]) && function_exists('imagecreatetruecolor')) {
            $writer = 'gd';
        }
    }

    $cache[$format] = $writer;

    return $writer;
}


/**
 * Whether a GIF carries more than one frame.
 *
 * Both libraries read the first frame of an animated GIF and write it back as
 * a still, so an animation optimized in place stops moving and nothing says
 * why. Cheaper to leave those files alone.
 *
 * Walks the file's blocks and counts image descriptors: a still GIF has one.
 * Extensions and the image data are skipped sub-block by sub-block, so bytes
 * inside them that look like a block are never counted, and a frame counts
 * whether or not a Graphic Control Extension comes before it. A file cut
 * short or broken ends the walk with the frames counted so far.
 *
 * @param string $file_path
 * @return bool
 */
function pg_image_is_animated_gif($file_path)
{
    $handle = @fopen($file_path, 'rb');

    if (!$handle) {
        return false;
    }

    $frames = 0;
    $head = @fread($handle, 13);

    if (is_string($head) && (strlen($head) === 13) && (substr($head, 0, 3) === 'GIF')) {

        // The global colour table follows the logical screen descriptor.
        $flags = ord($head[10]);
        $walking = !($flags & 0x80) || (@fseek($handle, 3 << (($flags & 0x07) + 1), SEEK_CUR) === 0);

        while ($walking && ($frames < 2)) {

            $introducer = @fread($handle, 1);

            if ($introducer === "\x21") {
                // Extension: its label, then data sub-blocks.
                $walking = (strlen((string) @fread($handle, 1)) === 1);

            } elseif ($introducer === "\x2C") {
                $descriptor = @fread($handle, 9);

                if (!is_string($descriptor) || (strlen($descriptor) !== 9)) {
                    break;
                }

                $frames++;
                $flags = ord($descriptor[8]);

                // The local colour table, then the LZW minimum code size,
                // then the image data's sub-blocks.
                $walking = (!($flags & 0x80) || (@fseek($handle, 3 << (($flags & 0x07) + 1), SEEK_CUR) === 0))
                    && (strlen((string) @fread($handle, 1)) === 1);

            } else {
                // Trailer, end of file or a byte no block starts with.
                break;
            }

            while ($walking) {
                $size = @fread($handle, 1);

                if (!is_string($size) || ($size === '')) {
                    $walking = false;
                } elseif ($size === "\x00") {
                    break;
                } elseif (@fseek($handle, ord($size), SEEK_CUR) !== 0) {
                    $walking = false;
                }
            }
        }
    }

    fclose($handle);

    return ($frames > 1);
}


/**
 * Whether a PNG is an animated PNG (APNG).
 *
 * Both libraries decode only the default image of an APNG, so a derivative
 * or an optimized copy of one is a still picture and the animation is gone
 * from the file for good. An APNG says so with an acTL chunk before its first
 * IDAT; a still PNG has none there. Only the chunk headers are read, the
 * data of each chunk is skipped with a seek.
 *
 * @param string $file_path
 * @return bool
 */
function pg_image_is_animated_png($file_path)
{
    $handle = @fopen($file_path, 'rb');

    if (!$handle) {
        return false;
    }

    $animated = false;

    if (@fread($handle, 8) === "\x89PNG\r\n\x1A\n") {

        while (true) {

            $header = @fread($handle, 8);

            if (!is_string($header) || (strlen($header) !== 8)) {
                break;
            }

            $length = unpack('N', substr($header, 0, 4));
            $length = $length[1];
            $type = substr($header, 4, 4);

            if ($type === 'acTL') {
                $animated = true;
                break;
            }

            // The animation control chunk comes before the image data, so the
            // first IDAT ends the search.
            if (($type === 'IDAT') || ($type === 'IEND')) {
                break;
            }

            // The chunk's data and its CRC. A length that would overflow the
            // offset on 32-bit PHP ends the search: fseek() throws a TypeError
            // on a float, and no real PNG chunk comes near that size.
            if (($length < 0) || ($length > 0x7FFFFFFF) || ($length > PHP_INT_MAX - 4) || (@fseek($handle, $length + 4, SEEK_CUR) !== 0)) {
                break;
            }
        }
    }

    fclose($handle);

    return $animated;
}


/**
 * Whether a WebP is animated: the animation flag of its VP8X header (bit 1 of
 * the first byte after the chunk size). GD cannot decode an animated WebP at
 * all and Imagick writes its first frame back as a still.
 *
 * @param string $file_path
 * @return bool
 */
function pg_image_is_animated_webp($file_path)
{
    $head = @file_get_contents($file_path, false, null, 0, 21);

    return is_string($head)
        && (strlen($head) === 21)
        && (substr($head, 0, 4) === 'RIFF')
        && (substr($head, 8, 8) === 'WEBPVP8X')
        && ((ord($head[20]) & 0x02) !== 0);
}


/**
 * Whether GD can be handed WebP bytes, as far as their structure tells: a
 * still picture whose RIFF container and every chunk it declares lie inside
 * the bytes, and whose image data starts as it should, a key frame ("VP8 ")
 * with its first partition or a lossless stream ("VP8L"). An animation is
 * refused; GD cannot decode one.
 *
 * PHP's bundled GD before 8.2 ends the request with a fatal error, not a
 * warning, on a WebP it cannot decode ("gd-webp cannot get webp info",
 * "gd-webp cannot allocate temporary buffer"): an animated one, or one cut
 * short, as a copy or transfer that did not finish leaves it. From 8.6 the
 * bundled GD decodes an animation's first frame instead. So GD is handed only
 * WebP bytes that pass this, on every version. Damaged image data inside a
 * whole file is not told here and still ends the request before 8.2.
 *
 * @param string $bytes the whole file
 * @return bool
 */
function pg_image_webp_gd_readable($bytes)
{
    $bytes = (string) $bytes;
    $length = strlen($bytes);

    if (($length < 20) || (substr($bytes, 0, 4) !== 'RIFF') || (substr($bytes, 8, 4) !== 'WEBP')) {
        return false;
    }

    $riff = unpack('V', substr($bytes, 4, 4));
    $end = 8 + $riff[1];

    if (($riff[1] < 12) || ($end > $length)) {
        return false;
    }

    $offset = 12;

    while ($offset + 8 <= $end) {
        $type = substr($bytes, $offset, 4);
        $size = unpack('V', substr($bytes, $offset + 4, 4));
        $size = $size[1];
        $data = $offset + 8;

        if (($size < 0) || ($data + $size > $end)) {
            return false;
        }

        if ($type === 'VP8 ') {
            if ($size < 10) {
                return false;
            }

            // The frame tag: bit 0 clear for a key frame, the first
            // partition's size in its top 19 bits; then the start code.
            $tag = ord($bytes[$data]) | (ord($bytes[$data + 1]) << 8) | (ord($bytes[$data + 2]) << 16);

            return (($tag & 1) === 0)
                && (substr($bytes, $data + 3, 3) === "\x9D\x01\x2A")
                && (10 + (($tag >> 5) & 0x7FFFF) <= $size);
        }

        if ($type === 'VP8L') {
            return ($size >= 5) && (ord($bytes[$data]) === 0x2F);
        }

        if ((($type === 'VP8X') && (($size < 10) || (ord($bytes[$data]) & 0x02))) || ($type === 'ANIM') || ($type === 'ANMF')) {
            return false;
        }

        $offset = $data + $size + ($size % 2);
    }

    return false;
}


/**
 * Whether an image file holds an animation: a GIF with more than one frame,
 * an APNG or an animated WebP. Told by the file's own first bytes, not by its
 * name. The engine leaves these files as they are (no optimize, no resize, no
 * derivative), and the markup gives them no srcset.
 *
 * @param string $file_path
 * @return bool
 */
function pg_image_is_animated($file_path)
{
    $head = @file_get_contents($file_path, false, null, 0, 12);

    if (!is_string($head) || (strlen($head) < 12)) {
        return false;
    }

    if (substr($head, 0, 4) === 'GIF8') {
        return pg_image_is_animated_gif($file_path);
    }

    if (substr($head, 0, 8) === "\x89PNG\r\n\x1A\n") {
        return pg_image_is_animated_png($file_path);
    }

    if ((substr($head, 0, 4) === 'RIFF') && (substr($head, 8, 4) === 'WEBP')) {
        return pg_image_is_animated_webp($file_path);
    }

    return false;
}


/**
 * Make sure there is room to decode an image of this size, raising the limit
 * when that is allowed.
 *
 * GD holds an uncompressed image as four bytes per pixel, and a resize holds
 * two of them at once — a 24 megapixel photo is roughly 200 MB before any
 * overhead. On a host with a 128 MB limit that is not a slow operation, it is
 * a fatal error part way through a request, which on the upload path would
 * leave the operator looking at a blank page.
 *
 * So the requirement is worked out first. If the current limit covers it,
 * nothing happens. If it does not, the limit is raised for this request only,
 * and only up to a ceiling — a limit of -1 on a shared host takes the whole
 * box down instead of failing one upload.
 *
 * Imagick streams through its own pixel cache and does not need this, but it
 * is asked for anyway: the caller cannot know which library will answer.
 *
 * @param int $width
 * @param int $height
 * @return bool false when the image is too big to handle safely
 */
function pg_image_ensure_memory($width, $height)
{
    $width  = (int) $width;
    $height = (int) $height;

    if (($width < 1) || ($height < 1)) {
        return false;
    }

    // Source plus destination, four bytes a pixel, and half again for the
    // decoder's own working space.
    $picture = (int) ($width * $height * 4 * 2 * 1.5) + (16 * 1024 * 1024);

    // Above this the image is refused rather than granted whatever it asks
    // for. A photo needing more than a gigabyte to open is not a product
    // photo, and honouring it would take the site down rather than one upload.
    // Checked before the limit: where memory_limit is off (-1, php-cli
    // without a php.ini, a batch screen that turns it off) nothing else stops
    // a 20000 px square from asking GD for gigabytes. The picture's own need,
    // not what the request already holds, which a limit of -1 does not bound.
    if ($picture > (1024 * 1024 * 1024)) {
        return false;
    }

    $needed = $picture + memory_get_usage(true);

    // pg_ini_bytes() answers 0 for an unlimited or unset memory_limit.
    $bytes = pg_ini_bytes(@ini_get('memory_limit'));

    if (($bytes === 0) || ($bytes >= $needed)) {
        return true;
    }

    // A raised limit stays under the same ceiling.
    if ($needed > (1024 * 1024 * 1024)) {
        return false;
    }

    @pg_ini_set('memory_limit', ((int) ceil($needed / (1024 * 1024))) . 'M');

    $bytes = pg_ini_bytes(@ini_get('memory_limit'));

    return (($bytes === 0) || ($bytes >= $needed));
}


/**
 * Scale a pair of dimensions so the longest edge lands on $max, aspect ratio
 * kept and neither edge allowed to round down to zero.
 *
 * @param int $width
 * @param int $height
 * @param int $max
 * @return array width, height
 */
function pg_image_scaled_dimensions($width, $height, $max)
{
    $width  = (int) $width;
    $height = (int) $height;
    $max    = (int) $max;

    $longest = max($width, $height);

    if (($longest < 1) || ($max < 1) || ($longest <= $max)) {
        return array($width, $height);
    }

    $ratio = $max / $longest;

    return array(
        max(1, (int) round($width * $ratio)),
        max(1, (int) round($height * $ratio)));
}


/**
 * Whether pg_process_image_file() leaves the file as it was because the
 * result is not lighter: never for a format conversion, a rotation or a
 * resize the caller needs at its size ('exact_size').
 *
 * @param int  $bytes_after
 * @param int  $bytes_before
 * @param bool $format_conversion
 * @param int  $rotate
 * @param bool $exact_resize  'exact_size' asked and the picture is resized
 * @return bool
 */
function pg_image_engine_no_gain($bytes_after, $bytes_before, $format_conversion, $rotate, $exact_resize, $edited = false)
{
    if ($format_conversion || ((int) $rotate !== 0) || $exact_resize || $edited) {
        return false;
    }

    return ((int) $bytes_after >= (int) $bytes_before);
}

/**
 * Recompress an image, optionally scaling it down first.
 *
 * The one place that touches image pixels. Callers describe what they want and
 * read the report; none of them opens an image itself.
 *
 * Options:
 *   max_dimension   int   ceiling for the longest edge. 0 (default) never
 *                         resizes, which is the plain optimize behaviour.
 *   resize_trigger  int   only resize when the longest edge is above this.
 *                         Defaults to max_dimension.
 *   min_dimension   int   report too_small when the shortest edge is under
 *                         this. Reported only — nothing is ever refused or
 *                         enlarged over it.
 *   quality         int   0 (default) picks by dimension, the way the optimize
 *                         button always has. Set explicitly when resizing.
 *   format          str   'webp' or 'avif' re-encodes into that format;
 *                         reason no_webp / no_avif when nothing here can
 *                         write it.
 *   rotate          int   90, 180 or 270, clockwise.
 *   edit            array the image editor's recipe, checked by
 *                         pg_image_edit_validate() (includes/fn/image_editor.php):
 *                         rot, flip_x, flip_y, straighten, crop, space_w,
 *                         space_h, shape, out_w, out_h, color (a matrix and a
 *                         gamma; Imagick only, reason no_color under GD),
 *                         sharpen, vignette, redact (areas burned in:
 *                         mode pixel, blur or solid, block, sigma, the box
 *                         x, y, w, h and its mask PNG's path), masks (the
 *                         selection's areas before the redaction: op erase
 *                         or color, the box x, y, w, h, its mask PNG's path,
 *                         fill array(r, g, b) or null, color of
 *                         pg_image_edit_color()), extend (the
 *                         canvas: w, h, the picture's x, y on it, fill
 *                         array(r, g, b) or null for transparent), overlay
 *                         (a PNG's path, the canvas's size),
 *                         first_frame (an animated picture gives its first
 *                         frame instead of being refused), type (the
 *                         IMAGETYPE_* to write, the read one by default),
 *                         edge (the longest edge of the result, never
 *                         enlarged), colors (a PNG reduced to that many
 *                         colours; Imagick only), progressive (false writes
 *                         a baseline JPEG), srgb (a non-sRGB picture
 *                         converted to sRGB; Imagick with lcms only,
 *                         pg_image_imagick_converts()).
 *                         Applied to the upright picture before encoding
 *                         (pg_image_edit_imagick(), pg_image_edit_gd()); no
 *                         resize or rotate on top, and the result is written
 *                         even when it is heavier.
 *   write           bool  true (default) rewrites the file in place.
 *
 * Two rules about writing, both of which the old code got wrong:
 *
 *   A file is only replaced when the result is actually smaller, unless it was
 *   resized. Recompressing a well-packed PNG can produce a bigger one, and
 *   the old optimize wrote it anyway and then reported a negative saving.
 *
 *   The new bytes go to a temporary file in the same directory and are moved
 *   over the original. Writing straight over the file leaves a truncated
 *   image behind if the disk fills or the process is killed mid-write, and
 *   files.name is the public address of that file.
 *
 * @param string $file_path
 * @param array  $options
 * @return array report; 'status' is 'success', 'skipped' or 'error'
 */
function pg_process_image_file($file_path, $options = array())
{
    $report = array(
        'status'          => 'skipped',
        'reason'          => '',
        'data'            => null,
        'changed'         => false,
        'resized'         => false,
        'width'           => 0,
        'height'          => 0,
        'original_width'  => 0,
        'original_height' => 0,
        'bytes_before'    => 0,
        'bytes_after'     => 0,
        'percent'         => 0,
        'too_small'       => false);

    if (!is_file($file_path) || !is_readable($file_path)) {
        $report['reason'] = 'missing';
        return $report;
    }

    $max_dimension  = isset($options['max_dimension'])  ? (int) $options['max_dimension']  : 0;
    $resize_trigger = isset($options['resize_trigger']) ? (int) $options['resize_trigger'] : $max_dimension;
    $min_dimension  = isset($options['min_dimension'])  ? (int) $options['min_dimension']  : 0;
    $quality        = isset($options['quality'])        ? (int) $options['quality']        : 0;
    $write          = isset($options['write'])          ? (bool) $options['write']         : true;

    // 'exact_size' writes a resize even when the smaller picture is the
    // heavier file: a caller that needs the picture at that size (the site
    // icon's 180/192/512 px PNGs) asked for the size, not for fewer bytes.
    $exact_size     = !empty($options['exact_size']);

    // 'format' re-encodes into another format instead of the source's own:
    // webp or avif. Anything else is ignored rather than guessed at.
    $format = isset($options['format']) ? strtolower((string) $options['format']) : '';

    if (!in_array($format, array('webp', 'avif'), true)) {
        $format = '';
    }

    // 'rotate' turns the picture clockwise by a quarter, a half or three
    // quarters, after its EXIF orientation has been turned into pixels -- so
    // "a quarter to the right" means a quarter to the right of what the
    // operator was looking at, not of whatever the camera happened to store.
    // The same engine as the optimize and webp buttons, so the write, the
    // orientation fix and the dimension report are the same code.
    $rotate = isset($options['rotate']) ? (((int) $options['rotate']) % 360 + 360) % 360 : 0;

    if (($rotate % 90) !== 0) {
        $rotate = 0;
    }

    $edit = (isset($options['edit']) && is_array($options['edit'])) ? $options['edit'] : null;

    if ($edit) {
        $rotate = 0;
        $max_dimension = 0;
    }

    $size = @getimagesize($file_path);

    if (!$size || empty($size[0]) || empty($size[1])) {
        $report['reason'] = 'unsupported';
        return $report;
    }

    $width  = (int) $size[0];
    $height = (int) $size[1];
    $type   = isset($size[2]) ? (int) $size[2] : 0;

    $report['width']           = $width;
    $report['height']          = $height;
    $report['original_width']  = $width;
    $report['original_height'] = $height;
    $report['bytes_before']    = (int) filesize($file_path);
    $report['bytes_after']     = $report['bytes_before'];
    $report['too_small']       = (($min_dimension > 0) && (min($width, $height) < $min_dimension));

    if (!in_array($type, pg_image_supported_types(), true)) {
        $report['reason'] = 'unsupported';
        return $report;
    }

    // An animated GIF, PNG or WebP: both libraries would keep only one frame.
    // An edit saved as a copy may take the first frame of an animated
    // picture: the file itself keeps its animation.
    if (in_array($type, array(IMAGETYPE_GIF, IMAGETYPE_PNG, defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : -1), true)
        && empty($edit['first_frame'])
        && pg_image_is_animated($file_path)
    ) {
        $report['reason'] = 'animated';
        return $report;
    }

    $use_imagick = class_exists('Imagick');

    if (!$use_imagick && !function_exists('imagecreatetruecolor')) {
        $report['reason'] = 'no_library';
        return $report;
    }

    // A format conversion needs a library that can actually write the target:
    // Imagick when it can, GD when only GD can.
    if ($format !== '') {

        $writer = pg_image_format_writer($format);

        if ($writer === '') {
            $report['reason'] = 'no_' . $format;
            return $report;
        }

        $use_imagick = ($writer === 'imagick');
    }

    // GD has no colour matrix: the image editor sends a GD server its colour
    // step done (the colour layer it saves from).
    if ($edit && !empty($edit['color']) && !$use_imagick) {
        $report['reason'] = 'no_color';
        return $report;
    }

    // GD turns a JPEG upright from its EXIF orientation (Imagick reads the
    // tag itself). When the file carries an Exif block whose orientation
    // cannot be read, which way up a browser shows it is not known: a copy
    // written without the tag could come out on its side, so the file is
    // left as it is.
    if (!$use_imagick && ($type == IMAGETYPE_JPEG) && (pg_image_jpeg_orientation($file_path) === 0)) {
        $report['reason'] = 'orientation_unreadable';
        return $report;
    }

    // Pixels written without their profile are shown as sRGB: a Display P3
    // (phone) or Adobe RGB photo would come out washed out, and on Optimize
    // for good. Imagick carries the profile over itself. GD decodes without
    // converting colours, so the source's RGB profile is written back into
    // its JPEG, PNG or WebP output below; a profile it cannot carry (into
    // AVIF, GIF or BMP, a grey or CMYK one, an unreadable one) leaves the
    // file as it is.
    $icc = '';

    if (!$use_imagick) {

        $icc = pg_image_icc_profile($file_path);
        $plan = pg_image_gd_icc_plan($icc, ($format !== '') ? $format : (string) image_type_to_extension($type, false));

        if ($plan === 'refuse') {
            $report['reason'] = 'color_profile';
            return $report;
        }

        if ($plan === 'none') {
            $icc = '';
        }
    }

    $resize = (($max_dimension > 0) && (max($width, $height) > max(1, $resize_trigger)));

    list($target_width, $target_height) = $resize
        ? pg_image_scaled_dimensions($width, $height, $max_dimension)
        : array($width, $height);

    if ($quality < 1) {

        // The ladder the optimize button has always used. Kept exactly so that
        // pressing optimize on an existing file produces the same bytes it did
        // before this engine existed.
        $longest = max($width, $height);

        if ($longest <= 720) {
            $quality = 85;
        } elseif ($longest <= 1280) {
            $quality = 75;
        } elseif ($longest <= 1920) {
            $quality = 65;
        } else {
            $quality = 60;
        }
    }

    $quality = max(1, min(100, $quality));

    // An edit holds the picture, its straightened copy and the result at
    // once: room for the largest of them. The editor measured the picture
    // upright, so a photo stored on its side has its edges swapped here.
    if ($edit && !$use_imagick) {
        $upright = ($type == IMAGETYPE_JPEG) && (pg_image_jpeg_orientation($file_path) >= 5);

        list($edit_width, $edit_height) = pg_image_edit_work_size($upright ? $height : $width, $upright ? $width : $height, $edit);

        if (!pg_image_ensure_memory($edit_width, $edit_height)) {
            $report['reason'] = 'too_large_to_process';
            return $report;
        }
    }

    if (!$use_imagick && !pg_image_ensure_memory($width, $height)) {
        $report['reason'] = 'too_large_to_process';
        return $report;
    }

    $data = $use_imagick
        ? pg_process_image_with_imagick($file_path, $type, $resize, $target_width, $target_height, $quality, $format, $rotate, $edit)
        : pg_process_image_with_gd($file_path, $type, $resize, $target_width, $target_height, $quality, $format, $rotate, $edit);

    if (($data === false) || ($data === '') || ($data === null)) {
        $report['status'] = 'error';
        $report['reason'] = 'failed';
        return $report;
    }

    // Bytes from a libgd build that writes a structure the profile writer
    // does not know are refused like a profile GD cannot carry: not a broken
    // picture, so a derivative does not remember it as one.
    if (is_string($icc) && ($icc !== '')) {

        $data = pg_image_embed_icc($data, $icc);

        if ($data === false) {
            $report['reason'] = 'color_profile';
            return $report;
        }
    }

    $report['status']  = 'success';
    $report['resized'] = $resize;

    // Measured from the bytes that were actually produced, not from the target
    // worked out above.
    //
    // An EXIF-rotated photo decodes sideways and is turned upright here, which
    // swaps its edges — so a 4000x3000 original that was taken with the phone
    // on its side comes out 2400 tall and 1800 wide, the opposite of what the
    // target said. The caller writes these two numbers into files.image_width /
    // image_height, and a row that disagrees with its own file sends the resize
    // button and the thumbnail after the wrong shape.
    $produced = @getimagesizefromstring($data);

    if ($produced && !empty($produced[0]) && !empty($produced[1])) {
        $report['width']  = (int) $produced[0];
        $report['height'] = (int) $produced[1];

    } elseif ($resize) {
        $report['width']  = $target_width;
        $report['height'] = $target_height;
    }

    if (!$write) {
        $report['data']         = $data;
        $report['bytes_after']  = strlen($data);
        $report['percent']      = ($report['bytes_before'] > 0)
            ? max(0, (int) round((1 - (strlen($data) / $report['bytes_before'])) * 100))
            : 0;
        return $report;
    }

    // Nothing that is bigger than what was already there gets written, and a
    // resize is no exception. This looks like an odd rule until a flat-colour
    // PNG turns up: a 3000 px diagram stored as a 256-colour palette is a few
    // tens of kilobytes, and scaling it produces smooth edges that no longer
    // fit in a palette, so the smaller picture is the heavier file. Both
    // buttons promise a lighter file; handing back a heavier one because the
    // pixel count went down is not a promise anybody made.
    //
    // The cost is that such a file keeps its original dimensions. It is also
    // already light, so it is not the problem either button was for.
    //
    // A format conversion is exempt: there the caller asked for the format,
    // not for fewer bytes, and refusing to deliver it because the palette
    // original happened to be smaller would turn "convert" into "sometimes".
    //
    // A rotation is exempt for the same reason: the operator asked for the
    // picture the other way up, and a rotated file is nearly always a little
    // heavier than the one it replaces.
    //
    // A resize with 'exact_size' is exempt too: see the option above.
    $format_conversion = (($format !== '') && ($format !== image_type_to_extension($type, false)));

    if (pg_image_engine_no_gain(strlen($data), $report['bytes_before'], $format_conversion, $rotate, $exact_size && $resize, (bool) $edit)) {
        $report['reason']  = 'no_gain';
        $report['resized'] = false;

        // Nothing was written: the file on disk keeps its EXIF rotation,
        // and the size it is shown at is the one a write would have
        // reported. The callers write it into the width and height cache.
        list($report['width'], $report['height']) = pg_image_display_size($file_path);
        return $report;
    }

    $temporary_path = $file_path . '.pgopt' . (function_exists('getmypid') ? getmypid() : uniqid()); // disable_functions on some hosts

    // A full disk fails the write part way and leaves what it got beside the
    // file, in the file directory, where nothing else would remove it.
    if (@file_put_contents($temporary_path, $data) === false) {
        @unlink($temporary_path);
        $report['status'] = 'error';
        $report['reason'] = 'write_failed';
        return $report;
    }

    if (!@rename($temporary_path, $file_path)) {
        @unlink($temporary_path);
        $report['status'] = 'error';
        $report['reason'] = 'write_failed';
        return $report;
    }

    @clearstatcache(true, $file_path);

    $report['changed']      = true;
    $report['bytes_after']  = strlen($data);
    $report['percent']      = ($report['bytes_before'] > 0)
        ? max(0, (int) round((1 - ($report['bytes_after'] / $report['bytes_before'])) * 100))
        : 0;

    return $report;
}


/**
 * The jpeg:size hint Imagick reads a JPEG with when it is to be shrunk:
 * libjpeg then decodes at 1/2, 1/4 or 1/8 of the size, as long as the result
 * stays at least this large, instead of the whole frame. A 24-megapixel photo
 * made into a 320 px thumbnail decodes at an eighth of the memory and time.
 *
 * Twice the target's longest edge on both sides, so the resize that follows
 * still has pixels to spare whichever way the EXIF orientation turns it.
 *
 * @param int  $type          IMAGETYPE_* of the source
 * @param bool $resize        whether the picture is shrunk
 * @param int  $target_width
 * @param int  $target_height
 * @return string '' when no hint applies, else WxH
 */
function pg_image_jpeg_size_hint($type, $resize, $target_width, $target_height)
{
    $longest = max((int) $target_width, (int) $target_height);

    if (!$resize || ((int) $type !== IMAGETYPE_JPEG) || ($longest < 1)) {
        return '';
    }

    $side = 2 * $longest;

    return $side . 'x' . $side;
}


/**
 * The Imagick half of pg_process_image_file(). Returns the encoded bytes.
 *
 * @return string|false
 */
function pg_process_image_with_imagick($file_path, $type, $resize, $target_width, $target_height, $quality, $format = '', $rotate = 0, $edit = null)
{
    $image = null;

    // An edit may write another type than it reads (the image editor's
    // colour layer is written in the original's type).
    $write_type = ($edit && !empty($edit['type'])) ? (int) $edit['type'] : $type;

    try {
        $image = new Imagick();

        // An edit works on the full frame; a plain shrink of a JPEG may be
        // decoded smaller (pg_image_jpeg_size_hint()).
        $size_hint = $edit ? '' : pg_image_jpeg_size_hint($type, $resize, $target_width, $target_height);

        if ($size_hint !== '') {
            $image->setOption('jpeg:size', $size_hint);
        }

        $image->readImage(empty($edit['first_frame']) ? $file_path : ($file_path . '[0]'));

        // Rotate the pixels to match the EXIF orientation and then drop the
        // tag, rather than stripping the metadata and leaving the pixels
        // sideways. The old code kept the tag through the strip, which works
        // only for as long as every viewer honours it — and the GD path did
        // not even do that, so the same photo came out upright on one server
        // and on its side on another.
        pg_image_apply_imagick_orientation($image);

        // stripImage() drops the ICC profile with the rest of the metadata,
        // and pixels without their profile are shown as sRGB: a Display P3
        // or Adobe RGB photo turned pale. The profile is taken first and put
        // back after the strip, unless the pixels are CMYK and are converted
        // below (a CMYK profile no longer describes them then).
        // setImageProfile() attaches the bytes on every build; profileImage()
        // attaches nothing on an ImageMagick built without lcms. An sRGB
        // profile is not put back: untagged pixels are shown as sRGB anyway,
        // and it would add about 3 KB to every derivative and Optimize result.
        $icc = '';

        if ($image->getImageColorspace() != Imagick::COLORSPACE_CMYK) {
            $profiles = $image->getImageProfiles('icc', true);
            $icc = isset($profiles['icc']) ? (string) $profiles['icc'] : '';
        }

        // The image editor's export may ask for sRGB pixels instead of the
        // kept profile: converted through lcms, so nothing is put back.
        if (($icc !== '') && !empty($edit['srgb']) && !pg_image_icc_is_srgb($icc) && pg_image_imagick_converts() && (pg_image_srgb_icc() !== '')) {
            try {
                $image->profileImage('icc', pg_image_srgb_icc());
                $icc = '';
            } catch (\Exception $exception) {
                // Kept as it was: the profile still describes the pixels.
            }
        }

        $image->stripImage();

        if (($icc !== '') && !pg_image_icc_is_srgb($icc)) {
            $image->setImageProfile('icc', $icc);
        }

        // Only converted when it has to be. A CMYK JPEG shown in a browser is
        // the classic "colours went wrong after optimizing" report; tagging an
        // image that is already sRGB as linear RGB, which is what the old code
        // did with setColorspace(), is the other half of the same problem.
        if ($image->getImageColorspace() == Imagick::COLORSPACE_CMYK) {
            $image->transformImageColorspace(Imagick::COLORSPACE_SRGB);
        }

        if ($edit && !pg_image_edit_imagick($image, $edit, pg_image_edit_keeps_alpha($write_type, $format))) {
            $image->clear();
            $image->destroy();
            return false;
        }

        // The export's longest edge, after the overlay: the result as a
        // whole is scaled.
        if ($edit && !empty($edit['edge'])) {
            list($edge_width, $edge_height) = pg_image_scaled_dimensions($image->getImageWidth(), $image->getImageHeight(), (int) $edit['edge']);

            if (($edge_width !== $image->getImageWidth()) || ($edge_height !== $image->getImageHeight())) {
                $image->resizeImage($edge_width, $edge_height, Imagick::FILTER_LANCZOS, 1);
            }
        }

        if ($resize) {

            // The orientation fix above can have swapped the edges, so the
            // target is worked out again from the upright picture, as the GD
            // half does. Taken from getimagesize() alone, a phone photo stored
            // 4000x3000 on its side was turned to 3000x4000 and then squeezed
            // into 2400x1800.
            list($target_width, $target_height) = pg_image_scaled_dimensions(
                $image->getImageWidth(),
                $image->getImageHeight(),
                max($target_width, $target_height));

            $image->resizeImage($target_width, $target_height, Imagick::FILTER_LANCZOS, 1);
        }

        // After the resize: fewer pixels to turn. Imagick's positive angle
        // is clockwise, which is the direction the option is written in.
        if ($rotate > 0) {
            $image->rotateImage(new ImagickPixel('none'), $rotate);
        }

        if (($format === '') && ($write_type !== $type)) {
            $image->setImageFormat(image_type_to_extension($write_type, false));
        }

        if ($format === 'webp') {
            $image->setImageFormat('webp');
            $image->setImageCompressionQuality($quality);
            $image->setOption('webp:method', '6');

        } elseif ($format === 'avif') {
            // AVIF is written by ImageMagick's heic coder through libheif.
            // Its speed runs from 0 (smallest file, slowest) to 9; 6 keeps a
            // 1920 px encode within a request. A build that does not know the
            // option ignores it.
            $image->setImageFormat('avif');
            $image->setImageCompressionQuality($quality);
            $image->setOption('heic:speed', '6');

        } elseif ($write_type == IMAGETYPE_JPEG) {
            $image->setImageCompression(Imagick::COMPRESSION_JPEG);
            // Progressive: the picture appears at low detail and sharpens,
            // instead of filling in one band at a time. The image editor's
            // export may ask for a baseline one.
            $image->setInterlaceScheme((isset($edit['progressive']) && !$edit['progressive']) ? Imagick::INTERLACE_NO : Imagick::INTERLACE_PLANE);
            $image->setImageCompressionQuality($quality);

        } elseif ($write_type == IMAGETYPE_PNG) {
            // PNG is lossless, so quality does nothing here; the saving comes
            // from the zlib level and the filter.
            $image->setImageCompression(Imagick::COMPRESSION_ZIP);
            $image->setOption('png:compression-level', '9');
            $image->setOption('png:compression-filter', '5');

            // The image editor's colour reduction: a palette PNG, alpha
            // kept, no dithering (flat graphics stay flat).
            if (!empty($edit['colors'])) {
                $image->quantizeImage((int) $edit['colors'], Imagick::COLORSPACE_SRGB, 0, false, false);
            }

        } elseif (defined('IMAGETYPE_WEBP') && ($write_type == IMAGETYPE_WEBP)) {
            $image->setImageCompressionQuality($quality);
            $image->setOption('webp:method', '6');

        } else {
            $image->setImageCompressionQuality($quality);
        }

        $data = $image->getImageBlob();

        $image->clear();
        $image->destroy();

        return $data;

    } catch (\Exception $exception) {

        if ($image) {
            @$image->clear();
            @$image->destroy();
        }

        return false;

    } catch (Throwable $throwable) {

        if ($image) {
            @$image->clear();
            @$image->destroy();
        }

        return false;
    }
}


/**
 * Turn an EXIF orientation into real pixels and clear the tag.
 *
 * @param Imagick $image
 * @return void
 */
function pg_image_apply_imagick_orientation($image)
{
    try {
        $orientation = $image->getImageOrientation();
    } catch (\Exception $exception) {
        return;
    }

    $background = new ImagickPixel('none');

    switch ($orientation) {

        case Imagick::ORIENTATION_TOPRIGHT:
            $image->flopImage();
            break;

        case Imagick::ORIENTATION_BOTTOMRIGHT:
            $image->rotateImage($background, 180);
            break;

        case Imagick::ORIENTATION_BOTTOMLEFT:
            $image->flopImage();
            $image->rotateImage($background, 180);
            break;

        case Imagick::ORIENTATION_LEFTTOP:
            $image->flopImage();
            $image->rotateImage($background, -90);
            break;

        case Imagick::ORIENTATION_RIGHTTOP:
            $image->rotateImage($background, 90);
            break;

        case Imagick::ORIENTATION_RIGHTBOTTOM:
            $image->flopImage();
            $image->rotateImage($background, 90);
            break;

        case Imagick::ORIENTATION_LEFTBOTTOM:
            $image->rotateImage($background, -90);
            break;

        default:
            return;
    }

    $image->setImageOrientation(Imagick::ORIENTATION_TOPLEFT);
}


/**
 * The GD half of pg_process_image_file(). Returns the encoded bytes.
 *
 * @return string|false
 */
function pg_process_image_with_gd($file_path, $type, $resize, $target_width, $target_height, $quality, $format = '', $rotate = 0, $edit = null)
{
    $source = pg_image_gd_read($file_path, $type);
    $write_type = ($edit && !empty($edit['type'])) ? (int) $edit['type'] : $type;

    if (!$source) {
        return false;
    }

    // JPEG only: it is the one format here that carries EXIF.
    if ($type == IMAGETYPE_JPEG) {
        $source = pg_image_apply_gd_orientation($source, $file_path);
    }

    $source_width  = imagesx($source);
    $source_height = imagesy($source);

    // A palette PNG (PNG-8, and a greyscale PNG, which GD reads as a
    // palette) is written back as a palette when the result still fits one
    // (the PNG case below); every step here works on a truecolor copy.
    $palette_png = ($type == IMAGETYPE_PNG) && function_exists('imageistruecolor') && !imageistruecolor($source);

    // A GIF decodes as a palette with at most one transparent index. The
    // resize canvas and imagerotate() are truecolor, and the GIF writer only
    // gets that transparency back when told which truecolor value stands for
    // it (see the GIF case below), so whether there was one is noted here.
    $gif_transparent = ($type == IMAGETYPE_GIF) && (imagecolortransparent($source) >= 0);

    $image = $source;

    if ($edit) {
        $image = pg_image_edit_gd($source, $edit, pg_image_edit_keeps_alpha($write_type, $format));

        if (!$image) {
            return false;
        }

        // The corners a crop shape cut are rgb 0,0,0 alpha 127, which the
        // GIF case below writes transparent.
        if (!empty($edit['shape']) && ($edit['shape'] !== 'rect')) {
            $gif_transparent = true;
        }

        if (!empty($edit['edge'])) {
            $image = pg_image_edit_gd_edge($image, (int) $edit['edge']);

            if (!$image) {
                return false;
            }
        }
    }

    if ($resize) {

        // The orientation fix above can have swapped the edges, so the target
        // is worked out again from what is actually in memory rather than
        // from what getimagesize() reported.
        list($target_width, $target_height) = pg_image_scaled_dimensions(
            $source_width,
            $source_height,
            max($target_width, $target_height));

        $image = imagecreatetruecolor($target_width, $target_height);

        if (!$image) {
            pg_image_destroy($source);
            return false;
        }

        // Without this a transparent PNG or GIF comes back on a black
        // rectangle: a fresh truecolor canvas is opaque black, and blending
        // the source onto it keeps the black.
        if (($type == IMAGETYPE_PNG)
            || ($type == IMAGETYPE_GIF)
            || (defined('IMAGETYPE_WEBP') && ($type == IMAGETYPE_WEBP))
        ) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $transparent = imagecolorallocatealpha($image, 255, 255, 255, 127);
            imagefilledrectangle($image, 0, 0, $target_width, $target_height, $transparent);
        }

        imagecopyresampled(
            $image, $source,
            0, 0, 0, 0,
            $target_width, $target_height,
            $source_width, $source_height);

        pg_image_destroy($source);

    } elseif (($write_type == IMAGETYPE_PNG) || (defined('IMAGETYPE_WEBP') && ($write_type == IMAGETYPE_WEBP))) {
        imagesavealpha($image, true);
    }

    // GD's positive angle is counter-clockwise, the opposite of Imagick's,
    // so the clockwise quarter the option asks for is a negative turn here.
    // The uncovered corners of a quarter turn are none, of an odd angle
    // would be the fill colour -- a transparent one, so a PNG or WebP with
    // an alpha channel keeps it.
    if ($rotate > 0) {

        if (function_exists('imagepalettetotruecolor') && function_exists('imageistruecolor') && !imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        $fill = imagecolorallocatealpha($image, 255, 255, 255, 127);
        $turned = @imagerotate($image, -$rotate, $fill);

        if (!$turned) {
            pg_image_destroy($image);
            return false;
        }

        pg_image_destroy($image);
        $image = $turned;

        if (($type == IMAGETYPE_PNG) || (defined('IMAGETYPE_WEBP') && ($type == IMAGETYPE_WEBP))) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }
    }

    ob_start();

    $written = false;

    if (($format === 'webp') || ($format === 'avif')) {

        // imagewebp() and imageavif() need a truecolor canvas; a palette GIF
        // or PNG-8 that skipped the resize path above is still in palette
        // form here. The conversion keeps the alpha channel.
        if (function_exists('imageistruecolor') && !imageistruecolor($image) && function_exists('imagepalettetotruecolor')) {
            imagepalettetotruecolor($image);
        }

        imagesavealpha($image, true);

        if ($format === 'webp') {
            $written = function_exists('imagewebp') ? imagewebp($image, null, $quality) : false;

        // A GD built against a libavif that can decode but not encode has
        // the function and fails with a warning; that is a failed write here.
        } else {
            $written = function_exists('imageavif') ? @imageavif($image, null, $quality) : false; // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.imageavifFound -- guarded by function_exists()
        }

        $data = ob_get_clean();

        pg_image_destroy($image);

        if (!$written || ($data === '')) {
            return false;
        }

        return $data;
    }

    switch ($write_type) {

        case IMAGETYPE_JPEG:
            imageinterlace($image, !isset($edit['progressive']) || (bool) $edit['progressive']);
            $written = imagejpeg($image, null, $quality);
            break;

        case IMAGETYPE_PNG:
            // A palette source written as truecolor RGBA came back two to
            // three times its size after a turn, a flip or a crop that added
            // no colour (#9118); while the picture still holds 256 colours
            // or fewer it is written as a palette again, pixel for pixel.
            if ($palette_png) {
                $palette = pg_image_gd_exact_palette($image, 256);

                if ($palette) {
                    pg_image_destroy($image);
                    $image = $palette;
                }
            }

            // GD's png argument is a zlib level, 0-9, not a quality.
            $written = imagepng($image, null, 9);
            break;

        case IMAGETYPE_GIF:
            // A truecolor canvas (after a resize or a turn) reaches imagegif()
            // with its transparent pixels as rgb 0,0,0 alpha 127: that is what
            // imagepalettetotruecolor() writes for the transparent index and
            // what resampling leaves where every source pixel was transparent.
            // libgd's palette quantizer drops alpha, so those pixels would
            // land on the nearest opaque colour (a black background); it only
            // maps pixels that equal the image's transparent value to the
            // GIF's transparent index. imagepalettetotruecolor() sets that
            // value to the hidden colour under the index instead, which no
            // pixel has, so it is pointed at the pixels' actual value here.
            if ($gif_transparent && function_exists('imageistruecolor') && imageistruecolor($image)) {
                imagecolortransparent($image, imagecolorallocatealpha($image, 0, 0, 0, 127));
            }

            $written = imagegif($image);
            break;

        case IMAGETYPE_BMP:
            $written = function_exists('imagebmp') ? imagebmp($image) : false; // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.imagebmpFound -- guarded by function_exists()
            break;

        default:
            if (defined('IMAGETYPE_WEBP') && ($write_type == IMAGETYPE_WEBP) && function_exists('imagewebp')) {
                $written = imagewebp($image, null, $quality);
            }
            break;
    }

    $data = ob_get_clean();

    pg_image_destroy($image);

    if (!$written || ($data === '')) {
        return false;
    }

    return $data;
}


/**
 * A truecolor GD picture as a palette picture with exactly its pixels, when
 * it holds at most $max colours (each red, green, blue and alpha value
 * counted as its own colour): every colour gets a palette entry of its own,
 * with its alpha, which the PNG writer puts in the tRNS chunk. GD's own
 * imagetruecolortopalette() reduces the colours, so it is not used: a
 * picture that fits the palette keeps every pixel. False when the picture
 * holds more colours, is larger than 16,777,216 pixels (the scan reads each
 * pixel twice) or is not truecolor; the picture given is left as it is.
 *
 * @param resource|GdImage $image
 * @param int              $max   1-256
 * @return resource|GdImage|false
 */
function pg_image_gd_exact_palette($image, $max = 256)
{
    $max = max(1, min(256, (int) $max));

    if (!function_exists('imageistruecolor') || !imageistruecolor($image)) {
        return false;
    }

    $width = imagesx($image);
    $height = imagesy($image);

    if (($width < 1) || ($height < 1) || (($width * $height) > 16777216)) {
        return false;
    }

    // Packed alpha-red-green-blue value => palette index, in the order the
    // colours are met.
    $indexes = array();
    $count = 0;

    for ($y = 0; $y < $height; $y++) {
        for ($x = 0; $x < $width; $x++) {
            $color = imagecolorat($image, $x, $y);

            if (!isset($indexes[$color])) {
                if ($count === $max) {
                    return false;
                }

                $indexes[$color] = $count;
                $count++;
            }
        }
    }

    $palette = imagecreate($width, $height);

    if (!$palette) {
        return false;
    }

    foreach ($indexes as $color => $index) {
        if (imagecolorallocatealpha($palette, ($color >> 16) & 0xFF, ($color >> 8) & 0xFF, $color & 0xFF, ($color >> 24) & 0x7F) !== $index) {
            pg_image_destroy($palette);
            return false;
        }
    }

    // A new palette picture is all index 0 (the first colour met), so only
    // the other runs of a row are drawn, each as one line.
    for ($y = 0; $y < $height; $y++) {
        $start = 0;
        $run = $indexes[imagecolorat($image, 0, $y)];

        for ($x = 1; $x <= $width; $x++) {
            $index = ($x < $width) ? $indexes[imagecolorat($image, $x, $y)] : -1;

            if ($index !== $run) {
                if ($run !== 0) {
                    imageline($palette, $start, $y, $x - 1, $y, $run);
                }

                $start = $x;
                $run = $index;
            }
        }
    }

    return $palette;
}


/**
 * Whether the written picture can keep transparency. A crop shape cut into a
 * JPEG or BMP gets white corners instead.
 *
 * @param int    $type   the source's IMAGETYPE_*
 * @param string $format '', 'webp' or 'avif'
 * @return bool
 */
function pg_image_edit_keeps_alpha($type, $format)
{
    if ($format !== '') {
        return true;
    }

    return in_array($type, array(IMAGETYPE_PNG, IMAGETYPE_GIF, defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : -1), true);
}

/**
 * The smallest scale of a picture turned by $degrees around the centre of its
 * rw x rh box that still covers the crop box, so a straightened picture never
 * shows its corners: coverScale() of assets/js/pg_image_editor_model.js, which
 * draws the preview.
 *
 * @param array $crop x, y, w, h inside the rw x rh box
 * @return float
 */
function pg_image_edit_cover_scale($crop, $rw, $rh, $degrees)
{
    if (!$degrees) {
        return 1.0;
    }

    $a = -$degrees * M_PI / 180;
    $co = cos($a);
    $si = sin($a);
    $scale = 1.0;
    $corners = array(
        array($crop['x'], $crop['y']),
        array($crop['x'] + $crop['w'], $crop['y']),
        array($crop['x'], $crop['y'] + $crop['h']),
        array($crop['x'] + $crop['w'], $crop['y'] + $crop['h']));

    foreach ($corners as $corner) {
        $dx = $corner[0] - $rw / 2;
        $dy = $corner[1] - $rh / 2;
        $scale = max($scale, 2 * abs($dx * $co - $dy * $si) / $rw, 2 * abs($dx * $si + $dy * $co) / $rh);
    }

    return $scale;
}

/**
 * An edit recipe made concrete for a w x h picture (upright, before the
 * recipe's quarter turn): the turned size rw x rh, the crop box in it, the
 * straightening's cover scale and the output size.
 *
 * The crop is measured in the editor's turned space, space_w x space_h: the
 * picture as the browser loaded it. A file of another size is cropped at the
 * same place.
 *
 * @return array rw, rh, crop {x, y, w, h}, scale, out_w, out_h
 */
function pg_image_edit_plan($width, $height, $edit)
{
    $rot = isset($edit['rot']) ? (int) $edit['rot'] : 0;
    $rw = ($rot % 180) ? $height : $width;
    $rh = ($rot % 180) ? $width : $height;
    $crop = array('x' => 0, 'y' => 0, 'w' => $rw, 'h' => $rh);

    if (!empty($edit['crop']) && is_array($edit['crop'])) {
        $fx = !empty($edit['space_w']) ? ($rw / $edit['space_w']) : 1;
        $fy = !empty($edit['space_h']) ? ($rh / $edit['space_h']) : 1;
        $c = $edit['crop'];

        $crop['x'] = max(0, min($rw - 1, $c['x'] * $fx));
        $crop['y'] = max(0, min($rh - 1, $c['y'] * $fy));
        $crop['w'] = max(1, min($rw - $crop['x'], $c['w'] * $fx));
        $crop['h'] = max(1, min($rh - $crop['y'], $c['h'] * $fy));
    }

    $out_w = !empty($edit['out_w']) ? (int) $edit['out_w'] : (int) round($crop['w']);
    $out_h = !empty($edit['out_h']) ? (int) $edit['out_h'] : (int) round($crop['h']);

    return array(
        'rw'    => $rw,
        'rh'    => $rh,
        'crop'  => $crop,
        'scale' => pg_image_edit_cover_scale($crop, $rw, $rh, isset($edit['straighten']) ? (float) $edit['straighten'] : 0),
        'out_w' => max(1, $out_w),
        'out_h' => max(1, $out_h));
}

/**
 * The largest picture an edit of a w x h picture (upright) holds, for
 * pg_image_ensure_memory(): the turned picture, its straightened copy (grown
 * to hold the turned corners) or the output.
 *
 * @return array width, height
 */
function pg_image_edit_work_size($width, $height, $edit)
{
    $plan = pg_image_edit_plan($width, $height, $edit);
    $a = abs((isset($edit['straighten']) ? (float) $edit['straighten'] : 0) * M_PI / 180);
    $bw = $plan['scale'] * ($plan['rw'] * cos($a) + $plan['rh'] * sin($a));
    $bh = $plan['scale'] * ($plan['rw'] * sin($a) + $plan['rh'] * cos($a));

    $ew = !empty($edit['extend']) ? max((int) $edit['extend']['w'], isset($edit['extend']['pw']) ? (int) $edit['extend']['pw'] : 0) : 0;
    $eh = !empty($edit['extend']) ? max((int) $edit['extend']['h'], isset($edit['extend']['ph']) ? (int) $edit['extend']['ph'] : 0) : 0;

    return array(
        (int) ceil(max($plan['rw'], $bw, $plan['out_w'], $ew)),
        (int) ceil(max($plan['rh'], $bh, $plan['out_h'], $eh)));
}

/**
 * The crop box at (x, y) as whole pixels inside a w x h picture.
 *
 * @return array x, y, w, h
 */
function pg_image_edit_source_box($x, $y, $crop, $width, $height)
{
    $w = max(1, min($width, (int) round($crop['w'])));
    $h = max(1, min($height, (int) round($crop['h'])));

    return array(
        max(0, min($width - $w, (int) round($x))),
        max(0, min($height - $h, (int) round($y))),
        $w,
        $h);
}

/**
 * The image editor's recipe on an Imagick picture, in place, in the order the
 * preview draws it (pictureMatrix() of the model): the quarter turn, the flips
 * of the turned picture, the straightening scaled to keep the crop covered,
 * the crop, the output size, the overlay, the crop shape. The shape comes
 * last because the preview clips the layers to it too, unless the canvas
 * reaches past the picture (extend): then it cuts the picture before the
 * canvas, whose fill shows in the cut corners, and leaves the layers whole.
 *
 * @param Imagick $image upright, sRGB
 * @param array   $edit  the recipe of pg_image_edit_validate()
 * @param bool    $alpha the written format keeps transparency
 * @return bool
 */
function pg_image_edit_imagick($image, $edit, $alpha)
{
    $none = new ImagickPixel('none');
    $rot = isset($edit['rot']) ? (int) $edit['rot'] : 0;

    // Imagick's positive angle is clockwise, as the editor's.
    if ($rot > 0) {
        $image->rotateImage($none, $rot);
    }

    if (!empty($edit['flip_x'])) {
        $image->flopImage();
    }

    if (!empty($edit['flip_y'])) {
        $image->flipImage();
    }

    $image->setImagePage(0, 0, 0, 0);

    // Planned on the turned picture: its own size, no turn left to make.
    $plan = pg_image_edit_plan($image->getImageWidth(), $image->getImageHeight(), array_merge($edit, array('rot' => 0)));
    $degrees = isset($edit['straighten']) ? (float) $edit['straighten'] : 0;
    $x = $plan['crop']['x'];
    $y = $plan['crop']['y'];

    if ($degrees != 0) {
        // Scaled, then turned around its centre: the canvas grows to hold the
        // turned corners, and the crop box moves by half the growth.
        $image->resizeImage(max(1, (int) round($plan['rw'] * $plan['scale'])), max(1, (int) round($plan['rh'] * $plan['scale'])), Imagick::FILTER_LANCZOS, 1);
        $image->rotateImage($none, $degrees);
        $image->setImagePage(0, 0, 0, 0);
        $x += ($image->getImageWidth() - $plan['rw']) / 2;
        $y += ($image->getImageHeight() - $plan['rh']) / 2;
    }

    list($sx, $sy, $sw, $sh) = pg_image_edit_source_box($x, $y, $plan['crop'], $image->getImageWidth(), $image->getImageHeight());

    $image->cropImage($sw, $sh, $sx, $sy);
    $image->setImagePage(0, 0, 0, 0);

    if (($sw != $plan['out_w']) || ($sh != $plan['out_h'])) {
        $image->resizeImage($plan['out_w'], $plan['out_h'], Imagick::FILTER_LANCZOS, 1);
    }

    if (!empty($edit['color'])) {
        $m = $edit['color']['matrix'];

        // ImageMagick's 6 x 6 matrix: rows and columns R, G, B, K, A and
        // the offset, which counts from 0 to 1 as the preview's does.
        $image->colorMatrixImage(array(
            $m[0], $m[1], $m[2], 0, 0, $m[4],
            $m[5], $m[6], $m[7], 0, 0, $m[9],
            $m[10], $m[11], $m[12], 0, 0, $m[14],
            0, 0, 0, 1, 0, 0,
            0, 0, 0, 0, 1, 0,
            0, 0, 0, 0, 0, 1));

        if (method_exists($image, 'clampImage')) {
            $image->clampImage();
        }

        // gammaImage(g) gives v^(1/g); the recipe holds the exponent.
        if ((float) $edit['color']['gamma'] != 1.0) {
            $image->gammaImage(1 / $edit['color']['gamma']);
        }
    }

    // An unsharp mask over a 3 x 3 binomial blur (sigma 0.85), the kernel
    // GD and the preview use.
    if (!empty($edit['sharpen'])) {
        $image->unsharpMaskImage(1, 0.85, (float) $edit['sharpen'], 0);
    }

    if (!empty($edit['vignette'])) {
        list($mw, $mh, $alphas) = pg_image_edit_vignette_alphas($plan['out_w'], $plan['out_h'], $edit['vignette']);
        $pixels = array();

        foreach ($alphas as $alpha) {
            array_push($pixels, 0, 0, 0, (int) round($alpha * 255));
        }

        $vignette = new Imagick();
        $vignette->newImage($mw, $mh, new ImagickPixel('transparent'), 'png');
        $vignette->importImagePixels(0, 0, $mw, $mh, 'RGBA', Imagick::PIXEL_CHAR, $pixels);
        $vignette->resizeImage($plan['out_w'], $plan['out_h'], Imagick::FILTER_TRIANGLE, 1);
        $image->compositeImage($vignette, Imagick::COMPOSITE_OVER, 0, 0);
        $vignette->clear();
        $vignette->destroy();
    }

    // The selection's areas, before the redaction burns in over them.
    if (!empty($edit['masks'])) {
        pg_image_edit_masks_imagick($image, $edit['masks'], $alpha);
    }

    if (!empty($edit['redact'])) {
        pg_image_edit_redact_imagick($image, $edit['redact']);
    }

    $shape = isset($edit['shape']) ? (string) $edit['shape'] : 'rect';
    $shaped = ($shape === 'rounded') || ($shape === 'circle');

    if (!empty($edit['extend'])) {
        $e = $edit['extend'];
        $fill = $e['fill'] ? $e['fill'] : ($alpha ? null : array(255, 255, 255));
        $color = $fill ? new ImagickPixel(sprintf('rgb(%d,%d,%d)', $fill[0], $fill[1], $fill[2])) : null;

        // A picture resized on its canvas comes to its size there first.
        if (!empty($e['pw']) && (($e['pw'] != $image->getImageWidth()) || ($e['ph'] != $image->getImageHeight()))) {
            $image->resizeImage($e['pw'], $e['ph'], Imagick::FILTER_LANCZOS, 1);
        }

        // The shape is the picture's: cut before the canvas grows around it.
        if ($shaped) {
            pg_image_edit_imagick_shape($image, $shape);
        }

        // The picture placed at x, y on a w x h canvas: what lies outside it
        // takes the fill, what lies off the canvas is trimmed.
        $image->setImageAlphaChannel(Imagick::ALPHACHANNEL_SET);
        $image->setImageBackgroundColor($color ? $color : $none);
        $image->extentImage($e['w'], $e['h'], -$e['x'], -$e['y']);
        $image->setImagePage(0, 0, 0, 0);

        // The corners the shape cut take the fill too, as GD's canvas does.
        if ($shaped && $color) {
            $under = new Imagick();
            $under->newImage($e['w'], $e['h'], $color);
            $image->compositeImage($under, Imagick::COMPOSITE_DSTOVER, 0, 0);
            $under->clear();
            $under->destroy();
        }
    }

    if (!empty($edit['overlay'])) {
        $overlay = new Imagick($edit['overlay']);
        $image->compositeImage($overlay, Imagick::COMPOSITE_OVER, 0, 0);
        $overlay->clear();
        $overlay->destroy();
    }

    if (!$shaped || !empty($edit['extend'])) {
        return true;
    }

    // Without a canvas around the picture the shape cuts the whole result,
    // the layers too, as the preview clips them.
    pg_image_edit_imagick_shape($image, $shape);

    // No alpha in the written format: the cut corners are white.
    if (!$alpha) {
        $white = new Imagick();
        $white->newImage($image->getImageWidth(), $image->getImageHeight(), new ImagickPixel('white'));
        $image->compositeImage($white, Imagick::COMPOSITE_DSTOVER, 0, 0);
        $white->clear();
        $white->destroy();
    }

    return true;
}

/**
 * The crop shape on an Imagick picture, in place: what lies outside the
 * ellipse (circle) or the box with rounded corners (12 % of the shorter side,
 * as the preview draws it) becomes transparent.
 *
 * @param Imagick $image
 * @param string  $shape rounded or circle
 * @return void
 */
function pg_image_edit_imagick_shape($image, $shape)
{
    // Drawing coordinates name pixel centres, so the edges of a w x h
    // picture lie at -0.5 and w - 0.5.
    $w = $image->getImageWidth();
    $h = $image->getImageHeight();
    $mask = new Imagick();
    $mask->newImage($w, $h, new ImagickPixel('transparent'), 'png');
    $draw = new ImagickDraw();
    $draw->setFillColor(new ImagickPixel('white'));

    if ($shape === 'circle') {
        $draw->ellipse(($w - 1) / 2, ($h - 1) / 2, $w / 2, $h / 2, 0, 360);
    } else {
        $radius = min($w, $h) * 0.12;
        $draw->roundRectangle(-0.5, -0.5, $w - 0.5, $h - 0.5, $radius, $radius);
    }

    $mask->drawImage($draw);
    $image->setImageAlphaChannel(Imagick::ALPHACHANNEL_SET);
    $image->compositeImage($mask, Imagick::COMPOSITE_DSTIN, 0, 0);
    $mask->clear();
    $mask->destroy();
}

// A transparent truecolor GD canvas that keeps its alpha when written. The
// clear colour is rgb 0,0,0 alpha 127, the one a GIF writes transparent.
function pg_image_edit_gd_canvas($width, $height)
{
    $canvas = imagecreatetruecolor(max(1, (int) $width), max(1, (int) $height));

    if (!$canvas) {
        return false;
    }

    imagealphablending($canvas, false);
    imagesavealpha($canvas, true);
    imagefilledrectangle($canvas, 0, 0, imagesx($canvas) - 1, imagesy($canvas) - 1, imagecolorallocatealpha($canvas, 0, 0, 0, 127));

    return $canvas;
}

/**
 * The image editor's recipe on a GD picture, as pg_image_edit_imagick() does
 * it. The picture given is destroyed.
 *
 * @param resource|GdImage $image upright
 * @param array            $edit  the recipe of pg_image_edit_validate()
 * @param bool             $alpha the written format keeps transparency
 * @return resource|GdImage|false the edited picture
 */
function pg_image_edit_gd($image, $edit, $alpha)
{
    if (function_exists('imageistruecolor') && !imageistruecolor($image) && function_exists('imagepalettetotruecolor')) {
        imagepalettetotruecolor($image);
    }

    imagealphablending($image, false);
    imagesavealpha($image, true);

    // GD's positive angle is counter-clockwise, the editor's clockwise.
    $rot = isset($edit['rot']) ? (int) $edit['rot'] : 0;

    if ($rot > 0) {
        $turned = @imagerotate($image, -$rot, imagecolorallocatealpha($image, 0, 0, 0, 127));
        pg_image_destroy($image);

        if (!$turned) {
            return false;
        }

        $image = $turned;
        imagealphablending($image, false);
        imagesavealpha($image, true);
    }

    if (!empty($edit['flip_x'])) {
        imageflip($image, IMG_FLIP_HORIZONTAL);
    }

    if (!empty($edit['flip_y'])) {
        imageflip($image, IMG_FLIP_VERTICAL);
    }

    $plan = pg_image_edit_plan(imagesx($image), imagesy($image), array_merge($edit, array('rot' => 0)));
    $degrees = isset($edit['straighten']) ? (float) $edit['straighten'] : 0;
    $x = $plan['crop']['x'];
    $y = $plan['crop']['y'];

    if ($degrees != 0) {
        $scaled = pg_image_edit_gd_canvas(round($plan['rw'] * $plan['scale']), round($plan['rh'] * $plan['scale']));

        if (!$scaled) {
            pg_image_destroy($image);
            return false;
        }

        imagecopyresampled($scaled, $image, 0, 0, 0, 0, imagesx($scaled), imagesy($scaled), imagesx($image), imagesy($image));
        pg_image_destroy($image);

        $image = @imagerotate($scaled, -$degrees, imagecolorallocatealpha($scaled, 0, 0, 0, 127));
        pg_image_destroy($scaled);

        if (!$image) {
            return false;
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);
        $x += (imagesx($image) - $plan['rw']) / 2;
        $y += (imagesy($image) - $plan['rh']) / 2;
    }

    list($sx, $sy, $sw, $sh) = pg_image_edit_source_box($x, $y, $plan['crop'], imagesx($image), imagesy($image));
    $out = pg_image_edit_gd_canvas($plan['out_w'], $plan['out_h']);

    if (!$out) {
        pg_image_destroy($image);
        return false;
    }

    imagecopyresampled($out, $image, 0, 0, $sx, $sy, $plan['out_w'], $plan['out_h'], $sw, $sh);
    pg_image_destroy($image);

    if (!empty($edit['sharpen'])) {
        $a = (float) $edit['sharpen'];
        // GD cuts the result to a whole number: the offset of 0.5 rounds it.
        imageconvolution($out, array(array(-$a / 16, -$a / 8, -$a / 16), array(-$a / 8, 1 + 0.75 * $a, -$a / 8), array(-$a / 16, -$a / 8, -$a / 16)), 1, 0.5);
    }

    if (!empty($edit['vignette']) && !pg_image_edit_vignette_gd($out, $edit['vignette'])) {
        pg_image_destroy($out);
        return false;
    }

    if (!empty($edit['masks']) && !pg_image_edit_masks_gd($out, $edit['masks'], $alpha)) {
        pg_image_destroy($out);
        return false;
    }

    if (!empty($edit['redact']) && !pg_image_edit_redact_gd($out, $edit['redact'])) {
        pg_image_destroy($out);
        return false;
    }

    $shape = isset($edit['shape']) ? (string) $edit['shape'] : 'rect';
    $shaped = ($shape === 'rounded') || ($shape === 'circle');

    if (!empty($edit['extend'])) {
        // A picture resized on its canvas comes to its size there first.
        if (!empty($edit['extend']['pw']) && (($edit['extend']['pw'] != imagesx($out)) || ($edit['extend']['ph'] != imagesy($out)))) {
            $sized = pg_image_edit_gd_canvas($edit['extend']['pw'], $edit['extend']['ph']);

            if (!$sized) {
                pg_image_destroy($out);
                return false;
            }

            imagecopyresampled($sized, $out, 0, 0, 0, 0, imagesx($sized), imagesy($sized), imagesx($out), imagesy($out));
            pg_image_destroy($out);
            $out = $sized;
        }

        // The shape is the picture's: its cut corners transparent, so the
        // canvas fill shows in them once the picture is laid on it.
        if ($shaped) {
            pg_image_edit_gd_shape($out, $shape, true);
        }

        $out = pg_image_edit_gd_extend($out, $edit['extend'], $alpha);

        if (!$out) {
            return false;
        }
    }

    if (!empty($edit['overlay'])) {
        $overlay = @imagecreatefrompng($edit['overlay']);

        if (!$overlay) {
            pg_image_destroy($out);
            return false;
        }

        imagealphablending($out, true);
        imagecopyresampled($out, $overlay, 0, 0, 0, 0, imagesx($out), imagesy($out), imagesx($overlay), imagesy($overlay));
        imagealphablending($out, false);
        pg_image_destroy($overlay);
    }

    // Without a canvas around the picture the shape cuts the whole result,
    // the layers too, as the preview clips them.
    if ($shaped && empty($edit['extend'])) {
        pg_image_edit_gd_shape($out, $shape, $alpha);
    }

    return $out;
}

/**
 * The export's longest edge under GD: the result scaled down, its alpha
 * kept; never enlarged. The picture given is destroyed when scaled.
 *
 * @param resource|GdImage $image
 * @param int              $edge
 * @return resource|GdImage|false
 */
function pg_image_edit_gd_edge($image, $edge)
{
    $width = imagesx($image);
    $height = imagesy($image);

    list($target_width, $target_height) = pg_image_scaled_dimensions($width, $height, $edge);

    if (($target_width === $width) && ($target_height === $height)) {
        return $image;
    }

    $scaled = pg_image_edit_gd_canvas($target_width, $target_height);

    if (!$scaled) {
        pg_image_destroy($image);
        return false;
    }

    imagecopyresampled($scaled, $image, 0, 0, 0, 0, $target_width, $target_height, $width, $height);
    pg_image_destroy($image);

    return $scaled;
}


/**
 * The canvas step under GD: the picture placed at x, y on a w x h canvas of
 * the fill (transparent when null; white for a format without alpha), the
 * part off the canvas trimmed. The picture given is destroyed.
 *
 * @param resource|GdImage $image
 * @param array            $extend w, h, x, y, fill (array(r, g, b) or null)
 * @param bool             $alpha  the written format keeps transparency
 * @return resource|GdImage|false
 */
function pg_image_edit_gd_extend($image, $extend, $alpha)
{
    $canvas = pg_image_edit_gd_canvas($extend['w'], $extend['h']);

    if (!$canvas) {
        pg_image_destroy($image);
        return false;
    }

    $fill = $extend['fill'] ? $extend['fill'] : ($alpha ? null : array(255, 255, 255));

    if ($fill) {
        imagefilledrectangle($canvas, 0, 0, imagesx($canvas) - 1, imagesy($canvas) - 1, imagecolorallocatealpha($canvas, $fill[0], $fill[1], $fill[2], 0));
        imagealphablending($canvas, true);
    }

    // Clipped by hand: the part of the picture that lands on the canvas.
    list($dx, $dy, $sx, $sy, $w, $h) = pg_image_edit_extend_box($extend, imagesx($image), imagesy($image));

    if (($w > 0) && ($h > 0)) {
        imagecopy($canvas, $image, $dx, $dy, $sx, $sy, $w, $h);
    }

    imagealphablending($canvas, false);
    pg_image_destroy($image);

    return $canvas;
}

/**
 * Where a picture of $width x $height lands on the canvas of $extend: the
 * canvas point, the picture point and the size of the part on it (0 when
 * none is). Pure.
 *
 * @return array dx, dy, sx, sy, w, h
 */
function pg_image_edit_extend_box($extend, $width, $height)
{
    $dx = max(0, (int) $extend['x']);
    $dy = max(0, (int) $extend['y']);
    $sx = $dx - (int) $extend['x'];
    $sy = $dy - (int) $extend['y'];

    return array($dx, $dy, $sx, $sy,
        max(0, min($width - $sx, (int) $extend['w'] - $dx)),
        max(0, min($height - $sy, (int) $extend['h'] - $dy)));
}

/**
 * The box a redaction works on, around an area: grown by what a blur reads
 * from beside it (three sigmas) or out to whole blocks of a pixelation (the
 * grid starts at the picture's corner), kept inside the picture. Pure.
 *
 * @return array x, y, w, h
 */
function pg_image_edit_redact_box($region, $width, $height)
{
    $x0 = $region['x'];
    $y0 = $region['y'];
    $x1 = $region['x'] + $region['w'];
    $y1 = $region['y'] + $region['h'];

    if ($region['mode'] === 'blur') {
        $grow = (int) ceil($region['sigma'] * 3);
        $x0 -= $grow;
        $y0 -= $grow;
        $x1 += $grow;
        $y1 += $grow;
    } elseif ($region['mode'] === 'pixel') {
        $b = max(1, (int) $region['block']);
        $x0 = (int) floor($x0 / $b) * $b;
        $y0 = (int) floor($y0 / $b) * $b;
        $x1 = (int) ceil($x1 / $b) * $b;
        $y1 = (int) ceil($y1 / $b) * $b;
    }

    $x0 = max(0, $x0);
    $y0 = max(0, $y0);

    return array('x' => $x0, 'y' => $y0, 'w' => max(1, min($width, $x1) - $x0), 'h' => max(1, min($height, $y1) - $y0));
}

// The redaction's solid box colour, the preview's #111317.
function pg_image_edit_redact_solid()
{
    return array(17, 19, 23);
}

/**
 * Step 4 under Imagick, in place: each area's pixels made from its box
 * (blocks, a blur or the solid colour), kept where its mask is opaque and
 * laid over the picture.
 */
function pg_image_edit_redact_imagick($image, $regions)
{
    $width = $image->getImageWidth();
    $height = $image->getImageHeight();

    foreach ($regions as $region) {
        $box = pg_image_edit_redact_box($region, $width, $height);
        $mask = new Imagick($region['mask']);

        if ($region['mode'] === 'solid') {
            list($r, $g, $b) = pg_image_edit_redact_solid();
            $fx = new Imagick();
            $fx->newImage($region['w'], $region['h'], new ImagickPixel('rgb(' . $r . ',' . $g . ',' . $b . ')'), 'png');
        } else {
            $fx = clone $image;
            $fx->cropImage($box['w'], $box['h'], $box['x'], $box['y']);
            $fx->setImagePage(0, 0, 0, 0);

            if ($region['mode'] === 'pixel') {
                // One average per block, drawn back as squares.
                $b = $region['block'];
                $fx->scaleImage(max(1, (int) ceil($box['w'] / $b)), max(1, (int) ceil($box['h'] / $b)));
                $fx->sampleImage((int) ceil($box['w'] / $b) * $b, (int) ceil($box['h'] / $b) * $b);
            } else {
                $fx->gaussianBlurImage(0, (float) $region['sigma']);
            }

            $fx->cropImage($region['w'], $region['h'], $region['x'] - $box['x'], $region['y'] - $box['y']);
            $fx->setImagePage(0, 0, 0, 0);
        }

        $fx->setImageAlphaChannel(Imagick::ALPHACHANNEL_SET);
        $fx->compositeImage($mask, Imagick::COMPOSITE_DSTIN, 0, 0);
        $image->compositeImage($fx, Imagick::COMPOSITE_OVER, $region['x'], $region['y']);
        $fx->clear();
        $fx->destroy();
        $mask->clear();
        $mask->destroy();
    }
}

/**
 * Step 4 under GD, in place, as pg_image_edit_redact_imagick(): a blur is
 * made by shrinking the box, blurring it there and drawing it back smoothly,
 * as GD has only a 3 x 3 blur.
 *
 * @return bool false when a mask could not be read
 */
function pg_image_edit_redact_gd($image, $regions)
{
    $width = imagesx($image);
    $height = imagesy($image);

    foreach ($regions as $region) {
        $mask = @imagecreatefrompng($region['mask']);

        if (!$mask) {
            return false;
        }

        $box = pg_image_edit_redact_box($region, $width, $height);
        $fx = imagecreatetruecolor($box['w'], $box['h']);

        if ($region['mode'] === 'solid') {
            list($r, $g, $b) = pg_image_edit_redact_solid();
            imagefilledrectangle($fx, 0, 0, $box['w'] - 1, $box['h'] - 1, imagecolorallocate($fx, $r, $g, $b));
        } else {
            $step = ($region['mode'] === 'pixel') ? max(1, (int) $region['block']) : max(1, $region['sigma'] / 2);
            $sw = max(1, (int) ceil($box['w'] / $step));
            $sh = max(1, (int) ceil($box['h'] / $step));
            $small = imagecreatetruecolor($sw, $sh);

            imagecopyresampled($small, $image, 0, 0, $box['x'], $box['y'], $sw, $sh, $box['w'], $box['h']);

            if ($region['mode'] === 'pixel') {
                imagecopyresized($fx, $small, 0, 0, 0, 0, $sw * $step, $sh * $step, $sw, $sh);
            } else {
                imagefilter($small, IMG_FILTER_GAUSSIAN_BLUR);
                imagefilter($small, IMG_FILTER_GAUSSIAN_BLUR);
                imagecopyresampled($fx, $small, 0, 0, 0, 0, $box['w'], $box['h'], $sw, $sh);
            }

            pg_image_destroy($small);
        }

        // Each pixel of the area takes the redacted one by its mask's
        // opacity.
        $ox = $region['x'] - $box['x'];
        $oy = $region['y'] - $box['y'];

        for ($y = 0; $y < $region['h']; $y++) {
            for ($x = 0; $x < $region['w']; $x++) {
                $a = 1 - ((imagecolorat($mask, $x, $y) >> 24) & 0x7f) / 127;

                if ($a <= 0) {
                    continue;
                }

                $c = imagecolorat($fx, $x + $ox, $y + $oy);
                $d = imagecolorat($image, $region['x'] + $x, $region['y'] + $y);
                $red = (int) round((($c >> 16) & 0xff) * $a + (($d >> 16) & 0xff) * (1 - $a));
                $green = (int) round((($c >> 8) & 0xff) * $a + (($d >> 8) & 0xff) * (1 - $a));
                $blue = (int) round(($c & 0xff) * $a + ($d & 0xff) * (1 - $a));

                imagesetpixel($image, $region['x'] + $x, $region['y'] + $y, ($d & 0x7f000000) | ($red << 16) | ($green << 8) | $blue);
            }
        }

        pg_image_destroy($fx);
        pg_image_destroy($mask);
    }

    return true;
}

/**
 * The gamma of a colour step as a table of the 256 values it maps, so a
 * pixel loop looks it up instead of calling pow(). Pure.
 *
 * @param float $gamma the exponent of pg_image_edit_color()
 * @return int[] 0-255 => 0-255
 */
function pg_image_edit_gamma_table($gamma)
{
    $table = array();

    for ($i = 0; $i < 256; $i++) {
        $table[$i] = (int) round(255 * pow($i / 255, $gamma));
    }

    return $table;
}

/**
 * One pixel through a colour step of pg_image_edit_color(): the matrix on
 * 0-255 values, rounded and kept in range, then the gamma, as applyColor()
 * of assets/js/pg_image_editor_model.js does it. Pure.
 *
 * @param array      $color matrix (20 numbers) and gamma
 * @param int[]|null $table pg_image_edit_gamma_table() of the gamma, made
 *                          here when not given
 * @return array r, g, b
 */
function pg_image_edit_color_pixel($color, $r, $g, $b, $table = null)
{
    $m = $color['matrix'];
    $table = $table ? $table : pg_image_edit_gamma_table($color['gamma']);
    $out = array();

    foreach (array(0, 5, 10) as $row) {
        $v = $m[$row] * $r + $m[$row + 1] * $g + $m[$row + 2] * $b + $m[$row + 4] * 255;
        $out[] = $table[($v < 0) ? 0 : (($v > 255) ? 255 : (int) round($v))];
    }

    return $out;
}

/**
 * The mask step under Imagick, in place, after the colour step and before
 * the redaction: each selection area of the editor (an Erase or an Adjust
 * inside layer) at its box x, y, w, h, where its mask PNG is opaque. Erase
 * makes the pixels see-through, or the fill colour (white for a format
 * without alpha), the picture under it blurred (blur, a radius in pixels)
 * or a picture the browser drew at the box's size (picture, a path); a
 * colour area takes its own colour step there.
 *
 * @param Imagick $image
 * @param array   $masks op erase or color, x, y, w, h, mask, fill, blur,
 *                       picture, color
 * @param bool    $alpha the written format keeps transparency
 * @return void
 */
function pg_image_edit_masks_imagick($image, $masks, $alpha)
{
    foreach ($masks as $area) {
        $mask = new Imagick($area['mask']);
        $backdrop = pg_image_edit_mask_backdrop($area);
        $fill = (($area['op'] === 'erase') && !$backdrop) ? ($area['fill'] ? $area['fill'] : ($alpha ? null : array(255, 255, 255))) : null;

        if (($area['op'] === 'erase') && !$fill && !$backdrop) {
            $image->setImageAlphaChannel(Imagick::ALPHACHANNEL_SET);
            $image->compositeImage($mask, Imagick::COMPOSITE_DSTOUT, $area['x'], $area['y']);
            $mask->clear();
            $mask->destroy();
            continue;
        }

        if ($backdrop === 'picture') {
            $fx = new Imagick($area['picture']);
            $fx->setImagePage(0, 0, 0, 0);
        } elseif ($backdrop === 'blur') {
            // The blur reads the picture round the box too, so its edges
            // carry no seam. A wide one runs on a copy scaled down to a
            // radius of 4 pixels and scaled back, as the GD path does: at a
            // photo's size a full-size Gaussian of that radius takes minutes.
            $halo = (int) ceil(3 * $area['blur']);
            $x0 = max(0, $area['x'] - $halo);
            $y0 = max(0, $area['y'] - $halo);
            $bw = min($image->getImageWidth(), $area['x'] + $area['w'] + $halo) - $x0;
            $bh = min($image->getImageHeight(), $area['y'] + $area['h'] + $halo) - $y0;
            $k = max(1, $area['blur'] / 4);
            $fx = clone $image;
            $fx->cropImage($bw, $bh, $x0, $y0);
            $fx->setImagePage(0, 0, 0, 0);

            if ($k > 1) {
                $fx->resizeImage(max(1, (int) round($bw / $k)), max(1, (int) round($bh / $k)), Imagick::FILTER_TRIANGLE, 1);
            }

            $fx->blurImage(0, $area['blur'] / $k);

            if ($k > 1) {
                $fx->resizeImage($bw, $bh, Imagick::FILTER_TRIANGLE, 1);
            }

            $fx->cropImage($area['w'], $area['h'], $area['x'] - $x0, $area['y'] - $y0);
            $fx->setImagePage(0, 0, 0, 0);
        } elseif ($fill) {
            $fx = new Imagick();
            $fx->newImage($area['w'], $area['h'], new ImagickPixel(sprintf('rgb(%d,%d,%d)', $fill[0], $fill[1], $fill[2])), 'png');
        } else {
            $m = $area['color']['matrix'];
            $fx = clone $image;
            $fx->cropImage($area['w'], $area['h'], $area['x'], $area['y']);
            $fx->setImagePage(0, 0, 0, 0);
            $fx->colorMatrixImage(array(
                $m[0], $m[1], $m[2], 0, 0, $m[4],
                $m[5], $m[6], $m[7], 0, 0, $m[9],
                $m[10], $m[11], $m[12], 0, 0, $m[14],
                0, 0, 0, 1, 0, 0,
                0, 0, 0, 0, 1, 0,
                0, 0, 0, 0, 0, 1));

            if (method_exists($fx, 'clampImage')) {
                $fx->clampImage();
            }

            if ((float) $area['color']['gamma'] != 1.0) {
                $fx->gammaImage(1 / $area['color']['gamma']);
            }
        }

        $fx->setImageAlphaChannel(Imagick::ALPHACHANNEL_SET);
        $fx->compositeImage($mask, Imagick::COMPOSITE_DSTIN, 0, 0);
        $image->compositeImage($fx, Imagick::COMPOSITE_OVER, $area['x'], $area['y']);
        $fx->clear();
        $fx->destroy();
        $mask->clear();
        $mask->destroy();
    }
}

/**
 * The mask step under GD, in place, as pg_image_edit_masks_imagick(): each
 * pixel of an area changes by its mask's opacity. GD has no colour matrix,
 * so a colour area is worked out per pixel (pg_image_edit_color_pixel()).
 *
 * @param resource|GdImage $image truecolor, alpha kept
 * @return bool false when a mask could not be read
 */
function pg_image_edit_masks_gd($image, $masks, $alpha)
{
    foreach ($masks as $area) {
        $mask = @imagecreatefrompng($area['mask']);

        if (!$mask) {
            return false;
        }

        $backdrop = pg_image_edit_mask_backdrop($area);
        $fill = (($area['op'] === 'erase') && !$backdrop) ? ($area['fill'] ? $area['fill'] : ($alpha ? null : array(255, 255, 255))) : null;
        $table = ($area['op'] === 'color') ? pg_image_edit_gamma_table($area['color']['gamma']) : null;
        $w = min($area['w'], imagesx($image) - $area['x'], imagesx($mask));
        $h = min($area['h'], imagesy($image) - $area['y'], imagesy($mask));
        $under = null;

        if ($backdrop === 'picture') {
            $under = @imagecreatefromstring((string) @file_get_contents($area['picture']));

            if ($under && !imageistruecolor($under)) {
                imagepalettetotruecolor($under);
            }
        } elseif ($backdrop === 'blur') {
            $under = pg_image_edit_blur_box_gd($image, $area['x'], $area['y'], $w, $h, $area['blur']);
        }

        if ($backdrop && !$under) {
            pg_image_destroy($mask);
            return false;
        }

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $a = 1 - ((imagecolorat($mask, $x, $y) >> 24) & 0x7f) / 127;

                if ($a <= 0) {
                    continue;
                }

                $d = imagecolorat($image, $area['x'] + $x, $area['y'] + $y);
                $opacity = (127 - (($d >> 24) & 0x7f)) / 127;
                $rgb = array(($d >> 16) & 0xff, ($d >> 8) & 0xff, $d & 0xff);

                if ($under) {
                    $u = imagecolorat($under, $x, $y);
                    $to = array(($u >> 16) & 0xff, ($u >> 8) & 0xff, $u & 0xff);
                    // A picture from Files covers the see-through part; a
                    // blur keeps the see-through it blurred.
                    $opacity += ((($backdrop === 'picture') ? 1 : (127 - (($u >> 24) & 0x7f)) / 127) - $opacity) * $a;
                } elseif (($area['op'] === 'erase') && !$fill) {
                    $to = $rgb;
                    $opacity *= 1 - $a;
                } else {
                    $to = $fill ? $fill : pg_image_edit_color_pixel($area['color'], $rgb[0], $rgb[1], $rgb[2], $table);

                    // A fill covers the see-through part as well.
                    if ($fill) {
                        $opacity += (1 - $opacity) * $a;
                    }
                }

                for ($c = 0; $c < 3; $c++) {
                    $rgb[$c] = (int) round($to[$c] * $a + $rgb[$c] * (1 - $a));
                }

                imagesetpixel($image, $area['x'] + $x, $area['y'] + $y, ((127 - (int) round($opacity * 127)) << 24) | ($rgb[0] << 16) | ($rgb[1] << 8) | $rgb[2]);
            }
        }

        pg_image_destroy($mask);

        if ($under) {
            pg_image_destroy($under);
        }
    }

    return true;
}

/**
 * Which picture an Erase area fills with: 'picture' (one the browser drew),
 * 'blur' (the picture under it blurred) or null (see-through or a colour).
 *
 * @return string|null
 */
function pg_image_edit_mask_backdrop($area)
{
    if ($area['op'] !== 'erase') {
        return null;
    }

    if (!empty($area['picture'])) {
        return 'picture';
    }

    return empty($area['blur']) ? null : 'blur';
}

/**
 * The w x h box at x, y of a GD picture blurred by about radius r pixels,
 * read with a margin round it so its edges carry no seam: scaled down so a
 * few passes of GD's 3 x 3 Gaussian reach r, blurred there, scaled back.
 *
 * @param resource|GdImage $image
 * @return resource|GdImage|false truecolor, w x h
 */
function pg_image_edit_blur_box_gd($image, $x, $y, $w, $h, $r)
{
    $halo = (int) ceil(2 * $r);
    $x0 = max(0, $x - $halo);
    $y0 = max(0, $y - $halo);
    $bw = min(imagesx($image), $x + $w + $halo) - $x0;
    $bh = min(imagesy($image), $y + $h + $halo) - $y0;
    $k = max(1, $r / 2);
    $sw = max(1, (int) round($bw / $k));
    $sh = max(1, (int) round($bh / $k));
    $small = imagecreatetruecolor($sw, $sh);
    $out = imagecreatetruecolor($w, $h);

    if (!$small || !$out) {
        return false;
    }

    foreach (array($small, $out) as $canvas) {
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
    }

    imagecopyresampled($small, $image, 0, 0, $x0, $y0, $sw, $sh, $bw, $bh);

    for ($pass = 0, $passes = ($k > 1) ? 4 : max(1, (int) round($r * 2)); $pass < $passes; $pass++) {
        imagefilter($small, IMG_FILTER_GAUSSIAN_BLUR);
    }

    imagecopyresampled($out, $small, 0, 0, (int) round(($x - $x0) / $k), (int) round(($y - $y0) / $k), $w, $h, max(1, (int) round($w / $k)), max(1, (int) round($h / $k)));
    pg_image_destroy($small);

    return $out;
}

/**
 * The vignette's opacity at r (0 in the middle, 1 at a corner): none to 40 %
 * of the way, then up through 30 % of the amount at 70 % to the amount at
 * the corners; vignetteStops() of assets/js/pg_image_editor_model.js, which
 * the preview draws as a CSS gradient.
 *
 * @return float
 */
function pg_image_edit_vignette_alpha($r, $amount)
{
    if ($r <= 0.4) {
        return 0.0;
    }

    return $amount * (($r <= 0.7) ? (0.3 * ($r - 0.4) / 0.3) : min(1, 0.3 + 0.7 * ($r - 0.7) / 0.3));
}

/**
 * A small mask of the vignette for a w x h picture, at most 256 px on its
 * long side; scaled up smoothly it lies over the picture. The ellipse runs
 * through the corners, as a CSS radial gradient's farthest-corner does.
 *
 * @return array width, height, the opacities row by row
 */
function pg_image_edit_vignette_alphas($width, $height, $amount)
{
    $long = min(256, max($width, $height));
    $mw = max(2, (int) round($long * $width / max($width, $height)));
    $mh = max(2, (int) round($long * $height / max($width, $height)));
    $alphas = array();

    for ($y = 0; $y < $mh; $y++) {
        $v = 2 * ($y + 0.5) / $mh - 1;

        for ($x = 0; $x < $mw; $x++) {
            $u = 2 * ($x + 0.5) / $mw - 1;
            $alphas[] = pg_image_edit_vignette_alpha(sqrt(($u * $u + $v * $v) / 2), $amount);
        }
    }

    return array($mw, $mh, $alphas);
}

// The vignette over a GD picture, in place.
function pg_image_edit_vignette_gd($image, $amount)
{
    $w = imagesx($image);
    $h = imagesy($image);
    list($mw, $mh, $alphas) = pg_image_edit_vignette_alphas($w, $h, $amount);
    $mask = pg_image_edit_gd_canvas($mw, $mh);

    if (!$mask) {
        return false;
    }

    foreach ($alphas as $i => $alpha) {
        imagesetpixel($mask, $i % $mw, (int) floor($i / $mw), imagecolorallocatealpha($mask, 0, 0, 0, 127 - (int) round($alpha * 127)));
    }

    // IMG_BILINEAR_FIXED leaves a fully clear mask one step dark.
    $scaled = imagescale($mask, $w, $h, IMG_TRIANGLE);
    pg_image_destroy($mask);

    if (!$scaled) {
        return false;
    }

    imagealphablending($image, true);
    imagecopy($image, $scaled, 0, 0, 0, 0, $w, $h);
    imagealphablending($image, false);
    pg_image_destroy($scaled);

    return true;
}

/**
 * How far in from the left (and from the right) the edge of a crop shape lies
 * at height y of a w x h picture: the ellipse of a circle, the corner arcs of
 * a box with rounded corners. Half the width above and below the picture.
 *
 * @return float
 */
function pg_image_edit_shape_inset($shape, $y, $width, $height, $radius)
{
    if (($y < 0) || ($y > $height)) {
        return $width / 2;
    }

    if ($shape === 'circle') {
        $dy = ($y - $height / 2) / ($height / 2);

        return (abs($dy) >= 1) ? ($width / 2) : (($width / 2) * (1 - sqrt(1 - $dy * $dy)));
    }

    $d = min($y, $height - $y);

    if ($d >= $radius) {
        return 0;
    }

    $e = $radius - $d;

    return $radius - sqrt(max(0, $radius * $radius - $e * $e));
}

/**
 * The crop shape on a GD picture, in place: what lies outside the ellipse
 * (circle) or the box with rounded corners (12 % of the shorter side, as the
 * preview draws it) is cleared, transparent, or white where the format has no
 * alpha. The whole pixels outside are one rectangle a row; the few the edge
 * crosses keep the share of a 4 x 4 sample that lies inside, so the curve is
 * smooth.
 */
function pg_image_edit_gd_shape($image, $shape, $alpha)
{
    $w = imagesx($image);
    $h = imagesy($image);
    $radius = min($w, $h) * 0.12;
    $clear = $alpha ? imagecolorallocatealpha($image, 0, 0, 0, 127) : imagecolorallocate($image, 255, 255, 255);

    imagealphablending($image, false);

    for ($row = 0; $row < $h; $row++) {
        // The edge at the top and the bottom of the row, and in its middle
        // when the row holds the widest point of the shape.
        $insets = array(
            pg_image_edit_shape_inset($shape, $row, $w, $h, $radius),
            pg_image_edit_shape_inset($shape, $row + 1, $w, $h, $radius));

        if (($row < $h / 2) && ($row + 1 > $h / 2)) {
            $insets[] = pg_image_edit_shape_inset($shape, $h / 2, $w, $h, $radius);
        }

        $outside = (int) floor(min($insets));
        $crossed = (int) min(ceil($w / 2), ceil(max($insets)));

        if ($outside * 2 >= $w) {
            imagefilledrectangle($image, 0, $row, $w - 1, $row, $clear);
            continue;
        }

        if ($outside > 0) {
            imagefilledrectangle($image, 0, $row, $outside - 1, $row, $clear);
            imagefilledrectangle($image, $w - $outside, $row, $w - 1, $row, $clear);
        }

        for ($x = $outside; $x < $crossed; $x++) {
            pg_image_edit_gd_cover($image, $x, $row, $shape, $radius, $alpha);

            if ($w - 1 - $x > $x) {
                pg_image_edit_gd_cover($image, $w - 1 - $x, $row, $shape, $radius, $alpha);
            }
        }
    }
}

// The share of pixel (x, y) inside the crop shape, from a 4 x 4 sample,
// taken off its opacity (or, without alpha, mixed with white).
function pg_image_edit_gd_cover($image, $x, $y, $shape, $radius, $alpha)
{
    $w = imagesx($image);
    $h = imagesy($image);
    $inside = 0;

    for ($j = 0; $j < 4; $j++) {
        $inset = pg_image_edit_shape_inset($shape, $y + ($j + 0.5) / 4, $w, $h, $radius);

        for ($i = 0; $i < 4; $i++) {
            $px = $x + ($i + 0.5) / 4;

            if (($px >= $inset) && ($px <= $w - $inset)) {
                $inside++;
            }
        }
    }

    if ($inside === 16) {
        return;
    }

    $cover = $inside / 16;
    $rgba = imagecolorat($image, $x, $y);
    $r = ($rgba >> 16) & 0xFF;
    $g = ($rgba >> 8) & 0xFF;
    $b = $rgba & 0xFF;

    if (!$alpha) {
        $color = imagecolorallocate($image, (int) round($r * $cover + 255 * (1 - $cover)), (int) round($g * $cover + 255 * (1 - $cover)), (int) round($b * $cover + 255 * (1 - $cover)));
    } else {
        $a = (int) round(127 - (127 - (($rgba >> 24) & 0x7F)) * $cover);
        $color = ($a >= 127) ? imagecolorallocatealpha($image, 0, 0, 0, 127) : imagecolorallocatealpha($image, $r, $g, $b, $a);
    }

    imagesetpixel($image, $x, $y, $color);
}

/**
 * Open an image with GD by its detected type.
 *
 * @return resource|GdImage|false
 */
function pg_image_gd_read($file_path, $type)
{
    switch ($type) {

        case IMAGETYPE_JPEG:
            return function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($file_path) : false;

        case IMAGETYPE_PNG:
            return function_exists('imagecreatefrompng') ? @imagecreatefrompng($file_path) : false;

        case IMAGETYPE_GIF:
            return function_exists('imagecreatefromgif') ? @imagecreatefromgif($file_path) : false;

        case IMAGETYPE_BMP:
            return function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($file_path) : false; // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.imagecreatefrombmpFound -- guarded by function_exists()
    }

    if (defined('IMAGETYPE_WEBP') && ($type == IMAGETYPE_WEBP) && function_exists('imagecreatefromwebp')) {
        // Before PHP 8.2 a WebP GD cannot decode is a fatal error; from 8.6
        // GD decodes an animation's first frame. Asked on every version.
        if (!pg_image_webp_gd_readable((string) @file_get_contents($file_path))) {
            return false;
        }

        return @imagecreatefromwebp($file_path);
    }

    return false;
}


/**
 * Free a GD image.
 *
 * Below PHP 8.0 a GD image is a resource that holds its memory until
 * imagedestroy() or the end of the request. From 8.0 on it is a GdImage
 * object freed with its last reference, imagedestroy() does nothing, and
 * PHP 8.5 deprecates it, so the call is made only where it still frees.
 *
 * @param resource|GdImage $image
 * @return void
 */
function pg_image_destroy($image)
{
    if (PHP_VERSION_ID < 80000) {
        imagedestroy($image); // phpcs:ignore PHPCompatibility.FunctionUse.RemovedFunctions.imagedestroyDeprecated -- guarded by PHP_VERSION_ID < 80000 above
    }
}


/**
 * Rotate a decoded JPEG to match its EXIF orientation.
 *
 * GD reads pixels and nothing else, so a photo taken with the phone turned
 * sideways decodes sideways. It looked right before optimizing only because
 * the browser was reading the EXIF tag that recompressing then removed —
 * which is why "the picture rotated itself after I optimized it" was always
 * reported about phone photos and never about anything else.
 *
 * @param resource|GdImage $image
 * @param string           $file_path
 * @return resource|GdImage
 */
function pg_image_apply_gd_orientation($image, $file_path)
{
    if (!function_exists('imagerotate')) {
        return $image;
    }

    // The exif extension when there is one, else the file's own bytes: a
    // server without exif (Windows PHP and the upstream php Docker images
    // leave it out) used to keep every phone photo on its side.
    $orientation = pg_image_jpeg_orientation($file_path);
    $rotated     = null;
    $flip        = false;

    switch ($orientation) {

        case 2:
            $flip = true;
            break;

        case 3:
            $rotated = @imagerotate($image, 180, 0);
            break;

        case 4:
            $rotated = @imagerotate($image, 180, 0);
            $flip    = true;
            break;

        case 5:
            $rotated = @imagerotate($image, -90, 0);
            $flip    = true;
            break;

        case 6:
            $rotated = @imagerotate($image, -90, 0);
            break;

        case 7:
            $rotated = @imagerotate($image, 90, 0);
            $flip    = true;
            break;

        case 8:
            $rotated = @imagerotate($image, 90, 0);
            break;

        default:
            return $image;
    }

    if ($rotated) {
        pg_image_destroy($image);
        $image = $rotated;
    }

    if ($flip && function_exists('imageflip')) {
        imageflip($image, IMG_FLIP_HORIZONTAL);
    }

    return $image;
}


/* ---------------------------------------------------------------------------
 * Responsive derivatives
 *
 * The same picture at one of a few fixed widths, in its own format or as
 * WebP / AVIF, for srcset and <picture>. Asked for on the file's own address:
 *
 *   /photo.jpg?w=960          960 px wide, JPEG
 *   /photo.jpg?w=960&f=webp   960 px wide, WebP
 *   /photo.jpg?f=avif         full size, AVIF (WebP when AVIF cannot be made)
 *
 * get_file.php makes a derivative on the first request for it, never in the
 * upload path: uploads stay as fast as they were, and a site that has been
 * running for years gains derivatives for its old files without a rebuild.
 * It is kept as data/cache/img/<file id>/<width>-<signature>.<extension>. The
 * signature is taken from the source file's modification time and size and
 * from the encoding quality, so a file that is optimized, rotated or replaced
 * stops matching its old derivatives and gets new ones on the next request.
 *
 * Only the fixed widths are made, whatever is asked: a requested width is
 * rounded up to the next one, and none is wider than the source. Any other
 * number therefore lands on a derivative that exists anyway, which keeps a
 * crawler or a hostile client from filling the disk with one copy per pixel.
 * ------------------------------------------------------------------------- */

/**
 * The widths a derivative is made at, narrowest first.
 *
 * @return array
 */
function pg_image_derivative_widths()
{
    return array(320, 480, 960, 1440, 1920);
}


/**
 * The widths the pages' srcset offers: every derivative width but the 320
 * rung, which is there for panel lists (File Manager tiles, the product
 * table, the image pickers: pg_image_panel_thumb_url()) and left the pages'
 * markup as it was.
 *
 * @return array
 */
function pg_image_derivative_page_widths()
{
    return array_values(array_filter(pg_image_derivative_widths(), function ($width) {
        return $width >= 480;
    }));
}


/**
 * The address a panel list draws a picture's thumbnail from: its 320 px
 * derivative, as WebP for a JPEG or PNG, instead of the original a list used
 * to load for every tile. A GIF (it may move), a vector or an address that
 * already asks for a width or format stays as it is, and so does a picture on
 * another site, which makes no copies. With $frames, an MP4
 * or WebM gets its frame at that width as WebP (includes/fn/video_frame.php);
 * the caller passes it only where pg_video_list_frames() says the host reads
 * one. The JavaScript twin is thumbUrl() in view_folders.php.
 *
 * @param string $url    the picture's address, with or without a query
 * @param bool   $frames a video's frame is asked for
 * @return string
 */
function pg_image_panel_thumb_url($url, $frames = false)
{
    require_once(__DIR__ . '/fn/asset_version.php');

    $url = (string) $url;

    if (pg_address_is_outside($url)) {
        return $url;
    }

    $fragment = '';
    $hash = strpos($url, '#');

    if ($hash !== false) {
        $fragment = substr($url, $hash);
        $url = substr($url, 0, $hash);
    }

    $question = strpos($url, '?');
    $path = ($question === false) ? $url : substr($url, 0, $question);
    $query = ($question === false) ? '' : substr($url, $question + 1);

    if (preg_match('/(^|&)(w|f)=/i', $query)) {
        return $url . $fragment;
    }

    $dot = strrpos($path, '.');
    $extension = ($dot === false) ? '' : strtolower(substr($path, $dot + 1));

    if (in_array($extension, array('jpg', 'jpeg', 'jpe', 'png'), true)
        || ($frames && in_array($extension, array('mp4', 'm4v', 'webm'), true))) {
        $add = 'w=320&f=webp';
    } elseif ($extension === 'webp') {
        $add = 'w=320';
    } else {
        return $url . $fragment;
    }

    return $url . (($question === false) ? '?' : '&') . $add . $fragment;
}


/**
 * What a query string asks of the image: a width, a format, or both.
 *
 * w is a whole number of pixels; f is webp or avif. Anything else is not a
 * derivative request and the original is served as it always was.
 *
 * @param array $query $_GET
 * @return array|null width (0 = the source's own), format ('' = the source's own)
 */
function pg_image_derivative_request($query)
{
    if (!is_array($query)) {
        return null;
    }

    $width = 0;

    if (isset($query['w']) && is_string($query['w']) && preg_match('/^[0-9]{1,5}$/', $query['w'])) {
        $width = (int) $query['w'];
    }

    $format = '';

    if (isset($query['f']) && is_string($query['f'])) {

        $candidate = strtolower(trim($query['f']));

        if (($candidate === 'webp') || ($candidate === 'avif')) {
            $format = $candidate;
        }
    }

    if (($width < 1) && ($format === '')) {
        return null;
    }

    return array('width' => $width, 'format' => $format);
}


/**
 * Whether a file with this extension can have derivatives.
 *
 * The raster types the engine reads. SVG is drawn at any size already, and an
 * AVIF source is left alone: nothing here reads it.
 *
 * @param string $extension lower case, without the dot
 * @return bool
 */
function pg_image_derivative_source_ok($extension)
{
    return in_array((string) $extension, array('jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff'), true);
}


/**
 * The width a derivative is actually made at.
 *
 * Rounded up to the next fixed width (a request for 700 gets 960, so the
 * browser never has to stretch it), the widest one for anything above it, and
 * never wider than the source: a 1200 px photo asked for at 1440 is served at
 * 1200, and asked for at 1920 the same file answers.
 *
 * @param int $requested    0 when only a format was asked for
 * @param int $source_width as displayed, after EXIF orientation
 * @return int 0 when the source has no width; the source width when no
 *             resize is due
 */
function pg_image_derivative_width($requested, $source_width)
{
    $requested = (int) $requested;
    $source_width = (int) $source_width;

    if ($source_width < 1) {
        return 0;
    }

    if ($requested < 1) {
        return $source_width;
    }

    $widths = pg_image_derivative_widths();
    $width = end($widths);

    foreach ($widths as $step) {
        if ($step >= $requested) {
            $width = $step;
            break;
        }
    }

    return min($width, $source_width);
}


/**
 * The longest-edge ceiling that gives a derivative this width.
 *
 * The engine scales by the longest edge; srcset counts width. For a landscape
 * picture the two are the same number, for a portrait one the ceiling is the
 * height the picture has at that width.
 *
 * @param int $width         the derivative's width
 * @param int $source_width  as displayed
 * @param int $source_height as displayed
 * @return int
 */
function pg_image_derivative_long_edge($width, $source_width, $source_height)
{
    $width = (int) $width;
    $source_width = (int) $source_width;
    $source_height = (int) $source_height;

    if (($width < 1) || ($source_width < 1) || ($source_height < 1)) {
        return 0;
    }

    if ($source_width >= $source_height) {
        return $width;
    }

    return (int) round($width * $source_height / $source_width);
}


/**
 * The format a derivative is written in: 'webp', 'avif', or '' for the
 * source's own.
 *
 * AVIF falls back to WebP when this server cannot write AVIF, and either
 * falls back to the source's own format when it cannot write that either.
 * Asking a WebP file for WebP is not a conversion.
 *
 * @param string $requested        webp, avif or ''
 * @param string $source_extension lower case
 * @param array  $writable         format => bool, pg_image_format_writer()
 * @return string
 */
function pg_image_derivative_format($requested, $source_extension, $writable)
{
    $requested = strtolower((string) $requested);
    $source_extension = strtolower((string) $source_extension);

    $order = array();

    if ($requested === 'avif') {
        $order = array('avif', 'webp');
    } elseif ($requested === 'webp') {
        $order = array('webp');
    }

    foreach ($order as $format) {

        if ($format === $source_extension) {
            return '';
        }

        if (!empty($writable[$format])) {
            return $format;
        }
    }

    return '';
}


/**
 * How derivatives are delivered, from the config row: which modern formats
 * are offered and the encoding quality of each.
 *
 * get_file.php reads the row itself (it never loads functions.php) and
 * pg_image_delivery() reads it for everything else; both come through here,
 * so a value out of range is clamped the same way on both sides. A column the
 * row does not have (the 2026.11.0 upgrade has not run, or the read failed)
 * takes its default, which is what the software did before the settings.
 *
 * The three scales are not the same one: AVIF 50 and WebP 80 are the common
 * web defaults for those formats, and 82 is what the resize button uses for
 * JPEG (image_resize_quality). AVIF holds up lower on its own scale than the
 * other two, hence its lower floor.
 *
 * The same column carries the plain-address switches (bit 4: a JPEG or PNG
 * is answered with WebP at its own address, held only with bit 1, as a
 * format switched off is never sent; bit 8: the CDN in front keeps a copy
 * per format). get_file.php reads them through
 * pg_image_same_address_settings() (includes/image_negotiation.php), which
 * applies the same rule.
 *
 * @param array|null $row image_derivative_formats (bits: 1 WebP, 2 AVIF,
 *                        4 own address, 8 CDN confirmed),
 *                        image_quality_webp, image_quality_avif,
 *                        image_resize_quality
 * @return array formats (webp, avif => bool), quality (webp, avif, source),
 *               same_address (on, cdn => bool)
 */
function pg_image_delivery_settings($row)
{
    $row = is_array($row) ? $row : array();

    $value = function ($key, $default, $min) use ($row) {
        if (!isset($row[$key]) || !is_numeric($row[$key])) {
            return $default;
        }

        return max($min, min(100, (int) $row[$key]));
    };

    $bits = (isset($row['image_derivative_formats']) && is_numeric($row['image_derivative_formats']))
        ? (int) $row['image_derivative_formats']
        : 3;

    return array(
        'formats' => array(
            'webp' => (($bits & 1) === 1),
            'avif' => (($bits & 2) === 2)),
        'quality' => array(
            'webp'   => $value('image_quality_webp', 80, 40),
            'avif'   => $value('image_quality_avif', 50, 20),
            'source' => $value('image_resize_quality', 82, 40)),
        'same_address' => array(
            'on'  => (($bits & 5) === 5),
            'cdn' => (($bits & 8) === 8)));
}


/**
 * config.image_derivative_formats as stored for these settings: the bits of
 * pg_image_delivery_settings() put back together, so a save that changes one
 * switch keeps the others and drops what the clamp refused.
 *
 * @param array|null $settings pg_image_delivery_settings(); null for the defaults
 * @return int
 */
function pg_image_delivery_bits($settings)
{
    if (!is_array($settings) || !isset($settings['formats'])) {
        $settings = pg_image_delivery_settings(null);
    }

    $same = isset($settings['same_address']) ? $settings['same_address'] : array();

    return (!empty($settings['formats']['webp']) ? 1 : 0)
        | (!empty($settings['formats']['avif']) ? 2 : 0)
        | (!empty($same['on']) && !empty($settings['formats']['webp']) ? 4 : 0)
        | (!empty($same['cdn']) ? 8 : 0);
}


/**
 * The encoding quality of a derivative.
 *
 * PNG and GIF are lossless and ignore it.
 *
 * @param string     $format   the derivative's format or the source's extension
 * @param array|null $settings pg_image_delivery_settings(); null for the defaults
 * @return int
 */
function pg_image_derivative_quality($format, $settings = null)
{
    if (!is_array($settings) || !isset($settings['quality'])) {
        $settings = pg_image_delivery_settings(null);
    }

    $format = strtolower((string) $format);

    return isset($settings['quality'][$format])
        ? (int) $settings['quality'][$format]
        : (int) $settings['quality']['source'];
}


/**
 * The formats a derivative may be written in on this server under these
 * settings: written by a library (pg_image_derivative_formats()) and offered
 * by the operator.
 *
 * @param array      $writable format => bool, pg_image_derivative_formats()
 * @param array|null $settings pg_image_delivery_settings(); null for the defaults
 * @return array webp, avif => bool
 */
function pg_image_derivative_offered($writable, $settings = null)
{
    if (!is_array($settings) || !isset($settings['formats'])) {
        $settings = pg_image_delivery_settings(null);
    }

    $offered = array();

    foreach (array('webp', 'avif') as $format) {
        $offered[$format] = !empty($writable[$format]) && !empty($settings['formats'][$format]);
    }

    return $offered;
}


/**
 * The part of a derivative's name that ties it to the bytes it was made from.
 *
 * Modification time and size stand for the source's content: every writer in
 * the software replaces a file through rename(), which gives it a new time. A
 * file restored from a backup with its old time keeps the signature only if
 * its size is also unchanged. The leading 1 is the recipe: raised when the way
 * derivatives are made changes, it replaces every older one on its next
 * request.
 *
 * @param int $mtime
 * @param int $size
 * @param int $quality
 * @return string 12 hex characters
 */
function pg_image_derivative_signature($mtime, $size, $quality)
{
    return substr(md5('1:' . (int) $mtime . ':' . (int) $size . ':' . (int) $quality), 0, 12);
}


/**
 * A derivative's file name inside its file's cache folder.
 *
 * @param int    $width
 * @param string $signature pg_image_derivative_signature()
 * @param string $extension webp, avif or the source's own
 * @return string
 */
function pg_image_derivative_file_name($width, $signature, $extension)
{
    return ((int) $width) . '-' . $signature . '.' . $extension;
}


/**
 * The name a browser saves a derivative under: photo.jpg at 960 as WebP is
 * photo-960.webp, so the extension says what the bytes are.
 *
 * @param string $name      the original's file name
 * @param int    $width
 * @param string $extension
 * @return string
 */
function pg_image_derivative_download_name($name, $width, $extension)
{
    $base = (string) $name;
    $dot = strrpos($base, '.');

    if (($dot !== false) && ($dot > 0)) {
        $base = substr($base, 0, $dot);
    }

    return $base . '-' . ((int) $width) . '.' . $extension;
}


/**
 * Where derivatives are kept: data/cache/img, beside data/files.
 *
 * Taken from FILE_DIRECTORY_PATH, as data/backups is, rather than from the
 * software directory: two sites that share one software directory with their
 * own file directories must not answer each other's file id 12. data/ is
 * refused over HTTP by the server rules, so nothing here is reachable except
 * through get_file.php and its access checks.
 *
 * @return string '' when the file directory is not known
 */
function pg_image_derivative_directory()
{
    if (!defined('FILE_DIRECTORY_PATH')) {
        return '';
    }

    return dirname(FILE_DIRECTORY_PATH) . '/cache/img';
}


/**
 * Whether this server can really encode WebP and AVIF: format => bool.
 *
 * pg_image_format_writer() only says a library claims the format, and an
 * ImageMagick built with a libheif that has no AV1 encoder lists AVIF and then
 * fails every write. Taken on trust, every ?f=avif request on such a host
 * would decode the picture, fail, and send the full-size original where WebP
 * at the asked width was possible. So each claimed format is tried once, on a
 * 16 px picture, and the answer is kept in <directory>/formats.json under
 * pg_image_derivative_formats_key(): a server upgrade asks again. So does a
 * week, because a codec plugin can be installed without any version that the
 * key sees changing.
 *
 * Without a writable directory (pg_dir_writable(), once per request with the
 * rest of the answer) nothing is tried (no derivative can be kept there
 * either) and the claims are answered as they are.
 *
 * @param string $directory pg_image_derivative_directory()
 * @return array webp, avif
 */
function pg_image_derivative_formats($directory)
{
    static $cache = array();

    $directory = rtrim((string) $directory, '/\\');

    if (isset($cache[$directory])) {
        return $cache[$directory];
    }

    $formats = array();

    foreach (array('webp', 'avif') as $format) {
        $formats[$format] = (pg_image_format_writer($format) !== '');
    }

    $key = pg_image_derivative_formats_key();
    $file = $directory . '/formats.json';

    $stored = ($directory !== '') ? @json_decode((string) @file_get_contents($file), true) : null;

    if (
        is_array($stored)
        && isset($stored['key'], $stored['time'], $stored['formats'])
        && ($stored['key'] === $key)
        && ((int) $stored['time'] > (time() - 604800))
        && is_array($stored['formats'])
    ) {

        foreach ($formats as $format => $claimed) {
            $formats[$format] = $claimed && !empty($stored['formats'][$format]);
        }

    } elseif (($directory !== '') && (@is_dir($directory) || @mkdir($directory, 0755, true)) && pg_dir_writable($directory)) {

        foreach ($formats as $format => $claimed) {
            $formats[$format] = $claimed && pg_image_format_probe($format, $directory);
        }

        pg_image_derivative_put($file, json_encode(array('key' => $key, 'time' => time(), 'formats' => $formats)));
    }

    $cache[$directory] = $formats;

    return $formats;
}


/**
 * What the stored answer of pg_image_derivative_formats() was found under:
 * the PHP, GD and ImageMagick versions and which library claims which format.
 *
 * @return string
 */
function pg_image_derivative_formats_key()
{
    $gd = function_exists('gd_info') ? gd_info() : array();
    $imagick = '';

    if (class_exists('Imagick')) {
        try {
            $version = Imagick::getVersion();
            $imagick = isset($version['versionString']) ? (string) $version['versionString'] : '';
        } catch (\Exception $exception) {
            $imagick = '';
        }
    }

    return md5(json_encode(array(
        PHP_VERSION,
        isset($gd['GD Version']) ? $gd['GD Version'] : '',
        $imagick,
        pg_image_format_writer('webp'),
        pg_image_format_writer('avif'))));
}


/**
 * Encode a 16 px picture with alpha into a format through the engine, and say
 * whether real bytes of that format came out.
 *
 * @param string $format    webp or avif
 * @param string $directory a writable folder for the probe's source file
 * @return bool
 */
function pg_image_format_probe($format, $directory)
{
    // RIFF....WEBP, and an ISO box ....ftypavif.
    $signatures = array('webp' => array(8, 'WEBP'), 'avif' => array(8, 'avif'));

    if (!isset($signatures[$format])) {
        return false;
    }

    $source = $directory . '/probe-' . (function_exists('getmypid') ? getmypid() : uniqid()) . '.png';

    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAYAAAAf8/9hAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAM0lEQVQ4y+3OsQ0AIAgAwTNxAMaltJOx3YFYUn31yS3ODTKoTreQKHrdoj8bwQhG8E/wAGnJgp2pmVIpAAAAAElFTkSuQmCC');

    if (@file_put_contents($source, $png) === false) {
        return false;
    }

    $report = pg_process_image_file($source, array('format' => $format, 'quality' => pg_image_derivative_quality($format), 'write' => false));

    @unlink($source);

    if (($report['status'] !== 'success') || !is_string($report['data'])) {
        return false;
    }

    list($offset, $magic) = $signatures[$format];

    return (substr($report['data'], $offset, 4) === $magic);
}


/**
 * The EXIF orientation of a JPEG, 1 to 8; 1 when it has none; 0 when it has
 * an Exif block whose orientation cannot be read.
 *
 * Read with the exif extension when it is loaded and it read the first IFD;
 * else from the file's own bytes (pg_image_jpeg_exif_orientation()). Imagick
 * (a header ping) is asked only for a block those bytes cannot read, or when
 * the exif extension is missing; it is then also what the engine uses. The
 * GD half of the engine turns the pixels by this number.
 *
 * @param string $file_path
 * @return int
 */
function pg_image_jpeg_orientation($file_path)
{
    if (function_exists('exif_read_data')) {
        $exif = @exif_read_data($file_path);

        if (is_array($exif) && isset($exif['Orientation']) && is_numeric($exif['Orientation'])) {
            $orientation = (int) $exif['Orientation'];

            return (($orientation >= 1) && ($orientation <= 8)) ? $orientation : 1;
        }

        // IFD0 was read and holds no orientation.
        if (is_array($exif) && isset($exif['SectionsFound']) && in_array('IFD0', explode(',', str_replace(' ', '', (string) $exif['SectionsFound'])), true)) {
            return 1;
        }

        // exif read no IFD0: the file's own bytes tell "no Exif block" (1)
        // from a broken one (0) without an Imagick ping on every page render.
        $own = pg_image_jpeg_exif_orientation($file_path);

        if (($own !== 0) || !class_exists('Imagick')) {
            return $own;
        }
    }

    if (class_exists('Imagick')) {

        $image = null;

        try {
            // ping reads the header, not the pixels. Imagick's orientation
            // constants are the EXIF numbers.
            $image = new Imagick();
            $image->pingImage($file_path);
            $orientation = (int) $image->getImageOrientation();
            $image->clear();

            return (($orientation >= 1) && ($orientation <= 8)) ? $orientation : 1;

        } catch (\Exception $exception) {
            return 1;
        }
    }

    return pg_image_jpeg_exif_orientation($file_path);
}


/**
 * The EXIF orientation of a JPEG read from its own bytes, for a server
 * without the exif extension: 1 to 8; 1 when the file has no Exif block or
 * the block has no orientation (or one outside 1 to 8, which browsers ignore
 * too); 0 when there is an Exif block that cannot be read.
 *
 * The marker segments are walked from the start of the file to the Exif
 * APP1 segment ("Exif\0\0"); every other segment's data is skipped with a
 * seek. The walk ends at the start of the image data (SOS).
 *
 * @param string $file_path
 * @return int
 */
function pg_image_jpeg_exif_orientation($file_path)
{
    $segments = pg_image_jpeg_app_segments($file_path, 0xE1, "Exif\x00");

    if ($segments === false) {
        return 0;
    }

    // An APP1 segment is also where XMP lives; only the Exif one holds the
    // orientation, and the first one counts.
    return $segments ? pg_image_exif_tiff_orientation(substr($segments[0], 6)) : 1;
}


/**
 * The data of a JPEG's APPn segments of one marker that start with $prefix,
 * in file order, prefix included.
 *
 * The marker segments are walked from the start of the file; every other
 * segment's data is skipped with a seek. The walk ends at the start of the
 * image data (SOS), which no metadata segment follows.
 *
 * @param string $file_path
 * @param int    $marker 0xE1 for APP1, 0xE2 for APP2 ...
 * @param string $prefix
 * @return array|false false when a matching segment is cut short by the end of the file
 */
function pg_image_jpeg_app_segments($file_path, $marker, $prefix)
{
    $segments = array();
    $handle = @fopen($file_path, 'rb');

    if (!$handle) {
        return $segments;
    }

    if (@fread($handle, 2) === "\xFF\xD8") {

        while (true) {

            $byte = @fread($handle, 1);

            if (!is_string($byte) || ($byte !== "\xFF")) {
                break;
            }

            // A marker may be preceded by any number of 0xFF fill bytes.
            do {
                $byte = @fread($handle, 1);
            } while (is_string($byte) && ($byte === "\xFF"));

            if (!is_string($byte) || ($byte === '')) {
                break;
            }

            $code = ord($byte);

            // RSTn and TEM stand alone, without a length.
            if ((($code >= 0xD0) && ($code <= 0xD7)) || ($code === 0x01)) {
                continue;
            }

            // Start of scan or end of image.
            if (($code === 0xDA) || ($code === 0xD9)) {
                break;
            }

            $length = @fread($handle, 2);

            if (!is_string($length) || (strlen($length) !== 2)) {
                break;
            }

            $length = unpack('n', $length);
            $length = $length[1] - 2;

            if ($length < 0) {
                break;
            }

            if (($code === $marker) && ($length >= strlen($prefix))) {

                $data = (string) @fread($handle, $length);

                if (strncmp($data, $prefix, strlen($prefix)) === 0) {

                    if (strlen($data) !== $length) {
                        $segments = false;
                        break;
                    }

                    $segments[] = $data;
                    continue;
                }

                if (strlen($data) !== $length) {
                    break;
                }

                continue;
            }

            if (@fseek($handle, $length, SEEK_CUR) !== 0) {
                break;
            }
        }
    }

    fclose($handle);

    return $segments;
}


/**
 * The ICC colour profile embedded in an image file: its bytes, '' when there
 * is none, false when the file announces one that cannot be read.
 *
 * Told by the file's own first bytes: a JPEG's APP2 "ICC_PROFILE" chunks
 * (joined in their sequence order), a PNG's iCCP chunk (an sRGB chunk means
 * sRGB, no profile), a WebP's ICCP chunk. Any other file has none here.
 *
 * @param string $file_path
 * @return string|false
 */
function pg_image_icc_profile($file_path)
{
    $head = @file_get_contents($file_path, false, null, 0, 12);

    if (!is_string($head) || (strlen($head) < 12)) {
        return '';
    }

    if (substr($head, 0, 2) === "\xFF\xD8") {

        $segments = pg_image_jpeg_app_segments($file_path, 0xE2, "ICC_PROFILE\x00");

        if ($segments === false) {
            return false;
        }

        $chunks = array();

        foreach ($segments as $segment) {

            if (strlen($segment) < 14) {
                return false;
            }

            $chunks[ord($segment[12])] = substr($segment, 14);
        }

        ksort($chunks);

        return implode('', $chunks);
    }

    if (substr($head, 0, 8) === "\x89PNG\r\n\x1A\n") {
        return pg_image_png_icc_profile($file_path);
    }

    if ((substr($head, 0, 4) === 'RIFF') && (substr($head, 8, 4) === 'WEBP')) {
        return pg_image_webp_icc_profile($file_path);
    }

    return '';
}


/**
 * A PNG's ICC profile from its iCCP chunk (zlib-compressed): '' when there is
 * none or an sRGB chunk says the pixels are sRGB; false when the chunk cannot
 * be read. Only chunk headers are read on the way; the search ends at IDAT.
 *
 * @param string $file_path
 * @return string|false
 */
function pg_image_png_icc_profile($file_path)
{
    $handle = @fopen($file_path, 'rb');

    if (!$handle) {
        return '';
    }

    $profile = '';

    if (@fread($handle, 8) === "\x89PNG\r\n\x1A\n") {

        while (true) {

            $header = @fread($handle, 8);

            if (!is_string($header) || (strlen($header) !== 8)) {
                break;
            }

            $length = unpack('N', substr($header, 0, 4));
            $length = $length[1];
            $type = substr($header, 4, 4);

            if (($type === 'sRGB') || ($type === 'IDAT') || ($type === 'IEND')) {
                break;
            }

            if ($type === 'iCCP') {

                $profile = false;

                // A profile is a few kilobytes; 16 MB keeps a hostile length
                // from being read into memory.
                $data = (($length > 0) && ($length <= 16777216)) ? (string) @fread($handle, $length) : '';
                $name_end = strpos($data, "\x00");

                // Name, NUL, compression method, then the zlib stream.
                if ((strlen($data) === $length) && ($name_end !== false) && function_exists('gzuncompress')) {
                    // A real profile inflates to a few kilobytes, a few hundred at
                    // most. A larger stream counts as unreadable (and so foreign)
                    // instead of being inflated: a small zlib bomb would otherwise
                    // exhaust memory, which @ does not stop.
                    $icc = @gzuncompress(substr($data, $name_end + 2), 4194304);

                    if (is_string($icc) && ($icc !== '')) {
                        $profile = $icc;
                    }
                }

                break;
            }

            // The chunk's data and its CRC; a length that would overflow the
            // offset on 32-bit PHP ends the search, as in pg_image_is_animated_png().
            if (($length < 0) || ($length > 0x7FFFFFFF) || ($length > PHP_INT_MAX - 4) || (@fseek($handle, $length + 4, SEEK_CUR) !== 0)) {
                break;
            }
        }
    }

    fclose($handle);

    return $profile;
}


/**
 * A WebP's ICC profile from its ICCP chunk: '' when there is none; false when
 * the VP8X header announces one (flag 0x20) that is not there or cut short.
 * The ICCP chunk follows VP8X, before the image or animation data.
 *
 * @param string $file_path
 * @return string|false
 */
function pg_image_webp_icc_profile($file_path)
{
    $handle = @fopen($file_path, 'rb');

    if (!$handle) {
        return '';
    }

    $profile = '';
    $head = @fread($handle, 12);

    if (is_string($head) && (strlen($head) === 12) && (substr($head, 0, 4) === 'RIFF') && (substr($head, 8, 4) === 'WEBP')) {

        $announced = false;

        while (true) {

            $header = @fread($handle, 8);

            if (!is_string($header) || (strlen($header) !== 8)) {
                break;
            }

            $type = substr($header, 0, 4);
            $size = unpack('V', substr($header, 4, 4));
            $size = $size[1];

            if (($size < 0) || ($size > 16777216)) {
                break;
            }

            if ($type === 'ICCP') {
                $data = ($size > 0) ? (string) @fread($handle, $size) : '';
                $profile = (($size > 0) && (strlen($data) === $size)) ? $data : false;
                $announced = false;
                break;
            }

            if ($type === 'VP8X') {
                $data = (string) @fread($handle, $size);
                $announced = (strlen($data) >= 1) && ((ord($data[0]) & 0x20) !== 0);

                if (!$announced || (($size % 2) && (@fseek($handle, 1, SEEK_CUR) !== 0))) {
                    break;
                }

                continue;
            }

            // The image or animation data: no profile comes after it.
            break;
        }

        if ($announced) {
            $profile = false;
        }
    }

    fclose($handle);

    return $profile;
}


/**
 * Whether an ICC profile describes sRGB: an RGB profile whose description
 * ('desc' tag, a v2 text or a v4 multi-language record) names sRGB.
 *
 * A profile that cannot be read counts as not sRGB.
 *
 * @param string $icc
 * @return bool
 */
function pg_image_icc_is_srgb($icc)
{
    $icc = (string) $icc;
    $length = strlen($icc);

    if (($length < 132) || (substr($icc, 16, 4) !== 'RGB ') || (substr($icc, 36, 4) !== 'acsp')) {
        return false;
    }

    $count = unpack('N', substr($icc, 128, 4));
    $count = $count[1];

    if (($count < 0) || (132 + ($count * 12) > $length)) {
        return false;
    }

    for ($i = 0; $i < $count; $i++) {

        $entry = substr($icc, 132 + ($i * 12), 12);

        if (substr($entry, 0, 4) !== 'desc') {
            continue;
        }

        $offset = unpack('N', substr($entry, 4, 4));
        $offset = $offset[1];
        $size = unpack('N', substr($entry, 8, 4));
        $size = $size[1];

        if (($offset < 0) || ($size < 12) || ($offset + $size > $length)) {
            return false;
        }

        $tag = substr($icc, $offset, $size);
        $text = '';

        if (substr($tag, 0, 4) === 'desc') {
            $text_length = unpack('N', substr($tag, 8, 4));
            $text = substr($tag, 12, max(0, min($text_length[1], $size - 12)));

        } elseif ((substr($tag, 0, 4) === 'mluc') && ($size >= 28)) {
            // The first record: UTF-16BE; an ASCII name reads with the NULs
            // taken out.
            $text_length = unpack('N', substr($tag, 20, 4));
            $text_offset = unpack('N', substr($tag, 24, 4));
            $text = str_replace("\x00", '', (string) substr($tag, max(0, $text_offset[1]), max(0, $text_length[1])));
        }

        return (stripos($text, 'srgb') !== false);
    }

    return false;
}


/**
 * Whether an image file carries a colour profile other than sRGB (or one
 * that cannot be read). A file without a profile is shown as sRGB.
 *
 * @param string $file_path
 * @return bool
 */
function pg_image_has_foreign_color_profile($file_path)
{
    $icc = pg_image_icc_profile($file_path);

    if ($icc === '') {
        return false;
    }

    return ($icc === false) || !pg_image_icc_is_srgb($icc);
}


/**
 * What the GD half does with a picture's ICC profile when it writes $output.
 *
 * GD decodes without converting colours, so the pixels it writes are still in
 * the source's colour space and the source's profile describes them again
 * once it is written back into the result:
 *   'none'   no profile, or sRGB (untagged pixels are shown as sRGB anyway);
 *   'embed'  an RGB profile that the output can carry (JPEG, PNG, WebP);
 *   'refuse' a profile that cannot be read, one that is not RGB (GD always
 *            writes RGB, so a grey or CMYK profile would mislabel the
 *            pixels), or an output that cannot carry it here (AVIF, GIF,
 *            BMP, a PNG without zlib, a JPEG past 255 segments).
 *
 * @param string|false $icc    pg_image_icc_profile()
 * @param string       $output jpeg (jpg), png, webp, avif, gif or bmp
 * @param bool|null    $zlib   whether gzcompress() exists; null asks PHP
 * @return string 'none', 'embed' or 'refuse'
 */
function pg_image_gd_icc_plan($icc, $output, $zlib = null)
{
    if ($icc === '') {
        return 'none';
    }

    if (!is_string($icc)) {
        return 'refuse';
    }

    if (pg_image_icc_is_srgb($icc)) {
        return 'none';
    }

    if ((strlen($icc) < 132) || (substr($icc, 16, 4) !== 'RGB ') || (substr($icc, 36, 4) !== 'acsp')) {
        return 'refuse';
    }

    $output = strtolower((string) $output);

    if (($output === 'jpg') || ($output === 'jpe')) {
        $output = 'jpeg';
    }

    if ($zlib === null) {
        $zlib = function_exists('gzcompress');
    }

    if ($output === 'jpeg') {
        return (strlen($icc) <= 255 * 65519) ? 'embed' : 'refuse';
    }

    if ($output === 'png') {
        return $zlib ? 'embed' : 'refuse';
    }

    if ($output === 'webp') {
        return 'embed';
    }

    return 'refuse';
}


/**
 * Write an ICC profile into encoded image bytes (JPEG, PNG or WebP, told by
 * their first bytes). False for any other format or a structure that is not
 * the expected one.
 *
 * @param string $data
 * @param string $icc
 * @return string|false
 */
function pg_image_embed_icc($data, $icc)
{
    $data = (string) $data;

    if (substr($data, 0, 2) === "\xFF\xD8") {
        return pg_image_jpeg_embed_icc($data, $icc);
    }

    if (substr($data, 0, 8) === "\x89PNG\r\n\x1A\n") {
        return pg_image_png_embed_icc($data, $icc);
    }

    if ((substr($data, 0, 4) === 'RIFF') && (substr($data, 8, 4) === 'WEBP')) {
        return pg_image_webp_embed_icc($data, $icc);
    }

    return false;
}


/**
 * A JPEG with $icc in APP2 "ICC_PROFILE" segments (65519 bytes of profile
 * each, numbered from 1), placed after the leading APPn segments (JFIF, Exif)
 * and before the tables. An ICC segment already there is dropped.
 *
 * @param string $jpeg
 * @param string $icc
 * @return string|false false when the bytes are not a JPEG whose leading
 *                      segments can be walked, or the profile does not fit
 */
function pg_image_jpeg_embed_icc($jpeg, $icc)
{
    $jpeg = (string) $jpeg;
    $icc = (string) $icc;
    $length = strlen($jpeg);

    if (($icc === '') || (substr($jpeg, 0, 2) !== "\xFF\xD8")) {
        return false;
    }

    $chunks = str_split($icc, 65519);

    if (count($chunks) > 255) {
        return false;
    }

    $head = '';
    $offset = 2;

    while (true) {

        if (($offset + 4 > $length) || ($jpeg[$offset] !== "\xFF")) {
            return false;
        }

        $marker = ord($jpeg[$offset + 1]);

        if (($marker < 0xE0) || ($marker > 0xEF)) {
            break;
        }

        $size = unpack('n', substr($jpeg, $offset + 2, 2));
        $size = $size[1];

        if (($size < 2) || ($offset + 2 + $size > $length)) {
            return false;
        }

        $segment = substr($jpeg, $offset, 2 + $size);

        if (($marker !== 0xE2) || (substr($segment, 4, 12) !== "ICC_PROFILE\x00")) {
            $head .= $segment;
        }

        $offset += 2 + $size;
    }

    $profile = '';

    foreach ($chunks as $index => $chunk) {
        $profile .= "\xFF\xE2" . pack('n', 2 + 14 + strlen($chunk)) . "ICC_PROFILE\x00" . chr($index + 1) . chr(count($chunks)) . $chunk;
    }

    return "\xFF\xD8" . $head . $profile . substr($jpeg, $offset);
}


/**
 * A PNG with $icc in an iCCP chunk right after IHDR (it must come before
 * PLTE and IDAT). An iCCP, sRGB, gAMA or cHRM chunk before the image data is
 * dropped: a decoder that reads the profile would ignore them, one that does
 * not would otherwise read a second, different answer.
 *
 * @param string $png
 * @param string $icc
 * @return string|false false when the bytes are not a PNG whose chunks up to
 *                      IDAT can be walked, or zlib is missing
 */
function pg_image_png_embed_icc($png, $icc)
{
    $png = (string) $png;
    $icc = (string) $icc;
    $length = strlen($png);

    if (($icc === '') || !function_exists('gzcompress')
        || (substr($png, 0, 8) !== "\x89PNG\r\n\x1A\n") || (substr($png, 8, 8) !== "\x00\x00\x00\x0DIHDR") || ($length < 33)
    ) {
        return false;
    }

    $compressed = @gzcompress($icc, 9);

    if (!is_string($compressed)) {
        return false;
    }

    $data = "ICC profile\x00\x00" . $compressed;
    $out = substr($png, 0, 33) . pack('N', strlen($data)) . 'iCCP' . $data . pack('N', crc32('iCCP' . $data));
    $offset = 33;

    while (true) {

        if ($offset + 12 > $length) {
            return false;
        }

        $size = unpack('N', substr($png, $offset, 4));
        $size = $size[1];
        $type = substr($png, $offset + 4, 4);

        if (($type === 'IDAT') || ($type === 'IEND')) {
            return $out . substr($png, $offset);
        }

        if (($size < 0) || ($size > $length - $offset - 12)) {
            return false;
        }

        if (!in_array($type, array('iCCP', 'sRGB', 'gAMA', 'cHRM'), true)) {
            $out .= substr($png, $offset, 12 + $size);
        }

        $offset += 12 + $size;
    }
}


/**
 * A WebP with $icc in an ICCP chunk, in the shapes libgd writes: a simple
 * lossy ('VP8 ') or lossless ('VP8L') file gets a VP8X header in front, its
 * canvas read from the bitstream and its alpha flag from the lossless
 * header; an extended one (VP8X, ALPH, VP8) gets the ICC flag. The ICCP chunk
 * follows VP8X, an older one is dropped, and the RIFF size is written again.
 *
 * @param string $webp
 * @param string $icc
 * @return string|false false for an animation or any structure that is not
 *                      one of those
 */
function pg_image_webp_embed_icc($webp, $icc)
{
    $webp = (string) $webp;
    $icc = (string) $icc;
    $length = strlen($webp);

    if (($icc === '') || ($length < 20) || (substr($webp, 0, 4) !== 'RIFF') || (substr($webp, 8, 4) !== 'WEBP')) {
        return false;
    }

    // The chunks after the RIFF header, checked to lie inside the file.
    $chunks = array();
    $offset = 12;

    while ($offset < $length) {

        if ($offset + 8 > $length) {
            return false;
        }

        $size = unpack('V', substr($webp, $offset + 4, 4));
        $size = $size[1];

        if (($size < 0) || ($size > $length - $offset - 8)) {
            return false;
        }

        $chunks[] = array(substr($webp, $offset, 4), substr($webp, $offset + 8, $size));
        $offset += 8 + $size + ($size % 2);
    }

    if (!$chunks) {
        return false;
    }

    $first = $chunks[0][0];
    $payload = $chunks[0][1];
    $header = '';
    $width = 0;
    $height = 0;
    $flags = 0x20;

    if ($first === 'VP8X') {

        if ((strlen($payload) !== 10) || (ord($payload[0]) & 0x02)) {
            return false;
        }

        $header = chr(ord($payload[0]) | 0x20) . substr($payload, 1);
        array_shift($chunks);

    } elseif ($first === 'VP8 ') {

        // A key frame: the frame tag's low bit is 0, then the start code
        // 9d 01 2a and the 14-bit width and height.
        if ((strlen($payload) < 10) || (ord($payload[0]) & 0x01) || (substr($payload, 3, 3) !== "\x9D\x01\x2A")) {
            return false;
        }

        $width = unpack('v', substr($payload, 6, 2));
        $height = unpack('v', substr($payload, 8, 2));
        $width = $width[1] & 0x3FFF;
        $height = $height[1] & 0x3FFF;

    } elseif ($first === 'VP8L') {

        // The 0x2f signature, then 14 bits of width - 1, 14 of height - 1 and
        // the alpha bit.
        if ((strlen($payload) < 5) || ($payload[0] !== "\x2F")) {
            return false;
        }

        $bits = unpack('V', substr($payload, 1, 4));
        $bits = $bits[1];
        $width = ($bits & 0x3FFF) + 1;
        $height = (($bits >> 14) & 0x3FFF) + 1;
        $flags = 0x20 | ((($bits >> 28) & 0x01) ? 0x10 : 0);

    } else {
        return false;
    }

    if ($header === '') {

        if (($width < 1) || ($height < 1)) {
            return false;
        }

        $header = chr($flags) . "\x00\x00\x00" . substr(pack('V', $width - 1), 0, 3) . substr(pack('V', $height - 1), 0, 3);
    }

    $body = 'WEBP' . 'VP8X' . pack('V', 10) . $header
        . 'ICCP' . pack('V', strlen($icc)) . $icc . ((strlen($icc) % 2) ? "\x00" : '');

    foreach ($chunks as $chunk) {
        if ($chunk[0] !== 'ICCP') {
            $body .= $chunk[0] . pack('V', strlen($chunk[1])) . $chunk[1] . ((strlen($chunk[1]) % 2) ? "\x00" : '');
        }
    }

    return 'RIFF' . pack('V', strlen($body)) . $body;
}


/**
 * The orientation tag (0x0112) of the first IFD of an Exif TIFF block: 1 to
 * 8; 1 when there is no such tag or its value is outside 1 to 8; 0 when the
 * block cannot be read (unknown byte order, an offset or entry outside it,
 * a tag of an unexpected type).
 *
 * @param string $tiff the bytes after "Exif\0\0"
 * @return int
 */
function pg_image_exif_tiff_orientation($tiff)
{
    $tiff = (string) $tiff;
    $length = strlen($tiff);

    // An Exif header followed by no TIFF block holds no orientation, and
    // browsers show the file as stored.
    if ($length === 0) {
        return 1;
    }

    if ($length < 8) {
        return 0;
    }

    $order = substr($tiff, 0, 2);

    if ($order === 'II') {
        $short = 'v';
        $long = 'V';
    } elseif ($order === 'MM') {
        $short = 'n';
        $long = 'N';
    } else {
        return 0;
    }

    $magic = unpack($short, substr($tiff, 2, 2));

    if ($magic[1] !== 42) {
        return 0;
    }

    $offset = unpack($long, substr($tiff, 4, 4));
    $offset = $offset[1];

    // A negative offset is a value over 2 GB read on 32-bit PHP.
    if (($offset < 8) || ($offset + 2 > $length)) {
        return 0;
    }

    $count = unpack($short, substr($tiff, $offset, 2));
    $count = $count[1];

    if ($offset + 2 + ($count * 12) > $length) {
        return 0;
    }

    for ($i = 0; $i < $count; $i++) {

        $entry = substr($tiff, $offset + 2 + ($i * 12), 12);
        $tag = unpack($short, substr($entry, 0, 2));

        if ($tag[1] !== 0x0112) {
            continue;
        }

        $type = unpack($short, substr($entry, 2, 2));

        // SHORT as the specification says; LONG from some writers.
        if ($type[1] === 3) {
            $value = unpack($short, substr($entry, 8, 2));
        } elseif ($type[1] === 4) {
            $value = unpack($long, substr($entry, 8, 4));
        } else {
            return 0;
        }

        $value = (int) $value[1];

        return (($value >= 1) && ($value <= 8)) ? $value : 1;
    }

    return 1;
}


/**
 * A picture's width and height as it is displayed: a phone photo stored on
 * its side with an orientation tag that turns it upright has its two edges
 * swapped here, because the engine turns the pixels upright before scaling.
 *
 * A JPEG whose Exif orientation cannot be read has no size here: which way
 * up a browser shows it is not known, so no derivative and no srcset width
 * is made from it.
 *
 * @param string $file_path
 * @return array width, height; zeros when the file is not a readable image
 *               or its orientation cannot be read
 */
function pg_image_oriented_size($file_path)
{
    $size = @getimagesize($file_path);

    if (!$size || empty($size[0]) || empty($size[1])) {
        return array(0, 0);
    }

    $width = (int) $size[0];
    $height = (int) $size[1];

    if (isset($size[2]) && ((int) $size[2] === IMAGETYPE_JPEG)) {

        $orientation = pg_image_jpeg_orientation($file_path);

        if ($orientation === 0) {
            return array(0, 0);
        }

        // Orientations 5 to 8 are the quarter turns.
        if ($orientation >= 5) {
            return array($height, $width);
        }
    }

    return array($width, $height);
}


/**
 * The size a picture is shown at, for the width and height cache
 * (files.image_width / image_height): EXIF orientation applied, so a phone
 * portrait stored 4000 x 3000 on its side is 3000 x 4000, as a browser
 * draws it and as the engine reports the pixels it writes. Where the
 * orientation cannot be read, the stored size: the cache still has one.
 *
 * @param string $file_path
 * @return array width, height; zeros when the file is no picture
 */
function pg_image_display_size($file_path)
{
    list($width, $height) = pg_image_oriented_size($file_path);

    if (($width > 0) && ($height > 0)) {
        return array($width, $height);
    }

    $size = @getimagesize($file_path);

    if (!$size || empty($size[0]) || empty($size[1])) {
        return array(0, 0);
    }

    return array((int) $size[0], (int) $size[1]);
}


/**
 * Write a cache file in one step: to a temporary name beside it, then renamed
 * over it, so a request reading it never sees half a picture.
 *
 * @param string $path
 * @param string $data
 * @return bool
 */
function pg_image_derivative_put($path, $data)
{
    $temporary = $path . '.tmp' . (function_exists('getmypid') ? getmypid() : uniqid()); // disable_functions on some hosts

    if (@file_put_contents($temporary, $data) === false) {
        @unlink($temporary);
        return false;
    }

    if (!@rename($temporary, $path)) {
        @unlink($temporary);
        return false;
    }

    return true;
}


/**
 * Remove the derivatives of the same width and format made from earlier bytes
 * of the source, and their skip markers.
 *
 * @param string $folder    the file's cache folder
 * @param int    $width
 * @param string $extension
 * @param string $keep      the current derivative's file name
 * @return void
 */
function pg_image_derivative_prune($folder, $width, $extension, $keep)
{
    $entries = @scandir($folder);

    if (!is_array($entries)) {
        return;
    }

    $pattern = '/^' . ((int) $width) . '-[0-9a-f]{12}\.' . preg_quote($extension, '/') . '(\.skip)?$/';

    foreach ($entries as $entry) {
        if (($entry !== $keep) && ($entry !== $keep . '.skip') && preg_match($pattern, $entry)) {
            @unlink($folder . '/' . $entry);
        }
    }
}


/**
 * How many derivatives this server encodes at once, across every request.
 *
 * A page of forty new pictures asks for forty derivatives in the same second,
 * and each encode takes a whole core and the picture's decoded size in memory
 * for a second or more. On a shared host forty of them at once is the host's
 * process or memory limit, so the encodes past this number are answered with
 * the original (busy) and made by a later request or the warm-up pass. Two by
 * default; the PG_IMAGE_ENCODE_SLOTS constant (config.php) sets another
 * number, 1 to 16.
 *
 * @return int
 */
function pg_image_encode_slot_count()
{
    $count = defined('PG_IMAGE_ENCODE_SLOTS') ? (int) constant('PG_IMAGE_ENCODE_SLOTS') : 2;

    return max(1, min(16, $count));
}


/**
 * Take a free encode slot: a non-blocking lock on one of the files
 * encode-1.lock to encode-<count>.lock in the cache directory, beside
 * formats.json.
 *
 * The files stay; only the lock is the slot, so a request that dies holding
 * one gives it back with its process and nothing has to clean up after it.
 *
 * @param string   $directory pg_image_derivative_directory()
 * @param int|null $count     pg_image_encode_slot_count() when null
 * @return resource|null the slot's handle, for pg_image_encode_slot_release();
 *                       null when every slot is taken or none can be opened
 */
function pg_image_encode_slot_take($directory, $count = null)
{
    $directory = rtrim((string) $directory, '/\\');

    if ($directory === '') {
        return null;
    }

    $count = ($count === null) ? pg_image_encode_slot_count() : max(1, (int) $count);

    for ($slot = 1; $slot <= $count; $slot++) {

        $handle = @fopen($directory . '/encode-' . $slot . '.lock', 'c');

        if (!$handle) {
            continue;
        }

        if (@flock($handle, LOCK_EX | LOCK_NB)) {
            return $handle;
        }

        @fclose($handle);
    }

    return null;
}


/**
 * Give an encode slot back.
 *
 * @param resource|null $handle pg_image_encode_slot_take()
 * @return void
 */
function pg_image_encode_slot_release($handle)
{
    if (is_resource($handle)) {
        @flock($handle, LOCK_UN);
        @fclose($handle);
    }
}


/**
 * Let go of the lock a derivative was made under.
 *
 * @param resource $lock
 * @param string   $path the derivative's path
 * @return void
 */
function pg_image_derivative_unlock($lock, $path)
{
    @flock($lock, LOCK_UN);
    @fclose($lock);
    @unlink($path . '.lock');
}


/**
 * The derivative a request asks for: from the cache, or made now.
 *
 * Statuses:
 *   derivative  'path' is the derivative to send.
 *   original    send the original as usual. Nothing better exists for this
 *               address: not a raster image, already as small as asked, a
 *               derivative would be heavier than the original, the engine
 *               could not read it, or an earlier attempt died part way
 *               (<name>.try left behind). Remembered with an empty
 *               <name>.skip file, so the same bytes are not decoded again for
 *               the same answer.
 *   busy        send the original, but not for keeping under this address:
 *               another request is making the derivative right now, every
 *               encode slot is taken (pg_image_encode_slot_take()), or the
 *               cache folder cannot be written. The next request may do better.
 *
 * The caller decides beforehand that the visitor may have the file at all;
 * nothing here looks at who is asking.
 *
 * @param int    $file_id     files.id, the name of the file's cache folder
 * @param string $source_path the original on disk
 * @param array  $request     pg_image_derivative_request()
 * @param string $directory   pg_image_derivative_directory()
 * @param array|null $settings pg_image_delivery_settings(); null for the defaults
 * @return array status, path, extension, width; made (true) when this call
 *               encoded the derivative
 */
/**
 * Where a derivative of a file is kept, and what it is made as, without
 * making it: the width, format, quality and name pg_image_derivative() works
 * out from the source and the request.
 *
 * @param int        $file_id
 * @param string     $source_path
 * @param array      $request     width, format (pg_image_derivative_request())
 * @param string     $directory   pg_image_derivative_directory()
 * @param array|null $settings    pg_image_delivery_settings(); null for the defaults
 * @return array|null null when the original is the answer (no derivative due);
 *                    else path, name, folder, extension, format, width,
 *                    resize, quality, source_width, source_height,
 *                    source_size
 */
function pg_image_derivative_target($file_id, $source_path, $request, $directory, $settings = null)
{
    $file_id = (int) $file_id;

    if (($file_id < 1) || !is_array($request) || ((string) $directory === '')) {
        return null;
    }

    $source_extension = strtolower((string) pathinfo($source_path, PATHINFO_EXTENSION));

    if (!pg_image_derivative_source_ok($source_extension)) {
        return null;
    }

    $mtime = @filemtime($source_path);
    $size = @filesize($source_path);

    if (($mtime === false) || ($size === false) || ($size < 1)) {
        return null;
    }

    list($source_width, $source_height) = pg_image_oriented_size($source_path);

    if (($source_width < 1) || ($source_height < 1)) {
        return null;
    }

    $width = pg_image_derivative_width(isset($request['width']) ? $request['width'] : 0, $source_width);
    $resize = ($width < $source_width);

    // The formats this server really writes are only looked up when one is
    // asked for: a width alone keeps the source's format. A format the
    // operator switched off is answered like one the server cannot write,
    // so a page published before the switch still gets a picture.
    $requested_format = isset($request['format']) ? (string) $request['format'] : '';

    $format = pg_image_derivative_format(
        $requested_format,
        $source_extension,
        ($requested_format !== '') ? pg_image_derivative_offered(pg_image_derivative_formats($directory), $settings) : array());

    // The original already is what was asked for.
    if (!$resize && ($format === '')) {
        return null;
    }

    $extension = ($format !== '') ? $format : $source_extension;
    $quality = pg_image_derivative_quality($extension, $settings);
    $name = pg_image_derivative_file_name($width, pg_image_derivative_signature($mtime, $size, $quality), $extension);
    $folder = rtrim((string) $directory, '/\\') . '/' . $file_id;
    $path = $folder . '/' . $name;

    return array(
        'path'          => $path,
        'name'          => $name,
        'folder'        => $folder,
        'extension'     => $extension,
        'format'        => $format,
        'width'         => $width,
        'resize'        => $resize,
        'quality'       => $quality,
        'source_width'  => $source_width,
        'source_height' => $source_height,
        'source_size'   => (int) $size);
}


/**
 * The derivative of a file that is already made, if any; nothing is made or
 * written. The file window shows the WebP copy's size with it.
 *
 * @param int        $file_id
 * @param string     $source_path
 * @param array      $request   width, format
 * @param string     $directory pg_image_derivative_directory()
 * @param array|null $settings  pg_image_delivery_settings(); null for the defaults
 * @return array|null path, extension, width, size; null when there is none
 */
function pg_image_derivative_cached($file_id, $source_path, $request, $directory, $settings = null)
{
    $target = pg_image_derivative_target($file_id, $source_path, $request, $directory, $settings);

    if ($target === null) {
        return null;
    }

    clearstatcache(true, $target['path']);
    $size = @filesize($target['path']);

    if (!@is_file($target['path']) || ($size === false) || ($size < 1)) {
        return null;
    }

    return array('path' => $target['path'], 'extension' => $target['extension'], 'width' => $target['width'], 'size' => (int) $size);
}


function pg_image_derivative($file_id, $source_path, $request, $directory, $settings = null)
{
    $original = array('status' => 'original', 'path' => $source_path, 'extension' => '', 'width' => 0);

    $busy = $original;
    $busy['status'] = 'busy';

    $file_id = (int) $file_id;

    if (($file_id < 1) || !is_array($request) || ((string) $directory === '')) {
        return $original;
    }

    $target = pg_image_derivative_target($file_id, $source_path, $request, $directory, $settings);

    if ($target === null) {
        return $original;
    }

    $path = $target['path'];
    $name = $target['name'];
    $folder = $target['folder'];
    $extension = $target['extension'];
    $format = $target['format'];
    $width = $target['width'];
    $resize = $target['resize'];
    $quality = $target['quality'];
    $source_width = $target['source_width'];
    $source_height = $target['source_height'];
    $size = $target['source_size'];

    $made = array('status' => 'derivative', 'path' => $path, 'extension' => $extension, 'width' => $width);

    if (@is_file($path) && (@filesize($path) > 0)) {
        return $made;
    }

    if (@is_file($path . '.skip')) {
        return $original;
    }

    // Checked before anything is decoded: a folder that cannot be written
    // would otherwise cost a full decode on every request and keep nothing.
    if (!@is_dir($folder) && !@mkdir($folder, 0755, true) && !@is_dir($folder)) {
        return $busy;
    }

    // pg_dir_writable(), not is_writable(): Windows folders (see there). Kept
    // for the request, so such a folder costs one probe file, not one a call.
    static $folder_writable = array();

    if (!isset($folder_writable[$folder])) {
        $folder_writable[$folder] = pg_dir_writable($folder);
    }

    if (!$folder_writable[$folder]) {
        return $busy;
    }

    // One request makes a derivative. A page full of visitors asking for the
    // same new picture at once is otherwise the same picture decoded once per
    // visitor; the others are sent the original meanwhile.
    $lock = @fopen($path . '.lock', 'c');

    if (!$lock) {
        return $busy;
    }

    if (!@flock($lock, LOCK_EX | LOCK_NB)) {
        @fclose($lock);
        return $busy;
    }

    // Made by the request that held the lock a moment ago.
    if (@is_file($path) && (@filesize($path) > 0)) {
        pg_image_derivative_unlock($lock, $path);
        return $made;
    }

    // An attempt that started and never finished: the process died while
    // making it (out of memory inside the library, or stopped for time). Left
    // to itself every request for this address would die the same way and
    // the visitor would see a broken image, so a picture gets one try and the
    // original is the answer from then on.
    if (@is_file($path . '.try')) {
        @unlink($path . '.try');
        pg_image_derivative_put($path . '.skip', '');
        pg_image_derivative_prune($folder, $width, $extension, $name);
        pg_image_derivative_unlock($lock, $path);
        return $original;
    }

    // At most pg_image_encode_slot_count() encodes at once on the server;
    // past that the original is sent and a later request makes this one.
    $slot = pg_image_encode_slot_take($directory);

    if ($slot === null) {
        pg_image_derivative_unlock($lock, $path);
        return $busy;
    }

    @touch($path . '.try');

    // A visitor who leaves the page must not leave the work half done, and a
    // large picture can take longer than an ordinary request is given.
    pg_ignore_user_abort(true);

    if (function_exists('set_time_limit')) {
        pg_time_limit(120);
    }

    $report = pg_process_image_file($source_path, array(
        'max_dimension' => $resize ? pg_image_derivative_long_edge($width, $source_width, $source_height) : 0,
        'format'        => $format,
        'quality'       => $quality,
        'write'         => false));

    pg_image_encode_slot_release($slot);

    @unlink($path . '.try');

    $data = ($report['status'] === 'success') ? (string) $report['data'] : '';

    // The original is the answer when the engine could not read the picture
    // (animated GIF, too large, broken), and when the derivative would weigh
    // as much as the original or more: a flat-colour palette PNG grows when it
    // is scaled or turned into WebP, and the point of a derivative is fewer
    // bytes. Both depend on the source's bytes only, so they are remembered.
    // A missing library is the server's state instead, which can change while
    // the file does not, so that is not. Nor is a colour-profile refusal: it
    // depends on which library writes the format, and it is checked before any
    // decode, so repeating it is cheap.
    if (($data === '') || (strlen($data) >= $size)) {

        if (!in_array($report['reason'], array('no_library', 'no_webp', 'no_avif', 'color_profile'), true)) {
            pg_image_derivative_put($path . '.skip', '');
            pg_image_derivative_prune($folder, $width, $extension, $name);
        }

        pg_image_derivative_unlock($lock, $path);

        return $original;
    }

    if (!pg_image_derivative_put($path, $data)) {
        pg_image_derivative_unlock($lock, $path);
        return $busy;
    }

    // The picture was deleted while its copy was made, and its copies with it
    // (pg_image_derivative_forget()): this one goes too, or it would outlive
    // the picture until the daily sweep.
    clearstatcache(true, $source_path);

    if (!@is_file($source_path)) {
        @unlink($path);
        pg_image_derivative_unlock($lock, $path);
        @rmdir($folder);
        return $original;
    }

    pg_image_derivative_prune($folder, $width, $extension, $name);
    pg_image_derivative_unlock($lock, $path);

    $made['made'] = true;

    return $made;
}


/**
 * pg_image_derivative(), waiting up to $limit_ms for another request's copy or
 * for an encode slot instead of answering busy at once. For a photo sent
 * through a form: no job makes its copies ahead (they are made only for a
 * visitor who may open the photo), so the first visit of a list of new photos
 * asks for more copies at once than the server encodes, and each busy answer
 * is an original of several megabytes. A cache folder that cannot be written
 * is answered at once.
 *
 * @param int           $file_id
 * @param string        $source_path
 * @param array         $request   pg_image_derivative_request()
 * @param string        $directory pg_image_derivative_directory()
 * @param array|null    $settings  pg_image_delivery_settings(); null for the defaults
 * @param int           $limit_ms  how long it may wait in all
 * @param callable|null $pause     called with the ms to wait (usleep)
 * @return array pg_image_derivative()'s answer; busy once the time is up
 */
function pg_image_derivative_waited($file_id, $source_path, $request, $directory, $settings = null, $limit_ms = 4000, $pause = null)
{
    $folder = rtrim((string) $directory, '/\\') . '/' . (int) $file_id;
    $step = 200;
    $waited = 0;

    while (true) {
        $derivative = pg_image_derivative($file_id, $source_path, $request, $directory, $settings);

        if (($derivative['status'] !== 'busy') || (($waited + $step) > (int) $limit_ms) || !pg_dir_writable($folder)) {
            return $derivative;
        }

        if ($pause === null) {
            usleep($step * 1000);
        } else {
            call_user_func($pause, $step);
        }

        $waited += $step;
    }
}


/**
 * The camera details of an Exif TIFF block, as a new block: make, model,
 * software, dates, artist and copyright from IFD0, the exposure, the lens
 * and the date taken from the Exif IFD. Nothing else is carried: no GPS
 * IFD (the location), no IFD1 (its thumbnail shows the unedited picture),
 * no maker note (a vendor block that may hold anything), no orientation
 * (the pixels are written upright). Values keep their byte order. Pure.
 *
 * @param string $tiff the block after "Exif\0\0"
 * @return string the new block; '' when none of these tags is there or the
 *                block cannot be read
 */
function pg_image_exif_camera($tiff)
{
    $keep_ifd0 = array(0x010F, 0x0110, 0x0131, 0x0132, 0x013B, 0x8298);
    $keep_exif = array(0x829A, 0x829D, 0x8822, 0x8827, 0x8830, 0x8832, 0x9000, 0x9003, 0x9004, 0x9010, 0x9011, 0x9012,
        0x9201, 0x9202, 0x9203, 0x9204, 0x9205, 0x9207, 0x9208, 0x9209, 0x920A, 0xA402, 0xA403, 0xA404, 0xA405, 0xA406,
        0xA432, 0xA433, 0xA434);

    $tiff = (string) $tiff;
    $order = substr($tiff, 0, 2);

    if (($order !== 'II') && ($order !== 'MM')) {
        return '';
    }

    $big = ($order === 'MM');
    $ifd0 = pg_image_exif_ifd($tiff, pg_image_exif_long(substr($tiff, 4, 4), $big), $big);

    if ($ifd0 === false) {
        return '';
    }

    $exif = array();

    if (isset($ifd0[0x8769]) && (strlen($ifd0[0x8769]['value']) === 4)) {
        $exif = pg_image_exif_ifd($tiff, pg_image_exif_long($ifd0[0x8769]['value'], $big), $big);
        $exif = ($exif === false) ? array() : array_intersect_key($exif, array_flip($keep_exif));
    }

    $ifd0 = array_intersect_key($ifd0, array_flip($keep_ifd0));

    if (!$ifd0 && !$exif) {
        return '';
    }

    $short = $big ? 'n' : 'v';
    $long = $big ? 'N' : 'V';

    // IFD0 (its entries and the Exif pointer), then the Exif IFD, then the
    // values longer than four bytes.
    $first_size = 2 + 12 * (count($ifd0) + ($exif ? 1 : 0)) + 4;
    $exif_offset = 8 + $first_size;
    $data_offset = $exif_offset + ($exif ? 2 + 12 * count($exif) + 4 : 0);

    if ($exif) {
        $ifd0[0x8769] = array('type' => 4, 'count' => 1, 'value' => pack($long, $exif_offset));
    }

    $data = '';
    $blocks = '';

    foreach (array($ifd0, $exif) as $entries) {
        if (!$entries) {
            continue;
        }

        ksort($entries);
        $block = pack($short, count($entries));

        foreach ($entries as $tag => $entry) {
            $value = $entry['value'];

            if (strlen($value) > 4) {
                $pointer = pack($long, $data_offset + strlen($data));
                $data .= $value . ((strlen($value) % 2) ? "\x00" : '');
                $value = $pointer;
            }

            $block .= pack($short, $tag) . pack($short, $entry['type']) . pack($long, $entry['count']) . str_pad($value, 4, "\x00");
        }

        $blocks .= $block . pack($long, 0);
    }

    return $order . pack($short, 42) . pack($long, 8) . $blocks . $data;
}

// A four-byte unsigned value of an Exif block. Pure.
function pg_image_exif_long($bytes, $big)
{
    if (strlen($bytes) !== 4) {
        return -1;
    }

    $value = unpack($big ? 'N' : 'V', $bytes);

    return $value[1];
}

/**
 * The entries of one IFD of an Exif block: tag => type, count and the value's
 * bytes (read through the offset when longer than four). Pure.
 *
 * @return array|false false when the IFD lies outside the block
 */
function pg_image_exif_ifd($tiff, $offset, $big)
{
    $sizes = array(1 => 1, 2 => 1, 3 => 2, 4 => 4, 5 => 8, 6 => 1, 7 => 1, 8 => 2, 9 => 4, 10 => 8, 11 => 4, 12 => 8);
    $length = strlen($tiff);

    // A negative offset is a value over 2 GB read on 32-bit PHP.
    if (($offset < 8) || ($offset + 2 > $length)) {
        return false;
    }

    $count = unpack($big ? 'n' : 'v', substr($tiff, $offset, 2));
    $count = $count[1];

    if ($offset + 2 + 12 * $count > $length) {
        return false;
    }

    $entries = array();

    for ($i = 0; $i < $count; $i++) {
        $entry = substr($tiff, $offset + 2 + 12 * $i, 12);
        $head = unpack($big ? 'ntag/ntype' : 'vtag/vtype', substr($entry, 0, 4));
        $items = pg_image_exif_long(substr($entry, 4, 4), $big);

        if (!isset($sizes[$head['type']]) || ($items < 0) || ($items > 65535)) {
            continue;
        }

        $bytes = $sizes[$head['type']] * $items;

        if ($bytes <= 4) {
            $value = substr($entry, 8, $bytes);
        } else {
            $at = pg_image_exif_long(substr($entry, 8, 4), $big);

            if (($at < 8) || ($at + $bytes > $length)) {
                continue;
            }

            $value = substr($tiff, $at, $bytes);
        }

        $entries[$head['tag']] = array('type' => $head['type'], 'count' => $items, 'value' => $value);
    }

    return $entries;
}

/**
 * A JPEG with $tiff as its Exif APP1 segment, after a JFIF APP0 when there is
 * one; an Exif segment already there is dropped. Pure.
 *
 * @param string $jpeg
 * @param string $tiff an Exif TIFF block (pg_image_exif_camera())
 * @return string|false false when the bytes are not a JPEG whose leading
 *                      segments can be walked, or the block does not fit
 */
function pg_image_jpeg_embed_exif($jpeg, $tiff)
{
    $jpeg = (string) $jpeg;
    $segment = "Exif\x00\x00" . (string) $tiff;
    $length = strlen($jpeg);

    if (($tiff === '') || (strlen($segment) > 65533) || (substr($jpeg, 0, 2) !== "\xFF\xD8")) {
        return false;
    }

    $jfif = '';
    $rest = '';
    $offset = 2;

    while (true) {

        if (($offset + 4 > $length) || ($jpeg[$offset] !== "\xFF")) {
            return false;
        }

        $marker = ord($jpeg[$offset + 1]);

        if (($marker < 0xE0) || ($marker > 0xEF)) {
            break;
        }

        $size = unpack('n', substr($jpeg, $offset + 2, 2));
        $size = $size[1];

        if (($size < 2) || ($offset + 2 + $size > $length)) {
            return false;
        }

        $current = substr($jpeg, $offset, 2 + $size);

        if (($marker === 0xE0) && ($offset === 2)) {
            $jfif = $current;
        } elseif (($marker !== 0xE1) || (substr($current, 4, 6) !== "Exif\x00\x00")) {
            $rest .= $current;
        }

        $offset += 2 + $size;
    }

    return "\xFF\xD8" . $jfif . "\xFF\xE1" . pack('n', 2 + strlen($segment)) . $segment . $rest . substr($jpeg, $offset);
}


// The sRGB profile a picture is converted to: the one the bundled dompdf
// ships; '' when it is missing.
function pg_image_srgb_icc()
{
    static $icc = null;

    if ($icc === null) {
        $path = PG_FUNCTIONS_DIR . '/includes/dompdf/vendor/dompdf/dompdf/lib/res/sRGB2014.icc';
        $icc = is_readable($path) ? (string) @file_get_contents($path) : '';
    }

    return $icc;
}

// Whether Imagick converts between colour profiles: ImageMagick built with
// lcms. Without it profileImage() only attaches the profile, and the pixels
// would be read in the wrong colours.
function pg_image_imagick_converts()
{
    static $converts = null;

    if ($converts === null) {
        $converts = false;

        if (class_exists('Imagick') && method_exists('Imagick', 'getConfigureOptions')) {
            try {
                $options = Imagick::getConfigureOptions('DELEGATES');
                $converts = isset($options['DELEGATES']) && (stripos((string) $options['DELEGATES'], 'lcms') !== false);
            } catch (\Exception $exception) {
                $converts = false;
            }
        }
    }

    return $converts;
}
