<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Filter of the Data widgets that read a workflow table
 * column, carried to the column's new type with its cells
 * (ws_wtable_column_retype()). A money column reads 500 as 5.00, so a
 * Filter left as typed would show other rows on the site. Each condition is
 * converted as a flow's is (ws_wtable_retype_condition()); one that does
 * not convert refuses the change while the widget stands on a page.
 *
 * The person changing the table may not open those pages: a page is named,
 * with what its Filter holds, only to whoever may open it in the panel, and
 * is otherwise counted.
 *
 * The first part is pure; the second reads and writes the widgets
 * (shared_components.system_region_config) inside the type change's
 * transaction.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype_flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_choices.php');

/**
 * A Data widget's settings with its Filter in the column's new type. A
 * widget that stands on no page of the site ($counts false) is converted as
 * far as it goes and refuses nothing; an amount money cannot keep is then
 * emptied rather than left to be read as another one, as in a rollup
 * (ws_wtable_retype_where()). Pure but for the site's decimal mark.
 *
 * @param array  $from     the column as it is: id, type, options
 * @param array  $to       type, options
 * @param int    $table_id
 * @param string $json     system_region_config
 * @param bool   $counts
 * @return array json (null when it stays as it is), faults (value, error), left (value: it names a status choice that goes and nothing takes its place)
 */
function ws_wtable_retype_widget($from, $to, $table_id, $json, $counts)
{
    $out = array('json' => null, 'faults' => array(), 'left' => array());
    // As objects: an empty object of the settings stays one.
    $config = json_decode((string) $json);

    if (!is_object($config) || !is_scalar($config->table ?? null) || ((int) $config->table !== (int) $table_id) || !is_array($config->where ?? null)) {
        return $out;
    }

    $changed = false;

    foreach ((array) ws_wtable_where_list(json_encode($config->where)) as $place => $condition) {
        if ((int) $condition['column'] !== (int) $from['id']) {
            continue;
        }

        $converted = ws_wtable_retype_condition($from, $to, $condition);
        $error = $converted['error'];
        $said = ws_wtable_retype_shown(trim((ws_wtable_where_operators()[$condition['op']] ?? '') . ' ' . ws_wtable_choice_said($from, $condition['value'])));

        if ($converted['left']) {
            $out['left'][] = array('value' => $said, 'error' => '');
            continue;
        }

        if (($error === '') && $converted['run']) {
            // No run fills a widget's Filter: the text stands for itself.
            $error = 'no_conversion';
        } elseif (($error === '') && ($condition['op'] !== '') && !in_array($converted['op'], ws_wtable_where_type_operators($to['type']), true)) {
            $error = 'operator';
        }

        if (($error !== '') && !$counts && ((string) $to['type'] === 'money')) {
            $converted = array('op' => $condition['op'], 'value' => '');
        } elseif ($error !== '') {
            if ($counts) {
                $out['faults'][] = array('value' => $said, 'error' => $error);
            }

            continue;
        }

        if (($converted['op'] !== $condition['op']) || ($converted['value'] !== $condition['value'])) {
            $config->where[$place]->op = $converted['op'];
            $config->where[$place]->value = $converted['value'];
            $changed = true;
        }
    }

    if ($changed) {
        $text = json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (is_string($text)) {
            $out['json'] = $text;
        } else {
            $out['faults'][] = array('value' => '', 'error' => 'no_conversion');
        }
    }

    return $out;
}

/**
 * A page a widget stands on, or what its Filter holds, as the person may
 * read it: all of it when they may open the page in the panel, else
 * nothing. A widget on no page is named by itself. Pure.
 *
 * @param array $page  page_id, page_name, binned, or widget (its name)
 * @param bool  $may
 * @param array $entry value, error; none for the page alone
 * @return array page_id, page, widget, binned, value, error
 */
function ws_wtable_retype_page_shown($page, $may, $entry = array())
{
    return array(
        'page_id' => $may ? (int) ($page['page_id'] ?? 0) : 0,
        'page'    => $may ? (string) ($page['page_name'] ?? '') : '',
        'widget'  => $may ? (string) ($page['widget'] ?? '') : '',
        'binned'  => $may && !empty($page['binned']),
        'value'   => $may ? (string) ($entry['value'] ?? '') : '',
        'error'   => $may ? (string) ($entry['error'] ?? '') : '',
    );
}

/**
 * The entries that are only counted: pages the person may not open. Pure.
 *
 * @param array[] $entries
 * @return int
 */
function ws_wtable_retype_pages_closed($entries)
{
    return count(array_filter((array) $entries, function ($entry) {
        return ($entry['page'] === '') && ($entry['widget'] === '');
    }));
}

/**
 * The entries in words, each line once: the page, then what its Filter
 * holds and why it does not convert. Those the person may not open are one
 * line at the end: their number, or, when they refuse the change, whom to
 * ask. Pure but for lang().
 *
 * @param array[] $entries
 * @param bool    $refused
 * @param int     $most
 * @return string[]
 */
function ws_wtable_retype_page_lines($entries, $refused = false, $most = 100)
{
    $lines = array();

    foreach ((array) $entries as $entry) {
        if (($entry['page'] === '') && ($entry['widget'] === '')) {
            continue;
        }

        $line = ($entry['page'] !== '') ? $entry['page']
            : lang(array('string' => 'The Data widget {var:1}, on no page', 'vars' => $entry['widget']));

        if ($entry['binned']) {
            $line .= ' (' . lang('Recycle Bin') . ')';
        }

        if ($entry['value'] !== '') {
            $line .= ': «' . $entry['value'] . '»';
        }

        if ($entry['error'] !== '') {
            $line .= ' · ' . ws_wtable_retype_reason_text($entry['error']);
        }

        $lines[$line] = $line;
    }

    $more = count($lines) - $most;
    $lines = array_slice(array_values($lines), 0, $most);

    if ($more > 0) {
        $lines[] = lang(array('string' => 'And {var:1} more.', 'vars' => $more));
    }

    $closed = ws_wtable_retype_pages_closed($entries);

    if ($closed > 0) {
        $lines[] = $refused ? lang('A page you cannot open: somebody who edits the site\'s pages has to look at it.')
            : lang(array('string' => 'Pages you cannot open: {var:1}', 'vars' => $closed));
    }

    return $lines;
}

/**
 * Why the type change stops for the widgets, else what stops it for the
 * flows ($flows_stop): what does not convert comes before any question, and
 * where the caller asks first (ask_flows, the panel) so does a page whose
 * Filter it would carry. Pure.
 *
 * @param array  $plan       faults, pages, left
 * @param mixed  $input      ask_flows
 * @param string $flows_stop ws_wtable_retype_flows_stop()
 * @return string $flows_stop | filters_not_converted | filters_carried
 */
function ws_wtable_retype_widgets_stop($plan, $input, $flows_stop)
{
    if (!empty($plan['faults']) && ($flows_stop !== 'flows_not_converted')) {
        return 'filters_not_converted';
    }

    return (($flows_stop === '') && (!empty($plan['pages']) || !empty($plan['left'])) && is_array($input) && !empty($input['ask_flows'])) ? 'filters_carried' : $flows_stop;
}

/* ---------------------------------------------------------------------------
   Store
   --------------------------------------------------------------------------- */

/**
 * May the person open the page in the panel? A page off the site as a draft
 * is asked by the folder it goes back to.
 *
 * @param array $viewer id, role
 * @param int   $page_id
 * @param int   $folder_id
 * @return bool
 */
function ws_wtable_retype_page_may($viewer, $page_id, $folder_id)
{
    $role = (int) ($viewer['role'] ?? 3);

    if ($role < 3) {
        return true;
    }

    if (((int) $page_id <= 0) || ((int) $folder_id <= 0)) {
        return false;
    }

    if (pg_page_is_draft($folder_id)) {
        $folder_id = pg_page_judged_folder($page_id, $folder_id);
    }

    return pg_folder_edit_access($folder_id, (int) ($viewer['id'] ?? 0), $role) == true;
}

/**
 * What the type change does to the Data widgets, and what it cannot: every
 * widget whose settings hold a Filter on the column, with the pages it
 * stands on, inside other components too. $lock holds the widgets, inside
 * the change's transaction. A widget on no page is named only to a designer.
 *
 * @param array $viewer
 * @param int   $table_id
 * @param array $from the column as it is
 * @param array $to   type, options
 * @param bool  $lock
 * @return array pages, faults, left (each as the person may read it), writes (id, name, json)
 */
function ws_wtable_retype_widgets_plan($viewer, $table_id, $from, $to, $lock = false)
{
    $plan = array('pages' => array(), 'faults' => array(), 'left' => array(), 'writes' => array());

    if (!pg_schema_has('shared_components', 'system_region_config')) {
        return $plan;
    }

    $widgets = array();

    foreach ((array) db_items("SELECT id, name, system_region_config FROM shared_components
        WHERE system_region_config LIKE '%\"where\"%' AND system_region_config LIKE '%\"table\"%' ORDER BY id") as $row) {
        // The first look finds the widgets concerned; only those are held.
        $strict = ws_wtable_retype_widget($from, $to, $table_id, (string) ($row['system_region_config'] ?? ''), true);

        if (($strict['json'] === null) && empty($strict['faults']) && empty($strict['left'])) {
            continue;
        }

        $row = $lock ? db_item("SELECT id, name, system_region_config FROM shared_components WHERE id = '" . (int) $row['id'] . "' FOR UPDATE") : $row;

        if (is_array($row)) {
            $widgets[(int) $row['id']] = $row;
        }
    }

    if (empty($widgets)) {
        return $plan;
    }

    $usage = pg_shared_component_usage(array_keys($widgets));
    $page_ids = array();

    foreach ($usage as $places) {
        $page_ids = array_merge($page_ids, array_map('intval', array_column($places, 'page_id')));
    }

    $folders = array();

    if (!empty($page_ids)) {
        foreach ((array) db_items("SELECT page_id, page_folder FROM page WHERE page_id IN (" . implode(',', array_unique($page_ids)) . ")") as $page) {
            $folders[(int) $page['page_id']] = (int) $page['page_folder'];
        }
    }

    foreach ($widgets as $id => $widget) {
        $config = json_decode((string) $widget['system_region_config'], true);
        // Settings of a widget that is another kind now: kept for the day it
        // is a Data widget again, but no page shows them.
        $shows = (($config['regionType'] ?? '') === 'data_view');
        $places = $shows ? (array) ($usage[$id] ?? array()) : array();
        $live = array_filter($places, function ($place) {
            return empty($place['binned']);
        });
        $carried = ws_wtable_retype_widget($from, $to, $table_id, (string) $widget['system_region_config'], !empty($live));
        $entries = array();

        foreach ($places as $place) {
            $may = ws_wtable_retype_page_may($viewer, (int) $place['page_id'], $folders[(int) $place['page_id']] ?? 0);

            // A page the person may not open is one entry, whatever it holds.
            foreach (empty($place['binned']) ? array('faults', 'left') : array() as $list) {
                foreach ($may ? $carried[$list] : array_slice($carried[$list], 0, 1) as $entry) {
                    $plan[$list][] = ws_wtable_retype_page_shown($place, $may, $entry);
                }
            }

            // Two widgets of one page are one page, counted once too.
            $entries[(int) $place['page_id'] . ':' . (string) $place['page_name']] = ws_wtable_retype_page_shown($place, $may);
        }

        if ($carried['json'] === null) {
            continue;
        }

        if ($shows && empty($places) && ((int) ($viewer['role'] ?? 3) <= 1)) {
            $entries['widget:' . $id] = ws_wtable_retype_page_shown(array('widget' => (string) $widget['name']), true);
        }

        $plan['pages'] += $entries;
        $plan['writes'][] = array('id' => $id, 'name' => (string) $widget['name'], 'json' => $carried['json']);
    }

    $plan['pages'] = array_values($plan['pages']);

    return $plan;
}

/**
 * Writes the widgets carried, inside the type change's transaction.
 *
 * @param array[] $writes ws_wtable_retype_widgets_plan()
 * @return array[]|null each widget as it was (id => row), null when a write failed
 */
function ws_wtable_retype_widgets_write($writes)
{
    $before = array();

    foreach ((array) $writes as $write) {
        $before[(int) $write['id']] = pg_audit_fetch('shared_components', (int) $write['id']);

        // db_q(): a failed write answers false, so the caller takes the whole
        // change back and says so; db() would end the request here.
        if (db_q("UPDATE shared_components SET system_region_config = ?, updated_at = ? WHERE id = ?", array($write['json'], time(), (int) $write['id'])) === false) {
            return null;
        }
    }

    return $before;
}

/**
 * Once the change is written: each widget in the audit trail, as a save of
 * its panel is, and in the Site Log, and the stored pages made old.
 *
 * @param array[] $writes ws_wtable_retype_widgets_plan()
 * @param array[] $before ws_wtable_retype_widgets_write()
 * @param array   $table  name
 * @param array   $column name
 */
function ws_wtable_retype_widgets_written($writes, $before, $table, $column)
{
    foreach ((array) $writes as $write) {
        pg_audit_record('update', 'shared_components', (int) $write['id'], (array) ($before[(int) $write['id']] ?? array()));
        $vars = array($write['name'], (string) $column['name'], (string) $table['name']);

        log_activity(((string) $column['type'] === 'status')
            ? lang(array('string' => 'Data widget ({var:1}): its Filter on the column {var:2} of the table {var:3} follows the rows of a choice taken away', 'vars' => $vars))
            : lang(array('string' => 'Data widget ({var:1}): its Filter on the column {var:2} of the table {var:3} was converted to the column\'s new type', 'vars' => $vars)), (string) ($_SESSION['sessionusername'] ?? ''));
    }

    // The workspace's own requests leave the stored pages alone.
    if (!empty($writes)) {
        pg_page_cache_mark_dirty();
    }
}
