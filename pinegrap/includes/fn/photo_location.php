<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The location a camera or a phone writes into a photo, removed when the
 * photo is uploaded: the GPS part of the Exif block and the GPS fields of the
 * XMP packet. Everything else stays: the pixels are not compressed again, the
 * orientation, the colour profile, the date taken and the camera's details
 * are where they were.
 *
 * The bytes are cleared in place, so nothing in the file moves and no offset
 * (a maker note's, a second picture's, a HEIC item's) has to be written
 * again. Only a PNG's changed chunk is written anew, for its checksum.
 *
 * Read: JPEG (with the further pictures some phones append), PNG, WebP, HEIC,
 * HEIF and AVIF, TIFF. Not read: BigTIFF, GIF, video and documents.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Directories followed in one Exif block or TIFF file: a chain longer than
// this is a broken file.
define('PG_PHOTO_LOCATION_IFDS', 1024);

// The largest compressed PNG text that is opened, in bytes once unpacked.
define('PG_PHOTO_LOCATION_TEXT_MAX', 16777216);

/**
 * Copies an uploaded file to a name nothing has yet, a photo without its
 * location. Nothing is left behind when the file cannot be written whole.
 *
 * @param string $source
 * @param string $destination
 * @return bool
 */
function pg_photo_copy_new($source, $destination)
{
    if (!pg_file_copy_new($source, $destination)) {
        return false;
    }

    if (pg_photo_location_clean_file($destination)) {
        return true;
    }

    @unlink($destination);

    return false;
}

/**
 * pg_file_write_whole() for a new file, the location of a photo left out;
 * the size to record is the one on the disk afterwards.
 *
 * @param string $path  a name no file has: what is there is removed when the
 *                      location could not be taken out
 * @param string $bytes
 * @return bool false when the file could not be stored, with nothing left behind
 */
function pg_photo_write_new($path, $bytes)
{
    if (!pg_file_write_whole($path, $bytes)) {
        return false;
    }

    if (pg_photo_location_clean_file($path)) {
        return true;
    }

    @unlink($path);

    return false;
}

/**
 * Removes the location from a stored photo. A file that is no picture, or
 * carries no location, is not written to.
 *
 * Where a part that names a location cannot be edited, the image engine's
 * optimize work writes the picture without its metadata; what the engine
 * cannot write (or cannot open) loses that part alone.
 *
 * @param string        $path
 * @param callable|null $engine takes the path and options as
 *                              pg_process_image_file() does, null for it
 * @return bool false only when the file could not be read or written
 */
function pg_photo_location_clean_file($path, $engine = null)
{
    $head = @file_get_contents($path, false, null, 0, 64);

    if ($head === false) {
        return false;
    }

    if (pg_photo_location_kind($head) === '') {
        return true;
    }

    clearstatcache(true, $path);
    pg_photo_location_memory((int) @filesize($path));

    $bytes = @file_get_contents($path);

    if ($bytes === false) {
        return false;
    }

    $clean = pg_photo_location_remove($bytes);
    unset($bytes);

    if (!$clean['found']) {
        return true;
    }

    if (!$clean['whole']) {
        $report = call_user_func(($engine === null) ? 'pg_process_image_file' : $engine, $path, array('write' => false));

        if (is_array($report) && (($report['status'] ?? '') === 'success') && ((string) ($report['data'] ?? '') !== '')) {
            $drawn = pg_photo_location_remove((string) $report['data']);

            if ($drawn['whole']) {
                $clean = $drawn;
            }
        }
    }

    return pg_file_write_in_place($path, $clean['bytes']);
}

/**
 * Raises memory_limit for a photo of this size, which is held twice while it
 * is read, up to the image engine's own ceiling of a gigabyte.
 *
 * @param int $size bytes
 */
function pg_photo_location_memory($size)
{
    $needed = 2 * (int) $size + (32 * 1024 * 1024) + memory_get_usage(true);
    $limit = pg_ini_bytes(@ini_get('memory_limit'));

    if (($limit !== 0) && ($limit < $needed) && ($needed <= 1024 * 1024 * 1024)) {
        @pg_ini_set('memory_limit', ((int) ceil($needed / (1024 * 1024))) . 'M');
    }
}

/**
 * The kind of picture a file's first bytes name. Pure.
 *
 * @param string $head at least 12 bytes; 64 to see a HEIF file's brands
 * @return string jpeg, png, webp, heif, tiff or ''
 */
function pg_photo_location_kind($head)
{
    $head = (string) $head;

    if (substr($head, 0, 3) === "\xFF\xD8\xFF") {
        return 'jpeg';
    }

    if (substr($head, 0, 8) === "\x89PNG\r\n\x1A\n") {
        return 'png';
    }

    if ((substr($head, 0, 4) === 'RIFF') && (substr($head, 8, 4) === 'WEBP')) {
        return 'webp';
    }

    if ((substr($head, 0, 4) === "II*\x00") || (substr($head, 0, 4) === "MM\x00*")) {
        return 'tiff';
    }

    if ((substr($head, 4, 4) === 'ftyp') && preg_match('/^(?:.{4})*?(?:hei[cxms]|hev[cxms]|mif1|mif2|msf1|avi[fs])/s', substr($head, 8, 56))) {
        return 'heif';
    }

    return '';
}

/**
 * A photo's bytes without its location. Pure.
 *
 * @param string $bytes
 * @return array found: whether there was a location; whole: everything else
 *               was kept (false: a part that could not be edited was blanked
 *               whole, with what else it held); bytes: the file without the
 *               location, the same bytes when none was found
 */
function pg_photo_location_remove($bytes)
{
    $bytes = (string) $bytes;
    $state = array('found' => false, 'whole' => true);

    switch (pg_photo_location_kind(substr($bytes, 0, 64))) {
        case 'jpeg':
            pg_photo_location_jpeg($bytes, $state);
            break;
        case 'png':
            pg_photo_location_png($bytes, $state);
            break;
        case 'webp':
            pg_photo_location_webp($bytes, $state);
            break;
        case 'heif':
            pg_photo_location_heif($bytes, $state);
            break;
        case 'tiff':
            pg_photo_location_tiff($bytes, 0, strlen($bytes), $state);
            break;
    }

    return array('found' => $state['found'], 'whole' => $state['whole'], 'bytes' => $bytes);
}

// A big-endian or little-endian unsigned number of 0 to 8 bytes; -1 where the
// bytes end first or the number does not fit (32-bit PHP). Pure.
function pg_photo_location_number(&$bytes, $at, $size, $big = true)
{
    if (($at < 0) || ($at + $size > strlen($bytes))) {
        return -1;
    }

    $value = 0;

    for ($i = 0; $i < $size; $i++) {
        $value = $value * 256 + ord($bytes[$at + ($big ? $i : $size - 1 - $i)]);
    }

    return is_int($value) ? $value : -1;
}

// Writes $new over the bytes at $at, without copying the whole file.
function pg_photo_location_put(&$bytes, $at, $new)
{
    $length = min(strlen($new), strlen($bytes) - $at);

    for ($i = 0; $i < $length; $i++) {
        if ($bytes[$at + $i] !== $new[$i]) {
            $bytes[$at + $i] = $new[$i];
        }
    }
}

/**
 * Clears the location in a TIFF block (an Exif block, or a TIFF file), in
 * place: the GPS directories with their values, and the entries that lead to
 * them. Offsets that lead outside the block, directories cut short and chains
 * that lead back to themselves are passed over.
 *
 * @param string $bytes  the file
 * @param int    $base   where the block starts
 * @param int    $length its length
 * @param array  $state  found, whole
 */
function pg_photo_location_tiff(&$bytes, $base, $length, &$state)
{
    $length = min($length, strlen($bytes) - $base);
    $order = ($length >= 8) ? substr($bytes, $base, 4) : '';

    if (($order !== "II*\x00") && ($order !== "MM\x00*")) {
        return;
    }

    $big = ($order[0] === 'M');
    $sizes = array(1 => 1, 2 => 1, 3 => 2, 4 => 4, 5 => 8, 6 => 1, 7 => 1, 8 => 2, 9 => 4, 10 => 8, 11 => 4, 12 => 8, 13 => 4);

    // One directory's entries: tag, type, where its value lies and how long
    // it is. null when it lies outside the block or was read already.
    $seen = array();
    $read = function ($offset) use (&$bytes, $base, $length, $big, $sizes, &$seen) {
        if (($offset < 8) || ($offset + 2 > $length) || isset($seen[$offset]) || (count($seen) >= PG_PHOTO_LOCATION_IFDS)) {
            return null;
        }

        $seen[$offset] = true;
        $count = pg_photo_location_number($bytes, $base + $offset, 2, $big);
        $fits = min($count, (int) floor(($length - $offset - 2) / 12));
        $entries = array();

        for ($i = 0; $i < $fits; $i++) {
            $at = $offset + 2 + 12 * $i;
            $type = pg_photo_location_number($bytes, $base + $at + 2, 2, $big);
            $items = pg_photo_location_number($bytes, $base + $at + 4, 4, $big);
            $size = (isset($sizes[$type]) && ($items >= 0) && ($items <= $length)) ? $sizes[$type] * $items : 0;
            $value = ($size > 4) ? pg_photo_location_number($bytes, $base + $at + 8, 4, $big) : $at + 8;

            if (($value < 8) || ($value >= $length)) {
                $size = 0;
            }

            $entries[$i] = array(
                'tag' => pg_photo_location_number($bytes, $base + $at, 2, $big),
                'at' => $value,
                'size' => min($size, $length - $value),
                'inline' => ($size <= 4));
        }

        return array('offset' => $offset, 'count' => $count, 'cut' => ($fits < $count), 'entries' => $entries,
            'end' => min($length, $offset + 2 + 12 * $fits + 4));
    };

    $queue = array(pg_photo_location_number($bytes, $base + 4, 4, $big));
    $pointers = array();
    $keep = array();

    while ($queue) {
        $ifd = $read(array_shift($queue));

        if ($ifd === null) {
            continue;
        }

        $keep[] = array($ifd['offset'], $ifd['end']);

        foreach ($ifd['entries'] as $index => $entry) {
            if ($entry['tag'] === 0x8825) {
                $pointers[] = array('ifd' => $ifd, 'index' => $index, 'offset' => pg_photo_location_number($bytes, $base + $ifd['offset'] + 10 + 12 * $index, 4, $big));
                continue;
            }

            // The Exif directory, and a TIFF's sub-directories.
            if (($entry['tag'] === 0x8769) || ($entry['tag'] === 0x014A)) {
                for ($i = 0; ($i + 4 <= $entry['size']) && ($i < 256); $i += 4) {
                    $queue[] = pg_photo_location_number($bytes, $base + $entry['at'] + $i, 4, $big);
                }
            }

            if (($entry['tag'] === 0x02BC) && ($entry['size'] > 4)) {
                pg_photo_location_xmp_at($bytes, $base + $entry['at'], $entry['size'], $state);
            }

            if (!$entry['inline'] && ($entry['size'] > 0)) {
                $keep[] = array($entry['at'], $entry['at'] + $entry['size']);
            }
        }

        if (!$ifd['cut']) {
            $queue[] = pg_photo_location_number($bytes, $base + $ifd['offset'] + 2 + 12 * $ifd['count'], 4, $big);
        }
    }

    // What the GPS directories hold. One with nothing but its version (tag 0)
    // names no place.
    $clear = array();
    $tables = array();
    $located = array();

    foreach ($pointers as $key => $pointer) {
        // Two entries may lead to one directory.
        unset($seen[$pointer['offset']]);
        $gps = $read($pointer['offset']);

        if ($gps === null) {
            continue;
        }

        foreach ($gps['entries'] as $entry) {
            if ($entry['tag'] !== 0) {
                $located[$key] = $pointer;
            }

            if (!$entry['inline'] && ($entry['size'] > 0)) {
                $clear[$key][] = array($entry['at'], $entry['size']);
            }
        }

        // The entries themselves. What follows them, a further directory's
        // address or the next value, names no place.
        $tables[$key] = array($gps['offset'], 2 + 12 * count($gps['entries']));
    }

    if (!$located) {
        return;
    }

    $state['found'] = true;

    // Values the directories that stay also use are put back: a broken file
    // may lead two entries to one place.
    $kept = array();

    foreach ($keep as $range) {
        foreach (array_keys($located) as $key) {
            foreach (($clear[$key] ?? array()) as $part) {
                $from = max($range[0], $part[0]);
                $to = min($range[1], $part[0] + $part[1]);

                if ($from < $to) {
                    $kept[] = array($from, substr($bytes, $base + $from, $to - $from));
                }
            }
        }
    }

    foreach (array_keys($located) as $key) {
        foreach (($clear[$key] ?? array()) as $part) {
            pg_photo_location_put($bytes, $base + $part[0], str_repeat("\x00", $part[1]));
        }
    }

    foreach ($kept as $part) {
        pg_photo_location_put($bytes, $base + $part[0], $part[1]);
    }

    foreach (array_keys($located) as $key) {
        pg_photo_location_put($bytes, $base + $tables[$key][0], str_repeat("\x00", $tables[$key][1]));
    }

    // The entries that led there: the ones after each move up by one. In a
    // directory cut short the entry alone is emptied.
    $removed = array();

    foreach (array_reverse($located) as $pointer) {
        $offset = $pointer['ifd']['offset'];
        $at = $offset + 2 + 12 * $pointer['index'];

        if ($pointer['ifd']['cut']) {
            pg_photo_location_put($bytes, $base + $at, str_repeat("\x00", 12));
            continue;
        }

        $end = $pointer['ifd']['end'];
        $count = $pointer['ifd']['count'] - ($removed[$offset] ?? 0) - 1;
        pg_photo_location_put($bytes, $base + $at, substr($bytes, $base + $at + 12, $end - $at - 12) . str_repeat("\x00", 12));
        pg_photo_location_put($bytes, $base + $offset, pack($big ? 'n' : 'v', $count));
        $removed[$offset] = ($removed[$offset] ?? 0) + 1;
    }
}

/**
 * An XMP packet without its GPS fields (exif:GPSLatitude and the like, in any
 * namespace, as attributes or as elements), spaces in their place so its
 * length stays. Pure.
 *
 * @param string $xmp
 * @return string|false false when it names a location that cannot be cut out
 */
function pg_photo_location_xmp($xmp)
{
    $xmp = (string) $xmp;

    if (stripos($xmp, ':GPS') === false) {
        // The same in UTF-16, which is not edited.
        return preg_match('/:\x00G\x00P\x00S/i', $xmp) ? false : $xmp;
    }

    $found = false;
    $blank = function ($match) use (&$found) {
        if (strcasecmp((string) substr($match[1], strpos($match[1], ':') + 1), 'GPSVersionID') !== 0) {
            $found = true;
        }

        return str_repeat(' ', strlen($match[0]));
    };

    $clean = preg_replace_callback(
        array(
            '~<((?!xmlns:)[\w.\-]+:GPS[\w.\-]*)(?:\s[^<>]*?)?(?:/>|(?<!/)>.*?</\1\s*>)~is',
            '~(?<=\s)((?!xmlns:)[\w.\-]+:GPS[\w.\-]*)\s*=\s*(?:"[^"]*"|\'[^\']*\')~i'),
        $blank,
        $xmp);

    if (($clean === null) || preg_match('~<(?!xmlns:)[\w.\-]+:GPS|\s(?!xmlns:)[\w.\-]+:GPS[\w.\-]*\s*=~i', $clean)) {
        return false;
    }

    return $found ? $clean : $xmp;
}

// Clears the location in an XMP packet lying in the file, in place; one that
// cannot be edited is blanked whole.
function pg_photo_location_xmp_at(&$bytes, $at, $length, &$state)
{
    $xmp = substr($bytes, $at, $length);
    $clean = pg_photo_location_xmp($xmp);

    if ($clean === $xmp) {
        return;
    }

    $state['found'] = true;

    if ($clean === false) {
        $state['whole'] = false;
        $clean = str_repeat(' ', strlen($xmp));
    }

    pg_photo_location_put($bytes, $at, $clean);
}

/**
 * The Exif and XMP segments of a JPEG, of every picture in the file: a phone
 * may append further ones (a depth map, a preview) with their own. The marker
 * cannot stand inside picture data, where a 0xFF is always followed by 0x00
 * or a restart marker.
 */
function pg_photo_location_jpeg(&$bytes, &$state)
{
    $total = strlen($bytes);
    $extended = array();
    $offset = 2;

    while (($at = strpos($bytes, "\xFF\xE1", $offset)) !== false) {
        $offset = $at + 2;
        $size = pg_photo_location_number($bytes, $at + 2, 2);

        if ($size < 8) {
            continue;
        }

        $data = $at + 4;
        $length = min($size - 2, $total - $data);
        $head = substr($bytes, $data, min($length, 75));

        if (substr($head, 0, 4) === 'Exif') {
            pg_photo_location_tiff($bytes, $data + 6, $length - 6, $state);
        } elseif (strncmp($head, "http://ns.adobe.com/xap/1.0/\x00", 29) === 0) {
            pg_photo_location_xmp_at($bytes, $data + 29, $length - 29, $state);
        } elseif ((strncmp($head, "http://ns.adobe.com/xmp/extension/\x00", 35) === 0) && ($length > 75)) {
            // A packet too long for one segment: its digest, its length, the
            // place of this part, then the part.
            $extended[substr($head, 35, 32)][] = array($data + 75, $length - 75);
        }
    }

    foreach ($extended as $digest => $parts) {
        $packet = '';

        foreach ($parts as $part) {
            $packet .= substr($bytes, $part[0], $part[1]);
        }

        $clean = pg_photo_location_xmp($packet);

        if ($clean === $packet) {
            continue;
        }

        $state['found'] = true;

        if ($clean === false) {
            $state['whole'] = false;
            $clean = str_repeat(' ', strlen($packet));
        }

        $written = 0;

        foreach ($parts as $part) {
            pg_photo_location_put($bytes, $part[0], substr($clean, $written, $part[1]));
            $written += $part[1];
        }

        // The packet is found by its digest, here and in the main packet.
        $digest = (string) $digest;

        if (preg_match('/^[0-9A-F]{32}$/i', $digest)) {
            $bytes = str_replace($digest, strtoupper(md5($clean)), $bytes);
        }
    }
}

// The EXIF and XMP chunks of a WebP.
function pg_photo_location_webp(&$bytes, &$state)
{
    $total = strlen($bytes);
    $at = 12;

    while ($at + 8 <= $total) {
        $type = substr($bytes, $at, 4);
        $size = pg_photo_location_number($bytes, $at + 4, 4, false);

        if ($size < 0) {
            return;
        }

        $length = min($size, $total - $at - 8);

        if ($type === 'EXIF') {
            $skip = (substr($bytes, $at + 8, 6) === "Exif\x00\x00") ? 6 : 0;
            pg_photo_location_tiff($bytes, $at + 8 + $skip, $length - $skip, $state);
        } elseif ($type === 'XMP ') {
            pg_photo_location_xmp_at($bytes, $at + 8, $length, $state);
        }

        $at += 8 + $size + ($size % 2);
    }
}

// The metadata chunks of a PNG: eXIf, and the text chunks that hold an XMP
// packet or an Exif block. A changed chunk is written with a new checksum.
function pg_photo_location_png(&$bytes, &$state)
{
    $total = strlen($bytes);
    $at = 8;
    $changes = array();

    while ($at + 12 <= $total) {
        $size = pg_photo_location_number($bytes, $at, 4);
        $type = substr($bytes, $at + 4, 4);

        if (($size < 0) || ($at + 12 + $size > $total)) {
            break;
        }

        if (in_array($type, array('eXIf', 'tEXt', 'zTXt', 'iTXt'), true)) {
            $data = substr($bytes, $at + 8, $size);
            $clean = $data;

            if ($type === 'eXIf') {
                $skip = (substr($data, 0, 6) === "Exif\x00\x00") ? 6 : 0;
                pg_photo_location_tiff($clean, $skip, $size - $skip, $state);
            } else {
                $clean = pg_photo_location_png_text($type, $data, $state);
            }

            if ($clean === null) {
                $changes[] = array($at, 12 + $size, '');
            } elseif ($clean !== $data) {
                $changes[] = array($at, 12 + $size, pack('N', strlen($clean)) . $type . $clean . pack('N', crc32($type . $clean)));
            }
        }

        $at += 12 + $size;
    }

    if (!$changes) {
        return;
    }

    $clean = '';
    $from = 0;

    foreach ($changes as $change) {
        $clean .= substr($bytes, $from, $change[0] - $from) . $change[2];
        $from = $change[0] + $change[1];
    }

    $bytes = $clean . substr($bytes, $from);
}

/**
 * The data of a PNG text chunk without a location.
 *
 * @param string $type  tEXt, zTXt or iTXt
 * @param string $data
 * @param array  $state found, whole
 * @return string|null null when the chunk is itself a GPS field
 */
function pg_photo_location_png_text($type, $data, &$state)
{
    $end = strpos($data, "\x00");

    if ($end === false) {
        return $data;
    }

    $keyword = substr($data, 0, $end);

    // ImageMagick writes each Exif field as a text of its own.
    if (preg_match('/^exif:GPS(?!VersionID$|Info$)/i', $keyword)) {
        $state['found'] = true;

        return null;
    }

    $raw = (bool) preg_match('/^Raw profile type (?:exif|app1|xmp)$/i', $keyword);

    if (!$raw && ($keyword !== 'XML:com.adobe.xmp')) {
        return $data;
    }

    // Where the text starts and whether it is compressed.
    $start = $end + 1;
    $packed = false;

    if ($type === 'zTXt') {
        $packed = true;
        $start++;
    } elseif ($type === 'iTXt') {
        $packed = (substr($data, $start, 1) === "\x01");
        $language = strpos($data, "\x00", min(strlen($data), $start + 2));
        $title = ($language === false) ? false : strpos($data, "\x00", $language + 1);

        if ($title === false) {
            return $data;
        }

        $start = $title + 1;
    }

    $text = (string) substr($data, $start);

    if ($packed) {
        $text = function_exists('gzuncompress') ? @gzuncompress($text, PG_PHOTO_LOCATION_TEXT_MAX) : false;

        if ($text === false) {
            return $data;
        }
    }

    $clean = $raw ? pg_photo_location_raw_profile($text, $state) : $text;

    if (!$raw) {
        pg_photo_location_xmp_at($clean, 0, strlen($clean), $state);
    }

    if ($clean === $text) {
        return $data;
    }

    return substr($data, 0, $start) . ($packed ? gzcompress($clean) : $clean);
}

// A "Raw profile type" text (a name, a length, the block in hexadecimal
// lines) without a location, its lines as they were.
function pg_photo_location_raw_profile($text, &$state)
{
    if (!preg_match('/^\n[^\n]*\n\s*\d+\n/', $text, $match)) {
        return $text;
    }

    $lines = explode("\n", substr($text, strlen($match[0])));
    $hex = implode('', $lines);

    if ((strlen($hex) % 2) || !ctype_xdigit($hex)) {
        return $text;
    }

    $block = (string) hex2bin($hex);
    $clean = $block;

    if (substr($block, 0, 6) === "Exif\x00\x00") {
        pg_photo_location_tiff($clean, 6, strlen($clean) - 6, $state);
    } elseif (in_array(substr($block, 0, 4), array("II*\x00", "MM\x00*"), true)) {
        pg_photo_location_tiff($clean, 0, strlen($clean), $state);
    } else {
        $skip = (strncmp($block, "http://ns.adobe.com/xap/1.0/\x00", 29) === 0) ? 29 : 0;
        pg_photo_location_xmp_at($clean, $skip, strlen($clean) - $skip, $state);
    }

    if ($clean === $block) {
        return $text;
    }

    $hex = bin2hex($clean);
    $at = 0;

    foreach ($lines as $key => $line) {
        $lines[$key] = (string) substr($hex, $at, strlen($line));
        $at += strlen($line);
    }

    return $match[0] . implode("\n", $lines);
}

/**
 * The boxes of a HEIF file between two offsets. Pure.
 *
 * @return array list of type, data (where its content starts), end
 */
function pg_photo_location_boxes(&$bytes, $from, $to)
{
    $boxes = array();

    while ($from + 8 <= $to) {
        $size = pg_photo_location_number($bytes, $from, 4);
        $data = $from + 8;

        if ($size === 1) {
            $size = pg_photo_location_number($bytes, $data, 8);
            $data += 8;
        } elseif ($size === 0) {
            $size = $to - $from;
        }

        if ($size < $data - $from) {
            break;
        }

        $boxes[] = array('type' => substr($bytes, $from + 4, 4), 'data' => $data, 'end' => min($to, $from + $size));
        $from += $size;
    }

    return $boxes;
}

// The Exif and XMP items of a HEIC, HEIF or AVIF file: named in the meta
// box's iinf, found through its iloc.
function pg_photo_location_heif(&$bytes, &$state)
{
    $meta = array();

    foreach (pg_photo_location_boxes($bytes, 0, strlen($bytes)) as $box) {
        if ($box['type'] === 'meta') {
            foreach (pg_photo_location_boxes($bytes, $box['data'] + 4, $box['end']) as $part) {
                $meta[$part['type']] = $part;
            }

            break;
        }
    }

    if (!isset($meta['iinf'], $meta['iloc'])) {
        return;
    }

    $items = array();
    $wide = (pg_photo_location_number($bytes, $meta['iinf']['data'], 1) > 0);

    foreach (pg_photo_location_boxes($bytes, $meta['iinf']['data'] + ($wide ? 8 : 6), $meta['iinf']['end']) as $box) {
        $version = pg_photo_location_number($bytes, $box['data'], 1);

        if (($box['type'] !== 'infe') || ($version < 2)) {
            continue;
        }

        $id_size = ($version === 2) ? 2 : 4;
        $id = pg_photo_location_number($bytes, $box['data'] + 4, $id_size);
        $rest = substr($bytes, $box['data'] + 6 + $id_size, max(0, $box['end'] - $box['data'] - 6 - $id_size));
        $type = substr($rest, 0, 4);

        // After a mime item's name: its type, then how it is compressed.
        $names = explode("\x00", (string) substr($rest, 4));

        if ($type === 'Exif') {
            $items[$id] = 'exif';
        } elseif (($type === 'mime') && (($names[1] ?? '') === 'application/rdf+xml')) {
            $items[$id] = (($names[2] ?? '') === '') ? 'xmp' : 'packed';
        }
    }

    if (!$items) {
        return;
    }

    foreach (pg_photo_location_heif_places($bytes, $meta['iloc'], $meta['idat'] ?? null, $items) as $id => $extents) {
        $item = '';

        foreach ($extents as $extent) {
            $item .= substr($bytes, $extent[0], $extent[1]);
        }

        $clean = $item;

        if ($items[$id] === 'exif') {
            $skip = pg_photo_location_number($clean, 0, 4);
            $skip = ($skip < 0) ? 0 : 4 + $skip;

            // Some writers count from another place: the block is looked for
            // near the start.
            if (!in_array(substr($clean, $skip, 4), array("II*\x00", "MM\x00*"), true)) {
                $skip = preg_match('/II\*\x00|MM\x00\*/', substr($clean, 0, 64), $match, PREG_OFFSET_CAPTURE) ? $match[0][1] : strlen($clean);
            }

            pg_photo_location_tiff($clean, $skip, strlen($clean) - $skip, $state);
        } elseif ($items[$id] === 'xmp') {
            pg_photo_location_xmp_at($clean, 0, strlen($clean), $state);
        } else {
            $packet = function_exists('gzuncompress') ? @gzuncompress($item, PG_PHOTO_LOCATION_TEXT_MAX) : false;
            $packet = (($packet === false) && function_exists('gzinflate')) ? @gzinflate($item, PG_PHOTO_LOCATION_TEXT_MAX) : $packet;

            if (($packet !== false) && (pg_photo_location_xmp($packet) !== $packet)) {
                $state['found'] = true;
                $state['whole'] = false;
                $clean = str_repeat("\x00", strlen($item));
            }
        }

        if ($clean === $item) {
            continue;
        }

        $written = 0;

        foreach ($extents as $extent) {
            pg_photo_location_put($bytes, $extent[0], substr($clean, $written, $extent[1]));
            $written += $extent[1];
        }
    }
}

/**
 * Where the asked items of a HEIF file lie, from its iloc box.
 *
 * @param string     $bytes
 * @param array      $iloc  pg_photo_location_boxes()
 * @param array|null $idat  the box an item may lie in instead of the file
 * @param array      $items id => anything
 * @return array id => list of (offset in the file, length)
 */
function pg_photo_location_heif_places(&$bytes, $iloc, $idat, $items)
{
    $total = strlen($bytes);
    $version = pg_photo_location_number($bytes, $iloc['data'], 1);
    $sizes = pg_photo_location_number($bytes, $iloc['data'] + 4, 2);

    if (($version < 0) || ($version > 2) || ($sizes < 0)) {
        return array();
    }

    $offset_size = ($sizes >> 12) & 15;
    $length_size = ($sizes >> 8) & 15;
    $base_size = ($sizes >> 4) & 15;
    $index_size = ($version > 0) ? $sizes & 15 : 0;
    $id_size = ($version < 2) ? 2 : 4;
    $count = pg_photo_location_number($bytes, $iloc['data'] + 6, $id_size);
    $at = $iloc['data'] + 6 + $id_size;
    $places = array();

    for ($i = 0; ($i < $count) && ($at < $iloc['end']); $i++) {
        $id = pg_photo_location_number($bytes, $at, $id_size);
        $at += $id_size;
        $method = 0;

        if ($version > 0) {
            $method = pg_photo_location_number($bytes, $at, 2) & 15;
            $at += 2;
        }

        $base = pg_photo_location_number($bytes, $at + 2, $base_size);
        $extents = pg_photo_location_number($bytes, $at + 2 + $base_size, 2);
        $at += 4 + $base_size;

        for ($j = 0; ($j < $extents) && ($at < $iloc['end']); $j++) {
            $offset = pg_photo_location_number($bytes, $at + $index_size, $offset_size);
            $length = pg_photo_location_number($bytes, $at + $index_size + $offset_size, $length_size);
            $at += $index_size + $offset_size + $length_size;

            if (!isset($items[$id]) || ($base < 0) || ($offset < 0) || ($length < 0) || ($method > 1) || (($method === 1) && !$idat)) {
                continue;
            }

            $start = $base + $offset + (($method === 1) ? $idat['data'] : 0);
            $end = ($method === 1) ? $idat['end'] : $total;

            if ($start < $end) {
                $places[$id][] = array($start, ($length === 0) ? $end - $start : min($length, $end - $start));
            }
        }
    }

    return $places;
}
