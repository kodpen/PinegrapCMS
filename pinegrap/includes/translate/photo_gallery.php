<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - the photo galleries: the names of the albums (the
 * folders) and the descriptions of the photos a gallery shows. Only the
 * folders below the top of a gallery on a translatable page are read, by a
 * Photo Gallery widget placed on it or by the classic photo gallery page
 * type, and of those only the ones a visitor can be let into: the other
 * folders of the File Manager are nobody's text. A file's name is never one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** How many photos one read of the scan takes. */
define('PG_TR_GALLERY_BATCH', 1000);

/**
 * Whether a visitor can be let into a folder: every access type but private
 * is open to somebody who signs up or in; a private folder is while an
 * account that is no staff holds a right on it or on a folder above it. The
 * private folders of the Workspace (conversations, notes) give such rights
 * too and are no gallery's, so they never are. Pure.
 *
 * @param array $rows    folder id => folder_parent, folder_access_control_type
 * @param int   $folder_id
 * @param int   $bin_id  the Recycle Bin folder, 0 for none
 * @param array $granted folder id => true, the folders with such a right
 * @param array $closed  ids of the Workspace's own folders
 * @return bool
 */
function pg_tr_gallery_folder_open($rows, $folder_id, $bin_id, $granted, $closed)
{
    if (!isset($rows[$folder_id]) || pg_folder_in_bin_chain($rows, $folder_id, $bin_id)) {
        return false;
    }

    if (pg_folder_access_resolve($rows, $folder_id, $bin_id) !== 'private') {
        return true;
    }

    $open = false;
    $seen = array();

    for ($at = (int) $folder_id; isset($rows[$at]) && !isset($seen[$at]); $at = (int) $rows[$at]['folder_parent']) {
        if (in_array($at, $closed, true)) {
            return false;
        }

        $seen[$at] = true;
        $open = $open || isset($granted[$at]);
    }

    return $open;
}

/**
 * The folders the galleries with the given tops show: a top a visitor can be
 * let into, and every folder below it that is open by itself, for an album
 * below a closed one opens by its own address (?folder_id=). Pure.
 *
 * @param int[] $tops
 * @param array $rows    as pg_tr_gallery_folder_open() takes it, with the rest
 * @param int   $bin_id
 * @param array $granted
 * @param array $closed
 * @return int[] in the order of their ids
 */
function pg_tr_gallery_folders_below($tops, $rows, $bin_id, $granted, $closed)
{
    $children = array();

    foreach ($rows as $id => $row) {
        $children[(int) $row['folder_parent']][] = (int) $id;
    }

    $seen = array();
    $shown = array();
    $waiting = array();

    foreach ($tops as $top) {
        if (pg_tr_gallery_folder_open($rows, (int) $top, $bin_id, $granted, $closed)) {
            $waiting[] = (int) $top;
        }
    }

    while ($waiting) {
        $id = array_pop($waiting);

        if (isset($seen[$id]) || ($id === (int) $bin_id)) {
            continue;
        }

        $seen[$id] = true;

        if (pg_tr_gallery_folder_open($rows, $id, $bin_id, $granted, $closed)) {
            $shown[] = $id;
        }

        foreach ($children[$id] ?? array() as $child) {
            $waiting[] = $child;
        }
    }

    sort($shown);

    return $shown;
}

/**
 * The top folders of the galleries the given pages show.
 *
 * @param array $page_ids the translatable pages
 * @param array $rows     folder id => its row
 * @param int   $bin_id
 * @return int[]
 */
function pg_tr_gallery_tops($page_ids, $rows, $bin_id)
{
    $page_ids = array_values(array_unique(array_filter(array_map('intval', (array) $page_ids))));

    if (!$page_ids) {
        return array();
    }

    $settings = array();

    foreach (array_filter((array) db_items("SELECT id, system_region_config FROM shared_components
                                            WHERE system_region_config LIKE '%\"regionType\":\"photo_gallery\"%'")) as $row) {
        $config = json_decode((string) $row['system_region_config'], true);

        if (is_array($config) && (($config['regionType'] ?? '') === 'photo_gallery')) {
            $settings[(int) $row['id']] = pg_gal_folder_setting($config);
        }
    }

    // Where each widget stands: on a page, or in a component a page places.
    $placed = array();

    if ($settings) {
        foreach (array_filter((array) db_items("SELECT DISTINCT field, owner_id FROM translation_uses
                                                WHERE owner_type = 'page_ref' AND node_id = 'shared' AND field IN ('" . implode("','", array_keys($settings)) . "')")) as $row) {
            $placed[(int) $row['owner_id']][] = (int) $row['field'];
        }

        $index = pg_sw_widget_page_index();

        foreach (array_keys($settings) as $sid) {
            foreach ($index['by_sid'][$sid] ?? array() as $position) {
                $placed[(int) $index['pages'][$position]['page_id']][] = $sid;
            }
        }
    }

    $parent_of = function ($id) use ($rows) {
        return isset($rows[$id]) ? (int) $rows[$id]['folder_parent'] : null;
    };
    $tops = array();

    foreach (array_filter((array) db_items("SELECT page_id, page_folder, page_type FROM page
                                            WHERE page_id IN (" . implode(',', $page_ids) . ")
                                              AND (page_type = 'photo gallery'" . ($placed ? " OR page_id IN (" . implode(',', array_keys($placed)) . ")" : '') . ")")) as $page) {
        if ($page['page_type'] === 'photo gallery') {
            $tops[(int) $page['page_folder']] = true;
        }

        foreach ($placed[(int) $page['page_id']] ?? array() as $sid) {
            $tops[pg_gal_top_folder($settings[$sid], (int) $page['page_folder'], $parent_of, $bin_id)] = true;
        }
    }

    unset($tops[0]);

    return array_keys($tops);
}

/**
 * The folders the galleries of the given pages show to a visitor.
 *
 * @param array $page_ids the translatable pages
 * @return int[]|null null when the folders could not be read
 */
function pg_tr_gallery_folders($page_ids)
{
    pg_widget_load('photo_gallery');

    $tree = pg_folder_access_tree();

    if (!$tree['rows']) {
        return null;
    }

    $tops = pg_tr_gallery_tops($page_ids, $tree['rows'], $tree['bin']);

    if (!$tops) {
        return array();
    }

    $granted = array();

    foreach (array_filter((array) db_items("SELECT DISTINCT a.aclfolder_folder AS id FROM aclfolder a
                                            INNER JOIN user u ON u.user_id = a.aclfolder_user
                                            WHERE u.user_role = 3 AND a.aclfolder_rights > 0
                                              AND (a.expiration_date = '0000-00-00' OR a.expiration_date >= '" . date('Y-m-d') . "')")) as $row) {
        $granted[(int) $row['id']] = true;
    }

    return pg_tr_gallery_folders_below($tops, $tree['rows'], $tree['bin'], $granted, array_values(array_map('intval', pg_file_open_roots())));
}

/**
 * The condition of the photos with a description in the given folders, on
 * the files table: what a gallery shows (pg_gal_photo_sql()).
 *
 * @param int[] $folders not empty
 * @return string SQL
 */
function pg_tr_gallery_photos_where($folders)
{
    return "files.folder IN (" . implode(',', array_map('intval', $folders)) . ")
        AND files.type IN (" . pg_gal_image_types_sql() . ") AND files.design = 0 AND files.attachment = 0 AND files.description <> ''";
}

/**
 * Reads the albums' names and the photos' descriptions and replaces the uses
 * of both types, or only those of one album or photo (one no gallery shows
 * keeps none).
 *
 * @param string $only_type gallery_album or gallery_photo, '' for both
 * @param int    $only_id   the folder's or file's id, 0 for all of them
 * @return array('owners' => int, 'segments' => int)
 */
function pg_tr_extract_gallery($only_type = '', $only_id = 0)
{
    $summary = array('owners' => 0, 'segments' => 0);
    $only_id = (int) $only_id;
    $only = ($only_id > 0) ? array($only_id) : null;
    $folders = pg_tr_gallery_folders(array_column(pg_tr_translatable_pages(), 'page_id'));

    if ($folders === null) {
        return $summary;
    }

    $texts = array('gallery_album' => array(), 'gallery_photo' => array());

    if ($only_type !== 'gallery_photo') {
        foreach (array_chunk($only ? array_intersect($folders, $only) : $folders, 500) as $chunk) {
            foreach (array_filter((array) db_items("SELECT folder_id, folder_name FROM folder WHERE folder_id IN (" . implode(',', $chunk) . ")")) as $row) {
                $texts['gallery_album'][(int) $row['folder_id']] = (string) $row['folder_name'];
            }
        }
    }

    if (($only_type !== 'gallery_album') && $folders) {
        $where = pg_tr_gallery_photos_where($folders) . ($only ? " AND files.id = '" . $only_id . "'" : '');
        $after = 0;

        // By id and in batches, so a site of many thousand photos is never
        // read in one answer; the photos without a description stay out.
        do {
            $batch = array_filter((array) db_items("SELECT files.id, files.description FROM files
                                                    WHERE files.id > '" . $after . "' AND " . $where . "
                                                    ORDER BY files.id LIMIT " . PG_TR_GALLERY_BATCH));

            foreach ($batch as $row) {
                $after = (int) $row['id'];
                $texts['gallery_photo'][$after] = (string) $row['description'];
            }
        } while (count($batch) === PG_TR_GALLERY_BATCH);
    }

    foreach (array('gallery_album' => 'name', 'gallery_photo' => 'description') as $type => $field) {
        if (($only_type !== '') && ($only_type !== $type)) {
            continue;
        }

        $by_owner = array();

        foreach ($texts[$type] as $id => $text) {
            $position = 0;
            $by_owner[$id] = pg_tr_plain_segments($field, $text, $position);
        }

        $by_owner = array_filter($by_owner);
        $summary['owners'] += count($by_owner);
        $summary['segments'] += pg_tr_store_owner_type($type, $by_owner, 'content', array(), $only);
    }

    return $summary;
}

/**
 * Lets go of the uses of the albums and photos no gallery shows any more:
 * deleted, binned, moved, closed to visitors, or of a gallery taken off its
 * page.
 *
 * @param array $page_ids the translatable pages
 * @return int uses removed
 */
function pg_tr_gallery_prune($page_ids)
{
    if (!db_value("SELECT 1 FROM translation_uses WHERE owner_type IN ('gallery_album', 'gallery_photo') LIMIT 1")) {
        return 0;
    }

    $folders = pg_tr_gallery_folders($page_ids);

    if ($folders === null) {
        return 0;
    }

    $removed = 0;

    db("DELETE FROM translation_uses WHERE owner_type = 'gallery_album'"
        . ($folders ? ' AND owner_id NOT IN (' . implode(',', $folders) . ')' : ''));
    $removed += max(0, (int) mysqli_affected_rows(db::$con));

    db($folders
        ? "DELETE u FROM translation_uses u
           LEFT JOIN files ON files.id = u.owner_id AND " . pg_tr_gallery_photos_where($folders) . "
           WHERE u.owner_type = 'gallery_photo' AND files.id IS NULL"
        : "DELETE FROM translation_uses WHERE owner_type = 'gallery_photo'");
    $removed += max(0, (int) mysqli_affected_rows(db::$con));

    return $removed;
}
