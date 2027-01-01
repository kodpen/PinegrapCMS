<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The access setting of a classic form item view page
 * (form_item_view_pages.submitter_security) on the page's record widget. The
 * update to 2026.11.0 carries it over once a site
 * (upgrade_2026_11_0_record_page_access()), and System Status names the pages
 * for a while. The config_text row PG_RECORD_ACCESS_ROW is the mark: what it
 * holds is what was done, and the step never runs again beside it.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

const PG_RECORD_ACCESS_ROW = 'record_page_access';

// How many pages the mark keeps and System Status names, and how long it
// names them, in seconds.
const PG_RECORD_ACCESS_KEPT = 1000;
const PG_RECORD_ACCESS_NAMED = 20;
const PG_RECORD_ACCESS_SHOWN = 2592000;

/**
 * Whether a widget's access setting is a choice somebody made: any other
 * value is drawn as public. Pure.
 *
 * @param mixed $access
 * @return bool
 */
function pg_record_access_chosen($access)
{
    return in_array($access, array('logged_in', 'submitter_only'), true);
}

/**
 * The record widgets of a page its classic setting is for, by id: the ones
 * showing the form the classic row names. Where none does, a page that still
 * has the classic type was given another form since, so all of them; on any
 * other page the row is a leftover. Pure.
 *
 * @param array  $widgets   widget id => array('form' => form page id, 'access' => mixed)
 * @param int    $form      form_item_view_pages.custom_form_page_id
 * @param string $page_type
 * @return int[] the ones whose access setting is to be written
 */
function pg_record_access_widgets(array $widgets, $form, $page_type)
{
    $meant = array_filter($widgets, function ($widget) use ($form) {
        return ((int) $form > 0) && ((int) $widget['form'] === (int) $form);
    });

    if (!$meant && ((string) $page_type === 'form item view')) {
        $meant = $widgets;
    }

    return array_keys(array_filter($meant, function ($widget) {
        return !pg_record_access_chosen($widget['access']);
    }));
}

/**
 * A widget's settings with the access setting written, everything else as it
 * was. Pure.
 *
 * @param string $json system_region_config
 * @return string '' for settings that cannot be read
 */
function pg_record_access_written($json)
{
    // As an object: an empty one in the settings must not become a list.
    $config = json_decode((string) $json);

    if (!is_object($config)) {
        return '';
    }

    $config->access_control = 'submitter_only';

    return (string) json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
}

/**
 * The record widgets the layouts of a page place, also inside other
 * components.
 *
 * @param iterable $trees JSON texts
 * @return array widget id => array('form', 'access')
 */
function pg_record_access_placed($trees)
{
    $ids = array();

    foreach ($trees as $tree) {
        $tree = json_decode((string) $tree, true);

        if (is_array($tree)) {
            _vt_collect_shared_ids($tree, $ids);
        }
    }

    $ids = $ids ? array_map('intval', pg_shared_component_reach_read(array_keys($ids), 'db_items')) : array();
    $widgets = array();

    foreach ($ids ? (array) db_items("SELECT id, system_region_config FROM shared_components
        WHERE (id IN (" . implode(', ', $ids) . ")) AND (system_region_config LIKE '%form_item_view%') ORDER BY id") : array() as $row) {
        $config = json_decode((string) $row['system_region_config'], true);

        if (is_array($config) && (($config['regionType'] ?? '') === 'form_item_view')) {
            $widgets[(int) $row['id']] = array('form' => pg_sw_form_widget_form_page_id($config), 'access' => $config['access_control'] ?? '');
        }
    }

    return $widgets;
}

/**
 * The layouts a page has or may get back: its own, those of the drafts that
 * stand for it in a release bundle, and the kept ones of its History, which
 * are read one at a time.
 *
 * @param int $page_id
 * @return Generator of JSON texts
 */
function pg_record_access_trees($page_id)
{
    $page_id = (int) $page_id;
    $pages = array($page_id);

    if (install_table_exists('page_bundle_item')) {
        $pages = array_merge($pages, array_map('intval', (array) db_values("SELECT draft_page_id FROM page_bundle_item WHERE live_page_id = '" . $page_id . "'")));
    }

    foreach ((array) db_values("SELECT " . pg_page_tree_sql_expr() . " FROM page INNER JOIN style ON page.page_style = style.style_id
        WHERE page.page_id IN (" . implode(', ', $pages) . ")") as $tree) {
        yield (string) $tree;
    }

    foreach (install_table_exists('page_revisions') ? (array) db_values("SELECT revision_id FROM page_revisions WHERE page_id = '" . $page_id . "'") : array() as $id) {
        yield (string) db_value("SELECT page_tree_json FROM page_revisions WHERE revision_id = '" . (int) $id . "'");
    }
}

/**
 * The widgets that are to get the setting. Only collection A of the classic
 * row holds it: collection B is read for the layout alone.
 *
 * @return int[]
 */
function pg_record_access_find()
{
    $found = array();

    foreach ((array) db_items("SELECT page.page_id, page.page_type, form_item_view_pages.custom_form_page_id
        FROM form_item_view_pages INNER JOIN page ON page.page_id = form_item_view_pages.page_id
        WHERE (form_item_view_pages.submitter_security = '1') AND (form_item_view_pages.collection = 'a') ORDER BY page.page_id") as $page) {
        $widgets = pg_record_access_placed(pg_record_access_trees($page['page_id']));
        $found += array_fill_keys(pg_record_access_widgets($widgets, $page['custom_form_page_id'], $page['page_type']), true);
    }

    return array_keys($found);
}

/**
 * The pages that show any of these widgets, in the Recycle Bin too, with the
 * widgets each shows.
 *
 * @param int[] $widget_ids
 * @return array page id => widget ids
 */
function pg_record_access_pages(array $widget_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tree_search.php');
    $pages = array();

    foreach ($widget_ids as $id) {
        foreach ((array) db_values("SELECT page.page_id FROM page INNER JOIN style ON page.page_style = style.style_id
            WHERE " . pg_tree_search_shared_ref_sql(pg_page_tree_sql_expr(), pg_shared_component_holders(array($id)))) as $page_id) {
            $pages[(int) $page_id][] = (int) $id;
        }
    }

    ksort($pages);

    return $pages;
}

/**
 * Writes the setting on the widgets and forgets what was kept of their pages
 * for the site's search, which is made anew at the end of the update.
 *
 * @param int[] $widget_ids
 * @return array pg_record_access_pages()
 */
function pg_record_access_write(array $widget_ids)
{
    foreach ($widget_ids as $id) {
        $written = pg_record_access_written(db_value("SELECT system_region_config FROM shared_components WHERE id = '" . (int) $id . "'"));

        if ($written !== '') {
            db("UPDATE shared_components SET system_region_config = '" . e($written) . "', updated_at = " . time() . " WHERE id = '" . (int) $id . "'");
        }
    }

    $pages = pg_record_access_pages($widget_ids);

    foreach (array_chunk(array_keys($pages), 500) as $ids) {
        db("DELETE FROM search_items WHERE (page_id IN (" . implode(', ', $ids) . ")) AND ((url LIKE '%?r=%') OR (url LIKE '%/%'))");
    }

    return $pages;
}

/**
 * The names of pages, one in the Recycle Bin by the name it had.
 *
 * @param int[] $page_ids
 * @return string[] page id => name, by name
 */
function pg_record_access_names(array $page_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_names.php');
    $names = array();

    foreach (array_chunk(array_map('intval', $page_ids), 500) as $ids) {
        foreach ((array) db_items("SELECT page_id, page_name FROM page WHERE page_id IN (" . implode(', ', $ids) . ")") as $row) {
            $own = pg_recycle_parked_original($row['page_name'], $row['page_id']);
            $names[(int) $row['page_id']] = ($own !== '') ? $own : (string) $row['page_name'];
        }
    }

    natcasesort($names);

    return $names;
}

/**
 * The pages that show one of these widgets together, each group once: opening
 * the widget opens all of them. Pure.
 *
 * @param array $pages page id => widget ids
 * @return array[] lists of page ids, two or more each
 */
function pg_record_access_shared(array $pages)
{
    $groups = array();

    foreach ($pages as $page_id => $widgets) {
        foreach ((array) $widgets as $id) {
            $groups[(int) $id][] = (int) $page_id;
        }
    }

    return array_values(array_unique(array_filter($groups, function ($group) {
        return count($group) > 1;
    }), SORT_REGULAR));
}

/**
 * What the Site Log is told of the update: every page by name, fifty a line,
 * then each group of pages that show one widget.
 *
 * @param array    $pages pg_record_access_pages()
 * @param string[] $names pg_record_access_names() of them
 * @return string[]
 */
function pg_record_access_log_lines(array $pages, array $names)
{
    $lines = array();

    foreach (array_chunk($names, 50) as $some) {
        $lines[] = lang(array('string' => 'The update carried the access setting of the classic page over to the record widget of these pages: {var:1}.', 'vars' => array(implode(', ', $some))));
    }

    foreach (pg_record_access_shared($pages) as $group) {
        foreach (array_chunk(array_intersect_key($names, array_flip($group)), 50) as $some) {
            $lines[] = lang(array('string' => 'These pages share one record widget, so opening it opens all of them: {var:1}. To open only one, first make a copy of the widget for that page.', 'vars' => array(implode(', ', $some))));
        }
    }

    return $lines;
}

/**
 * The value of the mark. Pure.
 *
 * @param array $pages pg_record_access_pages()
 * @param int   $now
 * @return string
 */
function pg_record_access_mark(array $pages, $now)
{
    return (string) json_encode(array('at' => (int) $now, 'pages' => (object) array_slice($pages, 0, PG_RECORD_ACCESS_KEPT, true)));
}

/**
 * The pages System Status still names, with their widgets: for a month after
 * the update, and only while the widget has the setting the update wrote.
 * Pure.
 *
 * @param string $mark   pg_record_access_mark()
 * @param array  $access widget id => its access setting now
 * @param int    $now
 * @return array page id => widget ids
 */
function pg_record_access_told($mark, array $access, $now)
{
    $mark = json_decode((string) $mark, true);

    if (!is_array($mark) || empty($mark['pages']) || !is_array($mark['pages']) || (((int) $now - (int) ($mark['at'] ?? 0)) >= PG_RECORD_ACCESS_SHOWN)) {
        return array();
    }

    return array_filter(array_map(function ($widgets) use ($access) {
        return array_values(array_filter(array_map('intval', (array) $widgets), function ($id) use ($access) {
            return ($access[$id] ?? '') === 'submitter_only';
        }));
    }, $mark['pages']));
}

/**
 * The rows of the line: each page linked to where its widget is set, with the
 * pages that share the widget, one row that counts those not listed, and how
 * one page of a shared widget is opened alone. Pure but for lang().
 *
 * @param array    $pages page id => widget ids
 * @param string[] $names page id => name, in the order of the rows
 * @param callable $link  page id => address or ''
 * @return array[]
 */
function pg_record_access_rows(array $pages, array $names, $link)
{
    $row = function ($label, $href = '') {
        return array('label' => $label, 'state' => 'info', 'when' => '', 'href' => $href);
    };
    $groups = pg_record_access_shared($pages);
    $rows = array();

    foreach (array_slice($names, 0, PG_RECORD_ACCESS_NAMED, true) as $id => $name) {
        $with = array();

        foreach ($groups as $group) {
            if (in_array($id, $group, true)) {
                $with += array_intersect_key($names, array_flip($group));
            }
        }

        unset($with[$id]);
        $rows[] = $row($with ? lang(array('string' => '{var:1}, one widget with {var:2}', 'vars' => array($name, implode(', ', $with)))) : $name, $link($id));
    }

    if (count($names) > count($rows)) {
        $rows[] = $row(lang(array('string' => '{var:1} more', 'vars' => pg_format_number(count($names) - count($rows), 0))));
    }

    if ($groups) {
        $rows[] = $row(lang('Pages with one widget open together. To open only one, first choose "Make a copy for this page" on its widget.'));
    }

    return $rows;
}

/**
 * The line of System Status. A page in the Recycle Bin is left out.
 *
 * @return array|null count and rows, null while there is nothing to say
 */
function pg_record_access_status()
{
    $mark = pg_config_text(PG_RECORD_ACCESS_ROW);
    $widgets = array();

    foreach ((array) (json_decode($mark, true)['pages'] ?? array()) as $ids) {
        $widgets += array_fill_keys(array_map('intval', (array) $ids), '');
    }

    if (!$widgets) {
        return null;
    }

    foreach ((array) db_items("SELECT id, system_region_config FROM shared_components WHERE id IN (" . implode(', ', array_keys($widgets)) . ")") as $row) {
        $widgets[(int) $row['id']] = json_decode((string) $row['system_region_config'], true)['access_control'] ?? '';
    }

    $told = pg_record_access_told($mark, $widgets, time());

    if ($told) {
        $told = array_intersect_key($told, array_flip(array_map('intval', (array) db_values("SELECT page_id FROM page
            WHERE (page_id IN (" . implode(', ', array_map('intval', array_keys($told))) . "))" . pg_designer_not_binned_sql('page_folder')))));
    }

    if (!$told) {
        return null;
    }

    return array('count' => count($told), 'rows' => pg_record_access_rows($told, pg_record_access_names(array_keys($told)), function ($id) {
        $href = pg_page_edit_url_by_id($id);

        return ($href === '') ? '' : OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $href;
    }));
}
