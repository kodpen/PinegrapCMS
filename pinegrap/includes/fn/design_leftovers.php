<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: what a deleted design takes to the Recycle Bin
// besides its pages - the shared components and system widgets its template
// made, and the template's folders the delete leaves empty.
//
// Loaded with require_once by pg_designer_delete_design(), the recycle bin's
// style steps and the screens that confirm a delete, never on its own.
//
// A template's part is told from the operator's own by what Publish wrote:
// the design keeps its template id (style.style_template); a shared
// component carries category "template:<template>/<key>" and a system widget
// "template_origin": "<template>/<key>" in its settings
// (_pg_tpl_shared_row(), _pg_tpl_widget_row()); the template's folders are
// found by the names its file gives them (_pg_tpl_folders()), under the
// root or under one another, and only where they held a page of the design.
// A template writes no menu_items row: its menus are links inside its
// header and footer components, and go with them.
//
// A part another design or page uses stays where it is: a component placed
// on a page outside the design (the Recycle Bin included) or inside a
// component that stays, a folder holding a page of another design or a file.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Whether a shared_components row was made by the template $template_id.
 * Pure.
 *
 * @param array  $row         category, system_region_config
 * @param string $template_id
 * @return bool
 */
function pg_design_leftover_marked($row, $template_id)
{
    $template_id = (string)$template_id;
    if ($template_id === '' || !is_array($row)) return false;
    $prefix = $template_id . '/';
    $category = isset($row['category']) ? (string)$row['category'] : '';
    if (strpos($category, 'template:' . $prefix) === 0) return true;
    $cfg_json = isset($row['system_region_config']) ? (string)$row['system_region_config'] : '';
    if ($cfg_json === '' || strpos($cfg_json, 'template_origin') === false) return false;
    $cfg = json_decode($cfg_json, true);
    return is_array($cfg) && isset($cfg['template_origin']) && is_string($cfg['template_origin'])
        && strpos($cfg['template_origin'], $prefix) === 0;
}

/**
 * The shared component ids a tree JSON places ("sharedId"). Pure.
 *
 * @param string $json
 * @return array id => true
 */
function pg_design_leftover_refs($json)
{
    $out = array();
    $json = (string)$json;
    if (strpos($json, '"sharedId"') === false) return $out;
    if (preg_match_all('/"sharedId":\s*"?(\d+)/', $json, $m)) {
        foreach ($m[1] as $sid) {
            if ((int)$sid > 0) $out[(int)$sid] = true;
        }
    }
    return $out;
}

/**
 * The components a deleted design takes with it: those its template made
 * that its pages place, directly or inside one another, and that nothing
 * outside the design places. Pure.
 *
 * @param string $template_id  the design's style_template
 * @param array  $design_trees the design's pages, binned ones too: each its
 *                             tree JSON, or the id set
 *                             pg_design_leftover_refs() read from it
 * @param array  $other_trees  every other page, binned ones too, the same way
 * @param array  $rows         id => shared_components row (id, category,
 *                             system_region_config, tree_json): every row
 *                             that is marked or places another
 * @param int[]  $shown        components something other than a page tree
 *                             draws: a pop-up's (auto_dialogs.component_id)
 * @return int[] ascending
 */
function pg_design_leftover_components($template_id, $design_trees, $other_trees, $rows, $shown = array())
{
    $rows = is_array($rows) ? $rows : array();
    $marked = array();
    foreach ($rows as $id => $row) {
        if (pg_design_leftover_marked($row, $template_id)) $marked[(int)$id] = true;
    }
    if (!$marked) return array();

    // Each row's tree is read once: the passes below go over the rows again
    // and again.
    $row_refs = array();
    foreach ($rows as $id => $row) {
        $refs = isset($row['tree_json']) ? pg_design_leftover_refs($row['tree_json']) : array();
        unset($refs[(int)$id]);
        $row_refs[(int)$id] = $refs;
    }
    $refs_of = function ($id) use ($row_refs) {
        return isset($row_refs[$id]) ? $row_refs[$id] : array();
    };
    $page_refs = function ($tree) {
        return is_array($tree) ? $tree : pg_design_leftover_refs($tree);
    };

    // What the design reaches: its pages' marked rows, then the marked rows
    // those place.
    $take = array();
    $queue = array();
    foreach ((array)$design_trees as $json) {
        foreach ($page_refs($json) as $sid => $_) {
            if (isset($marked[$sid]) && !isset($take[$sid])) { $take[$sid] = true; $queue[] = $sid; }
        }
    }
    for ($i = 0; $i < count($queue); $i++) {
        foreach ($refs_of($queue[$i]) as $sid => $_) {
            if (isset($marked[$sid]) && !isset($take[$sid])) { $take[$sid] = true; $queue[] = $sid; }
        }
    }

    // What stays: placed on another page or shown by a pop-up, or inside a
    // row that stays. A row
    // dropped from the set may hold others, so the rows are gone over again
    // until nothing more is dropped.
    $outside = array();
    foreach ((array)$other_trees as $json) $outside += $page_refs($json);
    foreach ((array)$shown as $sid) {
        if ((int)$sid > 0) $outside[(int)$sid] = true;
    }
    foreach (array_keys($take) as $sid) {
        if (isset($outside[$sid])) unset($take[$sid]);
    }
    do {
        $dropped = false;
        $held = array();
        foreach ($row_refs as $id => $refs) {
            if (isset($take[$id])) continue;
            $held += $refs;
        }
        foreach (array_keys($take) as $sid) {
            if (isset($held[$sid])) { unset($take[$sid]); $dropped = true; }
        }
    } while ($dropped && $take);

    $ids = array_keys($take);
    sort($ids);
    return $ids;
}

/**
 * The template's folders a deleted design leaves empty. Pure.
 *
 * A folder of the template is one its file names (_pg_tpl_folders()): a
 * top-level one under the root, by its name or the "-2" ... "-99" form the
 * template gives it when the name is taken, holding a page of the design
 * somewhere inside; a nested one by its name under its parent. One goes when
 * nothing is left in it: no page of another design or none, no file, and no
 * folder that is not the template's.
 *
 * @param array $defs           the template's 'folders' (key => name, parent)
 * @param array $folders        folder_id => array(name, parent)
 * @param int   $root_id        the site's root folder
 * @param array $design_folders the folders the design's live pages are in
 * @param array $occupied       folder_id => true: holds a file or a page that
 *                              is not the design's
 * @return array 'top' => the topmost folders to bin (their subfolders go
 *               inside them), 'all' => every folder that goes
 */
function pg_design_leftover_folders($defs, $folders, $root_id, $design_folders, $occupied)
{
    $out = array('top' => array(), 'all' => array());
    $defs = is_array($defs) ? $defs : array();
    $folders = is_array($folders) ? $folders : array();
    $occupied = is_array($occupied) ? $occupied : array();
    if (!$defs || !$folders) return $out;

    $children = array();
    foreach ($folders as $id => $f) $children[(int)$f['parent']][] = (int)$id;
    $subtree = function ($id) use ($children) {
        $ids = array((int)$id);
        for ($i = 0; $i < count($ids) && $i < 5000; $i++) {
            foreach (isset($children[$ids[$i]]) ? $children[$ids[$i]] : array() as $c) $ids[] = $c;
        }
        return $ids;
    };
    $design = array();
    foreach ((array)$design_folders as $fid) $design[(int)$fid] = true;

    // key => folder id, in the template's order (a parent before its child).
    $match = array();
    foreach ($defs as $key => $d) {
        $key = (string)$key;
        $name = trim((string)(isset($d['name']) ? $d['name'] : $key));
        if ($name === '') continue;
        $parent_key = isset($d['parent']) ? (string)$d['parent'] : '';
        if ($parent_key !== '') {
            if (!isset($match[$parent_key])) continue;
            foreach (isset($children[$match[$parent_key]]) ? $children[$match[$parent_key]] : array() as $c) {
                if ((string)$folders[$c]['name'] === $name) { $match[$key] = $c; break; }
            }
            continue;
        }
        foreach (isset($children[(int)$root_id]) ? $children[(int)$root_id] : array() as $c) {
            $cname = (string)$folders[$c]['name'];
            if ($cname !== $name && !preg_match('/^' . preg_quote($name, '/') . '-([2-9]|[1-9]\d)$/', $cname)) continue;
            foreach ($subtree($c) as $s) {
                if (isset($design[$s])) { $match[$key] = $c; break 2; }
            }
        }
    }
    if (!$match) return $out;
    $mine = array_flip(array_values($match));

    $goes = array();
    foreach ($mine as $fid => $_) {
        $ok = true;
        foreach ($subtree($fid) as $s) {
            if (!isset($mine[$s]) || isset($occupied[$s])) { $ok = false; break; }
        }
        if ($ok) $goes[$fid] = true;
    }
    foreach (array_keys($goes) as $fid) {
        $out['all'][] = $fid;
        if (!isset($goes[(int)$folders[$fid]['parent']])) $out['top'][] = $fid;
    }
    sort($out['all']);
    sort($out['top']);
    return $out;
}

/**
 * The folders a design's pages stand in, and the folders something else
 * holds, read from the site's pages. A draft sits in the drafts folder and
 * counts in the folder it goes back to when published (page_drafts), so a
 * template folder holding only the design's drafts goes with it, and one
 * another design's draft goes back to stays. Pure.
 *
 * @param array $rows         page_style, page_folder, draft_target (the
 *                            page_drafts folder or null)
 * @param int   $style_id     the design
 * @param int   $draft_folder the drafts folder, 0 for none
 * @return array 'design' => folder ids ascending, 'occupied' => folder_id => true
 */
function pg_design_leftover_page_folders($rows, $style_id, $draft_folder)
{
    $design = array();
    $occupied = array();
    foreach ((array)$rows as $r) {
        $fid = (int)$r['page_folder'];
        $target = isset($r['draft_target']) ? (int)$r['draft_target'] : 0;
        if ((int)$draft_folder > 0 && $fid === (int)$draft_folder && $target > 0) $fid = $target;
        if ((int)$r['page_style'] === (int)$style_id) $design[$fid] = $fid;
        else $occupied[$fid] = true;
    }
    sort($design);
    ksort($occupied);
    return array('design' => array_values($design), 'occupied' => $occupied);
}

/**
 * A tree or its rendered code with component ids changed: "sharedId" in a
 * tree, <!--pg-shared-ref:ID--> in the code. A longer id that starts with
 * the same digits is left alone. Pure.
 *
 * @param string $text
 * @param array  $map old id => new id
 * @return string
 */
function pg_design_leftover_remap($text, $map)
{
    $text = (string)$text;
    if (!$map) return $text;
    $text = preg_replace_callback('/("sharedId":\s*"?)(\d+)(?!\d)/', function ($m) use ($map) {
        return $m[1] . (isset($map[(int)$m[2]]) ? (int)$map[(int)$m[2]] : $m[2]);
    }, $text);
    return preg_replace_callback('/<!--pg-shared-ref:(\d+)-->/', function ($m) use ($map) {
        return '<!--pg-shared-ref:' . (isset($map[(int)$m[1]]) ? (int)$map[(int)$m[1]] : $m[1]) . '-->';
    }, $text);
}

/**
 * What deleting each design would take with it, read in one pass for all
 * of them: the delete itself asks for one, the designs home for its cards.
 * A design not made from a template takes nothing more.
 *
 * @param int[] $style_ids
 * @return array style_id => array('components' => ids, 'folders' => top
 *               folder ids, 'folder_count' => every folder that goes)
 */
function pg_design_leftovers_plan($style_ids)
{
    $empty = array('components' => array(), 'folders' => array(), 'folder_count' => 0);
    $out = array();
    $templates = array();
    foreach (array_unique(array_map('intval', (array)$style_ids)) as $sid) {
        if ($sid <= 0) continue;
        $out[$sid] = $empty;
        if (function_exists('pg_style_framework_ready') && pg_style_framework_ready()) {
            $tpl = (string)db_value("SELECT style_template FROM style WHERE style_id = '$sid' LIMIT 1");
            if ($tpl !== '') $templates[$sid] = $tpl;
        }
    }
    if (!$templates) return $out;

    $tree_expr = pg_page_tree_sql_expr();
    // Each page tree is read once, into the ids it places, whatever number
    // of designs is asked about (the designs home asks for all of them).
    $trees = array();
    foreach ((array)db_items(
        "SELECT page.page_style, " . $tree_expr . " AS tree FROM page
         LEFT JOIN style ON page.page_style = style.style_id
         WHERE " . $tree_expr . " LIKE '%sharedId%'") as $t) {
        $refs = pg_design_leftover_refs($t['tree']);
        if ($refs) $trees[] = array('style' => (int)$t['page_style'], 'refs' => $refs);
    }
    $rows = array();
    foreach ((array)db_items(
        "SELECT id, category, system_region_config, tree_json FROM shared_components
         WHERE tree_json LIKE '%sharedId%' OR category LIKE 'template:%' OR system_region_config LIKE '%template_origin%'") as $r) {
        $rows[(int)$r['id']] = $r;
    }
    $folders = array();
    foreach ((array)db_items("SELECT folder_id, folder_name, folder_parent FROM folder") as $f) {
        $folders[(int)$f['folder_id']] = array('name' => (string)$f['folder_name'], 'parent' => (int)$f['folder_parent']);
    }
    $root = (int)db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");
    $draft_folder = (function_exists('pg_page_draft_ready') && pg_page_draft_ready()) ? (int)pg_page_draft_folder_id(false) : 0;
    $page_folders = (array)db_items($draft_folder > 0
        ? "SELECT DISTINCT page.page_style, page.page_folder, page_drafts.folder_id AS draft_target FROM page
           LEFT JOIN page_drafts ON page_drafts.page_id = page.page_id"
        : "SELECT DISTINCT page_style, page_folder FROM page");
    // A pop-up that shows a component keeps it: without the row the site
    // leaves the pop-up out (pg_auto_dialogs_for_page()).
    $shown = array();
    if (function_exists('pg_schema_has') && pg_schema_has('auto_dialogs', 'component_id')) {
        $shown = array_map('intval', (array)db_values("SELECT DISTINCT component_id FROM auto_dialogs
            WHERE content = 'component' AND component_id > 0"));
    }
    $file_folders = array();
    foreach ((array)db_values("SELECT DISTINCT folder FROM files") as $fid) $file_folders[(int)$fid] = true;

    foreach ($templates as $sid => $tpl_id) {
        $mine = array();
        $other = array();
        foreach ($trees as $t) {
            if ($t['style'] === $sid) $mine[] = $t['refs']; else $other[] = $t['refs'];
        }
        $out[$sid]['components'] = pg_design_leftover_components($tpl_id, $mine, $other, $rows, $shown);

        $tpl = function_exists('pg_design_template') ? pg_design_template($tpl_id) : null;
        $defs = (is_array($tpl) && isset($tpl['folders']) && is_array($tpl['folders'])) ? $tpl['folders'] : array();
        if (!$defs) continue;
        $held = pg_design_leftover_page_folders($page_folders, $sid, $draft_folder);
        $f = pg_design_leftover_folders($defs, $folders, $root, $held['design'], $file_folders + $held['occupied']);
        $out[$sid]['folders'] = $f['top'];
        $out[$sid]['folder_count'] = count($f['all']);
    }
    return $out;
}

/**
 * The component rows and their grants, as a design's restore record keeps
 * them (pg_recycle_style()), read before they are deleted.
 *
 * @param int[] $ids
 * @return array 'components' => rows, 'grants' => users_shared_components_xref rows
 */
function pg_design_leftovers_keep($ids)
{
    $ids = array_values(array_filter(array_map('intval', (array)$ids)));
    $kept = array('components' => array(), 'grants' => array());
    if (!$ids) return $kept;
    $in = implode(',', $ids);
    $kept['components'] = (array)db_items("SELECT * FROM shared_components WHERE id IN ($in) ORDER BY id");
    if (function_exists('pg_schema_has') && pg_schema_has('users_shared_components_xref')) {
        $kept['grants'] = (array)db_items("SELECT * FROM users_shared_components_xref WHERE shared_component_id IN ($in)");
    }
    return $kept;
}

/**
 * Delete the component rows a design's restore record now holds.
 *
 * @param array $rows the kept rows (id, name)
 * @return void
 */
function pg_design_leftovers_drop($rows)
{
    $ids = array();
    foreach ((array)$rows as $r) {
        if ((int)$r['id'] > 0) $ids[] = (int)$r['id'];
    }
    if (!$ids) return;
    $in = implode(',', $ids);
    $before = function_exists('pg_audit_fetch_many') ? pg_audit_fetch_many('shared_components', $ids) : array();
    db("DELETE FROM shared_components WHERE id IN ($in)");
    if (function_exists('pg_audit_record_many')) pg_audit_record_many('recycle', 'shared_components', $before);
    if (function_exists('pg_schema_has') && pg_schema_has('users_shared_components_xref')) {
        db("DELETE FROM users_shared_components_xref WHERE shared_component_id IN ($in)");
    }
}

/**
 * Send the template's folders to the Recycle Bin, after the design's pages
 * have left them: each topmost folder moves under the bin with its
 * subfolders, its name parked, one restore record each, as the File
 * Manager's delete does. A folder that is not empty by now stays.
 *
 * @param int[] $ids  the topmost folders (pg_design_leftovers_plan())
 * @param array $user
 * @return int[] the folders binned
 */
function pg_design_leftovers_bin_folders($ids, $user)
{
    $binned = array();
    $bin_id = (int)pg_recycle_folder_id(true);
    if ($bin_id <= 0) return $binned;
    $bin_level = (int)db_value("SELECT folder_level FROM folder WHERE folder_id = '$bin_id'");
    $uid = (int)$user['id'];
    foreach ((array)$ids as $fid) {
        $fid = (int)$fid;
        $folder = db_item("SELECT folder_id, folder_parent FROM folder WHERE folder_id = '$fid' LIMIT 1");
        if (!$folder || (int)$folder['folder_parent'] <= 0 || $fid === $bin_id || pg_recycle_is_inside($fid)) continue;
        $sub = array($fid);
        for ($i = 0; $i < count($sub) && $i < 5000; $i++) {
            foreach ((array)db_values("SELECT folder_id FROM folder WHERE folder_parent = '" . (int)$sub[$i] . "'") as $c) $sub[] = (int)$c;
        }
        $in = implode(',', $sub);
        if ((int)db_value("SELECT COUNT(*) FROM page WHERE page_folder IN ($in)") > 0
            || (int)db_value("SELECT COUNT(*) FROM files WHERE folder IN ($in)") > 0) continue;

        $audit_before = pg_audit_fetch('folder', $fid);
        db("UPDATE folder SET folder_parent = '$bin_id', folder_level = '" . ($bin_level + 1) . "',
                folder_timestamp = UNIX_TIMESTAMP(), folder_user = '$uid'
            WHERE folder_id = '$fid'");
        pg_audit_record('recycle', 'folder', $fid, $audit_before);
        pg_explorer_change_level($fid, $bin_level + 1);
        pg_recycle_park_name('folder', $fid, $user);
        db("DELETE FROM recycle_bin WHERE item_type = 'folder' AND item_id = '$fid'");
        db("INSERT INTO recycle_bin (item_type, item_id, original_parent_id, deleted_at, deleted_by)
            VALUES ('folder', '$fid', '" . (int)$folder['folder_parent'] . "', UNIX_TIMESTAMP(), '$uid')");
        $binned[] = $fid;
    }
    return $binned;
}

/**
 * Write a restored design's components back: under their own ids while
 * those are free, else under new ones, with the design's pages and the
 * restored rows pointed at them. A name taken meanwhile gets the " [n]"
 * form the editor gives a copy.
 *
 * @param array $kept     the restore record (pg_recycle_style_record())
 * @param int   $style_id the id the design came back under
 * @return int how many came back
 */
function pg_design_leftovers_restore($kept, $style_id)
{
    $rows = (isset($kept['components']) && is_array($kept['components'])) ? $kept['components'] : array();
    if (!$rows) return 0;
    $columns = (array)db_values("SHOW COLUMNS FROM shared_components");
    $map = array();
    $back = array();
    foreach ($rows as $row) {
        $old = isset($row['id']) ? (int)$row['id'] : 0;
        if ($old <= 0) continue;
        $row = pg_recycle_row_for_columns($row, $columns);
        $free = ((int)db_value("SELECT COUNT(*) FROM shared_components WHERE id = '$old'") === 0);
        if (!$free) unset($row['id']);
        $name = isset($row['name']) ? (string)$row['name'] : '';
        $unique = $name;
        for ($i = 1; (int)db_value("SELECT COUNT(*) FROM shared_components WHERE name = '" . e($unique) . "'") > 0 && $i < 1000; $i++) {
            $unique = $name . ' [' . $i . ']';
        }
        $row['name'] = $unique;
        if (!pg_recycle_insert_row('shared_components', $row)) continue;
        $new = $free ? $old : (int)mysqli_insert_id(db::$con);
        if ($new <= 0) continue;
        if ($new !== $old) $map[$old] = $new;
        $back[$old] = $new;
    }

    if (function_exists('pg_schema_has') && pg_schema_has('users_shared_components_xref')) {
        foreach ((isset($kept['grants']) && is_array($kept['grants'])) ? $kept['grants'] : array() as $g) {
            $old = isset($g['shared_component_id']) ? (int)$g['shared_component_id'] : 0;
            if (!isset($back[$old]) || empty($g['user_id'])) continue;
            db("INSERT IGNORE INTO users_shared_components_xref (user_id, shared_component_id)
                VALUES ('" . (int)$g['user_id'] . "', '" . (int)$back[$old] . "')");
        }
    }

    if ($map) {
        foreach ($back as $new) {
            $json = (string)db_value("SELECT tree_json FROM shared_components WHERE id = '" . (int)$new . "'");
            $fixed = pg_design_leftover_remap($json, $map);
            if ($fixed !== $json) db("UPDATE shared_components SET tree_json = '" . e($fixed) . "' WHERE id = '" . (int)$new . "'");
        }
        foreach ((array)db_items("SELECT page_id, page_tree_json, page_tree_code FROM page WHERE page_style = '" . (int)$style_id . "'") as $p) {
            $json = pg_design_leftover_remap($p['page_tree_json'], $map);
            $code = pg_design_leftover_remap($p['page_tree_code'], $map);
            if ($json === (string)$p['page_tree_json'] && $code === (string)$p['page_tree_code']) continue;
            db("UPDATE page SET page_tree_json = '" . e($json) . "', page_tree_code = '" . e($code) . "' WHERE page_id = '" . (int)$p['page_id'] . "'");
        }
    }
    return count($back);
}
