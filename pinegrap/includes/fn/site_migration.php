<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The visual designs the Migration screen (migration.php) carries from a
 * source site. The source's api.php answers get_designs with every visual
 * design built by the template-from-design export
 * (pg_design_template_build()): the trees with their ids turned into
 * template placeholders, the shared components and widgets they place, the
 * folders, forms and assets, plus the content of the design's managed CSS /
 * JS / JSON files. The target writes the files it does not have yet and
 * installs each design with pg_design_template_install(), which gives the
 * placeholders this site's ids. One serializer, both ways.
 *
 * The Recycle Bin, the Drafts folder and the Workspace folder, with every
 * folder below them, are never sent: not as classic folders and pages, not
 * inside a design.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The largest managed design file sent with a design, in bytes.
if (!defined('PG_MIGRATION_DESIGN_FILE_MAX')) define('PG_MIGRATION_DESIGN_FILE_MAX', 2097152);

// ========================= PURE HELPERS ==========================================================

/**
 * The folders in the subtrees of $roots: each root and every folder below
 * it. $rows: list of array('folder_id', 'folder_parent'). A root id of 0 or
 * less is ignored. Returns array(folder id => true), in id order.
 */
function pg_migration_folder_subtrees($rows, $roots)
{
    $children = array();
    foreach ((array)$rows as $r) {
        if (!is_array($r) || !isset($r['folder_id'])) continue;
        $children[(int)(isset($r['folder_parent']) ? $r['folder_parent'] : 0)][] = (int)$r['folder_id'];
    }
    $out = array();
    $stack = array();
    foreach ((array)$roots as $root) {
        $root = (int)$root;
        if ($root > 0 && !isset($out[$root])) {
            $out[$root] = true;
            $stack[] = $root;
        }
    }
    while ($stack) {
        $f = array_pop($stack);
        if (empty($children[$f])) continue;
        foreach ($children[$f] as $c) {
            if (isset($out[$c])) continue;
            $out[$c] = true;
            $stack[] = $c;
        }
    }
    ksort($out);
    return $out;
}

/**
 * The names of the managed files (entries with `_file` set, the shape
 * designer_file/create writes) in a design's CSS and JS asset lists, each
 * once. Only plain file names of a css, js or json file.
 */
function pg_migration_design_file_names($css_json, $js_json)
{
    $names = array();
    foreach (array($css_json, $js_json) as $json) {
        $list = json_decode((string)$json, true);
        if (!is_array($list)) continue;
        foreach ($list as $entry) {
            if (!is_array($entry) || empty($entry['_file']) || !isset($entry['name']) || !is_string($entry['name'])) continue;
            $name = $entry['name'];
            if (!pg_migration_design_file_name_valid($name)) continue;
            $names[$name] = $name;
        }
    }
    return array_values($names);
}

// A name a managed design file may have: no folder, no leading dot, a css,
// js or json extension.
function pg_migration_design_file_name_valid($name)
{
    if (!is_string($name) || $name === '' || strlen($name) > 255) return false;
    if (strpbrk($name, "/\\\0") !== false || $name[0] === '.') return false;
    return (bool)preg_match('/\.(css|js|json)$/i', $name);
}

/**
 * One design of a get_designs answer, checked before anything is written:
 * array('name', 'template' => template array, 'files' => list) or null when
 * the entry is not a design. Files that are not a managed design file are
 * left out.
 */
function pg_migration_design_entry($entry)
{
    if (!is_array($entry) || !isset($entry['template']) || !is_array($entry['template'])) return null;
    $tpl = $entry['template'];
    if (empty($tpl['pages']) || !is_array($tpl['pages'])) return null;
    foreach ($tpl['pages'] as $p) {
        if (!is_array($p) || !isset($p['key']) || !is_string($p['key']) || !isset($p['tree']) || !is_array($p['tree'])) return null;
    }
    foreach (array('widgets', 'shared', 'folders', 'contact_groups') as $k) {
        if (isset($tpl[$k]) && !is_array($tpl[$k])) return null;
    }
    // A carried design never asks for a layout the editor makes.
    foreach ((isset($tpl['widgets']) ? $tpl['widgets'] : array()) as $w) {
        if (!is_array($w) || !isset($w['tree']) || !is_array($w['tree'])) return null;
    }
    $name = isset($entry['name']) && is_scalar($entry['name']) ? trim((string)$entry['name']) : '';
    if ($name === '') $name = isset($tpl['name']) && is_scalar($tpl['name']) ? trim((string)$tpl['name']) : '';
    $files = array();
    foreach ((isset($entry['files']) && is_array($entry['files'])) ? $entry['files'] : array() as $f) {
        if (!is_array($f) || !isset($f['name'], $f['content']) || !is_string($f['content'])) continue;
        if (!pg_migration_design_file_name_valid($f['name'])) continue;
        // Written under this name into the files directory: a name the
        // upload rule refuses ("shell.php.js") is never written.
        if (function_exists('pg_upload_name_blocked') && pg_upload_name_blocked($f['name'])) continue;
        if (strlen($f['content']) > PG_MIGRATION_DESIGN_FILE_MAX) continue;
        $files[$f['name']] = array('name' => $f['name'], 'content' => $f['content']);
    }
    $tpl['name'] = $name;
    if (isset($tpl['assets']) && is_array($tpl['assets'])) {
        foreach (array('css', 'js') as $k) {
            if (isset($tpl['assets'][$k])) $tpl['assets'][$k] = pg_migration_design_asset_list($tpl['assets'][$k]);
        }
    }
    return array('name' => $name, 'template' => $tpl, 'files' => array_values($files));
}

/**
 * A received template's CSS or JS asset list (a JSON list) without the
 * entries the install would write to a wrong place. Installing a design
 * writes every 'css', 'js' and 'json' entry whose name ends in one of those
 * extensions into the files directory under that name
 * (pg_designer_sync_asset_files()), so such a name has to be a managed
 * design file name (no folder, no leading dot) and one the upload rule
 * allows ("x.php.js" is refused). Inline entries without a file name and
 * external ones are kept. A value that is not a JSON list becomes ''.
 *
 * @param mixed $json
 * @return string
 */
function pg_migration_design_asset_list($json)
{
    if (!is_string($json) || $json === '') return '';
    $list = json_decode($json, true);
    if (!is_array($list)) return '';
    $kept = array();
    foreach ($list as $asset) {
        if (is_array($asset) && isset($asset['type'], $asset['name'])
            && in_array($asset['type'], array('css', 'js', 'json'), true)
            && preg_match('/\.(css|js|json)$/i', (string)$asset['name'])
            && (!pg_migration_design_file_name_valid($asset['name'])
                || (function_exists('pg_upload_name_blocked') && pg_upload_name_blocked($asset['name'])))) {
            continue;
        }
        $kept[] = $asset;
    }
    if (count($kept) === count($list)) return $json;
    return json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * A received CSS or JS asset list with each inline file asset (type css, js
 * or json, a file name, content) under a name this site does not use yet.
 * Installing the design writes every such asset into the files directory
 * under its name (pg_designer_sync_asset_files()), which would overwrite a
 * file of this site with the same name. A taken name becomes "<base>-<n>"
 * with its extension; the page prints an inline asset from the list, so the
 * name is only the file's. Two assets of the list never share a name
 * either. A managed JSON file (`_file`, type json) keeps its content in
 * the list and is written by the install the same way, so it is renamed
 * too; a managed CSS or JS file names its address and is written by the
 * Migration (pg_migration_write_design_files()). $is_taken(name) says
 * whether this site uses a name. The list is returned as it came when no
 * name changes.
 *
 * @param mixed    $json
 * @param callable $is_taken
 * @return mixed
 */
function pg_migration_design_asset_free_names($json, $is_taken)
{
    if (!is_string($json) || $json === '') return $json;
    $list = json_decode($json, true);
    if (!is_array($list)) return $json;
    $used = array();
    $changed = false;
    foreach ($list as $i => $asset) {
        if (!is_array($asset) || !isset($asset['type'], $asset['name'], $asset['content'])
            || !in_array($asset['type'], array('css', 'js', 'json'), true)
            || (!empty($asset['_file']) && $asset['type'] !== 'json')
            || !pg_migration_design_file_name_valid($asset['name'])) {
            continue;
        }
        $name = (string)$asset['name'];
        $dot = strrpos($name, '.');
        $base = substr($name, 0, $dot);
        $ext = substr($name, $dot);
        $candidate = $name;
        for ($n = 2; isset($used[strtolower($candidate)]) || call_user_func($is_taken, $candidate); $n++) {
            $candidate = $base . '-' . $n . $ext;
            if ($n > 999) {
                $candidate = $base . '-' . substr(md5(uniqid('', true)), 0, 8) . $ext;
                break;
            }
        }
        $used[strtolower($candidate)] = true;
        if ($candidate !== $name) {
            $list[$i]['name'] = $candidate;
            $changed = true;
        }
    }
    return $changed ? json_encode($list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $json;
}

/**
 * The managed JSON files of a design's CSS and JS asset lists (`_file`,
 * type json, a file name, content): the install writes them into the files
 * directory from the list (pg_designer_sync_asset_files()), not the
 * Migration. Each name once, in list order.
 *
 * @param mixed $css_json
 * @param mixed $js_json
 * @return array
 */
function pg_migration_design_managed_json_names($css_json, $js_json)
{
    $names = array();
    foreach (array($css_json, $js_json) as $json) {
        $list = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($list)) continue;
        foreach ($list as $asset) {
            if (!is_array($asset) || empty($asset['_file']) || !isset($asset['type'], $asset['name'], $asset['content'])
                || $asset['type'] !== 'json' || !pg_migration_design_file_name_valid($asset['name'])) {
                continue;
            }
            $names[strtolower($asset['name'])] = (string)$asset['name'];
        }
    }
    return array_values($names);
}

/**
 * A source page's page type properties as the classic copy writes them on
 * this site: only the columns this site's table has ($columns; never 'id'),
 * scalar values only, 'page_id' the copied page ($new_page_id). An id names
 * a row of the source: a page id ('…page_id') becomes the copied page's id
 * ($page_ids, source id => new id) or 0 when that page did not come, any
 * other id ('…_id': a contact group, a form field, a product group) 0.
 *
 * @param mixed $props
 * @param array $columns
 * @param int   $new_page_id
 * @param array $page_ids
 * @return array
 */
function pg_migration_page_type_properties($props, $columns, $new_page_id, $page_ids)
{
    $out = array();
    $columns = array_flip(array_map('strval', (array)$columns));
    foreach (is_array($props) ? $props : array() as $key => $value) {
        $key = (string)$key;
        if ($key === 'id' || $key === 'page_id' || !isset($columns[$key])) continue;
        if ($value !== null && !is_scalar($value)) continue;
        if (substr($key, -7) === 'page_id') {
            $value = isset($page_ids[(string)$value]) ? (int)$page_ids[(string)$value] : 0;
        } elseif (substr($key, -3) === '_id') {
            $value = 0;
        }
        $out[$key] = $value;
    }
    return array('page_id' => (int)$new_page_id) + $out;
}

/**
 * Whether the classic copy leaves a page of the source out: a page of a
 * visual design (the source marks it with 'visual_design'). Its classic
 * columns hold no content, so it travels only with its design.
 */
function pg_migration_page_carried_by_design($page)
{
    return is_array($page) && !empty($page['visual_design']);
}

/**
 * Whether the classic copy leaves a style of the source out: a visual
 * design (style_layout 'visual_designer'), which travels only as a design.
 */
function pg_migration_style_carried_by_design($style)
{
    return is_array($style) && isset($style['layout']) && $style['layout'] === 'visual_designer';
}

/**
 * The source folders the classic copy leaves out when the designs are
 * carried: a folder whose subtree holds design pages and no classic page
 * (the design install creates its own folders), and every folder below
 * one left out. $folders and $pages are the source's rows, before the
 * design pages are filtered. Returns array(source folder id => true).
 */
function pg_migration_design_only_folder_ids($folders, $pages)
{
    $parent = array();
    foreach ((array)$folders as $folder) {
        if (is_array($folder) && isset($folder['id'])) {
            $parent[(string)$folder['id']] = isset($folder['parent_folder_id']) ? (string)$folder['parent_folder_id'] : '0';
        }
    }

    // Count design and classic pages in each folder's subtree.
    $design = array();
    $classic = array();
    foreach ((array)$pages as $page) {
        if (!is_array($page) || !isset($page['folder_id'])) continue;
        $is_design = pg_migration_page_carried_by_design($page);
        $id = (string)$page['folder_id'];
        $seen = array();
        while (isset($parent[$id]) && !isset($seen[$id])) {
            $seen[$id] = true;
            if ($is_design) {
                $design[$id] = true;
            } else {
                $classic[$id] = true;
            }
            $id = $parent[$id];
        }
    }

    $skip = array();
    foreach ($parent as $id => $unused) {
        $cur = (string)$id;
        $seen = array();
        while (isset($parent[$cur]) && !isset($seen[$cur])) {
            $seen[$cur] = true;
            if (isset($design[$cur]) && !isset($classic[$cur])) {
                $skip[$id] = true;
                break;
            }
            $cur = $parent[$cur];
        }
    }

    return $skip;
}

// ========================= SOURCE SITE ===========================================================

/**
 * The folders a migration never sends: the Recycle Bin, the Drafts folder
 * and the Workspace folder, each with every folder below it. Read once per
 * request. Returns array(folder id => true).
 */
function pg_migration_skipped_folder_ids()
{
    static $ids = null;
    if ($ids !== null) return $ids;
    $roots = array();
    if (function_exists('pg_recycle_bin_folder_id')) $roots[] = (int)pg_recycle_bin_folder_id();
    if (function_exists('pg_page_draft_folder_id')) $roots[] = (int)pg_page_draft_folder_id();
    if (function_exists('pg_workspace_folder_id')) $roots[] = (int)pg_workspace_folder_id();
    $rows = db_items("SELECT folder_id, folder_parent FROM folder");
    $ids = pg_migration_folder_subtrees(is_array($rows) ? $rows : array(), $roots);
    return $ids;
}

// The SQL condition that leaves the skipped folders out, after $keyword
// (WHERE or AND); '' when there are none.
function pg_migration_skipped_folders_sql($column, $keyword = 'AND')
{
    $ids = array_keys(pg_migration_skipped_folder_ids());
    if (!$ids) return '';
    return $keyword . " $column NOT IN (" . implode(',', array_map('intval', $ids)) . ")";
}

/**
 * The managed files of a design the source sends with it: a design file of
 * the file manager (files.design = 1, not a theme file), none a download must
 * keep back (pg_file_withheld()), up to PG_MIGRATION_DESIGN_FILE_MAX bytes.
 * Returns a list of array('name', 'content').
 */
function pg_migration_design_files($css_json, $js_json)
{
    $out = array();
    if (!defined('FILE_DIRECTORY_PATH')) return $out;
    foreach (pg_migration_design_file_names($css_json, $js_json) as $name) {
        if (function_exists('pg_file_withheld') && pg_file_withheld($name)) continue;
        $row = db_item("SELECT design, theme FROM files WHERE name = '" . e($name) . "' LIMIT 1");
        if (!is_array($row) || (int)$row['design'] !== 1 || (int)$row['theme'] === 1) continue;
        $path = FILE_DIRECTORY_PATH . '/' . $name;
        if (!is_file($path) || (int)@filesize($path) > PG_MIGRATION_DESIGN_FILE_MAX) continue;
        $content = @file_get_contents($path);
        if ($content === false) continue;
        $out[] = array('name' => $name, 'content' => $content);
    }
    return $out;
}

/**
 * The get_designs answer: every visual design of this site as a template
 * (pg_design_template_build(), the template-from-design export) with its
 * managed files. A design that cannot be built is listed with its error, so
 * the target can say which one stayed behind.
 */
function pg_migration_export_designs()
{
    $designs = array();
    $styles = db_items("SELECT style_id, style_name, style_custom_css, style_custom_js FROM style
                        WHERE style_layout = 'visual_designer' ORDER BY style_id ASC");
    $opts = array('skip_folders' => pg_migration_skipped_folder_ids(), 'explicit_trees' => true);
    foreach ((is_array($styles) ? $styles : array()) as $s) {
        $built = pg_design_template_build((int)$s['style_id'], array('name' => (string)$s['style_name']), $opts);
        if (empty($built['ok'])) {
            $designs[] = array('name' => (string)$s['style_name'], 'error' => isset($built['error']) ? (string)$built['error'] : '');
            continue;
        }
        $designs[] = array(
            'name'     => (string)$s['style_name'],
            'template' => $built['template'],
            'files'    => pg_migration_design_files((string)$s['style_custom_css'], (string)$s['style_custom_js']),
            'dropped'  => (int)$built['dropped'],
        );
    }
    return $designs;
}

// ========================= TARGET SITE ===========================================================

/**
 * Write the managed files a carried design brings that this site does not
 * have: the file on disk and its files row (a design file in the top
 * folder), as designer_file/create writes them. A name this site already
 * uses (a file, a page, a folder) keeps what this site has. A file that
 * could not be written (a full disk, a folder without write permission)
 * leaves neither a file nor a row, so its name stays free for a later run.
 *
 * Returns array('written' => names, 'kept' => names taken on this site,
 * 'unwritten' => names the write failed for).
 */
function pg_migration_write_design_files($files, $user_id)
{
    $out = array('written' => array(), 'kept' => array(), 'unwritten' => array());
    if (!defined('FILE_DIRECTORY_PATH')) return $out;
    $root = 0;
    foreach ((array)$files as $f) {
        $name = $f['name'];
        // A file on disk without a row (left by an upload that failed half
        // way) is this site's too: it is never overwritten.
        $taken = (prepare_file_name($name) !== $name)
            || (function_exists('pg_file_withheld') && pg_file_withheld($name))
            || (get_unique_name(array('name' => $name, 'type' => 'file')) !== $name)
            || file_exists(FILE_DIRECTORY_PATH . '/' . $name);
        if ($taken) {
            $out['kept'][] = $name;
            continue;
        }
        if ($root <= 0) $root = pg_migration_design_files_folder();
        if (!pg_file_write_whole(FILE_DIRECTORY_PATH . '/' . $name, $f['content'])) {
            $out['unwritten'][] = $name;
            continue;
        }
        $ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
        db("INSERT INTO files (name, folder, description, type, size, design, user, timestamp)
            VALUES (
                '" . e($name) . "',
                '" . (int)$root . "',
                '',
                '" . e($ext) . "',
                '" . (int)strlen($f['content']) . "',
                '1',
                '" . (int)$user_id . "',
                UNIX_TIMESTAMP())");
        $out['written'][] = $name;
    }
    return $out;
}

// The folder carried design files go into: the top folder.
function pg_migration_design_files_folder()
{
    return (int)db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");
}

/**
 * Record the managed JSON files the install of a carried design wrote
 * (pg_designer_sync_asset_files() adds a plain row outside any folder) as
 * the design files they are, in the top folder, as
 * pg_migration_write_design_files() writes the others. Returns the names
 * whose row it found.
 */
function pg_migration_mark_design_files($names)
{
    $out = array();
    $root = 0;
    foreach ((array)$names as $name) {
        if ($root <= 0) $root = pg_migration_design_files_folder();
        $done = db_q("UPDATE files SET folder = ?, design = '1' WHERE name = ? LIMIT 1", array((string)$root, (string)$name));
        if ($done !== false && (int)db_value("SELECT COUNT(*) FROM files WHERE name = '" . e($name) . "'") > 0) $out[] = (string)$name;
    }
    return $out;
}

/**
 * A received design template with the source site's page and folder numbers
 * that are not template placeholders turned into this site's numbers. The
 * export (pg_design_template_build()) gives the design's own pages and
 * folders as {{tab:}} / {{folder:}} placeholders; a page or folder outside
 * the design keeps its number on the source, which names another row, or
 * none, here. Every numeric value in such a place counts as a source number,
 * whatever version the source runs.
 *
 * $page_map / $folder_map: source id => this site's id, the rows the classic
 * copy wrote in the same run. A number the map holds becomes this site's; any
 * other (a page not carried, in the Recycle Bin, a draft) becomes 0, so a
 * link falls back to its typed address and never opens a wrong page.
 * Read like the export writes them: props._bindParams.*.page_id,
 * props._cf.ref and props keys holding 'folder_id' in the trees of pages,
 * widgets and shared components; widget settings named like 'page_id',
 * 'form_id', 'folder_id'; a form's e-mail and next pages; the comments
 * e-mail page.
 *
 * A record the classic copy does not carry has no map: a contact group the
 * export left as a number (one it could not name), a product group, a
 * calendar, a form's fee product. Its number names another record here, or
 * none (a form would add a person to the wrong list), so it is always
 * dropped and the setting reads as not set; a number in a list is taken
 * out of it. Read in widget settings, a widget placement's narrowing
 * (props.placement) and a form's settings.
 *
 * A dropped number never widens what is shown: a product group of 0 and an
 * empty calendar list mean "every product" / "every calendar" on a site's
 * own widget, so a widget or placement left so by a drop gets
 * 'not_set' => array(<setting>) and draws nothing until the setting is
 * chosen again (pg_sw_not_set_holds()). A breadcrumb root
 * (catalog_listing_root_group_id, 0 = the whole catalog) is taken out
 * instead, so the root comes from the catalog page's own group.
 *
 * Returns array('template' => template, 'links_dropped' => the
 * _bindParams page numbers dropped, 'groups_dropped' => the contact group
 * numbers dropped, 'records_dropped' => the other unmapped numbers dropped,
 * 'places' => array('links' | 'groups' | 'records' => places), one place a
 * page (array('kind' => 'page', 'page' => name)), widget
 * (array('kind' => 'widget', 'type' => regionType, 'page' => name or ''))
 * or shared component (array('kind' => 'shared', 'name' => name)) that
 * held such a number).
 */
function pg_migration_design_source_ids($tpl, $page_map, $folder_map)
{
    $maps = array(
        'page'   => is_array($page_map) ? $page_map : array(),
        'folder' => is_array($folder_map) ? $folder_map : array(),
    );
    $links = 0;
    $drop = array('groups' => 0, 'records' => 0);
    $places = array('links' => array(), 'groups' => array(), 'records' => array());
    if (!is_array($tpl)) return array('template' => $tpl, 'links_dropped' => 0, 'groups_dropped' => 0, 'records_dropped' => 0, 'places' => $places);
    // A page's name by its key, for the place of a widget.
    $page_names = array();
    foreach ((isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $p) {
        if (is_array($p) && isset($p['key']) && is_scalar($p['key'])) {
            $page_names[(string)$p['key']] = isset($p['name']) && is_scalar($p['name']) ? (string)$p['name'] : (string)$p['key'];
        }
    }
    foreach (array('pages', 'widgets', 'shared') as $part) {
        if (empty($tpl[$part]) || !is_array($tpl[$part])) continue;
        foreach ($tpl[$part] as $k => $item) {
            if (!is_array($item)) continue;
            $before = array('links' => $links, 'groups' => $drop['groups'], 'records' => $drop['records']);
            if (isset($item['tree']) && is_array($item['tree'])) {
                $item['tree'] = _pg_migration_map_tree($item['tree'], $maps, $links, $drop);
            }
            if ($part === 'widgets' && isset($item['config']) && is_array($item['config'])) {
                $item['config'] = _pg_migration_map_widget_config($item['config'], $maps, $drop);
            }
            if ($part === 'pages' && isset($item['form']) && is_array($item['form'])) {
                foreach (array('notify_page_id', 'confirm_page_id', 'confirmation_page_id', 'return_page_id') as $f) {
                    if (isset($item['form'][$f])) $item['form'][$f] = _pg_migration_map_id($item['form'][$f], $maps['page']);
                }
                if (isset($item['form']['contact_group_id'])) {
                    $item['form']['contact_group_id'] = _pg_migration_map_id($item['form']['contact_group_id'], array(), $drop['groups']);
                }
                if (isset($item['form']['payment']['product_id'])) {
                    $item['form']['payment']['product_id'] = _pg_migration_map_id($item['form']['payment']['product_id'], array(), $drop['records']);
                }
            }
            if ($part === 'pages' && isset($item['comments']['email_page'])) {
                $item['comments']['email_page'] = _pg_migration_map_id($item['comments']['email_page'], $maps['page']);
            }
            $tpl[$part][$k] = $item;

            $now = array('links' => $links, 'groups' => $drop['groups'], 'records' => $drop['records']);
            if ($now === $before) continue;
            if ($part === 'pages') {
                $place = array('kind' => 'page', 'page' => isset($item['name']) && is_scalar($item['name']) ? (string)$item['name'] : (string)$k);
            } elseif ($part === 'widgets') {
                $on = isset($item['page']) && is_scalar($item['page']) ? (string)$item['page'] : '';
                $place = array(
                    'kind' => 'widget',
                    'type' => isset($item['config']['regionType']) && is_string($item['config']['regionType']) ? $item['config']['regionType'] : '',
                    'page' => ($on !== '' && isset($page_names[$on])) ? $page_names[$on] : $on,
                );
            } else {
                $place = array('kind' => 'shared', 'name' => isset($item['name']) && is_scalar($item['name']) ? (string)$item['name'] : (string)$k);
            }
            foreach ($now as $what => $n) {
                if ($n > $before[$what]) $places[$what][] = $place;
            }
        }
    }
    return array('template' => $tpl, 'links_dropped' => $links, 'groups_dropped' => $drop['groups'], 'records_dropped' => $drop['records'], 'places' => $places);
}

// The settings that show every record when empty or 0 (a site's own
// "every calendar" / "every product"): a drop that leaves one so marks it
// not set, so it shows nothing instead (pg_sw_not_set_holds()).
function _pg_migration_widening_keys()
{
    return array('product_group_id', 'calendar_ids');
}

// A widget's settings or a placement's values mapped, with the settings a
// drop left empty marked not set. A breadcrumb root dropped to 0 (the whole
// catalog) is taken out, so the catalog page's own group is the root.
function _pg_migration_map_widget_config($cfg, $maps, &$drop)
{
    $mapped = _pg_migration_map_config($cfg, $maps, $drop);
    if (isset($cfg['catalog_listing_root_group_id']) && _pg_dtc_id_value($cfg['catalog_listing_root_group_id']) > 0
        && isset($mapped['catalog_listing_root_group_id']) && $mapped['catalog_listing_root_group_id'] === 0) {
        unset($mapped['catalog_listing_root_group_id']);
    }
    $unset = array();
    foreach (_pg_migration_widening_keys() as $key) {
        if (!isset($cfg[$key]) || !array_key_exists($key, $mapped)) continue;
        $had = is_array($cfg[$key]) ? count($cfg[$key]) > 0 : _pg_dtc_id_value($cfg[$key]) > 0;
        $has = is_array($mapped[$key]) ? count($mapped[$key]) > 0 : !empty($mapped[$key]);
        if ($had && !$has) $unset[] = $key;
    }
    if ($unset) {
        $kept = (isset($cfg['not_set']) && is_array($cfg['not_set'])) ? $cfg['not_set'] : array();
        $mapped['not_set'] = array_values(array_unique(array_merge($kept, $unset)));
    }
    return $mapped;
}

// A source number through $map: this site's number, 0 when the map does
// not hold it; a placeholder, 0 or any other value is returned as it is.
// $dropped counts the numbers turned into 0.
function _pg_migration_map_id($value, $map, &$dropped = 0)
{
    $id = _pg_dtc_id_value($value);
    if ($id <= 0) return $value;
    if (isset($map[$id])) return (int)$map[$id];
    $dropped++;
    return 0;
}

// A tree node and its children with their props mapped.
function _pg_migration_map_tree($node, $maps, &$links, &$drop, $depth = 0)
{
    if (!is_array($node) || $depth > 80) return $node;
    if (isset($node['props']) && is_array($node['props'])) {
        $node['props'] = _pg_migration_map_props($node['props'], $maps, $links, $drop);
    }
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $i => $child) {
            $node['children'][$i] = _pg_migration_map_tree($child, $maps, $links, $drop, $depth + 1);
        }
    }
    return $node;
}

// The props of a node, the same places _pg_dtc_tokenize_props() writes; a
// widget placement's narrowing is read like widget settings.
function _pg_migration_map_props($props, $maps, &$links, &$drop, $depth = 0)
{
    if (!is_array($props) || $depth > 20) return $props;
    foreach ($props as $k => $v) {
        if ($k === '_bindings') continue;
        if ($k === 'placement' && is_array($v)) {
            $props[$k] = _pg_migration_map_widget_config($v, $maps, $drop);
            continue;
        }
        if ($k === '_bindParams') {
            if (!is_array($v)) continue;
            foreach ($v as $prop => $spec) {
                if (is_array($spec) && isset($spec['page_id'])) {
                    $v[$prop]['page_id'] = _pg_migration_map_id($spec['page_id'], $maps['page'], $links);
                }
            }
            $props[$k] = $v;
            continue;
        }
        if ($k === '_cf' && is_array($v) && isset($v['ref'])) {
            $v['ref'] = _pg_migration_map_id($v['ref'], $maps['page']);
        }
        if (is_array($v)) {
            $props[$k] = _pg_migration_map_props($v, $maps, $links, $drop, $depth + 1);
        } elseif (is_string($k) && strpos($k, 'folder_id') !== false) {
            $props[$k] = _pg_migration_map_id($v, $maps['folder']);
        }
    }
    return $props;
}

// A widget's settings, the names pg_dtc_tokenize_config() writes; a list
// under such a name is read item by item. 'filter_form_id' (My Account's
// one form) is a page too. A contact group, product group or calendar has
// no map: its number is dropped, and taken out of a list.
function _pg_migration_map_config($cfg, $maps, &$drop, $parent_key = '', $depth = 0)
{
    if (!is_array($cfg) || $depth > 20) return $cfg;
    $list = isset($cfg[0]);
    foreach ($cfg as $k => $v) {
        $name = is_int($k) ? (string)$parent_key : (string)$k;
        if (is_array($v)) {
            $cfg[$k] = _pg_migration_map_config($v, $maps, $drop, $name, $depth + 1);
        } elseif (strpos($name, 'page_id') !== false || $name === 'form_id' || $name === 'filter_form_id') {
            $cfg[$k] = _pg_migration_map_id($v, $maps['page']);
        } elseif (strpos($name, 'folder_id') !== false) {
            $cfg[$k] = _pg_migration_map_id($v, $maps['folder']);
        } elseif (strpos($name, 'contact_group_id') !== false) {
            $cfg[$k] = _pg_migration_map_id($v, array(), $drop['groups']);
        } elseif (strpos($name, 'product_group_id') !== false || $name === 'catalog_listing_root_group_id'
            || strpos($name, 'calendar_id') !== false) {
            $was = $drop['records'];
            $cfg[$k] = _pg_migration_map_id($v, array(), $drop['records']);
            if ($was !== $drop['records'] && is_int($k)) unset($cfg[$k]);
        }
    }
    return $list ? array_values($cfg) : $cfg;
}

/**
 * The Migration screen's notice line for one installed design: its name,
 * the pages written, the files whose name is taken, the files that could not
 * be written and each count of dropped source numbers
 * (pg_migration_design_source_ids()), one in the singular, more in the
 * plural; a count of 0 adds no sentence. $result is a successful
 * pg_migration_import_design() answer. Returns plain text.
 */
function pg_migration_design_notice($name, $result)
{
    $count = function ($key) use ($result) {
        return isset($result[$key]) ? (int)$result[$key] : 0;
    };
    $s = function ($n) {
        return $n === 1 ? '' : 's';
    };
    $pages = $count('pages');
    $line = lang(array('string' => 'The design "{var:1}" was migrated as "{var:2}" with {var:3} page{suffix:1}.', 'vars' => array((string)$name, (string)$result['style_name'], pg_format_number($pages, 0)), 'suffix' => $s($pages)));
    if (!empty($result['files']['kept'])) {
        $line .= ' ' . lang(array('string' => 'These design files were not copied because this site already uses their names: {var:1}.', 'vars' => implode(', ', $result['files']['kept'])));
    }
    if (!empty($result['files']['unwritten'])) {
        $line .= ' ' . lang(array('string' => 'These design files could not be written: {var:1}. Free some disk space or check the permissions of the files folder, then copy them again.', 'vars' => implode(', ', $result['files']['unwritten'])));
    }
    $places = function ($what) use ($result) {
        return pg_migration_design_places_text(isset($result['places'][$what]) ? $result['places'][$what] : array());
    };
    if (($n = $count('links_dropped')) > 0) {
        $line .= ' ' . lang(array('string' => '{var:1} link{suffix:1} pointed to a page that was not carried.', 'vars' => pg_format_number($n, 0), 'suffix' => $s($n)));
        if (($where = $places('links')) !== '') {
            $line .= ' ' . lang(array('string' => 'Check the links on {var:1}.', 'vars' => $where));
        }
    }
    if (($n = $count('groups_dropped')) > 0) {
        $line .= ' ' . lang(array('string' => '{var:1} setting{suffix:1} named a contact group of the source site; set to no contact group.', 'vars' => pg_format_number($n, 0), 'suffix' => $s($n)));
        if (($where = $places('groups')) !== '') {
            $line .= ' ' . lang(array('string' => 'Choose a contact group again on {var:1}.', 'vars' => $where));
        }
    }
    if (($n = $count('records_dropped')) > 0) {
        $line .= ' ' . lang(array('string' => '{var:1} setting{suffix:1} named a product group, calendar or product of the source site; left not set.', 'vars' => pg_format_number($n, 0), 'suffix' => $s($n)));
        if (($where = $places('records')) !== '') {
            $line .= ' ' . lang(array('string' => 'Choose them again on {var:1}; a catalog or calendar left not set shows nothing until then.', 'vars' => $where));
        }
    }
    foreach ((array)(isset($result['warnings']) ? $result['warnings'] : array()) as $warning) {
        $line .= ' ' . (string)$warning;
    }
    return $line;
}

/**
 * The places of pg_migration_design_source_ids() as one text: 'the page
 * "x", the Calendar View widget on the page "y"', each once, ten at most
 * and the rest counted. '' when there is none.
 */
function pg_migration_design_places_text($places)
{
    $labels = function_exists('pg_sw_type_labels') ? pg_sw_type_labels() : array();
    $out = array();
    foreach ((array)$places as $p) {
        if (!is_array($p) || !isset($p['kind'])) continue;
        $page = isset($p['page']) ? (string)$p['page'] : '';
        if ($p['kind'] === 'widget') {
            $type = isset($p['type']) ? (string)$p['type'] : '';
            $label = isset($labels[$type]) ? $labels[$type] : lang('Widget');
            $text = ($page !== '')
                ? lang(array('string' => 'the {var:1} widget on the page "{var:2}"', 'vars' => array($label, $page)))
                : lang(array('string' => 'the {var:1} widget', 'vars' => $label));
        } elseif ($p['kind'] === 'shared') {
            $text = lang(array('string' => 'the shared component "{var:1}"', 'vars' => isset($p['name']) ? (string)$p['name'] : ''));
        } else {
            $text = lang(array('string' => 'the page "{var:1}"', 'vars' => $page));
        }
        $out[$text] = true;
    }
    $out = array_keys($out);
    $more = count($out) - 10;
    if ($more > 0) {
        $out = array_slice($out, 0, 10);
        $out[] = lang(array('string' => 'and {var:1} more', 'vars' => pg_format_number($more, 0)));
    }
    return implode(', ', $out);
}

/**
 * Install one carried design on this site. $entry is a checked entry
 * (pg_migration_design_entry()). The template is stored for the length of
 * the install and removed after it: pg_design_template_install() makes the
 * design, its pages (none of them the home page), folders, widgets, shared
 * components and forms with this site's ids, or takes back what it wrote.
 *
 * $page_map / $folder_map: the classic copy's source id => this site's id
 * of the same run (pg_migration_design_source_ids()).
 *
 * Returns array('ok' => true, 'style_name', 'pages' => count, 'warnings',
 * 'files' => pg_migration_write_design_files(), 'links_dropped',
 * 'groups_dropped', 'records_dropped', 'places') or
 * array('ok' => false,
 * 'error' => text).
 */
function pg_migration_import_design($entry, $user, $page_map = array(), $folder_map = array())
{
    // The source's numbers of pages and folders outside the design.
    $mapped = pg_migration_design_source_ids($entry['template'], $page_map, $folder_map);
    $entry['template'] = $mapped['template'];

    // The install writes the inline assets into the files directory under
    // their names: one this site already uses, or one of the design's own
    // managed files written below, gets a free name instead.
    // A managed JSON file is written by the install from the list, so the
    // Migration leaves it out of the files it writes itself.
    $tpl = $entry['template'];
    $json_names = array();
    if (isset($tpl['assets']) && is_array($tpl['assets'])) {
        $by_install = array();
        foreach (pg_migration_design_managed_json_names(isset($tpl['assets']['css']) ? $tpl['assets']['css'] : '', isset($tpl['assets']['js']) ? $tpl['assets']['js'] : '') as $n) {
            $by_install[strtolower($n)] = true;
        }
        $entry['files'] = array_values(array_filter((array)$entry['files'], function ($f) use ($by_install) {
            return !isset($by_install[strtolower((string)$f['name'])]);
        }));
        $managed = array();
        foreach ((array)$entry['files'] as $f) $managed[strtolower((string)$f['name'])] = true;
        $is_taken = function ($name) use ($managed) {
            return isset($managed[strtolower($name)])
                || (get_unique_name(array('name' => $name, 'type' => 'file')) !== $name)
                || (defined('FILE_DIRECTORY_PATH') && file_exists(FILE_DIRECTORY_PATH . '/' . $name));
        };
        foreach (array('css', 'js') as $k) {
            if (isset($tpl['assets'][$k])) $tpl['assets'][$k] = pg_migration_design_asset_free_names($tpl['assets'][$k], $is_taken);
        }
        $entry['template'] = $tpl;
        $json_names = pg_migration_design_managed_json_names(isset($tpl['assets']['css']) ? $tpl['assets']['css'] : '', isset($tpl['assets']['js']) ? $tpl['assets']['js'] : '');
    }
    $saved = pg_design_template_custom_save(array('template' => $entry['template'], 'source_style_id' => 0), $user);
    if (empty($saved['ok'])) return $saved;

    // The pages keep the addresses they had on the source site.
    $opts = array('home' => false, 'keep_names' => true);
    foreach (array('look', 'palette') as $k) {
        if (isset($entry['template'][$k]) && is_string($entry['template'][$k]) && $entry['template'][$k] !== '') $opts[$k] = $entry['template'][$k];
    }
    $installed = pg_design_template_install((string)$saved['template_id'], $user, $opts);
    db("DELETE FROM design_template WHERE id = '" . (int)$saved['row_id'] . "' LIMIT 1");
    if (empty($installed['ok'])) {
        return array('ok' => false, 'error' => isset($installed['error']) ? (string)$installed['error'] : lang('An error occurred'));
    }
    // Written once the install has worked: a failed design leaves nothing.
    $files = pg_migration_write_design_files($entry['files'], (int)$user['id']);
    $files['written'] = array_merge(pg_migration_mark_design_files($json_names), $files['written']);
    return array(
        'ok'         => true,
        'style_name' => (string)$installed['style_name'],
        'pages'      => count($installed['pages']),
        'warnings'   => (array)$installed['warnings'],
        'files'      => $files,
        'links_dropped' => (int)$mapped['links_dropped'],
        'groups_dropped' => (int)$mapped['groups_dropped'],
        'records_dropped' => (int)$mapped['records_dropped'],
        'places' => $mapped['places'],
    );
}
