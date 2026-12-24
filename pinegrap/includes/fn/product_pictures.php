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
