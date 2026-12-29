<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The records of the site that only the lists "Records that point at the
 * record" (form_record.children, widgets_lists_tree.php) lead a visitor to:
 * a sub-category drawn inside its category's row, an article listed on its
 * category's page. sitemap.xml (get_sitemap_info.php) and the site search
 * (site_search.php) take the records of the list widgets themselves; both
 * take these from pg_sw_tree_reach().
 *
 * Loaded on demand by those two.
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
 * The tree lists of a widget's nodes, each with the tree lists of its rows.
 * A node whose condition cannot be read is drawn nowhere, so neither are its
 * lists. Another list's rows are not looked into. Pure.
 *
 * @param array $nodes  tree nodes: a record's template, or a list's row
 * @param bool  $in_row whether $nodes stand in a tree list's row
 * @param array $conds  the conditions of the nodes around them
 * @return array[] arg, limit, order, conds (pg_sw_cond_specs() each), nodes
 */
function pg_sw_tree_reach_lists($nodes, $in_row = false, $conds = array())
{
    $out = array();

    foreach (is_array($nodes) ? $nodes : array() as $node) {
        if (!is_array($node)) {
            continue;
        }

        $type = isset($node['type']) ? (string) $node['type'] : '';
        $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
        $children = (isset($node['children']) && is_array($node['children'])) ? $node['children'] : array();

        if ($type === 'shared_ref' || !$children) {
            continue;
        }

        if (pg_sw_list_is_sourced($node)) {
            $spec = pg_sw_list_spec($props);

            if (is_array($spec) && ($spec['source'] === 'form_record.children')) {
                $out[] = array(
                    'arg'   => $spec['arg'],
                    'limit' => $spec['limit'],
                    'order' => $spec['order'],
                    'conds' => $conds,
                    'nodes' => pg_sw_tree_reach_lists($children, true),
                );
            }

            continue;
        }

        $own = $conds;

        // A root or a main loop is drawn whatever its condition says, as
        // _render_tree_node() draws it.
        if (!in_array($type, array('root', 'loop_area', 'recipient_loop_area'), true)) {
            $flag = (isset($props['_bindings']['eo_visible_if']) && is_string($props['_bindings']['eo_visible_if'])) ? $props['_bindings']['eo_visible_if'] : '';

            if ($in_row && isset(pg_sw_list_row_flags('form_record.children')[$flag])) {
                $own[] = array('join' => 'all', 'conds' => array(array('token' => '__' . $flag, 'op' => 'not_empty', 'operand' => '')));
            }

            $cond = (pg_sw_cond_present($props) && !pg_sw_cond_holds_required($node)) ? pg_sw_cond_specs($props) : null;

            if ($cond === false) {
                continue;
            }

            if ($cond !== null) {
                $own[] = $cond;
            }
        }

        $out = array_merge($out, pg_sw_tree_reach_lists($children, $in_row, $own));
    }

    return $out;
}

/**
 * The parts of a page tree that stand outside the record view they belong
 * to (props.partOf, widgets_parts_anywhere.php): shared id => nodes. Pure.
 *
 * @param mixed $node
 * @return array
 */
function pg_sw_tree_reach_parts($node)
{
    if (!is_array($node)) {
        return array();
    }

    $sid = pg_sw_away_of($node);

    if ($sid > 0) {
        return pg_sw_away_read_only($node) ? array($sid => array($node)) : array();
    }

    $out = array();

    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
        foreach (pg_sw_tree_reach_parts($child) as $part_sid => $nodes) {
            $out[$part_sid] = array_merge(isset($out[$part_sid]) ? $out[$part_sid] : array(), $nodes);
        }
    }

    return $out;
}

/**
 * Whether every condition around a list holds. $values: token => text, or
 * null for one that is not known here (a statistic, a date as the page
 * writes it): such a test never holds, so the list's records are left out.
 * Pure.
 *
 * @param array    $conds  as pg_sw_tree_reach_lists() gives them
 * @param callable $values function (token) => string|null
 * @return bool
 */
function pg_sw_tree_reach_holds($conds, $values)
{
    foreach ($conds as $cond) {
        $tests = array();

        foreach ($cond['conds'] as $test) {
            $value = call_user_func($values, strtolower($test['token']), $test['op']);

            if ($value !== null) {
                $tests[] = array($test['op'], pg_sw_cond_text($value), $test['operand']);
            } elseif ($cond['join'] !== 'any') {
                return false;
            }
        }

        if (!$tests || !pg_sw_cond_eval_all($cond['join'], $tests)) {
            return false;
        }
    }

    return true;
}

/**
 * The children the page reads for the records it lists together, by record:
 * at most $max of each field in record order, as
 * _pg_sw_list_tree_records() cuts them. Never the record itself, and each
 * child once. Pure.
 *
 * @param int[] $keys    records of one form
 * @param array $records id => reference_code, address_name
 * @param array $indexes per field: name => child ids
 * @param int   $max
 * @return array record id => child ids
 */
function pg_sw_tree_reach_children($keys, $records, $indexes, $max)
{
    $out = array();

    foreach ($indexes as $index) {
        $found = array();
        $all = array();

        foreach ($keys as $key) {
            foreach (array('address_name', 'reference_code') as $column) {
                $name = (string) $records[$key][$column];

                foreach (($name !== '' && isset($index[$name])) ? $index[$name] : array() as $id) {
                    $all[$id] = $id;

                    if ($id !== (int) $key) {
                        $found[$key][$id] = $id;
                    }
                }
            }
        }

        if (count($all) > $max) {
            sort($all);
            $all = array_flip(array_slice($all, 0, $max));
        }

        foreach ($found as $key => $ids) {
            $ids = array_intersect_key($ids, $all);
            sort($ids);

            foreach ($ids as $id) {
                $out[$key][$id] = $id;
            }
        }
    }

    return $out;
}

/**
 * The child ids of each record by the field $arg names, in any form.
 *
 * @param array  $reach pg_sw_tree_reach()'s state
 * @param int[]  $keys
 * @param string $arg
 * @return array record id => child ids
 */
function _pg_sw_tree_reach_read(&$reach, $keys, $arg)
{
    $forms = array();
    $out = array();

    foreach ($keys as $key) {
        $forms[$reach['records'][$key]['form']][$key] = $key;
    }

    foreach ($forms as $form => $ids) {
        if (!isset($reach['fields'][$form][$arg])) {
            $reach['fields'][$form][$arg] = array();

            foreach (_pg_sw_list_tree_fields($form, $arg, false) as $field) {
                $reach['fields'][$form][$arg][] = (int) $field['id'];

                // Every record that names another one in the field, once.
                if (isset($reach['indexes'][$field['id']])) {
                    continue;
                }

                $index = array();

                foreach (_pg_sw_list_tree_records($field['page_id'], $field['id'], "fd.data != ''", 0, $reach['titles']) as $row) {
                    $id = (int) $row['id'];

                    foreach (pg_coll_ref_codes($row['ref']) as $name) {
                        $index[$name][$id] = $id;
                    }

                    unset($row['ref'], $row['page']);
                    $reach['records'][$id] = array('form' => (int) $field['page_id']) + $row;
                }

                $reach['indexes'][$field['id']] = $index;
            }
        }

        $indexes = array_intersect_key($reach['indexes'], array_flip($reach['fields'][$form][$arg]));
        $out += pg_sw_tree_reach_children($ids, $reach['records'], $indexes, pg_sw_list_tree_max_rows());
    }

    return $out;
}

/**
 * Whether the conditions of a list hold for the record or row it stands in.
 *
 * @param array $reach pg_sw_tree_reach()'s state
 * @param array $conds
 * @param array $item  id, and at (its place) and of (the rows beside it) in
 *                     a tree list's row
 * @return bool
 */
function _pg_sw_tree_reach_open(&$reach, $conds, $item)
{
    if (!$conds) {
        return true;
    }

    $record = $reach['records'][$item['id']];

    // In a row, its own values; the values of the record around the lists are
    // not carried this far.
    if (isset($item['of'])) {
        $row = pg_sw_list_tree_row($record, _pg_sw_list_tree_page($record['form'])) + pg_sw_finish_position_values($item['at'], $item['of']);
        unset($row['submitted_form_id']);

        return pg_sw_tree_reach_holds($conds, function ($token) use ($row) {
            return isset($row[$token]) ? (string) $row[$token] : null;
        });
    }

    $fields = isset($reach['values'][$item['id']]) ? $reach['values'][$item['id']] : array();
    $options = isset($reach['options'][$record['form']]) ? $reach['options'][$record['form']] : array();

    foreach ($options ? $conds : array() as $c => $cond) {
        foreach ($cond['conds'] as $t => $test) {
            $conds[$c]['conds'][$t]['operand'] = pg_cf_option_operand_today($options, $test['token'], $test['operand']);
        }
    }

    return pg_sw_tree_reach_holds($conds, function ($token, $op) use ($fields) {
        if (isset($fields[$token])) {
            $type = $fields[$token]['type'];

            return (in_array($type, array('date', 'date and time', 'time'), true) && !in_array($op, array('empty', 'not_empty'), true))
                ? null : $fields[$token]['data'];
        }

        // A field the record left empty; the page's own values are not
        // known here.
        return (strpos($token, '__') === 0 || isset(pg_sw_standard_fields()[$token])) ? null : '';
    });
}

/**
 * The renamed options of a form (pg_cf_option_tokens()), read once.
 *
 * @param array $reach pg_sw_tree_reach()'s state
 * @param int   $form
 */
function _pg_sw_tree_reach_options(&$reach, $form)
{
    if (!isset($reach['options'][$form])) {
        $reach['options'][$form] = pg_cf_option_tokens(array_filter(pg_sw_filter_form_fields($form), function ($field) {
            return !empty($field['rules']);
        }));
    }
}

/**
 * The field values the conditions around the first level read, 500 records a
 * query.
 *
 * @param array   $reach pg_sw_tree_reach()'s state
 * @param array[] $lists
 * @param int[]   $ids
 */
function _pg_sw_tree_reach_values(&$reach, $lists, $ids)
{
    $wanted = false;

    foreach ($lists as $list) {
        $wanted = $wanted || $list['conds'];
    }

    foreach ($wanted ? array_chunk(array_diff($ids, array_keys($reach['values'])), 500) : array() as $chunk) {
        $reach['values'] += array_fill_keys($chunk, array());
        require_once PG_FUNCTIONS_DIR . '/includes/fn/form_option_answers.php';

        foreach ($chunk as $id) {
            _pg_sw_tree_reach_options($reach, (int) $reach['records'][$id]['form']);
        }

        $reach['values'] = pg_sw_index_form_data(pg_cf_option_rows_today(db_items(
            "SELECT form_data.form_id, form_data.data, form_data.name AS data_name, form_fields.name AS field_name,
                    form_fields.label AS field_label, form_fields.type AS field_type, form_fields.wysiwyg AS field_wysiwyg,
                    form_fields.page_id AS field_page_id,"
                    . (pg_schema_has('form_fields', 'rules') ? " form_fields.rules AS field_rules," : "") . "
                    files.name AS file_name
             FROM form_data
             LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
             LEFT JOIN files ON form_data.file_id = files.id
             WHERE form_data.form_id IN (" . implode(', ', $chunk) . ")
             ORDER BY form_data.id"))) + $reach['values'];
    }
}

/**
 * Follows tree lists down, at most the four levels a page draws
 * (pg_sw_lists_expand()), and marks every record they draw in
 * $reach['drawn'].
 *
 * @param array   $reach  pg_sw_tree_reach()'s state
 * @param array[] $lists  pg_sw_tree_reach_lists()
 * @param array[] $groups the records one page draws together: items (id, at,
 *                        of) each
 * @param int     $level
 */
function _pg_sw_tree_reach_walk(&$reach, $lists, $groups, $level = 0)
{
    if ($level >= 4) {
        return;
    }

    foreach ($lists as $list) {
        $next = array();

        foreach ($groups as $group) {
            $open = array();

            foreach ($group as $item) {
                if (_pg_sw_tree_reach_open($reach, $list['conds'], $item)) {
                    $open[] = $item['id'];
                }
            }

            $children = $open ? _pg_sw_tree_reach_read($reach, array_unique($open), $list['arg']) : array();
            $below = array();

            foreach ($open as $id) {
                $rows = array();

                foreach (isset($children[$id]) ? $children[$id] : array() as $child) {
                    $record = $reach['records'][$child];
                    $title = isset($record['title']) ? trim((string) $record['title']) : '';
                    $rows[] = array(($title !== '') ? $title : (string) $record['reference_code'], $child);
                }

                $rows = pg_sw_list_order($rows, $list['order'], $list['limit']);

                foreach ($rows as $at => $row) {
                    $reach['drawn'][$row[1]] = $row[1];
                    $below[] = array('id' => $row[1], 'at' => $at, 'of' => count($rows));
                }
            }

            if ($below && $list['nodes']) {
                $next[] = $below;
            }
        }

        if ($next) {
            _pg_sw_tree_reach_walk($reach, $list['nodes'], $next, $level + 1);
        }
    }
}

/**
 * The records a filter clause lets through, noted in the state.
 *
 * @param array $reach pg_sw_tree_reach()'s state
 * @param int   $form
 * @param array $filter pg_sw_record_filter_clause()
 * @return int[]
 */
function _pg_sw_tree_reach_listed(&$reach, $form, $filter)
{
    $ids = array();

    foreach ($filter['closed'] ? array() : (array) db_items(
        "SELECT forms.id, forms.reference_code, forms.address_name
         FROM forms
         " . $filter['join'] . "
         WHERE forms.page_id = '" . (int) $form . "' AND forms.complete = 1
             " . $filter['where'] . "
         ORDER BY forms.id") as $row) {
        $id = (int) $row['id'];
        $ids[$id] = $id;

        if (!isset($reach['records'][$id])) {
            $reach['records'][$id] = array('form' => (int) $form) + $row;
        }
    }

    return $ids;
}

/**
 * The records only tree lists lead to, on the record page of their form
 * (_pg_sw_list_tree_page(): a public page, under its filters). A tree list
 * counts in a list widget of a page in $hosts, for the records of that list,
 * and in the record view of a page in $record_pages, for the records in
 * $lists or found here that have their address there; so an article listed
 * on a sub-category's page is found through the sub-category. Every page is
 * a public one, and a widget that is not shown to everyone alike is left
 * out. What a tree does not draw is not found: past its limits, or below a
 * record that is not drawn.
 *
 * The queries depend on the widgets and the reference fields, never on the
 * number of records (but for conditions around a list: one a 500 records).
 *
 * @param array   $hosts        page id => anything: pages whose lists count
 * @param array   $record_pages page id => anything: pages whose records count
 * @param array[] $lists        the record lists the caller reads itself:
 *                              page_id (their record page), form, list and
 *                              view (the two widgets' settings), and
 *                              where: SQL that narrows the list further
 * @return array[] id => id, reference_code, address_name,
 *                 last_modified_timestamp, form, page_id and page_name (the
 *                 record page), pretty
 */
function pg_sw_tree_reach($hosts, $record_pages, $lists)
{
    $widgets = array();

    foreach ((array) db_items(
        "SELECT id, tree_json, system_region_config FROM shared_components
         WHERE system_region_config LIKE '%\"regionType\":%' AND tree_json LIKE '%form_record.children%'
         ORDER BY id") as $row) {
        $widgets[(int) $row['id']] = $row;
    }

    // Tree lists standing on the page, outside the record view they are a
    // part of.
    $parts = array();
    $tree_sql = pg_page_tree_sql_expr();

    foreach ((array) db_items(
        "SELECT page.page_id, $tree_sql AS tree FROM page
         INNER JOIN style ON page.page_style = style.style_id
         WHERE $tree_sql LIKE '%form_record.children%'") as $row) {
        $found = pg_sw_tree_reach_parts(json_decode((string) $row['tree'], true));

        if ($found) {
            $parts[(int) $row['page_id']] = $found;
        }
    }

    if (!$widgets && !$parts) {
        return array();
    }

    // The pages of a widget that are on the site and open to everyone.
    $closed = pg_page_off_site_folder_ids();
    $open_pages = function ($sid, $among) use ($closed) {
        $index = pg_sw_widget_page_index();
        $out = array();

        foreach (pg_sw_pick_widget_pages($index['pages'], $index['by_sid'], array($sid)) as $page) {
            if (isset($among[(int) $page['page_id']]) && !in_array((int) $page['page_folder'], $closed, true)
                && (get_access_control_type((int) $page['page_folder']) === 'public')) {
                $out[] = (int) $page['page_id'];
            }
        }

        return $out;
    };

    $roots = array();
    $views = array();
    $add_view = function ($sid, $page_id, $tree_lists) use (&$views) {
        foreach (pg_sw_page_widgets($page_id) as $widget) {
            $cfg = $widget['cfg'];

            if (((int) $widget['id'] !== (int) $sid) || (($cfg['regionType'] ?? '') !== 'form_item_view')) {
                continue;
            }

            $form = pg_sw_form_widget_form_page_id($cfg);
            $first = pg_sw_page_widget($page_id, 'form_item_view', function ($other) use ($form) {
                return pg_sw_form_widget_form_page_id($other) === $form;
            });

            // The records of a page are those its first view of their form
            // lets through.
            if ($tree_lists && ($form > 0) && ((int) $first['id'] === (int) $sid)
                && pg_sw_form_widget_public($cfg) && !pg_sw_filters_compare_viewer(pg_sw_record_view_filters($cfg))) {
                $views[$page_id][$form] = array_merge($views[$page_id][$form] ?? array(), $tree_lists);
            }
        }
    };

    foreach ($widgets as $sid => $row) {
        $cfg = json_decode((string) $row['system_region_config'], true);
        $tree = json_decode((string) $row['tree_json'], true);
        $type = is_array($cfg) ? (string) ($cfg['regionType'] ?? '') : '';

        if (!is_array($tree)) {
            continue;
        }

        if ($type === 'form_item_view') {
            foreach ($open_pages($sid, $record_pages) as $page_id) {
                $add_view($sid, $page_id, pg_sw_tree_reach_lists(array($tree)));
            }
        } elseif (in_array($type, pg_sw_form_list_types(), true)) {
            $split = _split_widget_tree($tree);
            $tree_lists = pg_sw_tree_reach_lists(($split['loop_children'] !== null) ? $split['loop_children'] : array($tree));
            $form = pg_sw_form_widget_form_page_id($cfg);

            if ($tree_lists && ($form > 0) && pg_sw_form_widget_public($cfg)
                && !pg_sw_filters_compare_viewer(pg_sw_record_view_filters($cfg)) && $open_pages($sid, $hosts)) {
                $roots[] = array('form' => $form, 'cfg' => $cfg, 'lists' => $tree_lists);
            }
        }
    }

    foreach ($parts as $page_id => $found) {
        foreach ($found as $sid => $nodes) {
            if (in_array($page_id, $open_pages($sid, $record_pages), true)) {
                $add_view($sid, $page_id, pg_sw_tree_reach_lists($nodes));
            }
        }
    }

    if (!$roots && !$views) {
        return array();
    }

    // records: id => its row; titles: whether a list reads them (an order, a
    // condition); fields, indexes: what names a record, and its children by
    // name; values: field values for the conditions; drawn: the answer.
    $reach = array('records' => array(), 'titles' => true, 'fields' => array(), 'indexes' => array(), 'values' => array(), 'drawn' => array());
    $all_lists = array_column($roots, 'lists');

    foreach ($views as $forms) {
        $all_lists = array_merge($all_lists, array_values($forms));
    }

    $reach['titles'] = pg_sw_tree_reach_reads_titles(array_merge(array(), ...$all_lists));

    foreach ($roots as $root) {
        $ids = _pg_sw_tree_reach_listed($reach, $root['form'], pg_sw_record_filter_clause($root['form'], pg_sw_record_view_filters($root['cfg']), (int) ($root['cfg']['detail_page_id'] ?? 0)));
        _pg_sw_tree_reach_values($reach, $root['lists'], $ids);
        $items = array();

        foreach ($ids as $id) {
            $items[] = array('id' => $id);
        }

        // Records of one page of the list are read together; which stand on
        // which page of a longer list is not worked out here.
        $per_page = max(1, min(500, (int) ($root['cfg']['items_per_page'] ?? 10)));
        _pg_sw_tree_reach_walk($reach, $root['lists'], (count($items) <= $per_page) ? array($items) : array_chunk($items, 1));
    }

    // The records the caller lists itself, read where a tree needs them or
    // where they may be among those found.
    $listed = array();
    $read_list = function ($i) use (&$listed, &$reach, $lists) {
        if (!isset($listed[$i])) {
            $clause = pg_sw_list_record_filter_clause($lists[$i]['form'], $lists[$i]['list'], $lists[$i]['view'], (int) $lists[$i]['page_id']);
            $clause['where'] .= (string) ($lists[$i]['where'] ?? '');
            $listed[$i] = _pg_sw_tree_reach_listed($reach, $lists[$i]['form'], $clause);
        }

        return $listed[$i];
    };

    $shown = array();

    foreach ($lists as $i => $list) {
        if (isset($views[(int) $list['page_id']][(int) $list['form']])) {
            $shown[(int) $list['page_id']][(int) $list['form']] = ($shown[(int) $list['page_id']][(int) $list['form']] ?? array()) + $read_list($i);
        }
    }

    // The record pages, until none shows a record not yet followed.
    $done = array();
    $followed = array();

    do {
        foreach (array_diff_key($reach['drawn'], $followed) as $id) {
            $followed[$id] = $id;
            $form = (int) $reach['records'][$id]['form'];
            $page = _pg_sw_list_tree_page($form);

            if (isset($views[$page['page_id']][$form])) {
                $shown[$page['page_id']][$form][$id] = $id;
            }
        }

        $more = false;

        foreach ($shown as $page_id => $forms) {
            foreach ($forms as $form => $ids) {
                $ids = array_diff_key($ids, $done[$page_id][$form] ?? array());

                if (!$ids) {
                    continue;
                }

                $more = true;
                $done[$page_id][$form] = ($done[$page_id][$form] ?? array()) + $ids;
                $groups = array();

                foreach ($ids as $id) {
                    $groups[] = array(array('id' => $id));
                }

                _pg_sw_tree_reach_values($reach, $views[$page_id][$form], $ids);
                _pg_sw_tree_reach_walk($reach, $views[$page_id][$form], $groups);
            }
        }
    } while ($more);

    // Without the records whose page does not count, and those a list of the
    // caller has: each record is written once.
    $out = array();
    $forms = array();

    foreach ($reach['drawn'] as $id) {
        $record = $reach['records'][$id];
        $page = _pg_sw_list_tree_page($record['form']);

        if (isset($record_pages[$page['page_id']])) {
            $forms[$record['form']] = true;
            $out[$id] = array(
                'id'                      => $id,
                'reference_code'          => (string) $record['reference_code'],
                'address_name'            => (string) $record['address_name'],
                'last_modified_timestamp' => (int) ($record['last_modified_timestamp'] ?? 0),
                'form'                    => (int) $record['form'],
                'page_id'                 => (int) $page['page_id'],
                'page_name'               => (string) $page['page_name'],
                'pretty'                  => !empty($page['pretty']),
            );
        }
    }

    foreach ($lists as $i => $list) {
        if (isset($forms[(int) $list['form']])) {
            $out = array_diff_key($out, $read_list($i));
        }
    }

    ksort($out);

    return $out;
}

/**
 * Whether a list needs its records' titles: an order by title, or a
 * condition in a row. Reading them costs a look-up a record. Pure.
 *
 * @param array[] $lists pg_sw_tree_reach_lists()
 * @param bool    $in_row
 * @return bool
 */
function pg_sw_tree_reach_reads_titles($lists, $in_row = false)
{
    foreach ($lists as $list) {
        if (($in_row && $list['conds']) || (($list['limit'] > 0) && in_array($list['order'], array('az', 'za'), true))
            || pg_sw_tree_reach_reads_titles($list['nodes'], true)) {
            return true;
        }
    }

    return false;
}
