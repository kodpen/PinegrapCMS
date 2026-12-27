<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the Photo Gallery system widget (kind
 * 'photo_gallery'): the classic "photo gallery" page drawn by the designer.
 * The folder chosen in the widget's settings is the gallery, or the page's
 * folder when none is chosen: each sub-folder the visitor may view is an
 * album, shown with its first photo and the number of photos in it, and the
 * images of the folder are its photos. An album opens on the same page with
 * ?folder_id=<album>, as on the classic page; a folder outside the gallery,
 * one in the Recycle Bin, or one the visitor may not view, is never opened.
 *
 * The main loop repeats the albums of the folder shown, then its photos.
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
 * The file types a gallery shows as photos, on the classic page and in the
 * widget: the public image types (WebP and AVIF included, so a photo turned
 * into WebP in the file manager stays in the gallery) and the TIFF types
 * the classic page always listed.
 *
 * @return array
 */
function pg_gal_image_types()
{
    return array('gif', 'jpg', 'jpeg', 'png', 'webp', 'avif', 'bmp', 'tif', 'tiff');
}

/**
 * pg_gal_image_types() as a quoted SQL list for `type IN (...)`.
 *
 * @return string
 */
function pg_gal_image_types_sql()
{
    return "'" . implode("', '", pg_gal_image_types()) . "'";
}

/**
 * The SQL condition on `files` for the photos of a folder: its images,
 * neither design files nor attachments. A file uploaded with a submitted
 * form or a comment (signatures too) is an attachment: it lands in the
 * field's upload folder, which may be a gallery or one of its albums, and
 * get_file.php opens it only to those who may see its record, so listed as
 * a photo it showed its name and a broken picture to everyone else.
 *
 * @param int $folder_id
 * @return string
 */
function pg_gal_photo_sql($folder_id)
{
    return "folder = '" . (int)$folder_id . "' AND type IN (" . pg_gal_image_types_sql() . ") AND design = '0' AND attachment = '0'";
}

/**
 * Whether a file row is a photo a gallery shows, by the rule of
 * pg_gal_photo_sql(): an image type, neither a design file nor an
 * attachment. Where used asks it before listing the gallery pages.
 *
 * @param mixed $file a files row with type, design and attachment
 * @return bool
 */
function pg_gal_file_is_photo($file)
{
    if (!is_array($file)) return false;
    $type = strtolower((string)($file['type'] ?? ''));
    return in_array($type, pg_gal_image_types(), true)
        && (int)($file['design'] ?? 0) === 0
        && (int)($file['attachment'] ?? 0) === 0;
}

/**
 * The number of photos in an album, in words: "1 Photo", and the plural for
 * every other number, an empty album's 0 included.
 *
 * @param int $count
 * @return string
 */
function pg_gal_count_label($count)
{
    $count = (int)$count;
    return lang(array('string' => '{var:1} Photo{suffix:1}', 'vars' => array($count), 'suffix' => array($count === 1 ? '' : 's')));
}

/**
 * The alt text of a gallery thumbnail: the file's description, or when it
 * has none a readable text made from the file name (the stem, with dashes,
 * underscores and runs of spaces turned into single spaces).
 *
 * @param string|null $description
 * @param string      $name
 * @return string
 */
function pg_gal_photo_alt($description, $name)
{
    $description = trim((string)$description);
    if ($description !== '') {
        return $description;
    }
    $stem = pg_file_name_stem((string)$name);
    $text = trim((string)preg_replace('/[\s_\-]+/u', ' ', $stem));
    return ($text !== '') ? $text : $stem;
}

/**
 * The folder a file lies in and every folder above it, the folders whose
 * photo gallery page shows the file (a gallery shows its own folder and
 * opens the albums below it). A loop in the parents ends the walk. A file
 * in the Recycle Bin or a folder in it is shown by no gallery (none opens
 * the bin), so the walk meeting the bin gives none.
 *
 * @param int      $folder_id
 * @param callable $parent_of folder id => parent folder id (0 at the top)
 * @param int      $bin_id    the Recycle Bin folder (0 for none)
 * @return int[]
 */
function pg_gal_folders_showing($folder_id, $parent_of, $bin_id = 0)
{
    $chain = array();
    $folder_id = (int)$folder_id;
    $bin_id = (int)$bin_id;
    while ($folder_id > 0 && !in_array($folder_id, $chain, true)) {
        if ($folder_id === $bin_id) return array();
        $chain[] = $folder_id;
        $folder_id = (int)$parent_of($folder_id);
    }
    return $chain;
}

/**
 * The folder a gallery widget's settings choose (cfg folder_id) as an id;
 * 0 when none is chosen, and the page's folder is the gallery.
 *
 * @param mixed $cfg the widget's system_region_config
 * @return int
 */
function pg_gal_folder_setting($cfg)
{
    $value = (is_array($cfg) && isset($cfg['folder_id'])) ? $cfg['folder_id'] : 0;
    if (is_int($value)) return max(0, $value);
    if (is_string($value) && preg_match('/^\d{1,18}$/', $value)) return (int)$value;
    return 0;
}

/**
 * The top folder of a gallery: the folder its settings choose, else the
 * page's folder. A chosen folder that is gone, or lies in the Recycle Bin,
 * gives 0 and the gallery shows nothing: the page's folder may be a wide
 * one (the site's root), and showing it in place of a lost choice would put
 * every image and album there on the page.
 *
 * @param int      $chosen      pg_gal_folder_setting()
 * @param int      $page_folder the folder of the page placing the widget
 * @param callable $parent_of   folder id => its parent id (0 at the top),
 *                              null when the folder does not exist
 * @param int      $bin_id      the Recycle Bin folder (0 for none)
 * @return int
 */
function pg_gal_top_folder($chosen, $page_folder, $parent_of, $bin_id = 0)
{
    $chosen = (int)$chosen;
    $bin_id = (int)$bin_id;
    if ($chosen <= 0) return max(0, (int)$page_folder);
    // Walk up to the top; a loop in the stored parents ends the walk.
    $seen = array();
    for ($at = $chosen; $at > 0 && !isset($seen[$at]); ) {
        if ($at === $bin_id) return 0;
        $seen[$at] = true;
        $parent = call_user_func($parent_of, $at);
        if ($parent === null) return 0;
        $at = (int)$parent;
    }
    return $chosen;
}

/**
 * The folder a gallery shows: the album asked for when it lies below the
 * gallery's top folder (and not in the Recycle Bin on the way), else the
 * top folder.
 *
 * @param int      $root_id   the gallery's top folder (pg_gal_top_folder())
 * @param mixed    $requested ?folder_id= ('' or null for none)
 * @param callable $parent_of folder id => its parent id (0 at the top)
 * @param int      $bin_id    the Recycle Bin folder (0 for none)
 * @return int
 */
function pg_gal_folder_shown($root_id, $requested, $parent_of, $bin_id = 0)
{
    $root_id = (int)$root_id;
    $bin_id = (int)$bin_id;
    if (!is_scalar($requested) || !preg_match('/^\d{1,18}$/', (string)$requested)) return $root_id;
    $id = (int)$requested;
    if ($id === $root_id || $id <= 0 || $id === $bin_id) return $root_id;
    // Walk up from the album; a loop in the stored parents ends the walk.
    // A folder in the Recycle Bin is never opened, even when the gallery's
    // top holds the bin (the site's root folder).
    $seen = array();
    for ($at = (int)call_user_func($parent_of, $id); $at > 0 && !isset($seen[$at]); $at = (int)call_user_func($parent_of, $at)) {
        if ($at === $bin_id) return $root_id;
        if ($at === $root_id) return $id;
        $seen[$at] = true;
    }
    return $root_id;
}

/**
 * Why the signed-in account may not open a membership album of the classic
 * gallery page (get_photo_gallery.php), from its own member id and
 * membership end date (USER_MEMBER_ID, USER_EXPIRATION_DATE): 'member_id'
 * when it has no member id, 'expired' when the membership ended before
 * $today, '' when it may open it. A blank or zero date is a lifetime
 * membership, as USER_MEMBER and get_file.php read it. Pure.
 *
 * @param mixed  $member_id
 * @param mixed  $expiration_date 'Y-m-d', '' or '0000-00-00'
 * @param string $today           'Y-m-d' in the site's time zone
 * @return string
 */
function pg_gal_membership_refusal($member_id, $expiration_date, $today)
{
    if (!is_scalar($member_id) || (string)$member_id === '') return 'member_id';
    $date = is_scalar($expiration_date) ? (string)$expiration_date : '';
    if ($date === '' || $date === '0000-00-00') return '';
    return ($date < (string)$today) ? 'expired' : '';
}

/**
 * The pages among $placements whose gallery shows a file of one of the
 * folders in $chain, each page once, in the order given.
 *
 * @param int[]    $chain      the file's folder and those above it, the
 *                             Recycle Bin left out (pg_gal_folders_showing())
 * @param array    $placements rows of page_id, page_name, page_folder,
 *                             folder_id (the widget's pg_gal_folder_setting())
 * @param callable $top_of     function ($folder_id, $page_folder): the
 *                             gallery's top folder (pg_gal_top_folder())
 * @return array   the rows of $placements kept
 */
function pg_gal_pages_showing($chain, $placements, $top_of)
{
    $in_chain = array();
    foreach ((array)$chain as $id) $in_chain[(int)$id] = true;
    $out = array();
    $seen = array();
    foreach ((array)$placements as $row) {
        $page_id = isset($row['page_id']) ? (int)$row['page_id'] : 0;
        if ($page_id <= 0 || isset($seen[$page_id])) continue;
        $top = (int)call_user_func($top_of, isset($row['folder_id']) ? (int)$row['folder_id'] : 0, isset($row['page_folder']) ? (int)$row['page_folder'] : 0);
        if ($top <= 0 || !isset($in_chain[$top])) continue;
        $seen[$page_id] = true;
        $out[] = $row;
    }
    return $out;
}

/**
 * The folders a gallery's settings may choose from, as the panel's picker
 * lists them: every folder but the Recycle Bin and the folders in it.
 *
 * @param array $rows    folder rows of id, name, parent_id, archived
 * @param int[] $bin_ids pg_recycle_bin_folder_ids()
 * @return array rows of id, name, parent_id (ints), archived (bool)
 */
function pg_gal_folder_choices($rows, $bin_ids)
{
    $bin = array();
    foreach ((array)$bin_ids as $id) $bin[(int)$id] = true;
    $out = array();
    foreach ((array)$rows as $row) {
        $id = isset($row['id']) ? (int)$row['id'] : 0;
        if ($id <= 0 || isset($bin[$id])) continue;
        $out[] = array(
            'id'        => $id,
            'name'      => (string)(isset($row['name']) ? $row['name'] : ''),
            'parent_id' => isset($row['parent_id']) ? (int)$row['parent_id'] : 0,
            'archived'  => !empty($row['archived']),
        );
    }
    return $out;
}

/**
 * The rows of a gallery: its albums (name, first photo, number of photos),
 * then its photos. Raw values; the renderer escapes them once.
 *
 * @param array  $albums   rows of id, name, photo (the first photo's file
 *                         name, '' for none), photos (count)
 * @param array  $photos   rows of id, name, description
 * @param string $page_url the gallery page's address
 * @param string $base     the site's path before a file name
 * @return array
 */
function pg_gal_rows($albums, $photos, $page_url, $base = '/')
{
    $out = array();
    $row = function ($album, $id, $name, $url, $image, $description, $count) {
        return array(
            // A picture's alt: an album's name, a photo's pg_gal_photo_alt().
            '__gallery_item_alt'         => $album ? (string)$name : pg_gal_photo_alt($description, (string)$name),
            '__gallery_item_id'          => (string)$id,
            '__gallery_item_name'        => (string)$name,
            '__gallery_item_url'         => (string)$url,
            '__gallery_item_image_url'   => (string)$image,
            '__gallery_item_description' => (string)$description,
            '__gallery_item_photo_count' => $album ? (string)(int)$count : '',
            '__gallery_item_count_label' => $album ? pg_gal_count_label($count) : '',
            '__gallery_item_is_album'    => $album ? '1' : '',
            '__gallery_item_is_photo'    => $album ? '' : '1',
        );
    };
    foreach (is_array($albums) ? $albums : array() as $a) {
        if ((string)($a['name'] ?? '') === '') continue;
        $photo = (string)($a['photo'] ?? '');
        $out[] = $row(true, (int)$a['id'], $a['name'], $page_url . '?folder_id=' . (int)$a['id'],
            $photo !== '' ? $base . encode_url_path($photo) : '', '', (int)($a['photos'] ?? 0));
    }
    foreach (is_array($photos) ? $photos : array() as $p) {
        if ((string)($p['name'] ?? '') === '') continue;
        $url = $base . encode_url_path((string)$p['name']);
        $out[] = $row(false, (int)$p['id'], $p['name'], $url, $url, (string)($p['description'] ?? ''), 0);
    }
    return $out;
}

/**
 * The widget's visibility flags.
 *
 * @param array $rows     pg_gal_rows()
 * @param bool  $in_album an album is open (the back link shows)
 * @return array
 */
function pg_gal_flags($rows, $in_album)
{
    $albums = 0;
    $photos = 0;
    foreach ((array)$rows as $r) {
        if (!empty($r['__gallery_item_is_album'])) $albums++; else $photos++;
    }
    $gal_flags = array(
        'has_gallery_items' => ($albums + $photos) > 0,
        'no_gallery_items'  => ($albums + $photos) === 0,
        'has_albums'        => $albums > 0,
        'has_photos'        => $photos > 0,
        'in_album'          => (bool)$in_album,
        // A classic layout's headings: at the gallery's top, a folder of
        // photos only, a folder with no photo.
        'not_in_album'      => !$in_album,
        'only_photos'       => $albums === 0 && $photos > 0,
        'no_photos'         => $photos === 0,
    );
    return $gal_flags;
}

/**
 * A row's own flags: its kind, and an album holding more than one photo.
 *
 * @param array $row a row of pg_gal_rows()
 * @return array
 */
function pg_gal_row_flags($row)
{
    $album = !empty($row['__gallery_item_is_album']);
    $gal_row_flags = array(
        'gallery_item_is_album'    => $album,
        'gallery_item_is_photo'    => !$album,
        'gallery_item_many_photos' => $album && (int)($row['__gallery_item_photo_count'] ?? 0) > 1,
    );
    return $gal_row_flags;
}

/**
 * One row drawn from the list's nodes: a node under a flag of
 * pg_gal_row_flags() the row does not hold goes, the row's values filled,
 * each escaped once.
 *
 * @param array $nodes the loop area's children
 * @param array $row   a row of pg_gal_rows()
 * @return string HTML
 */
function pg_gal_row_html($nodes, $row)
{
    $holder = array('type' => 'root', 'props' => array(), 'children' => array_values((array)$nodes));
    $gal_row_flags = pg_gal_row_flags($row);
    _eo_apply_visibility_bindings($holder, $gal_row_flags);
    $html = '';
    foreach ($holder['children'] as $child) $html .= _render_tree_node($child, 0, 0);
    $mark = empty($row['__gallery_item_is_photo']) ? '' : pg_gal_photo_alt_mark($row['__gallery_item_description'] ?? '');
    if ($mark !== '') $html = preg_replace('~<img(?=\s[^>]*\^\^__gallery_item_alt\^\^)~i', '<img' . $mark, $html);
    return pg_sw_sweep_tokens(_pg_sw_fill_tokens(trim($html), pg_sw_escape_token_values($row)));
}

/**
 * Rows of albums or photos with one field in the language of the page: an
 * album's name or a photo's description, never a photo's name, which is its
 * file's. The language's translations are read once for all of them.
 *
 * @param array  $rows
 * @param string $field name | description
 * @return array
 */
function pg_gal_rows_in_language($rows, $field)
{
    $rows = (array)$rows;
    if (!$rows || !pg_tr_active()) return $rows;
    pg_tr_load();
    pg_tr_map_load(pg_tr_language());
    foreach ($rows as $key => $row) {
        $rows[$key][$field] = pg_tr_data_text((string)($row[$field] ?? ''));
    }
    return $rows;
}

/**
 * The mark of a photo's picture whose alt is its file's name: the pass that
 * translates a page's texts leaves the tag as it is. '' for a described
 * photo and in the site's own language.
 *
 * @param string $description
 * @return string an attribute with a space before it
 */
function pg_gal_photo_alt_mark($description)
{
    return ((trim((string)$description) === '') && (pg_tr_language() !== '')) ? ' translate="no"' : '';
}

// A folder's parent id, null when the folder does not exist: the
// $parent_of pg_gal_top_folder() takes.
function _pg_gal_parent_or_null($folder_id)
{
    $parent = db_value("SELECT folder_parent FROM folder WHERE folder_id = '" . (int)$folder_id . "'");
    return ($parent === null) ? null : (int)$parent;
}

// The designed pages placing a Photo Gallery widget, on the page or inside a
// component placed there, the Recycle Bin left out: rows of page_id,
// page_name, page_folder and folder_id (the widget's setting), for Where
// used. Reads every designed page's tree, so it is asked on demand only.
function _pg_gal_widget_placements()
{
    if (!function_exists('pg_shared_component_usage') || !pg_schema_has('shared_components')) return array();
    $settings = array();
    $rows = db_items("SELECT id, system_region_config FROM shared_components WHERE system_region_config LIKE '%\"regionType\":\"photo_gallery\"%'");
    foreach ((is_array($rows) ? $rows : array()) as $row) {
        $cfg = json_decode((string)$row['system_region_config'], true);
        if (!is_array($cfg) || !isset($cfg['regionType']) || $cfg['regionType'] !== 'photo_gallery') continue;
        $settings[(int)$row['id']] = pg_gal_folder_setting($cfg);
    }
    if (!$settings) return array();
    $placed = array();
    foreach (pg_shared_component_usage(array_keys($settings)) as $sid => $pages) {
        foreach ((array)$pages as $page) {
            if (!empty($page['binned']) || (int)$page['page_id'] <= 0) continue;
            $placed[] = array('page_id' => (int)$page['page_id'], 'page_name' => (string)$page['page_name'], 'folder_id' => $settings[(int)$sid]);
        }
    }
    if (!$placed) return array();
    $folders = array();
    $ids = array();
    foreach ($placed as $p) $ids[$p['page_id']] = $p['page_id'];
    foreach ((array)db_items("SELECT page_id, page_folder FROM page WHERE page_id IN (" . implode(',', $ids) . ")") as $row) {
        $folders[(int)$row['page_id']] = (int)$row['page_folder'];
    }
    $out = array();
    foreach ($placed as $p) {
        if (!isset($folders[$p['page_id']])) continue;
        $p['page_folder'] = $folders[$p['page_id']];
        $out[] = $p;
    }
    return $out;
}

// The designed pages whose Photo Gallery widget shows a file of one of the
// folders in $chain (pg_gal_folders_showing(), the Recycle Bin left out):
// rows of page_id, page_name, page_folder.
function pg_gal_widget_pages_showing($chain)
{
    if (!$chain) return array();
    $bin_id = (int)pg_recycle_bin_folder_id();
    return pg_gal_pages_showing($chain, _pg_gal_widget_placements(), function ($folder_id, $page_folder) use ($bin_id) {
        return pg_gal_top_folder($folder_id, $page_folder, '_pg_gal_parent_or_null', $bin_id);
    });
}

// The albums and photos of $folder_id the visitor may see, as the classic
// page reads them. The Recycle Bin is never an album, not even for an
// editor when the gallery's top is the folder that holds it.
function _pg_gal_read($folder_id)
{
    $folder_id = (int)$folder_id;
    $bin_id = (int)pg_recycle_bin_folder_id();
    $albums = array();
    foreach ((array)db_items("SELECT folder_id AS id, folder_name AS name FROM folder WHERE folder_parent = '" . $folder_id . "' ORDER BY folder_order, folder_name") as $f) {
        if ($bin_id > 0 && (int)$f['id'] === $bin_id) continue;
        if (!pg_preview_as_view_access($f['id'])) continue;
        $f['photos'] = (int)db_value("SELECT COUNT(*) FROM files WHERE " . pg_gal_photo_sql($f['id']));
        $f['photo'] = $f['photos'] ? (string)db_value("SELECT name FROM files WHERE " . pg_gal_photo_sql($f['id']) . " ORDER BY name LIMIT 1") : '';
        $albums[] = $f;
    }
    $photos = (array)db_items("SELECT id, name, description FROM files WHERE " . pg_gal_photo_sql($folder_id) . " ORDER BY name");
    return array($albums, $photos);
}

// ============================================================================
// photo_gallery
// ============================================================================

// Render a 'photo_gallery' system widget.
//
// loop_area: one row per album of the folder shown, then one per photo.
// Row tokens (pg_gal_rows()): ^^__gallery_item_id^^,
// ^^__gallery_item_name^^, ^^__gallery_item_alt^^ (an album's name, a
// photo's description or readable file name), ^^__gallery_item_url^^ (the album on this page,
// or the photo), ^^__gallery_item_image_url^^ (the photo, an album's first
// photo, empty for an empty album), ^^__gallery_item_description^^,
// ^^__gallery_item_photo_count^^, ^^__gallery_item_count_label^^,
// ^^__gallery_item_is_album^^, ^^__gallery_item_is_photo^^ ('1' or empty,
// for conditions). Row flags: pg_gal_row_flags().
// Tokens: ^^__album_name^^ (the folder shown), ^^__back_url^^ (the album
// above, the link drops at the top).
// Flags: pg_gal_flags(). Messages: 'photo_gallery'.
// $cfg folder_id: the gallery's top folder (pg_gal_top_folder()); none
// chosen keeps the page's folder. A chosen folder the visitor may not view
// shows them nothing.
function _render_system_widget_photo_gallery($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';
    // The albums a visitor sees depend on the folders they may view.
    pg_page_cache_personal('access');

    $page_id = _pg_sa_page_id();
    $page_folder = ($page_id > 0) ? (int)db_value("SELECT page_folder FROM page WHERE page_id = '" . $page_id . "'") : 0;
    $page_url = ($page_id > 0) ? (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . encode_url_path((string)get_page_name($page_id)) : '';
    $parent_of = function ($id) {
        return (int)db_value("SELECT folder_parent FROM folder WHERE folder_id = '" . (int)$id . "'");
    };
    $bin_id = (int)pg_recycle_bin_folder_id();
    $chosen = pg_gal_folder_setting($cfg);
    $root_id = pg_gal_top_folder($chosen, $page_folder, '_pg_gal_parent_or_null', $bin_id);
    if ($chosen > 0 && $root_id > 0 && !pg_preview_as_view_access($root_id)) $root_id = 0;
    $folder_id = $root_id;
    if ($root_id > 0 && $mode !== 'background') {
        $folder_id = pg_gal_folder_shown($root_id, isset($_GET['folder_id']) ? $_GET['folder_id'] : null, $parent_of, $bin_id);
        if ($folder_id !== $root_id && !pg_preview_as_view_access($folder_id)) $folder_id = $root_id;
    }
    $rows = array();
    if ($folder_id > 0) {
        list($albums, $photos) = _pg_gal_read($folder_id);
        $rows = pg_gal_rows(pg_gal_rows_in_language($albums, 'name'), pg_gal_rows_in_language($photos, 'description'), $page_url, defined('OUTPUT_PATH') ? OUTPUT_PATH : '/');
    }
    // The Preview's cases "Empty" and "Long".
    $rows = pg_preview_as_rows($rows);
    $in_album = ($folder_id !== $root_id);
    $back_url = '';
    if ($in_album) {
        $parent = $parent_of($folder_id);
        $back_url = $page_url . ($parent !== $root_id ? '?folder_id=' . $parent : '');
    }

    $gal_flags = pg_gal_flags($rows, $in_album);
    // A row's own flags are decided per row, below.
    _eo_apply_visibility_bindings($tree, $gal_flags + array_fill_keys(array_keys(pg_gal_row_flags(array())), true));
    _pg_member_drop_empty_links($tree, array('__back_url' => $back_url));
    _pg_inject_messages_node($tree, 'photo_gallery');

    $split = _split_widget_tree($tree);
    $loop_rendered = '';
    if ($split['loop_children'] === null) {
        $static_html = trim(_render_tree_node($tree, 0, 0));
    } else {
        $static_html = trim(_render_tree_node($split['static_tree'], 0, 0));
        foreach ($rows as $i => $row) {
            $loop_rendered .= pg_sw_uniquify_row_ids(pg_gal_row_html($split['loop_children'], $row), $widget_id, $i + 1);
        }
    }
    $static_values = pg_sw_escape_token_values(array(
        '__album_name' => $folder_id > 0 ? (string)pg_tr_data_text((string)db_value("SELECT folder_name FROM folder WHERE folder_id = '" . $folder_id . "'")) : '',
        '__back_url'   => $back_url,
    ));
    $static_html = pg_sw_sweep_tokens(_pg_sw_fill_tokens($static_html, $static_values));
    return str_replace('<!--pg-loop-slot-->', $loop_rendered, $static_html);
}
