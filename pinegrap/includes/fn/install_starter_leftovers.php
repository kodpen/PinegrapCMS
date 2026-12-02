<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a design template installed at installation takes of the starter
 * site beside its pages and page styles: the menu items whose page is gone,
 * the common regions no page uses and the starter's folders left empty.
 * The pickers here are pure (rows in, ids out); the installer's second
 * request (includes/install_design_template.php) reads the rows and deletes.
 * Only the starter's own rows are ever picked: the rows the template wrote
 * are not in the starter's id lists.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The menu items to remove. $items: every menu item row (id, parent_id,
// link_page_id, link_url); $starter_ids: the items the starter site had;
// $pages_left: the page ids still there.
//
// A starter item goes when it links to a page that is gone, or when it is a
// heading (no page, no address) whose sub-items all go; it stays while any
// item under it stays, so no kept item loses its parent. An item with an
// address, a link to a kept page, a heading that never had sub-items and
// every item the starter did not have stay.
function pg_idt_menu_items_to_remove(array $items, array $starter_ids, array $pages_left)
{
    $starter = array_fill_keys(array_map('intval', $starter_ids), true);
    $left    = array_fill_keys(array_map('intval', $pages_left), true);
    $rows = array();
    $children = array();
    foreach ($items as $item) {
        $id = (int)$item['id'];
        $rows[$id] = $item;
        $children[(int)$item['parent_id']][] = $id;
    }

    $gone = array();
    // Deepest first, so a heading knows its sub-items' answers.
    $decide = function ($id, $depth) use (&$decide, &$gone, $rows, $children, $starter, $left) {
        $kids = isset($children[$id]) ? $children[$id] : array();
        $kid_stays = false;
        if ($depth < 50) {
            foreach ($kids as $kid) {
                if (!$decide($kid, $depth + 1)) $kid_stays = true;
            }
        } elseif ($kids) {
            $kid_stays = true;
        }
        if ($kid_stays || !isset($starter[$id])) return false;
        $item = $rows[$id];
        $page = (int)$item['link_page_id'];
        if ($page > 0) {
            $dead = !isset($left[$page]);
        } else {
            $dead = (trim((string)$item['link_url']) === '') && $kids;
        }
        if ($dead) $gone[$id] = $id;
        return $dead;
    };
    foreach ($rows as $id => $item) {
        // Start from the tops; an item whose parent is not a menu item is one.
        if (!isset($rows[(int)$item['parent_id']])) $decide($id, 0);
    }

    $gone = array_values($gone);
    sort($gone);
    return $gone;
}

// Whether $text names the common region $name: its <cregion> tag (a page
// style's code, a page region, a designer region) or a region node of a
// designer tree (JSON "regionName").
function pg_idt_text_names_region($text, $name)
{
    $text = (string)$text;
    $name = (string)$name;
    if ($name === '' || $text === '') return false;
    if (stripos($text, '<cregion>' . $name . '</cregion>') !== false) return true;
    if (strpos($text, '"regionName"') === false) return false;
    foreach (array(json_encode($name), json_encode($name, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) as $quoted) {
        if (is_string($quoted) && preg_match('/"regionName"\s*:\s*' . preg_quote($quoted, '/') . '/', $text)) return true;
    }
    return false;
}

// The common regions to remove. $regions: region id => array(name, content)
// for every region; $starter_ids: the regions the starter site had; $texts:
// what the site still draws from (the page styles' code and trees, the kept
// pages' regions and trees, the shared components' trees); $converted_ids:
// the regions a shared component draws (kept while the component exists).
//
// A region is used when a text names it, or when a used region's content
// names it (a designer region printing another). A starter region nothing
// uses goes; every other region stays.
function pg_idt_regions_to_remove(array $regions, array $starter_ids, array $texts, array $converted_ids)
{
    $used = array();
    foreach (array_map('intval', $converted_ids) as $id) $used[$id] = true;
    $todo = array();
    foreach ($regions as $id => $region) {
        $id = (int)$id;
        if (isset($used[$id])) {
            $todo[] = $id;
            continue;
        }
        foreach ($texts as $text) {
            if (pg_idt_text_names_region($text, $region['name'])) {
                $used[$id] = true;
                $todo[] = $id;
                break;
            }
        }
    }
    // A used region's content uses the regions it names, through any depth.
    while ($todo) {
        $id = array_pop($todo);
        $content = isset($regions[$id]['content']) ? (string)$regions[$id]['content'] : '';
        if ($content === '') continue;
        foreach ($regions as $other => $region) {
            $other = (int)$other;
            if (!isset($used[$other]) && pg_idt_text_names_region($content, $region['name'])) {
                $used[$other] = true;
                $todo[] = $other;
            }
        }
    }

    $gone = array();
    foreach (array_map('intval', $starter_ids) as $id) {
        if (isset($regions[$id]) && !isset($used[$id])) $gone[$id] = $id;
    }
    $gone = array_values($gone);
    sort($gone);
    return $gone;
}

// The folders to remove. $folders: folder id => parent id for every folder;
// $starter_ids: the folders the starter site had; $held: folder ids
// something still names (a page, a file, a product's private folder, an
// upload folder, the site's Recycle Bin or Drafts folder...).
//
// A starter folder goes when nothing names it and every folder under it
// goes. The root folder (no parent) and every folder the starter did not
// have stay, and so does every folder above one that stays.
function pg_idt_folders_to_remove(array $folders, array $starter_ids, array $held)
{
    $starter = array_fill_keys(array_map('intval', $starter_ids), true);
    $keep    = array_fill_keys(array_map('intval', $held), true);
    $children = array();
    foreach ($folders as $id => $parent) {
        $children[(int)$parent][] = (int)$id;
    }

    $gone = array();
    $decide = function ($id, $depth) use (&$decide, &$gone, $folders, $children, $starter, $keep) {
        $child_stays = false;
        $kids = isset($children[$id]) ? $children[$id] : array();
        if ($depth < 100) {
            foreach ($kids as $kid) {
                if ($kid !== $id && !$decide($kid, $depth + 1)) $child_stays = true;
            }
        } elseif ($kids) {
            $child_stays = true;
        }
        $goes = !$child_stays && isset($starter[$id]) && !isset($keep[$id]) && ((int)$folders[$id] > 0);
        if ($goes) $gone[$id] = $id;
        return $goes;
    };
    foreach ($folders as $id => $parent) {
        if (!isset($folders[(int)$parent])) $decide((int)$id, 0);
    }

    $gone = array_values($gone);
    sort($gone);
    return $gone;
}
