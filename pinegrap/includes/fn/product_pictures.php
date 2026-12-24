<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Product pictures on their way in and out: an upload that is no readable
 * picture is told apart from a good one, and the pictures sent to a shopping
 * feed or a marketplace are only those a visitor of the site can open.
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
 * Whether a file with a picture's extension is no whole picture: its bytes
 * are no picture at all, or a JPEG or PNG stops before its end (a copy or a
 * transfer that was cut). Browsers draw such a file as a broken picture or
 * with its lower part grey. Any other file answers false, an AVIF too, which
 * getimagesize() does not read before PHP 8.1.
 *
 * @param string $path the file on the disk
 * @param string $name its name as sent
 * @return bool
 */
function pg_picture_file_broken($path, $name)
{
    $extension = strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION));

    if (!in_array($extension, array('jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'bmp'), true) || !is_file($path)) {
        return false;
    }

    $size = @getimagesize($path);

    if (!$size || empty($size[0]) || empty($size[1])) {
        return true;
    }

    if ((int) $size[2] === IMAGETYPE_JPEG) {
        return !pg_picture_jpeg_ends((string) @file_get_contents($path));
    }

    // IEND is the chunk every PNG closes with.
    if ((int) $size[2] === IMAGETYPE_PNG) {
        return strpos((string) @file_get_contents($path), 'IEND') === false;
    }

    return false;
}

/**
 * Whether a JPEG has its end mark after its picture data. The end mark of
 * the small preview inside the camera's data comes before the picture data
 * and does not count. Pure.
 *
 * @param string $bytes the whole file
 * @return bool
 */
function pg_picture_jpeg_ends($bytes)
{
    $bytes = (string) $bytes;
    $length = strlen($bytes);
    $at = 2;

    while (($at + 4) <= $length) {
        if ($bytes[$at] !== "\xFF") {
            $at++;
            continue;
        }

        $marker = ord($bytes[$at + 1]);

        // Fill bytes, and the marks that carry no length.
        if ($marker === 0xFF) {
            $at++;
            continue;
        }

        if (($marker === 0x00) || ($marker === 0x01) || (($marker >= 0xD0) && ($marker <= 0xD8))) {
            $at += 2;
            continue;
        }

        // The picture data: FF inside it is always written FF 00.
        if ($marker === 0xDA) {
            return strpos($bytes, "\xFF\xD9", $at) !== false;
        }

        $at += 2 + max(2, (ord($bytes[$at + 2]) << 8) | ord($bytes[$at + 3]));
    }

    return false;
}

/**
 * Takes the broken pictures out of a multipart file[] field, so the rest of
 * a batch is stored and each of them is named with its reason. An empty file
 * and one PHP did not take are left for the upload's own sentences.
 *
 * @param array $files name, tmp_name, size, error lists
 * @return array files (the same lists without them), failed (name, message,
 *               final: sending the same file again cannot help)
 */
function pg_picture_broken_split($files)
{
    $failed = array();

    foreach ((array) ($files['tmp_name'] ?? array()) as $index => $path) {
        $name = (string) ($files['name'][$index] ?? '');

        if (!is_string($path) || ($path === '') || !is_file($path) || !filesize($path) || !pg_picture_file_broken($path, $name)) {
            continue;
        }

        $failed[] = array(
            'name'    => $name,
            'message' => lang(array(
                'string' => '{var:1} is damaged or incomplete, so it cannot be shown as a picture. Copy it again from where it came from and add it again.',
                'vars'   => array(pg_basename($name)))),
            'final'   => true);

        foreach (array_keys($files) as $list) {
            if (is_array($files[$list])) {
                unset($files[$list][$index]);
            }
        }
    }

    return array('files' => $files, 'failed' => $failed);
}

/**
 * Those of some file names that every visitor can open: on the site, in a
 * public folder, not in the Recycle Bin (pg_files_public_sql()).
 *
 * @param string[] $names products.image_name and products_images_xref names
 * @return array lower-case name => true
 */
function pg_product_pictures_open($names)
{
    $wanted = array();

    foreach ((array) $names as $name) {
        $name = trim((string) $name);

        if ($name !== '') {
            $wanted[$name] = "'" . e($name) . "'";
        }
    }

    $open = array();

    if ($wanted) {
        foreach ((array) db_values('SELECT files.name FROM files WHERE (files.name IN (' . implode(', ', $wanted) . ')) AND ' . pg_files_public_sql()) as $name) {
            $open[mb_strtolower((string) $name, 'UTF-8')] = true;
        }
    }

    return $open;
}

/**
 * The names among $names that are in $open, in their order, each once. Pure.
 *
 * @param string[] $names
 * @param array    $open pg_product_pictures_open()
 * @return string[]
 */
function pg_product_pictures_keep_open($names, $open)
{
    $kept = array();

    foreach ((array) $names as $name) {
        $name = trim((string) $name);
        $key = mb_strtolower($name, 'UTF-8');

        if (($name !== '') && isset($open[$key]) && !isset($kept[$key])) {
            $kept[$key] = $name;
        }
    }

    return array_values($kept);
}
