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

require_once(__DIR__ . '/asset_version.php');

/**
 * The kinds of picture a product may be given from another site: those every
 * browser shows. Pure.
 *
 * @return string[]
 */
function pg_product_picture_kinds()
{
    return array('jpg', 'png', 'gif', 'webp', 'avif', 'svg');
}

/**
 * A picture's name out of this site's own address of it, written with http,
 * https or neither; anything else comes back as it is. Pure.
 *
 * @param string $name a file name or an address
 * @param string $base the site's full address, with its folder and last slash
 * @return string
 */
function pg_product_picture_own_name($name, $base)
{
    $name = trim((string) $name);
    $own = '~^(?:https?:)?//' . preg_quote((string) preg_replace('~^(?:https?:)?//~i', '', (string) $base), '~') . '(.+)$~Dis';

    if (((string) $base !== '') && preg_match($own, $name, $match)) {
        return rawurldecode($match[1]);
    }

    return $name;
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
 * Is a product's picture given as an address on another site? No file of the
 * File Manager stands behind it; pg_product_picture_url() gives the address
 * it is reached by. Pure.
 *
 * @param mixed $name products.image_name or a products_images_xref name
 * @return bool
 */
function pg_product_picture_is_address($name)
{
    return (bool) preg_match('#^(?:https?:)?//#i', trim((string) $name));
}

/**
 * pg_product_picture_is_address() of a column. Pure.
 *
 * @param string $column table.column
 * @return string SQL condition
 */
function pg_product_picture_address_sql($column)
{
    return '((' . $column . " LIKE 'http://%') OR (" . $column . " LIKE 'https://%') OR (" . $column . " LIKE '//%'))";
}

/**
 * The condition on `files` of a file that is in the File Manager: not in the
 * Recycle Bin, by itself or inside a binned folder. Whether its bytes are on
 * the disk is not asked.
 *
 * @return string SQL condition on files
 */
function pg_product_picture_here_sql()
{
    $bin = array_map('intval', pg_recycle_bin_folder_ids());

    return '((files.name IS NOT NULL)' . ($bin ? ' AND (COALESCE(files.folder, 0) NOT IN (' . implode(', ', $bin) . '))' : '') . ')';
}

/**
 * Those of some picture names that have a file meeting a condition. The
 * database compares the names, so a name finds the file its address opens,
 * whatever the case or the accents of the two.
 *
 * @param string[] $names
 * @param string   $condition SQL condition on files
 * @return array lower-case name => true, by the names asked for
 */
function pg_product_pictures_with_file($names, $condition)
{
    $wanted = array();

    foreach ((array) $names as $name) {
        $name = trim((string) $name);

        if ($name !== '') {
            $wanted[mb_strtolower($name, 'UTF-8')] = $name;
        }
    }

    $found = array();

    foreach (array_chunk($wanted, 200) as $chunk) {
        $rows = array();

        foreach ($chunk as $number => $name) {
            $rows[] = 'SELECT ' . $number . " AS n, '" . e($name) . "' AS name";
        }

        $query = 'SELECT wanted.n FROM (' . implode(' UNION ALL ', $rows) . ') AS wanted
            INNER JOIN files ON files.name = wanted.name WHERE ' . $condition;
        $numbers = pg_page_read($query, function () use ($query) { return db_values($query); });

        foreach ((array) $numbers as $number) {
            $found[mb_strtolower($chunk[(int) $number], 'UTF-8')] = true;
        }
    }

    return $found;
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
    return pg_product_pictures_with_file($names, pg_product_picture_here_sql() . ' AND ' . pg_files_public_sql());
}

/**
 * Those of some file names that are in the File Manager but not open to every
 * visitor: a visitor who is not signed in and the feeds do not get them. A
 * deleted file and an address on another site are not among them.
 *
 * @param string[]   $names products.image_name and products_images_xref names
 * @param array|null $here  lower-case name => true of the files that are there
 * @param array|null $open  pg_product_pictures_open()
 * @return array lower-case name => true
 */
function pg_product_pictures_closed($names, $here = null, $open = null)
{
    $names = array_filter((array) $names, function ($name) {
        return (trim((string) $name) !== '') && !pg_product_picture_is_address($name);
    });

    if (!$names) {
        return array();
    }

    $here = is_array($here) ? $here : pg_product_pictures_with_file($names, pg_product_picture_here_sql());
    $open = is_array($open) ? $open : pg_product_pictures_open($names);
    $closed = array();

    foreach ($names as $name) {
        $key = mb_strtolower(trim((string) $name), 'UTF-8');

        if (isset($here[$key]) && !isset($open[$key])) {
            $closed[$key] = true;
        }
    }

    return $closed;
}

/**
 * The names among $names that are in $open, in their order, each once. A
 * picture on another site goes through: its address is public and is not
 * opened to be checked. Pure.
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
        $outside = pg_product_picture_outside($name);
        $key = ($outside !== '') ? $outside : mb_strtolower($name, 'UTF-8');

        if (($name !== '') && (($outside !== '') || isset($open[$key])) && !isset($kept[$key])) {
            $kept[$key] = $name;
        }
    }

    return array_values($kept);
}
