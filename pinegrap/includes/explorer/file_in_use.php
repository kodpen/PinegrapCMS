<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether anything on the site shows a file, for work that deletes files by
 * itself (the undo of an import). It reads the places of the file manager's
 * "Where used" from that search's own lists (handle_file_usage.php), so a
 * place added there is asked here too, and differs from it in three ways: no
 * viewer's rights narrow it, it takes many files at once, and a question the
 * database does not answer is told apart from "nothing shows it".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_bin.php');
require_once(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_usage.php');

/**
 * Those of some files that something shows, or that could not be asked for.
 * The texts are read once for each name, so the caller hands a slice of a long
 * list at a time.
 *
 * @param array[] $files files rows, whole
 * @return array<int,array{name:string,place:string|null}> file id => its own
 *         name, and the first place found ('' for one without a name, null
 *         when the search gave no answer)
 */
function pg_files_in_use($files)
{
    $shown = array();
    $left = array();

    foreach ($files as $file) {
        $name = pg_explorer_usage_search_name($file['name'], $file['id']);
        $left[(int) $file['id']] = array('own_name' => $name) + $file;
    }

    foreach ($left ? pg_files_in_use_places() : array() as $place) {
        if (!$left) {
            break;
        }

        $found = pg_files_in_use_asked($place, $left);

        foreach ($found as $id => $where) {
            $shown[$id] = array('name' => $left[$id]['own_name'], 'place' => $where);
        }

        $left = array_diff_key($left, $found);
    }

    return $shown;
}

/**
 * One place asked for some files: all in one query, each alone only where
 * that finds something.
 *
 * @param array   $place pg_files_in_use_places()
 * @param array[] $files file id => files row with own_name
 * @return array<int,string|null> as pg_files_in_use() gives places
 */
function pg_files_in_use_asked($place, $files)
{
    if (isset($place['ask'])) {
        return call_user_func($place['ask'], $files);
    }

    $any = pg_files_in_use_row("SELECT 1 FROM " . $place['from'] . " WHERE (" . call_user_func($place['where'], $files) . ") LIMIT 1");

    if ($any === null) {
        return array_fill_keys(array_keys($files), null);
    }

    $found = array();

    foreach ($any ? $files : array() as $id => $file) {
        $row = pg_files_in_use_row("SELECT " . $place['select'] . " FROM " . $place['from'] . " WHERE (" . call_user_func($place['where'], array($id => $file)) . ") LIMIT 1");

        if ($row === null) {
            $found[$id] = null;
        } elseif ($row) {
            $name = trim((string) call_user_func($place['name'], $row));
            $found[$id] = $place['label'] . (($name !== '') ? ' (' . $name . ')' : '');
        }
    }

    return $found;
}

/**
 * A query's first row, array() for none, null when the database refused it:
 * db_item() would end the request.
 *
 * @param string $sql
 * @return array|null
 */
function pg_files_in_use_row($sql)
{
    $result = db_q($sql);

    return is_object($result) ? ($result->fetch_assoc() ?: array()) : null;
}

// The LIKE patterns of the ways content writes these files' names.
function pg_files_in_use_likes($files)
{
    $likes = array();

    foreach ($files as $file) {
        foreach (pg_explorer_file_usage_name_forms($file['own_name']) as $form) {
            $likes[] = '%' . escape_like($form) . '%';
        }
    }

    return $likes;
}

// A products or product_groups row in the Recycle Bin by an import's undo: its
// pictures went, or go, with that undo.
function pg_files_in_use_undone_sql($table)
{
    return $table . ".id NOT IN (SELECT item_id FROM recycle_bin
        WHERE item_type = '" . (($table === 'products') ? 'product' : 'product_group') . "' AND item_data LIKE '{\"import_undone\"%')";
}

/**
 * The places to ask, each once: a table searched ('from', 'select', 'where'
 * and 'name' as functions, 'label'), or a question of its own ('ask').
 *
 * @return array[]
 */
function pg_files_in_use_places()
{
    $ids = function ($files) {
        return implode(',', array_keys($files));
    };
    $no_name = function () {
        return '';
    };
    // Any of these columns this database has, by name.
    $texts = function ($table, $columns, $also = '') {
        $has = array();

        foreach ($columns as $column) {
            if (pg_schema_has($table, $column)) {
                $has[] = $table . '.' . $column;
            }
        }

        return !$has ? null : function ($files) use ($has, $also) {
            return '(' . pg_explorer_file_usage_like_where($has, pg_files_in_use_likes($files)) . ')' . $also;
        };
    };
    $places = array();
    $add = function ($from, $select, $where, $label, $name) use (&$places) {
        if ($where !== null) {
            $places[] = array('from' => $from, 'select' => $select, 'where' => $where, 'label' => $label, 'name' => $name);
        }
    };

    // ---- Records: the file by its id, then a text that names it ----
    $forms = 'form_data LEFT JOIN forms ON forms.id = form_data.form_id LEFT JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id';
    $form_name = function ($row) {
        return trim(pg_explorer_file_usage_form_item($row)['name'] . ' ' . $row['reference_code']);
    };
    $add($forms, 'form_data.form_id AS id, forms.reference_code, custom_form_pages.form_name', function ($files) use ($ids) {
        return 'form_data.file_id IN (' . $ids($files) . ')';
    }, lang('Submitted Forms'), $form_name);

    $places[] = array('ask' => 'pg_files_in_use_by_id');

    $add($forms, 'form_data.form_id AS id, forms.reference_code, custom_form_pages.form_name', $texts('form_data', array('data')), lang('Submitted Forms'), $form_name);

    // ---- The texts "Where used" searches ----
    $sources = pg_explorer_usage_text_sources(array('id' => 0, 'role' => 0), function () {
        return false;
    }, function () {
        return false;
    });

    foreach (pg_explorer_file_usage_text_columns() as $table => $columns) {
        $source = $sources[$table] ?? null;

        if ($source !== null) {
            $undone = in_array($table, array('products', 'product_groups'), true) ? ' AND ' . pg_files_in_use_undone_sql($table) : '';
            $add($source['from'], $source['select'], $texts($table, $columns, $undone), $source['label'], function ($row) use ($source) {
                return call_user_func($source['item'], $row)['name'];
            });
        } elseif (in_array($table, pg_explorer_file_usage_page_setting_tables(), true)) {
            $add($table . ' INNER JOIN page ON page.page_id = ' . $table . '.page_id', 'page.page_name', $texts($table, $columns), lang('Page Settings'), function ($row) {
                return $row['page_name'];
            });
        } else {
            $also = ($table === 'config_text') ? " AND config_text.name IN ('" . implode("', '", array_keys(pg_explorer_usage_setting_text_labels())) . "')" : '';
            $add($table, '1', $texts($table, $columns, $also), in_array($table, array('config', 'config_text'), true) ? lang('Settings') : '', $no_name);
        }
    }

    $add('short_links', 'short_links.name', $texts('short_links', array('url'), " AND short_links.destination_type = 'url'"), lang('Short Links'), function ($row) {
        return '/' . $row['name'];
    });

    // ---- Photos kept by their name ----
    foreach (pg_explorer_file_usage_gallery_sources() as $source) {
        if (!pg_schema_has($source['xref'], $source['column']) || !pg_schema_has($source['xref'], $source['owner_column'])) {
            continue;
        }

        $owner = $source['owner_table'];
        $add($source['xref'] . ' INNER JOIN ' . $owner . ' ON ' . $owner . '.id = ' . $source['xref'] . '.' . $source['owner_column'], $owner . '.name', function ($files) use ($source, $owner) {
            $where = array();

            foreach ($files as $file) {
                $where[] = pg_explorer_file_usage_exact_where($source['xref'], $source['column'], e($file['own_name']));
            }

            return '(' . implode(' OR ', $where) . ')' . (in_array($owner, array('products', 'product_groups'), true) ? ' AND ' . pg_files_in_use_undone_sql($owner) : '');
        }, $source['label'], function ($row) {
            return $row['name'];
        });
    }

    // ---- The Workspace, a locked note and a task in the bin too; what they
    // say is not told ----
    foreach (array('ws_messages' => 'body', 'ws_notes' => 'body', 'ws_tasks' => 'description', 'ws_wtable_rows' => 'cells') as $table => $column) {
        $add($table, '1', $texts($table, array($column)), lang('Workspace'), $no_name);
    }

    if (pg_schema_has('ws_refs', 'ref_id')) {
        $add('ws_refs', '1', function ($files) use ($ids) {
            return "ws_refs.ref_type = 'file' AND ws_refs.ref_id IN (" . $ids($files) . ')';
        }, lang('Workspace'), $no_name);
    }

    $places[] = array('ask' => 'pg_files_in_use_by_setting');
    $places[] = array('ask' => 'pg_files_in_use_by_folder');

    return $places;
}

// The files a row holds by its id: every such column of the schema, and the
// proofs of order lines.
function pg_files_in_use_by_id($files)
{
    $named = pg_record_files_named(array_keys($files));

    if (pg_schema_has('order_item_proofs', 'file_id')) {
        $named = array_merge($named, (array) db_values("SELECT file_id FROM order_item_proofs WHERE file_id IN (" . implode(',', array_keys($files)) . ")"));
    }

    return array_intersect_key(array_fill_keys(array_map('intval', $named), ''), $files);
}

// The files a setting names outright, the site's icon and its live themes.
function pg_files_in_use_by_setting($files)
{
    $names = array_map('strval', (array) db_item("SELECT * FROM config LIMIT 1"));
    $names[] = function_exists('pg_site_icon_name') ? (string) pg_site_icon_name() : '';
    $found = array();

    foreach ($files as $id => $file) {
        $live = pg_explorer_live_theme_label($file);

        if (($live !== '') || in_array((string) $file['own_name'], $names, true)) {
            $found[$id] = ($live !== '') ? $live : lang('Settings');
        }
    }

    return $found;
}

// The files a page shows because they lie in its folder: a photo gallery's and
// a folder view's.
function pg_files_in_use_by_folder($files)
{
    $pages = array();
    $found = array();

    pg_widget_load('photo_gallery');
    pg_widget_load('folder_view');

    foreach ($files as $id => $file) {
        $photo = pg_gal_file_is_photo($file);
        $key = $file['folder'] . ' ' . (int) $photo . ' ' . (int) $file['attachment'];

        if (!isset($pages[$key])) {
            $pages[$key] = pg_files_in_use_folder_page($file, $photo);
        }

        if ($pages[$key] !== '') {
            $found[$id] = $pages[$key];
        }
    }

    return $found;
}

/**
 * The first page that shows a file by its folder, as "Where used" finds it.
 *
 * @param array $file  files row
 * @param bool  $photo pg_gal_file_is_photo()
 * @return string '' for none
 */
function pg_files_in_use_folder_page($file, $photo)
{
    $folders = !$photo ? array() : pg_gal_folders_showing($file['folder'], function ($folder_id) {
        return (int) db_value("SELECT folder_parent FROM folder WHERE folder_id = '" . (int) $folder_id . "'");
    }, (int) pg_recycle_bin_folder_id());
    $folders = array_values(array_diff($folders, pg_recycle_bin_folder_ids()));

    if ($folders) {
        $gallery = db_item("SELECT page_name FROM page WHERE page_type = 'photo gallery' AND page_folder IN (" . implode(',', array_map('intval', $folders)) . ") LIMIT 1")
            ?: current(pg_gal_widget_pages_showing($folders));

        if ($gallery) {
            return lang('Photo Gallery') . ' (' . $gallery['page_name'] . ')';
        }
    }

    $listing = current(pg_fv_pages_listing_file($file));

    return $listing ? lang('Folder View') . ' (' . $listing['page_name'] . ')' : '';
}
