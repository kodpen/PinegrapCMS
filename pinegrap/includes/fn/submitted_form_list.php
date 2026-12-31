<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The submitted forms list (view_submitted_forms.php) on the list table
 * driver (includes/fn/list_table.php), shared by the screen, its export and
 * delete-all paths, the driver's list_table_rows action and Delete Selected
 * (delete_submitted_forms.php, pg_submitted_form_list_selected_ids()).
 *
 * The filters live in the session (the screen copies its request into it):
 * the date range, the custom form or, with the advanced filters on, the
 * checked custom forms with their field filters and the other boxes, and a
 * search query. pg_submitted_form_list_filter() turns them into one FROM and
 * WHERE with bound values, together with the folder rule: a manager or above
 * sees every form, anybody else the forms whose custom form sits in a folder
 * they may edit (check_edit_access()). The screen used to read every
 * matching form and test that rule row by row; it is now part of the query,
 * so the rows can be read in batches.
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

/**
 * The custom forms the signed-in user may edit, by form name, the ones in the
 * Recycle Bin last and marked (pg_submitted_form_list_labels()).
 *
 * @param callable|null $include  decides from a row (page_id, folder_id)
 *                                whether a form is listed; null lists the
 *                                forms whose folder the user may edit
 * @return array list of array('id', 'name', 'binned')
 */
function pg_submitted_form_list_custom_forms($include = null)
{
    $rows = db_items(
        "SELECT
            page.page_id,
            page.page_name,
            page.page_folder as folder_id,
            custom_form_pages.form_name
        FROM page
        LEFT JOIN custom_form_pages ON page.page_id = custom_form_pages.page_id
        WHERE " . pg_form_page_sql('page') . "
        ORDER BY custom_form_pages.form_name, page.page_name");

    $bin_folders = function_exists('pg_recycle_bin_folder_ids') ? array_flip(pg_recycle_bin_folder_ids()) : array();
    // A draft form is judged by the folder it is published to.
    $judged = pg_page_draft_judged_folders();

    $forms = array();

    foreach ($rows as $row) {
        $row['judged_folder'] = $judged[(int) $row['page_id']] ?? $row['folder_id'];

        if (($include !== null) ? $include($row) : (check_edit_access($row['judged_folder']) == true)) {
            $binned = isset($bin_folders[(int) $row['folder_id']]);
            $page_name = (string) $row['page_name'];

            // A binned page carries a parked name; show the one it had.
            if ($binned) {
                require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
                $original = pg_recycle_parked_original($page_name, $row['page_id']);
                if ($original !== '') {
                    $page_name = $original;
                }
            }

            $forms[] = array(
                'id' => $row['page_id'],
                'form_name' => (string) $row['form_name'],
                'page_name' => $page_name,
                'binned' => $binned);
        }
    }

    return pg_submitted_form_list_labels($forms);
}

/**
 * The names the custom form pickers show. A site whose design was changed
 * keeps older forms with the same name, their pages in the Recycle Bin, so
 * a form name that appears more than once gets its page name, a binned form
 * gets ' [IN RECYCLE BIN]' as the other page pickers do, and the binned
 * forms go after the others (each group keeps its order). A name still
 * shared after that gets ' (#<id>)' on every form that has it.
 *
 * @param array $forms list of array('id', 'form_name', 'page_name', 'binned')
 * @return array list of array('id', 'name', 'binned', 'form_name',
 *               'page_name'), names not escaped
 */
function pg_submitted_form_list_labels($forms)
{
    $count = array();
    foreach ($forms as $form) {
        $base = ($form['form_name'] !== '') ? $form['form_name'] : $form['page_name'];
        $key = mb_strtolower($base, 'UTF-8');
        $count[$key] = ($count[$key] ?? 0) + 1;
    }

    $live = array();
    $binned = array();

    foreach ($forms as $form) {
        $base = ($form['form_name'] !== '') ? $form['form_name'] : $form['page_name'];
        $name = $base;

        if (($count[mb_strtolower($base, 'UTF-8')] > 1) && ($form['page_name'] !== '')) {
            $name .= ' — ' . $form['page_name'];
        }

        // The form and page names go along for the grouping by form name
        // (pg_submitted_form_list_groups()).
        $names = array('form_name' => (string) $form['form_name'], 'page_name' => (string) $form['page_name']);

        if (!empty($form['binned'])) {
            $binned[] = array('id' => $form['id'], 'name' => $name . ' [' . lang('IN RECYCLE BIN') . ']', 'binned' => true) + $names;
        } else {
            $live[] = array('id' => $form['id'], 'name' => $name, 'binned' => false) + $names;
        }
    }

    $labels = array_merge($live, $binned);

    // Forms whose form and page names are both equal (copies a template or
    // a changed design left in the Recycle Bin) still share a label: each
    // gets its form id.
    $label_count = array();
    foreach ($labels as $label) {
        $key = mb_strtolower($label['name'], 'UTF-8');
        $label_count[$key] = ($label_count[$key] ?? 0) + 1;
    }
    foreach ($labels as $index => $label) {
        if ($label_count[mb_strtolower($label['name'], 'UTF-8')] > 1) {
            $labels[$index]['name'] .= ' (#' . (int) $label['id'] . ')';
        }
    }

    return $labels;
}

/**
 * How many submitted forms each page holds, all of them, read in one query
 * (the Forms screen used to count once per custom form).
 *
 * @return array page id (string) => number of submitted forms
 */
function pg_submitted_form_list_counts()
{
    $counts = array();

    foreach (db_items("SELECT page_id, COUNT(*) AS number FROM forms GROUP BY page_id") as $row) {
        $counts[(string) $row['page_id']] = (int) $row['number'];
    }

    return $counts;
}

/**
 * The submitted forms whose page is not one of the custom forms the pickers
 * offer. A designed form sits on a page of the standard type, so emptying
 * the Recycle Bin deletes its page and keeps its submissions (only a custom
 * form page with submissions refuses to go), and a page whose design no
 * longer draws a form is not a form page any more. The list still shows
 * their rows, so the Forms screen's Custom Form filter offers each such
 * page on its own, to narrow, export or delete them. A manager or above
 * gets them all; anybody else those on a page in a folder they may edit,
 * as the list's folder rule has it.
 *
 * @param array $user         the viewer (validate_user())
 * @param array $custom_forms pg_submitted_form_list_custom_forms()'s answer
 * @param array $counts       pg_submitted_form_list_counts()'s answer
 * @return array pg_submitted_form_list_gone_labels()'s answer
 */
function pg_submitted_form_list_gone_forms($user, $custom_forms, $counts)
{
    $known = array();
    foreach ($custom_forms as $custom_form) {
        $known[(string) $custom_form['id']] = true;
    }

    $ids = array();
    foreach (array_keys($counts) as $id) {
        if (!isset($known[(string) $id])) {
            $ids[] = (string) $id;
        }
    }

    if (!$ids) {
        return array();
    }

    $marks = implode(', ', array_fill(0, count($ids), '?'));
    $pages = array();
    $names = array();

    $result = db_q("SELECT page_id, page_name, page_folder FROM page WHERE page_id IN ($marks)", $ids);
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $pages[(string) $row['page_id']] = $row;
    }

    $result = db_q("SELECT page_id, form_name FROM custom_form_pages WHERE page_id IN ($marks)", $ids);
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $names[(string) $row['page_id']] = (string) $row['form_name'];
    }

    $manager = isset($user['role']) && ((int) $user['role'] < 3);
    $forms = array();

    foreach ($ids as $id) {
        $page = $pages[$id] ?? null;

        if (!$manager && (($page === null) || !pg_page_edit_access($id, $page['page_folder']))) {
            continue;
        }

        $page_name = ($page === null) ? '' : (string) $page['page_name'];

        // A page in the Recycle Bin carries a parked name; show the one it had.
        if ($page_name !== '') {
            require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
            $original = pg_recycle_parked_original($page_name, $id);
            if ($original !== '') {
                $page_name = $original;
            }
        }

        $forms[] = array(
            'id' => $id,
            'form_name' => $names[$id] ?? '',
            'page_name' => $page_name,
            'page_exists' => ($page !== null));
    }

    return pg_submitted_form_list_gone_labels($forms, $custom_forms);
}

/**
 * The picker names of submitted forms whose page is not a form page: the
 * form's name (else the page's, else "Custom Form"), then ' [PAGE DELETED]'
 * when the page is gone or ' [NOT A FORM PAGE]' when it no longer holds a
 * form. A name equal to another one, of these or of $labels, gets
 * ' (#<id>)' as pg_submitted_form_list_labels() does. Pure.
 *
 * @param array $forms  list of array('id', 'form_name', 'page_name', 'page_exists')
 * @param array $labels the picker's other entries (array('id', 'name', ...))
 * @return array list of array('id', 'name', 'binned' => false, 'gone' => true),
 *               names not escaped, in the order of $forms
 */
function pg_submitted_form_list_gone_labels($forms, $labels = array())
{
    $gone = array();

    foreach ($forms as $form) {
        $base = (string) $form['form_name'];

        if ($base === '') {
            $base = ((string) $form['page_name'] !== '') ? (string) $form['page_name'] : lang('Custom Form');
        }

        $gone[] = array(
            'id' => (string) $form['id'],
            'name' => $base . ' [' . (!empty($form['page_exists']) ? lang('NOT A FORM PAGE') : lang('PAGE DELETED')) . ']',
            'binned' => false,
            'gone' => true);
    }

    $count = array();
    foreach (array_merge($labels, $gone) as $label) {
        $key = mb_strtolower($label['name'], 'UTF-8');
        $count[$key] = ($count[$key] ?? 0) + 1;
    }

    foreach ($gone as $index => $label) {
        if ($count[mb_strtolower($label['name'], 'UTF-8')] > 1) {
            $gone[$index]['name'] .= ' (#' . (int) $label['id'] . ')';
        }
    }

    return $gone;
}

/**
 * Every form the Forms screen's Custom Form filter offers, with the number
 * of submitted forms each holds: the custom forms the user may edit, then
 * the forms whose page is gone or no longer a form page. The screen and the
 * list's rows action settle the remembered form against this one list, so
 * a picked form of the second kind is kept on both.
 *
 * @param array $user the viewer (validate_user())
 * @return array array('forms' => list of array('id', 'name', 'binned'
 *               [, 'gone']), 'counts' => pg_submitted_form_list_counts())
 */
function pg_submitted_form_list_filter_forms($user)
{
    $custom_forms = pg_submitted_form_list_custom_forms();
    $counts = pg_submitted_form_list_counts();

    return array(
        'forms' => array_merge($custom_forms, pg_submitted_form_list_gone_forms($user, $custom_forms, $counts)),
        'counts' => $counts);
}

/**
 * The [All] entry's number: the submitted forms of every form offered,
 * which are the rows the list shows for [All] with no date limit. Pure.
 *
 * @param array $forms  pg_submitted_form_list_filter_forms()'s 'forms'
 * @param array $counts pg_submitted_form_list_counts()'s answer
 * @return int
 */
function pg_submitted_form_list_total($forms, $counts)
{
    $total = 0;

    foreach ($forms as $form) {
        $total += $counts[(string) $form['id']] ?? 0;
    }

    return $total;
}

/**
 * The options of a custom form picker built with output_field(): escaped
 * label => page id, every form its own option. The labels are the keys, so
 * a label that is still equal (two forms whose form and page names are the
 * same) gets the form id.
 *
 * @param array $custom_forms pg_submitted_form_list_custom_forms()'s answer
 * @return array
 */
function pg_submitted_form_list_options($custom_forms)
{
    $options = array();

    foreach ($custom_forms as $custom_form) {
        $label = h($custom_form['name']);
        if (isset($options[$label])) {
            $label .= ' (#' . (int) $custom_form['id'] . ')';
        }
        $options[$label] = $custom_form['id'];
    }

    return $options;
}

/**
 * The page ids a form pick names: one page id, or the page ids of one form
 * name joined with commas (the chooser's value for a name on several pages
 * and a box of the advanced filters' form list); a list holds several picks.
 * Positive whole numbers only, each once, in their order. Pure.
 *
 * @param mixed $value a pick or a list of picks
 * @return string[]
 */
function pg_submitted_form_list_page_ids($value)
{
    $ids = array();

    foreach ((array) $value as $pick) {
        if (!is_scalar($pick)) {
            continue;
        }

        foreach (explode(',', (string) $pick) as $id) {
            $id = trim($id);

            if ((preg_match('/^[1-9][0-9]*$/', $id) === 1) && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
    }

    return $ids;
}

/**
 * The form pickers' entries by form name: the page forms of one name (a form
 * widget standing on several pages) are one entry, named once and followed
 * by " · N pages" (the name as their first page writes it), whose value is
 * their page ids in ascending order joined
 * with commas. Names match by their trimmed text without case, as the form
 * widget and the dashboard match them; a form in the Recycle Bin joins only
 * the binned forms of its name, and a form without a name or whose page is
 * gone stays an entry of its own with its label. Entries keep the order of
 * their first page. Pure.
 *
 * @param array $forms pg_submitted_form_list_filter_forms()'s 'forms'
 * @return array list of array('id', 'name', 'binned', 'gone', 'page_ids')
 */
function pg_submitted_form_list_groups($forms)
{
    $groups = array();
    $index = array();

    foreach ($forms as $form) {
        $form_name = trim((string) ($form['form_name'] ?? ''));
        $key = 'p:' . $form['id'];

        if (empty($form['gone']) && ($form_name !== '')) {
            $key = (empty($form['binned']) ? 'l:' : 'b:') . mb_strtolower($form_name, 'UTF-8');
        }

        if (!isset($index[$key])) {
            $index[$key] = count($groups);
            $groups[] = array('form_name' => $form_name, 'forms' => array());
        }

        $groups[$index[$key]]['forms'][] = $form;
    }

    $entries = array();

    foreach ($groups as $group) {
        $first = $group['forms'][0];

        if (count($group['forms']) === 1) {
            $entries[] = array(
                'id' => (string) $first['id'],
                'name' => (string) $first['name'],
                'binned' => !empty($first['binned']),
                'gone' => !empty($first['gone']),
                'page_ids' => array((string) $first['id']));
            continue;
        }

        $ids = array_map('strval', array_column($group['forms'], 'id'));
        sort($ids, SORT_NUMERIC);

        // Named as its first page writes it, as the dashboard's "By form"
        // bar is (pg_dashboard_v2_forms_rows()).
        $form_name = $group['form_name'];
        $first_id = 0;

        foreach ($group['forms'] as $form) {
            if (($first_id === 0) || ((int) $form['id'] < $first_id)) {
                $first_id = (int) $form['id'];
                $form_name = trim((string) $form['form_name']);
            }
        }

        $name = $form_name . ' · ' . lang(array('string' => '{var:1} pages', 'vars' => count($ids)));

        if (!empty($first['binned'])) {
            $name .= ' [' . lang('IN RECYCLE BIN') . ']';
        }

        $entries[] = array(
            'id' => implode(',', $ids),
            'name' => $name,
            'binned' => !empty($first['binned']),
            'gone' => false,
            'page_ids' => $ids);
    }

    return $entries;
}

/**
 * The submitted forms of an entry of pg_submitted_form_list_groups(): its
 * pages' numbers added up. Pure.
 *
 * @param array $group  an entry of pg_submitted_form_list_groups()
 * @param array $counts pg_submitted_form_list_counts()'s answer
 * @return int
 */
function pg_submitted_form_list_group_total($group, $counts)
{
    $total = 0;

    foreach ($group['page_ids'] as $page_id) {
        $total += $counts[(string) $page_id] ?? 0;
    }

    return $total;
}

/**
 * The form chooser's entries with the picked one marked. A pick that is no
 * entry (a link naming one page of a form name, such as a submission's own
 * page) gets an entry of its own right after the entry holding its first
 * page, named with its pages' own labels, so the chooser shows what the list
 * holds. Pure.
 *
 * @param array  $groups pg_submitted_form_list_groups()'s answer
 * @param array  $forms  pg_submitted_form_list_filter_forms()'s 'forms'
 * @param string $picked the list's 'custom_form' (pg_submitted_form_list_defaults())
 * @return array $groups' entries with 'selected', and the pick's entry
 */
function pg_submitted_form_list_chooser($groups, $forms, $picked)
{
    $picked_ids = pg_submitted_form_list_page_ids($picked);
    sort($picked_ids, SORT_NUMERIC);

    $labels = array();
    foreach ($forms as $form) {
        $labels[(string) $form['id']] = (string) $form['name'];
    }

    $found = false;
    foreach ($groups as $index => $group) {
        $groups[$index]['selected'] = ($picked_ids && ($group['page_ids'] === $picked_ids));
        $found = $found || $groups[$index]['selected'];
    }

    if ($found || !$picked_ids) {
        return $groups;
    }

    $names = array();
    foreach ($picked_ids as $id) {
        if (isset($labels[$id])) {
            $names[] = $labels[$id];
        }
    }

    $entry = array('id' => implode(',', $picked_ids), 'name' => implode(', ', $names), 'binned' => false, 'gone' => false, 'page_ids' => $picked_ids, 'selected' => true);
    $out = array();
    $placed = false;

    foreach ($groups as $group) {
        $out[] = $group;

        if (!$placed && in_array($picked_ids[0], $group['page_ids'], true)) {
            $out[] = $entry;
            $placed = true;
        }
    }

    if (!$placed) {
        $out[] = $entry;
    }

    return $out;
}

/**
 * The page the list is narrowed to inside a form on several pages (the
 * "Page" filter, session key 'form_page'): one of the pages the list is
 * narrowed to, '' for all of them or when the list holds one page. Pure.
 *
 * @param array $state the list's session filters
 * @return string
 */
function pg_submitted_form_list_page_pick($state)
{
    $forms = pg_submitted_form_list_narrowed_forms($state);
    $page = pg_submitted_form_list_value($state, 'form_page');

    return ($forms && (count($forms) > 1) && in_array($page, $forms, true)) ? $page : '';
}

/**
 * The fields of the given form pages the advanced filters offer a box for
 * (not information blocks or uploads), with their form's name, in their
 * form's order.
 *
 * @param string[] $page_ids
 * @return array list of array('id', 'page_id', 'name', 'label', 'form_name',
 *               'type', 'rules', 'options' => list of array('label', 'value'))
 */
function pg_submitted_form_list_field_rows($page_ids)
{
    $page_ids = pg_submitted_form_list_page_ids($page_ids);

    if (!$page_ids) {
        return array();
    }

    $result = db_q(
        "SELECT
            form_fields.id,
            form_fields.page_id,
            form_fields.name,
            form_fields.label,
            form_fields.type,
            " . (pg_schema_has('form_fields', 'rules') ? 'form_fields.rules' : "'' AS rules") . ",
            custom_form_pages.form_name" . (pg_coll_ready() ? ",
            form_fields.collection_kind" : '') . "
        FROM form_fields
        LEFT JOIN custom_form_pages ON form_fields.page_id = custom_form_pages.page_id
        WHERE (form_fields.page_id IN (" . implode(', ', array_fill(0, count($page_ids), '?')) . "))
            AND (form_fields.type != 'information') AND (form_fields.type != 'file upload')
        ORDER BY form_fields.sort_order, form_fields.id",
        $page_ids);

    $fields = array();

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $fields[] = $row;
    }

    // The options the fields offer, for a filter that names one of them.
    $options = array();
    $result = db_q(
        "SELECT form_field_id, label, value
        FROM form_field_options
        WHERE page_id IN (" . implode(', ', array_fill(0, count($page_ids), '?')) . ")
        ORDER BY sort_order, id",
        $page_ids);

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $options[(string) $row['form_field_id']][] = array('label' => (string) $row['label'], 'value' => (string) $row['value']);
    }

    foreach ($fields as $index => $field) {
        $fields[$index]['options'] = $options[(string) $field['id']] ?? array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answers.php');

    return pg_form_answers_flagged($fields);
}

/**
 * The advanced filters' field boxes for the checked pages: one box per field
 * name of a form name, so the pages of one form share a box; a page without
 * a form name has its own boxes. A box is named after the field of the first
 * page (in $page_ids' order) that has it, form_field_<that id>, and its value
 * filters that field on every page of the box. Pure.
 *
 * @param string[] $page_ids the checked pages, in the list's order
 * @param array    $fields   pg_submitted_form_list_field_rows()'s answer
 * @return array list of array('id', 'page_id', 'name', 'label',
 *               'fields' => page id => field id, 'choices' => page id =>
 *               array('type', 'rules', 'options') of that field), and
 *               'reference' => true for a field that points at a
 *               collection's records, 'retired' => true for a question
 *               no page of the box asks any more
 */
function pg_submitted_form_list_field_boxes($page_ids, $fields)
{
    $boxes = array();
    $index = array();

    foreach ($page_ids as $page_id) {
        $page_id = (string) $page_id;

        foreach ($fields as $field) {
            if ((string) $field['page_id'] !== $page_id) {
                continue;
            }

            $form_name = trim((string) ($field['form_name'] ?? ''));
            $key = (($form_name !== '') ? 'n:' . mb_strtolower($form_name, 'UTF-8') : 'p:' . $page_id) . "\n" . (string) $field['name'];

            if (!isset($index[$key])) {
                $index[$key] = count($boxes);
                $boxes[] = array(
                    'id' => (string) $field['id'],
                    'page_id' => $page_id,
                    'name' => (string) $field['name'],
                    'label' => (string) $field['label'],
                    'fields' => array(),
                    'choices' => array());

                if (($field['collection_kind'] ?? '') === 'reference') {
                    $boxes[$index[$key]]['reference'] = true;
                }

                if (!empty($field['retired'])) {
                    $boxes[$index[$key]]['retired'] = true;
                }
            } elseif (empty($field['retired'])) {
                unset($boxes[$index[$key]]['retired']);
            }

            if (!isset($boxes[$index[$key]]['fields'][$page_id])) {
                $boxes[$index[$key]]['fields'][$page_id] = (string) $field['id'];
                $boxes[$index[$key]]['choices'][$page_id] = array(
                    'type' => (string) ($field['type'] ?? ''),
                    'rules' => (string) ($field['rules'] ?? ''),
                    'options' => $field['options'] ?? array());
            }
        }
    }

    return $boxes;
}

/**
 * The field filters as conditions by page: each box with a value asks every
 * page of the box for a stored value of its own field holding the text, or
 * being the option the text names (pg_submitted_form_list_named_option()).
 * Pure.
 *
 * @param array $boxes pg_submitted_form_list_field_boxes()'s answer
 * @param array $state the list's session filters
 * @return array page id => array('sql' => string[], 'params' => values)
 */
function pg_submitted_form_list_field_filters($boxes, $state)
{
    $filters = array();

    foreach ($boxes as $box) {
        $value = pg_submitted_form_list_value($state, 'form_field_' . $box['id']);

        if ($value === '') {
            continue;
        }

        foreach ($box['fields'] as $page_id => $field_id) {
            $condition = pg_submitted_form_list_field_condition($field_id, $value, !empty($box['reference']),
                pg_submitted_form_list_named_option($box['choices'][$page_id] ?? array(), $value),
                pg_submitted_form_list_stored_moment((string) ($box['choices'][$page_id]['type'] ?? ''), $value));

            if (!isset($filters[(string) $page_id])) {
                $filters[(string) $page_id] = array('sql' => array(), 'params' => array());
            }

            $filters[(string) $page_id]['sql'][] = $condition['sql'];
            $filters[(string) $page_id]['params'] = array_merge($filters[(string) $page_id]['params'], $condition['params']);
        }
    }

    return $filters;
}

/**
 * The label of a field's box in the advanced filters: the field's label as
 * the add and edit screens show it, its name when it has none. A long label
 * (a consent sentence) is cut to $limit characters; the title holds the
 * whole label and the name.
 *
 * @param string $label form_fields.label (may hold HTML from older forms)
 * @param string $name  form_fields.name
 * @param int    $limit
 * @return array('text' => shown text, 'title' => full text), not escaped
 */
function pg_submitted_form_list_field_label($label, $name, $limit = 60)
{
    $name = (string) $name;
    $label = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $label), ENT_QUOTES, 'UTF-8')));

    if ($label === '') {
        return array('text' => $name, 'title' => $name);
    }

    $text = $label;
    if (mb_strlen($label, 'UTF-8') > $limit) {
        $text = rtrim(mb_substr($label, 0, $limit - 1, 'UTF-8')) . '…';
    }

    return array('text' => $text, 'title' => ($label === $name) ? $name : $label . ' (' . $name . ')');
}

/**
 * Fills the list's session filters that are not set yet with their
 * defaults: every custom form, advanced filters off, no search, the last
 * modified date, the last month. A remembered custom form that is not in
 * $custom_forms (deleted, or out of the user's reach) goes back to every
 * form, and drops out of the advanced filters' checked forms. A date part
 * that is not a number of up to four digits is replaced too: the date math
 * throws a TypeError for one, and kept in the session it would break the
 * list for the rest of the session.
 *
 * @param array $custom_forms pg_submitted_form_list_custom_forms()'s answer
 * @param array $request      the request's values; the rows action passes
 *                            none, so it reads the range the screen kept
 * @return void
 */
function pg_submitted_form_list_defaults($custom_forms, array $request = array())
{
    $state = &$_SESSION['software']['forms']['view_submitted_forms'];

    $form_ids = array_map('strval', array_column($custom_forms, 'id'));

    // A remembered form that is gone or out of reach goes back to [All]. A
    // pick may name several pages (a form name, pg_submitted_form_list_groups()):
    // all of them have to be offered, and they are kept in ascending order.
    $picked = $state['custom_form'] ?? '[All]';
    $picked_ids = is_string($picked) ? pg_submitted_form_list_page_ids($picked) : array();
    sort($picked_ids, SORT_NUMERIC);
    $state['custom_form'] = ($picked_ids && !array_diff($picked_ids, $form_ids)) ? implode(',', $picked_ids) : '[All]';

    if (!isset($state['advanced_filters'])) {
        $state['advanced_filters'] = false;
    }

    if (!isset($state['query'])) {
        $state['query'] = '';
    }

    // The advanced filters start with the custom form the picklist had.
    if (($state['advanced_filters'] == true) && !isset($state['custom_forms'])) {
        $state['custom_forms'] = array();

        if ($state['custom_form'] == '[All]') {
            foreach ($custom_forms as $custom_form) {
                $state['custom_forms'][] = $custom_form['id'];
            }
        } else {
            $state['custom_forms'] = pg_submitted_form_list_page_ids($state['custom_form']);
        }
    }

    // The checked boxes become their pages (a form name's box holds several),
    // and gone forms leave them.
    if (isset($state['custom_forms']) && is_array($state['custom_forms'])) {
        $state['custom_forms'] = array_values(array_intersect(pg_submitted_form_list_page_ids($state['custom_forms']), $form_ids));
    }

    if (!isset($state['date_type'])) {
        $state['date_type'] = 'last modified';
    }

    // A month ago to today unless the user picked a range: the date parts
    // came in with the request before this call, so the screen passes it.
    $state = pg_list_period_state($state, $request, time());
}

/**
 * The list's session filters after the advanced filters' toggle link
 * (?advanced_filters=true|false): turned on from off, the forms ticked the
 * last time are dropped, so pg_submitted_form_list_defaults() ticks them again
 * from the form picked meanwhile. Kept, a form picked while the filters were
 * off was lost the moment they opened and the list changed to the old boxes.
 * Pure.
 *
 * A request that names the boxes itself (the dashboard's row for a form
 * name on several pages) keeps them.
 *
 * @param array $state      the list's session filters
 * @param mixed $value      the request's advanced_filters, null when not sent
 * @param bool  $boxes_sent the request carried custom_forms
 * @return array
 */
function pg_submitted_form_list_advanced_toggle(array $state, $value, $boxes_sent = false)
{
    if ($value === null) {
        return $state;
    }

    $on = ($value === 'true');

    if ($on && empty($state['advanced_filters']) && !$boxes_sent) {
        unset($state['custom_forms']);
    }

    $state['advanced_filters'] = $on;

    return $state;
}

/**
 * The folder rule as SQL: '' for a manager or above, else the folders the
 * user may edit (check_edit_access(), which also walks the parents), read
 * once instead of once per form.
 *
 * @param array $user the viewer (validate_user())
 * @return array array('sql' => condition or '', 'params' => values)
 */
function pg_submitted_form_list_access($user)
{
    if ((int) $user['role'] < 3) {
        return array('sql' => '', 'params' => array());
    }

    $folders = array();

    foreach (db_values("SELECT folder_id FROM folder") as $folder_id) {
        if (check_edit_access($folder_id) == true) {
            $folders[] = (int) $folder_id;
        }
    }

    return array('sql' => pg_page_judged_folder_sql($folders), 'params' => array());
}

/**
 * A value of the list's session filters as text, '' when unset or not text.
 *
 * @param array  $state
 * @param string $key
 * @return string
 */
function pg_submitted_form_list_value($state, $key)
{
    return (isset($state[$key]) && is_scalar($state[$key])) ? (string) $state[$key] : '';
}

/**
 * The list's FROM, WHERE and ORDER BY from the session filters, with their
 * values in the order the placeholders take them.
 *
 * @param array $user the viewer (validate_user())
 * @return array array('from', 'where', 'tables', 'condition', 'params',
 *               'order_by', 'sort_columns', 'sort_default', 'sort_levels',
 *               'date_type_column', 'start_timestamp')
 */
function pg_submitted_form_list_filter($user)
{
    $state = $_SESSION['software']['forms']['view_submitted_forms'] ?? array();
    $advanced = (($state['advanced_filters'] ?? false) == true);
    $date_type_column = (pg_submitted_form_list_value($state, 'date_type') == 'last modified') ? 'last_modified_timestamp' : 'submitted_timestamp';

    $start_timestamp = mktime(0, 0, 0, (int) $state['start_month'], (int) $state['start_day'], (int) $state['start_year']);
    $stop_timestamp = mktime(23, 59, 59, (int) $state['stop_month'], (int) $state['stop_day'], (int) $state['stop_year']);

    $conditions = array('(forms.' . $date_type_column . ' >= ?)', '(forms.' . $date_type_column . ' <= ?)');
    $params = array($start_timestamp, $stop_timestamp);

    if ($advanced) {
        $checked = pg_submitted_form_list_narrowed_forms($state);

        if ($checked) {
            $form_conditions = array();
            $data_conditions = array();
            $data_params = array();

            // A field box with a value asks for a stored value holding it, on
            // every checked page of its form name (the fields matched by name).
            $field_filters = pg_submitted_form_list_field_filters(
                pg_submitted_form_list_field_boxes($checked, pg_submitted_form_list_field_rows($checked)), $state);

            foreach ($checked as $custom_form) {
                $form_conditions[] = '(forms.page_id = ?)';
                $params[] = (string) $custom_form;

                if (isset($field_filters[(string) $custom_form])) {
                    $data_conditions[] = '(' . implode(' AND ', $field_filters[(string) $custom_form]['sql']) . ')';
                    $data_params = array_merge($data_params, $field_filters[(string) $custom_form]['params']);
                }
            }

            $conditions[] = '(' . implode(' OR ', $form_conditions) . ')';

            if ($data_conditions) {
                $conditions[] = '(' . implode(' OR ', $data_conditions) . ')';
                $params = array_merge($params, $data_params);
            }
        } else {
            // No custom form checked finds no form.
            $conditions[] = '(0 = 1)';
        }
    } elseif (pg_submitted_form_list_value($state, 'custom_form') != '[All]') {
        // One page, or the pages of a form name.
        $picked = pg_submitted_form_list_narrowed_forms($state);

        if (!$picked) {
            $picked = array(pg_submitted_form_list_value($state, 'custom_form'));
        }

        $conditions[] = (count($picked) === 1) ? '(forms.page_id = ?)' : '(forms.page_id IN (' . implode(', ', array_fill(0, count($picked), '?')) . '))';
        $params = array_merge($params, $picked);
    }

    // The Page filter inside a form on several pages.
    $page_pick = pg_submitted_form_list_page_pick($state);

    if ($page_pick !== '') {
        $conditions[] = '(forms.page_id = ?)';
        $params[] = $page_pick;
    }

    $query = pg_submitted_form_list_value($state, 'query');

    if ($query !== '') {
        $conditions[] = "(LOWER(CONCAT_WS(',',
            forms.reference_code,
            forms.address_name,
            forms.tracking_code,
            forms.affiliate_code,
            forms.http_referer,
            INET_NTOA(forms.ip_address),
            custom_form_pages.form_name,
            TRIM(CONCAT_WS(' ', contacts.first_name, contacts.last_name)),
            submitted_user.user_username,
            form_editor_user.user_username)) LIKE ?)";
        $params[] = pg_list_like_pattern(mb_strtolower($query));
    }

    if ($advanced) {
        $boxes = array(
            'reference_code' => 'forms.reference_code',
            'tracking_code'  => 'forms.tracking_code',
            'affiliate_code' => 'forms.affiliate_code',
            'http_referer'   => 'forms.http_referer',
            'ip_address'     => 'INET_NTOA(forms.ip_address)',
            'contact_name'   => "TRIM(CONCAT_WS(' ', contacts.first_name, contacts.last_name))",
            'username'       => 'submitted_user.user_username',
            'form_editor'    => 'form_editor_user.user_username',
            'member_id'      => 'contacts.member_id',
        );

        foreach ($boxes as $key => $column) {
            $value = pg_submitted_form_list_value($state, $key);

            if ($value !== '') {
                $conditions[] = '(' . $column . ' LIKE ?)';
                $params[] = pg_list_like_pattern($value);
            }
        }

        $status = pg_submitted_form_list_value($state, 'status');

        if ($status == 'incomplete') {
            $conditions[] = "(forms.complete = '0')";
        } elseif ($status == 'complete') {
            $conditions[] = "(forms.complete = '1')";
        }
    }

    $payment_condition = pg_submitted_form_list_payment_condition($state, pg_form_payment_ready());

    if ($payment_condition !== '') {
        $conditions[] = $payment_condition;
    }

    // The records of cancelled orders or of tickets given back
    // (includes/fn/order_made_state.php), in both views.
    $ticket_state = pg_submitted_form_list_ticket_state($state);

    if ($ticket_state !== '') {
        $conditions[] = pg_order_made_state_sql($ticket_state, (array) pg_submitted_form_list_narrowed_forms($state));
    }

    // The Unread filter (the main menu's Forms count): the submissions whose
    // bell row the viewer has not read, in the simple and the advanced view.
    if (pg_submitted_form_list_value($state, 'unread') === '1') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_unread.php');
        $conditions[] = pg_form_unread_condition((int) $user['id'], pg_notification_reads_available(), pg_notification_targets_available());
    }

    // The Not answered filter and the dashboard's "last 24 hours" chip
    // (pg_submitted_form_list_reply_conditions()).
    if ((pg_submitted_form_list_value($state, 'answered') === 'no') || in_array(pg_submitted_form_list_value($state, 'recent'), array('1', 'older'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

        $conditions = array_merge($conditions, pg_submitted_form_list_reply_conditions(
            $state, pg_submitted_form_list_none_waits($state), time(), pg_form_content_context()));
    }

    // What visitors sent, a filter only the dashboard's greeting sets.
    if (pg_submitted_form_list_value($state, 'sender') === 'visitors') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_visitor.php');
        $conditions[] = pg_form_visitor_sql();
    }

    $access = pg_submitted_form_list_access($user);

    if ($access['sql'] !== '') {
        $conditions[] = $access['sql'];
        $params = array_merge($params, $access['params']);
    }

    // The columns this list sorts by, in the order the table shows them.
    // pg_list_state() keeps the choice in the session as a code, so it
    // survives a language change, and falls back to the default for anything
    // else. The action's JSON body never fills $_REQUEST, so there it reads
    // the kept sort.
    $sort_columns = array(
        'custom_form'    => lang('Custom Form'),
        'reference_code' => lang('Reference Code'),
        'status'         => lang('Status'),
        'contact'        => lang('Contact'),
        'user'           => lang('User'),
        'form_editor'    => lang('Form Editor'),
        'submitted'      => lang('Submitted'),
        'last_modified'  => lang('Last Modified'),
    );

    $sort_default = array('sort' => 'last_modified', 'order' => 'desc');
    $list_state = pg_list_state('view_submitted_forms', $sort_columns, $sort_default);
    $sort_levels = $list_state['sorts'];

    // The contact is ordered by last name and then first name, both in the
    // level's direction, so it is handed to pg_list_order_by() as two levels.
    $order_levels = array();

    foreach ($sort_levels as $level) {
        if ($level['sort'] === 'contact') {
            $order_levels[] = array('sort' => 'contact_last_name', 'order' => $level['order']);
            $order_levels[] = array('sort' => 'contact_first_name', 'order' => $level['order']);
        } else {
            $order_levels[] = $level;
        }
    }

    // What each sort code orders by. Only codes pg_list_state() let through
    // reach pg_list_order_by(), and it writes nothing but these. The id last
    // keeps the pages from overlapping.
    $order_by = pg_list_order_by($order_levels, array(
        'custom_form'        => 'custom_form_pages.form_name',
        'reference_code'     => 'forms.reference_code',
        'status'             => 'forms.complete',
        'contact_last_name'  => 'contacts.last_name',
        'contact_first_name' => 'contacts.first_name',
        'user'               => 'submitted_user.user_username',
        'form_editor'        => 'form_editor_user.user_username',
        'submitted'          => 'forms.submitted_timestamp',
        'last_modified'      => 'forms.last_modified_timestamp',
    )) . ', forms.id asc';

    $tables = 'forms
            LEFT JOIN page ON forms.page_id = page.page_id
            LEFT JOIN custom_form_pages ON forms.page_id = custom_form_pages.page_id
            LEFT JOIN contacts ON forms.contact_id = contacts.id' . pg_contact_since_sql('forms', null) . '
            LEFT JOIN user AS submitted_user ON forms.user_id = submitted_user.user_id
            LEFT JOIN user AS last_modified_user ON forms.last_modified_user_id = last_modified_user.user_id
            LEFT JOIN user AS form_editor_user ON forms.form_editor_user_id = form_editor_user.user_id';

    // 'tables' and 'condition' are the same pieces without their keywords,
    // as the list table driver takes them (pg_submitted_form_list_source()).
    return array(
        'from' => 'FROM ' . $tables,
        'where' => 'WHERE ' . implode(' AND ', $conditions),
        'tables' => $tables,
        'condition' => implode(' AND ', $conditions),
        'params' => $params,
        'order_by' => $order_by,
        'sort_columns' => $sort_columns,
        'sort_default' => $sort_default,
        'sort_levels' => $sort_levels,
        'date_type_column' => $date_type_column,
        'start_timestamp' => $start_timestamp,
    );
}

/**
 * The list's ticket filter: the state asked for, '' for every record.
 *
 * @param array $state the list's session filters
 * @return string a code of pg_order_made_state_list()
 */
function pg_submitted_form_list_ticket_state($state)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_state.php');

    $value = pg_submitted_form_list_value($state, 'ticket_state');

    return isset(pg_order_made_state_list()[$value]) ? $value : '';
}

/**
 * The list's filter as the Summary and the exports count by it: without the
 * records of cancelled orders and of tickets given back, unless the ticket
 * filter asks for them or "With cancelled tickets" is on. The list and
 * Delete All Forms keep the filter itself.
 *
 * @param array $filter pg_submitted_form_list_filter()'s answer
 * @param array $state  the list's session filters
 * @return array the filter, 'left_out' true when such records are left out
 */
function pg_submitted_form_list_attendees($filter, $state)
{
    $filter['left_out'] = false;

    if ((pg_submitted_form_list_ticket_state($state) !== '') || (pg_submitted_form_list_value($state, 'cancelled_tickets') === '1')) {
        return $filter;
    }

    $sql = pg_order_made_state_sql('standing', (array) pg_submitted_form_list_narrowed_forms($state));

    if ($sql !== '') {
        $filter['condition'] .= ' AND ' . $sql;
        $filter['where'] .= ' AND ' . $sql;
        $filter['left_out'] = true;
    }

    return $filter;
}

/**
 * The toolbar's ticket filter and the switch "With cancelled tickets", both
 * '' while no order made a record of the forms listed and neither is set.
 *
 * @param array  $state the list's session filters
 * @param string $query what the toolbar's links carry
 * @return array select, switch (HTML)
 */
function pg_submitted_form_list_ticket_tools($state, $query)
{
    $picked = pg_submitted_form_list_ticket_state($state);
    $with = (pg_submitted_form_list_value($state, 'cancelled_tickets') === '1');

    if (($picked === '') && !$with && !pg_order_made_state_used((array) pg_submitted_form_list_narrowed_forms($state))) {
        return array('select' => '', 'switch' => '');
    }

    $options = '<option value="">[' . h(lang('All tickets')) . ']</option>';

    foreach (pg_order_made_state_list() as $code => $words) {
        $options .= '<option value="' . $code . '"' . (($code === $picked) ? ' selected="selected"' : '') . '>' . h($words[0]) . '</option>';
    }

    return array(
        'select' => '<div class="input-group input-group-sm w-auto">
            <label class="input-group-text" for="ticket_state" title="' . h(lang('Ticket')) . '"><i class="bi bi-ticket-perforated" aria-hidden="true"></i><span class="visually-hidden">' . h(lang('Ticket')) . '</span></label>
            <select id="ticket_state" aria-label="' . h(lang('Ticket')) . '" name="ticket_state" class="form-control" title="' . h(lang('Ticket')) . '" onchange="submit_form(\'advanced_filters_form\')">' . $options . '</select>
        </div>',
        'switch' => '<a class="pg-button pg-button-quiet pg-button-sm' . ($with ? ' active' : '') . '" role="button" aria-pressed="' . ($with ? 'true' : 'false') . '" title="'
            . h(lang('Count the records of cancelled orders and given back tickets in the Summary and the exports too')) . '" href="view_submitted_forms.php?cancelled_tickets=' . ($with ? '0' : '1') . h($query) . '">'
            . '<i class="bi bi-ticket-perforated" aria-hidden="true"></i>' . h(lang('With cancelled tickets')) . '</a>',
    );
}

/**
 * The Not answered filter's condition: a submission sent whole (a form the
 * submitter saved to finish later waits for nobody) that nobody answered
 * (pg_form_answered_sql()), on a form that is not content (the blog form or
 * a collection, pg_form_is_content(): its records are published, not
 * waiting for a reply) and that waits for a reply (its "Waits for a reply"
 * setting, else a text area field: pg_form_awaits_reply_sql()). Pure when
 * the context is given.
 *
 * @param array|null $context pg_form_content_context(); null reads it
 * @return string SQL without bound values
 */
function pg_submitted_form_list_unanswered_sql($context = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

    if (!is_array($context)) {
        $context = pg_form_content_context();
    }

    return "((forms.complete = '1') AND (NOT " . pg_form_answered_sql('forms') . ') AND (NOT ' . pg_form_content_sql('forms', $context) . ') AND ' . pg_form_awaits_reply_sql('forms', $context) . ')';
}

/**
 * The conditions of the Not answered filter and the dashboard's "last 24
 * hours" chip: with both on, the list shows the set the Next up card's Reply
 * row counts (pg_submitted_form_list_waiting()). Narrowed to forms none of
 * which waits for a reply, neither button is shown (view_submitted_forms.php), so a kept one is not
 * applied either, or it would hide rows with no way to take it off. Pure.
 *
 * @param array $state        the list's session filters
 * @param bool  $none_waits pg_submitted_form_list_none_waits()
 * @param int   $now
 * @param array $context      pg_form_content_context()
 * @return string[] SQL conditions without bound values
 */
function pg_submitted_form_list_reply_conditions($state, $none_waits, $now, array $context)
{
    if ($none_waits) {
        return array();
    }

    $conditions = array();

    if (pg_submitted_form_list_value($state, 'answered') === 'no') {
        $conditions[] = pg_submitted_form_list_unanswered_sql($context);
    }

    if (pg_submitted_form_list_value($state, 'recent') === '1') {
        $conditions[] = pg_submitted_form_list_recent_sql($now);
    } elseif (pg_submitted_form_list_value($state, 'recent') === 'older') {
        // The dashboard's line for what waits from before those 24 hours.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/older_waiting.php');
        $conditions[] = pg_older_forms_sql($now);
    }

    return $conditions;
}

/**
 * The form pages the list is narrowed to: the chosen custom form (one page,
 * or the pages of a form name), or the checked ones with the advanced
 * filters on; null for every form. Pure.
 *
 * @param array $state the list's session filters
 * @return string[]|null
 */
function pg_submitted_form_list_narrowed_forms($state)
{
    if (($state['advanced_filters'] ?? false) == true) {
        return (isset($state['custom_forms']) && is_array($state['custom_forms'])) ? pg_submitted_form_list_page_ids($state['custom_forms']) : array();
    }

    $form = pg_submitted_form_list_value($state, 'custom_form');

    if (($form === '') || ($form === '[All]')) {
        return null;
    }

    // A form name on several pages is their ids joined with commas.
    $ids = pg_submitted_form_list_page_ids($form);

    return $ids ? $ids : array($form);
}

/**
 * The forms whose rows the list holds, for the reply filters: the page
 * picked inside a form name on several pages (the Page filter), else the
 * forms the list is narrowed to; null for every form. Pure.
 *
 * @param array $state the list's session filters
 * @return string[]|null
 */
function pg_submitted_form_list_reply_forms($state)
{
    $page_pick = pg_submitted_form_list_page_pick($state);

    return ($page_pick !== '') ? array($page_pick) : pg_submitted_form_list_narrowed_forms($state);
}

/**
 * Is the list narrowed to forms none of which waits for a reply (content
 * forms, forms switched off or without a text area)? Then the Not answered
 * filter and its "Last 24 hours" chip are neither offered nor applied.
 *
 * @param array $state the list's session filters
 * @return bool
 */
function pg_submitted_form_list_none_waits($state)
{
    $forms = pg_submitted_form_list_reply_forms($state);

    if (!$forms) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

    foreach (pg_form_awaits_reply_facts($forms) as $facts) {
        if ($facts['waits']) {
            return false;
        }
    }

    return true;
}

/**
 * Is the list narrowed to content forms only? Then none of its rows waits
 * for a reply, and the Not answered filter is neither offered nor applied.
 *
 * @param array $state the list's session filters
 * @return bool
 */
function pg_submitted_form_list_content_only($state)
{
    $forms = pg_submitted_form_list_reply_forms($state);

    if (!$forms) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

    return count(pg_form_content_page_ids($forms)) === count(array_unique(array_map('intval', $forms)));
}

/**
 * The "last 24 hours" condition: submitted within a day of $now. The list's
 * date range is in whole days, so the dashboard's link sets this too. Pure.
 *
 * @param int $now
 * @return string SQL without bound values
 */
function pg_submitted_form_list_recent_sql($now)
{
    return '(forms.submitted_timestamp >= ' . ((int) $now - 86400) . ')';
}

/**
 * The submissions waiting for a reply, as the Next up card's Reply row
 * counts them: sent in the last 24 hours, not answered, on a form the viewer
 * may see (the list's folder rule).
 *
 * @param array $user the viewer (validate_user())
 * @param int   $now
 * @return array array('count' => int, 'oldest' => submitted timestamp or 0)
 */
function pg_submitted_form_list_waiting($user, $now)
{
    $access = pg_submitted_form_list_access($user);
    $conditions = array(pg_submitted_form_list_unanswered_sql(), pg_submitted_form_list_recent_sql($now));

    if ($access['sql'] !== '') {
        $conditions[] = $access['sql'];
    }

    $result = db_q(
        'SELECT COUNT(*) AS waiting, MIN(forms.submitted_timestamp) AS oldest
        FROM forms
        LEFT JOIN page ON forms.page_id = page.page_id
        WHERE ' . implode(' AND ', $conditions),
        $access['params']);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    return array('count' => (int) ($row['waiting'] ?? 0), 'oldest' => (int) ($row['oldest'] ?? 0));
}

/**
 * A stored answer as text, for a query over form_data: the row's value, or
 * the file's name where the answer is a file. The row of a signature or a
 * file upload holds only the file's id, its value is empty. A file whose
 * row is gone reads as no answer.
 *
 * @return string SQL
 */
function pg_submitted_form_answer_text_sql()
{
    return "IF(form_data.file_id > 0, COALESCE((SELECT files.name FROM files WHERE files.id = form_data.file_id), ''), form_data.data)";
}

/**
 * A text as the ways it is compared without case: the default lower case
 * and the Turkish one (I is a capital ı, İ a capital i), as the language of
 * a form's options is not known. A Greek final sigma is a sigma, and spaces
 * are folded. Pure.
 *
 * @param string $text
 * @return string[] two texts, the first of one compared with the first of
 *                  another, the second with the second
 */
function pg_submitted_form_list_case_forms($text)
{
    $text = trim((string) preg_replace('/\s+/u', ' ', (string) $text));
    $forms = array(
        str_replace("\u{0307}", '', mb_strtolower($text, 'UTF-8')),
        mb_strtolower(strtr($text, array('I' => "\u{0131}", "\u{0130}" => 'i')), 'UTF-8'),
    );

    return str_replace("\u{03C2}", "\u{03C3}", $forms);
}

/**
 * The option of a choice field a filter text names, by its value or its
 * text; null for any other text, which is searched inside the answers. An
 * option is often a part of another one ("Satisfied" of "Dissatisfied", 1
 * of 10), so a named one is asked for as itself.
 *
 * The same text wins over one that differs in case, and that over one where
 * ß is written ss, so of two options so alike the typed one is found. Two
 * options of one text are both named. The "Other" option is named by the
 * text it has and by those it had, and so is an option renamed since: it is
 * asked for by each value it had. Pure.
 *
 * @param array  $choice array('type', 'rules', 'options' => list of
 *                       array('label', 'value')) of the field
 * @param string $value  the filter text
 * @return array|null array('values' => the stored values that are the
 *                    option, 'starts' => what an "Other" answer with a text
 *                    starts with, 'others' => the other options' values)
 */
function pg_submitted_form_list_named_option($choice, $value)
{
    $value = trim((string) $value);

    if (($value === '') || !pg_cf_type_has_options((string) ($choice['type'] ?? ''))) {
        return null;
    }

    // What may be typed for each option, with the values it is stored as.
    $names = array();
    $stored = array();
    $earlier = array();

    foreach (pg_cf_option_earlier($choice) as $was => $is) {
        $earlier[$is][] = (string) $was;
    }

    foreach ((array) ($choice['options'] ?? array()) as $option) {
        $one = (string) ($option['value'] ?? '');

        if (trim($one) !== '') {
            $values = array_merge(array($one), $earlier[$one] ?? array());
            $stored = array_merge($stored, $values);
            $names[] = array('texts' => array_merge($values, array((string) ($option['label'] ?? ''))), 'values' => $values, 'starts' => array());
        }
    }

    $other = pg_cf_field_other($choice);

    if ($other !== null) {
        $labels = pg_cf_other_labels($other);
        $names[] = array('texts' => $labels, 'values' => $labels, 'starts' => array_map(function ($label) {
            return $label . ': ';
        }, $labels));
    }

    $sharp = function ($text) {
        return str_replace("\u{00DF}", 'ss', pg_submitted_form_list_case_forms($text));
    };
    $same = array(
        function ($a, $b) { return trim($a) === trim($b); },
        function ($a, $b) { return (bool) array_intersect_assoc(pg_submitted_form_list_case_forms($a), pg_submitted_form_list_case_forms($b)); },
        function ($a, $b) use ($sharp) { return (bool) array_intersect_assoc($sharp($a), $sharp($b)); },
    );

    foreach ($same as $is) {
        $values = array();
        $starts = array();

        foreach ($names as $name) {
            foreach ($name['texts'] as $text) {
                if ((trim($text) !== '') && $is($text, $value)) {
                    $values = array_merge($values, $name['values']);
                    $starts = array_merge($starts, $name['starts']);
                    break;
                }
            }
        }

        if ($values) {
            return array(
                'values' => array_values(array_unique($values)),
                'starts' => array_values(array_unique($starts)),
                'others' => array_values(array_unique(array_diff($stored, $values))),
            );
        }
    }

    return null;
}

/**
 * The condition a field's filter value puts on a submitted form: one of its
 * stored values holds the text, or is the option the text names. A
 * condition, not a join: a check box group
 * keeps one form_data row per ticked box, and a join listed and counted a
 * form once for every row the text matched. Pure.
 *
 * The database compares a value without case and, by its collation, without
 * accents ("schon" is "schön"), which keeps the answers of an option
 * respelled since; the answers that are exactly another option are left out.
 *
 * @param int    $field_id
 * @param string $value     the filter text
 * @param bool   $reference the field points at a collection's records: the
 *                          text may be in the title of the chosen one
 * @param array|null $named pg_submitted_form_list_named_option()'s answer
 * @param string $moment    pg_submitted_form_list_stored_moment()'s answer
 * @return array array('sql' => condition, 'params' => its values)
 */
function pg_submitted_form_list_field_condition($field_id, $value, $reference = false, $named = null, $moment = '')
{
    $field_id = (string) (int) $field_id;

    if ($named !== null) {
        $marks = function ($values) {
            return implode(', ', array_fill(0, count($values), '?'));
        };
        $is = '(form_data.data IN (' . $marks($named['values']) . '))' . str_repeat(' OR (form_data.data LIKE ?)', count($named['starts']));

        return array(
            'sql' => '(EXISTS (SELECT 1 FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = ?) AND (' . $is . ')'
                . ($named['others'] ? ' AND (CAST(form_data.data AS BINARY) NOT IN (' . $marks($named['others']) . '))' : '') . '))',
            'params' => array_merge(array($field_id), $named['values'], array_map(function ($start) {
                // The pattern of a text anywhere, without its first %.
                return substr(pg_list_like_pattern($start), 1);
            }, $named['starts']), $named['others']),
        );
    }

    $pattern = pg_list_like_pattern((string) $value);
    $sql = 'EXISTS (SELECT 1 FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = ?) AND (' . pg_submitted_form_answer_text_sql() . ' LIKE ?'
        . (($moment !== '') ? ' OR form_data.data LIKE ?' : '') . '))';
    $params = array($field_id, $pattern);

    if ($moment !== '') {
        $params[] = pg_list_like_pattern($moment);
    }

    if ($reference) {
        $sql .= ' OR ' . pg_submitted_form_list_reference_titles_sql('reference_field.id = ?') . ' AND (title_data.data LIKE ?))';
        $params[] = $field_id;
        $params[] = $pattern;
    }

    return array('sql' => '(' . $sql . ')', 'params' => $params);
}

/**
 * A date or a time typed into a question's box the way the list shows it, as
 * the answers store it: 26/12/2026 is 2026-12-26, 2:30 PM is 14:30. A date
 * alone finds the whole day of a date and time field. Pure.
 *
 * @param string $type  the question's form_fields.type
 * @param string $value the text in the box
 * @return string '' for another type, for a text that is no whole date or
 *                time, and for one typed as it is stored
 */
function pg_submitted_form_list_stored_moment($type, $value)
{
    $value = trim((string) $value);

    if (($type === 'time') && validate_time($value)) {
        $moment = prepare_form_data_for_input($value, 'time');
    } elseif (($type === 'date and time') && validate_date_and_time($value)) {
        $moment = prepare_form_data_for_input($value, 'date and time');
    } elseif ((($type === 'date') || ($type === 'date and time')) && validate_date($value)) {
        $moment = prepare_form_data_for_input($value, 'date');
    } else {
        return '';
    }

    return ($moment === $value) ? '' : (string) $moment;
}

/**
 * The titles of the records a submission's reference fields point at, as an
 * open subquery on forms.id: the caller adds its condition on
 * title_data.data and the closing parenthesis. The answer stored is the
 * record's reference code, which nobody searches by. Pure.
 *
 * @param string $field a condition on reference_field, '' for every
 *                      reference field of the form
 * @return string 'EXISTS (SELECT … WHERE …'
 */
function pg_submitted_form_list_reference_titles_sql($field = '')
{
    return "EXISTS (SELECT 1
        FROM form_data AS reference_data
        INNER JOIN form_fields AS reference_field ON (reference_field.id = reference_data.form_field_id) AND (reference_field.collection_kind = 'reference')" . (($field !== '') ? ' AND (' . $field . ')' : '') . "
        INNER JOIN forms AS referenced ON (referenced.reference_code = reference_data.data) AND (referenced.page_id = reference_field.reference_page_id)
        INNER JOIN form_data AS title_data ON (title_data.form_id = referenced.id)
        INNER JOIN form_fields AS title_field ON (title_field.id = title_data.form_field_id) AND (title_field.rss_field = 'title') AND (title_field.office_use_only = 0)
        WHERE (reference_data.form_id <=> forms.id) AND (reference_data.data != '')";
}

/**
 * The search box's columns: the row's text columns, everything answered in
 * the form (the visitor's address, phone number and message), the status
 * through its label. "Complete" is part of "Incomplete", so a word of it
 * finds both.
 *
 * Each answer is looked at by itself. One joined text of them
 * (GROUP_CONCAT()) is cut at the server's limit, MySQL's 1,024 bytes, and is
 * built again for each way a word may be spelled. The comparison with
 * forms.id is the null-safe one because MariaDB turns an EXISTS on a plain =
 * into a read of every answer of the site, also for a page of the list that
 * is full after a few rows.
 *
 * A phone number is found however it was typed into the form. Only a short
 * answer is read by its digits: without its spaces a message would run
 * numbers together that have nothing to do with each other.
 *
 * @param bool $references a form of the site points at a collection's
 *                         records: their titles are searched too
 * @return array array('columns', 'labels') for pg_list_search_where()
 */
function pg_submitted_form_list_search($references = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');

    return array(
        'columns' => array_merge(array(
            'custom_form_pages.form_name',
            'forms.reference_code',
            "TRIM(CONCAT_WS(' ', contacts.first_name, contacts.last_name))",
            'submitted_user.user_username',
            'last_modified_user.user_username',
            array('expr' => pg_phone_search_column('form_data.data'), 'in' => 'EXISTS (SELECT 1 FROM form_data WHERE (form_data.form_id <=> forms.id) AND (CHAR_LENGTH(form_data.data) <= 40)'),
            array('expr' => 'form_data.data', 'in' => 'EXISTS (SELECT 1 FROM form_data WHERE (form_data.form_id <=> forms.id)'),
        ), $references ? array(array('expr' => 'title_data.data', 'in' => pg_submitted_form_list_reference_titles_sql())) : array()),
        'labels' => array(array('expr' => 'forms.complete', 'labels' => array(1 => lang('Complete'), 0 => lang('Incomplete')))),
    );
}

/**
 * The submitted forms list's columns for the list table driver, in the
 * order the table shows them, each with the SQL it sorts by (the sort codes
 * the screen kept before, so a kept sort still applies). The custom form's
 * name comes first: it is the link to the form. The contact sorts by last
 * name, then first name.
 *
 * @param bool $payment whether the forms table has the fee columns
 *                      (pg_form_payment_ready()): adds the Payment column
 * @param bool $edit    whether the list has quick edit: Status and Form
 *                      Editor are fields then
 * @param bool $page    whether the list holds several form pages (a form
 *                      name on several pages): adds the Page column
 * @return array key => spec, as pg_list_table_columns() takes them
 */
function pg_submitted_form_list_columns($payment = false, $edit = false, $page = false)
{
    $columns = array(
        'custom_form' => array('heading' => lang('Custom Form'), 'width' => '16rem', 'kind' => 'link', 'sort' => 'custom_form_pages.form_name'),
        'reference_code' => array('heading' => lang('Reference Code'), 'width' => '10rem', 'sort' => 'forms.reference_code', 'card' => true),
        'status' => array('heading' => lang('Status'), 'width' => '8rem', 'kind' => 'badge', 'sort' => 'forms.complete', 'editable' => 'select', 'card' => true),
        'contact' => array('heading' => lang('Contact'), 'width' => '12rem', 'sort' => "TRIM(CONCAT_WS(' ', contacts.last_name, contacts.first_name))", 'card' => true),
        'user' => array('heading' => lang('User'), 'width' => '10rem', 'sort' => 'submitted_user.user_username'),
        'form_editor' => array('heading' => lang('Form Editor'), 'width' => '10rem', 'sort' => 'form_editor_user.user_username', 'editable' => 'text'),
        'submitted' => array('heading' => lang('Submitted'), 'width' => '12rem', 'kind' => 'date', 'sort' => 'forms.submitted_timestamp', 'card' => true),
        'last_modified' => array('heading' => lang('Last Modified'), 'width' => '12rem', 'kind' => 'date', 'sort' => 'forms.last_modified_timestamp'),
        'actions' => array('heading' => lang('Action'), 'width' => '5.5rem', 'kind' => 'actions'),
    );

    // The cells the submitted form screen changes are fields only on a list
    // with quick edit (includes/fn/submitted_form_list_edit.php).
    if (!$edit) {
        foreach ($columns as $key => $column) {
            unset($columns[$key]['editable']);
        }
    }

    // The page a submission came from, right after the form's name. Not
    // sorted: the kept sort codes stay the screen's own.
    if ($page) {
        $columns = pg_submitted_form_list_insert_after($columns, 'custom_form', 'page', array('heading' => lang('Page'), 'width' => '12rem'));
    }

    if (!$payment) {
        return $columns;
    }

    // The fee of a designed form (includes/fn/form_payments.php), right
    // after Status. Not sorted: the kept sort codes stay the screen's own.
    return pg_submitted_form_list_insert_after($columns, 'status', 'payment', array('heading' => lang('Payment'), 'width' => '7rem', 'kind' => 'badge'));
}

/**
 * The list's columns with "Was this helpful?" counted, Yes and No right
 * before Action. Not sorted: the kept sort codes stay the screen's own.
 * Pure.
 *
 * @param array $columns pg_submitted_form_list_columns()
 * @return array
 */
function pg_submitted_form_list_vote_columns($columns)
{
    $out = array();

    foreach ($columns as $key => $column) {
        if ($key === 'actions') {
            $out['helpful_yes'] = array('heading' => lang('Helpful: Yes'), 'width' => '7rem', 'kind' => 'number');
            $out['helpful_no'] = array('heading' => lang('Helpful: No'), 'width' => '7rem', 'kind' => 'number');
        }

        $out[$key] = $column;
    }

    return $out;
}

/**
 * The rows with their Yes and No counts (pg_kb_vote_counts()), one read for
 * the batch, the cells right before Action as in
 * pg_submitted_form_list_vote_columns().
 *
 * @param array $rows pg_submitted_form_list_rows()
 * @return array
 */
function pg_submitted_form_list_vote_cells($rows)
{
    $ids = array();

    foreach ($rows as $row) {
        $ids[] = (int) $row['id'];
    }

    $counts = pg_kb_vote_counts($ids);

    foreach ($rows as $i => $row) {
        $record = isset($counts[(int) $row['id']]) ? $counts[(int) $row['id']] : null;
        $cells = array();

        foreach ($row['cells'] as $key => $cell) {
            if ($key === 'actions') {
                // The file writes the count; none is an empty cell, as shown.
                $cells['helpful_yes'] = pg_list_cell_export(pg_list_cell(pg_kb_vote_count_cell($record, 'yes')), 'number', ((int) ($record['yes'] ?? 0) > 0) ? (int) $record['yes'] : null);
                $cells['helpful_no'] = pg_list_cell_export(pg_list_cell(pg_kb_vote_count_cell($record, 'no')), 'number', ((int) ($record['no'] ?? 0) > 0) ? (int) $record['no'] : null);
            }

            $cells[$key] = $cell;
        }

        $rows[$i]['cells'] = $cells;
    }

    return $rows;
}

/**
 * The submitted forms list as the list table driver's source
 * (includes/fn/list_table.php), for the screen, the rows action and Delete
 * Selected (delete_submitted_forms.php) alike. It is the screen's gate too
 * (validate_forms_access(): a manager or above, or a user who manages
 * forms). The filters are the ones the page was drawn with ('list_tab',
 * includes/fn/list_tab.php), else the ones kept in the session.
 *
 * @param array $user   the signed-in user
 * @param array $params the list's parameters: 'list_tab'
 * @return array|null pg_list_table_source(), or null when the user may not
 *                    open the list
 */
function pg_submitted_form_list_source($user, $params)
{
    if (!is_array($user) || !isset($user['role']) || !is_numeric($user['role'])
        || (((int) $user['role'] > 2) && (($user['manage_forms'] ?? false) != true))) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_tab.php');

    $tab = pg_list_tab_state('view_submitted_forms', $params['list_tab'] ?? '');

    if ($tab === null) {
        return pg_submitted_form_list_kept_source($user);
    }

    // The filter picked last, maybe in another tab, stays the kept one.
    $kept = $_SESSION['software']['forms']['view_submitted_forms'] ?? array();
    $_SESSION['software']['forms']['view_submitted_forms'] = $tab;

    try {
        return pg_submitted_form_list_kept_source($user);
    } finally {
        $_SESSION['software']['forms']['view_submitted_forms'] = $kept;
    }
}

/**
 * The list's source by the filters in the session, for a user who may open
 * the list (pg_submitted_form_list_source()).
 *
 * @param array $user the signed-in user
 * @return array pg_list_table_source()
 */
function pg_submitted_form_list_kept_source($user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

    // The same forms the screen's filter offers, so a picked form whose page
    // is gone is kept here too.
    $filter_forms = pg_submitted_form_list_filter_forms($user);
    pg_submitted_form_list_defaults($filter_forms['forms']);
    $filter = pg_submitted_form_list_filter($user);
    $payment = pg_form_payment_ready();

    // Every form on the list is one the viewer manages (the gate above and
    // the folder rule of the filter), so the list always has quick edit.
    $quick_edit = pg_submitted_form_quick_edit_columns();

    // Narrowed to one collection, the list counts each record's answers to
    // "Was this helpful?" (includes/fn/kb_votes.php).
    // Narrowed to several pages (a form name), the list shows each row's page.
    $state = $_SESSION['software']['forms']['view_submitted_forms'] ?? array();
    $list_tab = pg_list_tab_keep('view_submitted_forms', $state);
    $narrowed = pg_submitted_form_list_narrowed_forms($state);
    $page_column = ($narrowed && (count($narrowed) > 1) && (pg_submitted_form_list_page_pick($state) === ''));
    $columns = pg_submitted_form_list_columns($payment, true, $page_column);
    $kb_votes = (pg_kb_vote_list_form($_SESSION['software']['forms']['view_submitted_forms'] ?? array()) > 0);

    if ($kb_votes) {
        $columns = pg_submitted_form_list_vote_columns($columns);
    }

    // Narrowed to one form, its answers are columns too, hidden until the
    // viewer shows one and read only then (pg_submitted_form_answer_cells()).
    $answers = pg_submitted_form_answer_fields(pg_submitted_form_list_one_form($state, pg_submitted_form_list_groups($filter_forms['forms'])));
    $columns = pg_submitted_form_answer_columns($columns, $answers);

    // Narrowed to forms whose records are audited (content forms and forms
    // the site map lists), each record's own SEO score
    // (includes/fn/seo_record.php) beside the form's name, as the Pages
    // list has it; a click opens its analysis in the Details panel.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');
    $seo = pg_seo_record_screen_shows((array) pg_submitted_form_list_reply_forms($state));
    $tables = $filter['tables'];

    if ($seo) {
        require_once(PG_FUNCTIONS_DIR . '/seo.php');

        $columns = pg_submitted_form_list_insert_after($columns, 'custom_form', 'seo', pg_list_table_seo_column('seo_record.seo_score'));
        $tables .= '
            LEFT JOIN seo_record ON seo_record.submitted_form_id = forms.id';
    }

    return pg_list_table_source(array(
        'list' => 'view_submitted_forms',
        'records' => 'form',
        'columns' => $columns,
        'from' => $tables,
        'where' => $filter['condition'],
        'params' => $filter['params'],
        'id' => 'forms.id',
        'id_order' => 'asc',
        'select' => "forms.id,
            forms.complete,
            custom_form_pages.form_name,
            forms.reference_code,
            contacts.id as contact_id,
            contacts.first_name AS contact_first_name,
            contacts.last_name AS contact_last_name,
            contacts.business_country AS contact_country,
            forms.user_id AS submitted_user_id,
            submitted_user.user_username as submitted_username,
            form_editor_user.user_username as form_editor_username,
            forms.submitted_timestamp,
            forms.last_modified_user_id,
            last_modified_user.user_username as last_modified_username,
            forms.last_modified_timestamp,
            " . pg_form_answered_sql('forms') . " AS answered" . ($page_column ? ',
            forms.page_id,
            page.page_name' : '') . ($payment ? ',
            forms.order_id,
            forms.paid_at,
            ' . pg_form_payment_ended_sql('forms') . ' AS fee_ended' : '') . ($seo ? ',
            seo_record.seo_score,
            seo_record.seo_flags,
            COALESCE(seo_record.seo_checked_at, 0) AS seo_checked_at' : ''),
        'search' => pg_submitted_form_list_search(pg_coll_ready() && (bool) db_value("SELECT id FROM form_fields WHERE collection_kind = 'reference' LIMIT 1")),
        'levels' => $filter['sort_levels'],
        'params_out' => array('list_tab' => $list_tab),
        // A whole-list selection leaves out the forms submitted after it.
        'created' => 'forms.submitted_timestamp',
        'rows' => function ($records) use ($user, $quick_edit, $kb_votes) {
            $rows = pg_submitted_form_list_rows($user, $records, $quick_edit);

            return $kb_votes ? pg_submitted_form_list_vote_cells($rows) : $rows;
        },
        'lazy' => function ($ids, $keys) use ($answers) {
            return pg_submitted_form_answer_cells(array_intersect_key($answers, array_flip($keys)), $ids);
        },
        // The status and the form editor change in place, written by the
        // list's own screen as the submitted form screen writes them.
        'edit' => array('url' => 'view_submitted_forms.php?list_tab=' . rawurlencode($list_tab), 'columns' => $quick_edit),
    ));
}

/**
 * The forms a bulk action (Delete Selected, Form Editor, Status) acts on: the
 * selection the list table driver
 * posted (JSON), read with the list's own query and rights.
 *
 * @param array $user      the signed-in user
 * @param mixed $selection the posted selection, JSON
 *                         (pg_list_table_selection_parse())
 * @return array|false|null form ids (empty when nothing or nothing
 *                          reachable was selected), false when the query
 *                          failed, null when the selection holds more than
 *                          10,000 forms
 */
function pg_submitted_form_list_selected_ids($user, $selection)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    $selection = pg_list_table_selection_parse(is_string($selection) ? json_decode($selection, true) : null, time());

    if ($selection === null) {
        return array();
    }

    $source = pg_submitted_form_list_source($user, array());

    if ($source === null) {
        return array();
    }

    $selected = pg_list_table_selected_ids($source, $selection);

    if ($selected === false) {
        return false;
    }

    return $selected['more'] ? null : $selected['ids'];
}

/**
 * The list's rows for a batch of forms.
 *
 * @param array $user    the viewer (validate_user())
 * @param array $records records of the list's read (pg_submitted_form_list_source())
 * @param array $quick_edit the quick edit fields (pg_submitted_form_quick_edit_columns()),
 *                          empty for none
 * @return array rows as pg_list_table_page() hands them on
 */
function pg_submitted_form_list_rows($user, $records, array $quick_edit = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_state.php');

    $contacts_access = (validate_contacts_access($user, true) == true);
    $tickets = pg_order_made_states(array_column($records, 'id'));
    $rows = array();

    // edit_contact.php also wants a role-3 viewer's contact in one of their
    // contact groups, so each row asks for its own contact.
    foreach ($records as $record) {
        $record['contact_name'] = pg_person_name($record['contact_first_name'], $record['contact_last_name'], $record['contact_country']);
        $record['ticket'] = pg_order_made_state_pill($tickets[(int) $record['id']] ?? null);
        $row = pg_submitted_form_list_row($record, $contacts_access && pg_can_open_contact($user, $record['contact_id'], $contacts_access));
        $rows[] = $quick_edit ? pg_submitted_form_quick_cells($row, $record, $quick_edit) : $row;
    }

    return $rows;
}

/**
 * The Status cell's pills: Complete or Incomplete, how the ticket behind
 * the record stands (pg_order_made_state_pill()), and Answered
 * (pg_form_answered_sql(): a reply from the panel or a staff comment in the
 * conversation on the site). Pure but for lang().
 *
 * @param bool   $complete
 * @param bool   $answered
 * @param string $ticket   the ticket's pill, '' for none
 * @return string HTML
 */
function pg_submitted_form_list_status_html($complete, $answered, $ticket = '')
{
    $status = $complete
        ? '<span class="pg-pill pg-tone-teal">' . h(lang('Complete')) . '</span>'
        : '<span class="pg-pill pg-tone-amber">' . h(lang('Incomplete')) . '</span>';

    if ($ticket !== '') {
        $status .= ' ' . $ticket;
    }

    if ($answered) {
        $status .= ' <span class="pg-pill pg-tone-blue">' . h(lang('Answered')) . '</span>';
    }

    return $status;
}

/**
 * Who sent or changed a submitted form, for the words "by ...": the
 * account's name, or the number of an account deleted since. '' when no
 * account did it: a visitor who was not signed in sent, paid or corrected
 * the record, so the time stands alone. Not escaped. Pure.
 *
 * @param mixed $user_id  the id the record keeps, 0 for none
 * @param mixed $username the account's username, '' or null when none is found
 * @return string
 */
function pg_submitted_form_person($user_id, $username)
{
    if ((string) $username !== '') {
        return (string) $username;
    }

    return ((int) $user_id > 0) ? lang(array('string' => 'Deleted user #{var:1}', 'vars' => (int) $user_id)) : '';
}

/**
 * One row of the submitted forms list.
 *
 * @param array $row             a record of the list's read
 *                               (pg_submitted_form_list_source())
 * @param bool  $contacts_access whether the viewer may open this row's contact
 * @return array array('id', 'class', 'cells' => key => pg_list_cell(),
 *               'ref' => pg_list_table_ref())
 */
function pg_submitted_form_list_row($row, $contacts_access)
{
    $id = (int) $row['id'];
    $status = pg_submitted_form_list_status_html(!empty($row['complete']), !empty($row['answered']), (string) ($row['ticket'] ?? ''));

    $contact_name = '';

    if ($row['contact_id']) {
        $contact_name = (trim((string) $row['contact_name']) == '') ? '[' . lang('No Name') . ']' : (string) $row['contact_name'];
    }

    // contacts.id is NULL when the submission has no contact or it was
    // deleted: print nothing rather than an empty link.
    $contact = ($contacts_access && $row['contact_id'])
        ? '<a class="pg-link-secondary" href="edit_contact.php?id=' . h($row['contact_id']) . '">' . h($contact_name) . '</a>'
        : h($contact_name);

    $submitted_by = pg_submitted_form_person($row['submitted_user_id'] ?? 0, $row['submitted_username'] ?? '');
    $modified_by = pg_submitted_form_person($row['last_modified_user_id'] ?? 0, $row['last_modified_username'] ?? '');

    $edit_url = 'edit_submitted_form.php?id=' . $id;
    $name = trim($row['form_name'] . ' ' . $row['reference_code']);

    // The form's name opens it: a double-click or Enter on the row follows
    // it (data-pg-open).
    $cells = array(
        'custom_form' => pg_list_cell('<a class="pg-link-body-emphasis text-decoration-none" data-pg-open href="' . h($edit_url) . '">' . h(((string) $row['form_name'] !== '') ? $row['form_name'] : '[' . lang('No Name') . ']') . '</a>', 'chart_label'),
        'reference_code' => pg_list_cell(h($row['reference_code'])),
        'status' => pg_list_cell($status),
        'contact' => pg_list_cell($contact),
        'user' => pg_list_cell(h($row['submitted_username'] ?? '')),
        'form_editor' => pg_list_cell(h($row['form_editor_username'] ?? '')),
        'submitted' => pg_list_cell(pg_list_when($row['submitted_timestamp'], $submitted_by)),
        'last_modified' => pg_list_cell(pg_list_when($row['last_modified_timestamp'], $modified_by)),
    );

    // A record read with its page (a list narrowed to several pages) has the
    // Page cell, after the form's name as in pg_submitted_form_list_columns().
    if (array_key_exists('page_name', $row)) {
        $cells = pg_submitted_form_list_insert_after($cells, 'custom_form', 'page', pg_list_cell(h(pg_row_own_name((string) $row['page_name'], $row['page_id'] ?? 0))));
    }

    // A record read with its SEO score (a list narrowed to content forms)
    // has the SEO cell, after the form's name as in the source's columns.
    if (array_key_exists('seo_checked_at', $row)) {
        $cells = pg_submitted_form_list_insert_after($cells, 'custom_form', 'seo', pg_list_table_seo_cell('record', $id, $row));
    }

    // A record read with the fee columns (pg_form_payment_ready()) has the
    // Payment cell, after Status as in pg_submitted_form_list_columns().
    if (array_key_exists('order_id', $row)) {
        $cells = pg_submitted_form_list_insert_after($cells, 'status', 'payment', pg_list_cell(pg_submitted_form_list_payment_badge($row)));
    }

    // Edit, and the row menu with "Ask the assistant" (the row's tag, below).
    $cells['actions'] = pg_list_cell('<a class="pg-icon-button pg-icon-button-sm" title="' . h(lang('Edit')) . '" aria-label="' . h(lang(array('string' => 'Edit {var:1}', 'vars' => $name))) . '" href="' . h($edit_url) . '"><i class="bi bi-pencil" aria-hidden="true"></i></a> ' . pg_list_row_ask_menu(), 'align-middle text-nowrap action-buttons');

    // What "Export this view to Excel" writes: the moments from the record,
    // without the "by <user>" beside them. The tag is named as the
    // Workspace's # list names a form record: its form, then its code.
    return array('id' => $id, 'class' => '', 'cells' => pg_list_cells_export($cells, array(
        'submitted' => array('datetime', pg_list_export_time($row['submitted_timestamp'] ?? null)),
        'last_modified' => array('datetime', pg_list_export_time($row['last_modified_timestamp'] ?? null)),
    )), 'ref' => pg_list_table_ref('form', $id, trim((((string) $row['form_name'] !== '') ? $row['form_name'] : lang('Form')) . ' ' . $row['reference_code']), 'bi-ui-checks'));
}

/**
 * An array with one entry put right after a key (at the end when the key is
 * not there). Pure.
 *
 * @param array  $items
 * @param string $after the key to follow
 * @param string $key
 * @param mixed  $value
 * @return array
 */
function pg_submitted_form_list_insert_after($items, $after, $key, $value)
{
    $out = array();

    foreach ($items as $item_key => $item) {
        $out[$item_key] = $item;

        if ($item_key === $after) {
            $out[$key] = $value;
        }
    }

    $out[$key] = $value;

    return $out;
}

/**
 * The Payment badge of a record: nothing without a fee order, else Paid,
 * Unpaid, Refunded or Cancelled (pg_form_payment_state()). Pure.
 *
 * @param array $row a record with order_id, paid_at and fee_ended
 * @return string HTML
 */
function pg_submitted_form_list_payment_badge($row)
{
    $state = pg_form_payment_state($row);

    if ($state === 'paid') {
        return '<span class="pg-pill pg-tone-teal">' . h(lang('Paid')) . '</span>';
    }

    if ($state === 'unpaid') {
        return '<span class="pg-pill pg-tone-amber">' . h(lang('Unpaid')) . '</span>';
    }

    if ($state === 'refunded') {
        return '<span class="pg-pill pg-tone-gray">' . h(lang('Refunded')) . '</span>';
    }

    if ($state === 'cancelled') {
        return '<span class="pg-pill pg-tone-gray">' . h(lang('Cancelled')) . '</span>';
    }

    return '';
}

/**
 * The Unpaid filter's condition: the records whose fee order is not yet
 * paid, in the simple and the advanced view alike; '' when the filter is off
 * or the forms table has no fee columns. Pure.
 *
 * @param array $state the list's session filters
 * @param bool  $ready pg_form_payment_ready()
 * @return string SQL without bound values
 */
function pg_submitted_form_list_payment_condition($state, $ready)
{
    if (!$ready || (pg_submitted_form_list_value($state, 'payment') !== 'unpaid')) {
        return '';
    }

    return pg_form_payment_unpaid_where('forms');
}

/**
 * The fixed columns the export writes before the field columns, in order;
 * a quiz adds 'quiz_score' after them.
 *
 * @return array
 */
function pg_submitted_form_export_columns()
{
    return array('form_name', 'reference_code', 'status', 'address_name', 'tracking_code', 'affiliate_code', 'http_referer', 'ip_address', 'submitted', 'last_modified', 'member_id', 'form_editor');
}

/**
 * The field columns of a form's export, in the form's order: every field
 * but information blocks and uploads. Equal sort orders are settled by the
 * id, and the rows are printed against this one list
 * (pg_submitted_form_export_row()), so a heading and its values always
 * match.
 *
 * @param int|string|array $page_id the custom form's page, or the pages of
 *                                 a form name (pg_submitted_form_export_merge())
 * @return array list of array('id' => string, 'name' => string, 'ids' =>
 *               string[], 'label' => string, 'type' => string,
 *               'excel' => string)
 */
function pg_submitted_form_export_fields($page_id)
{
    $page_ids = pg_submitted_form_list_page_ids($page_id);

    if (!$page_ids) {
        return array();
    }

    $rows = array();
    $result = db_q(
        "SELECT id, page_id, name, label, type, " . (pg_schema_has('form_fields', 'rules') ? 'rules' : "'' AS rules") . (pg_coll_ready() ? ', collection_kind' : '') . "
        FROM form_fields
        WHERE (page_id IN (" . implode(', ', array_fill(0, count($page_ids), '?')) . ")) AND (type != 'information') AND (type != 'file upload')
        ORDER BY sort_order, id",
        $page_ids);

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = $row;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answers.php');

    return pg_submitted_form_export_merge($page_ids, pg_form_answers_flagged($rows));
}

/**
 * The export's field columns for the pages of one form name: the first
 * page's fields in its order, then each other page's fields whose name is
 * not a column yet. A column holds the ids of every page's field of that
 * name, so a record of any page fills it. Pure.
 *
 * @param string[] $page_ids the pages, in the list's order
 * @param array    $rows     form_fields rows (id, page_id, name, label,
 *                           type, rules, collection_kind) in each form's order
 * @return array list of array('id' => the first field's id, 'name', 'ids',
 *               'label' and 'type' of the first field, 'excel' => what the
 *               column holds: pg_submitted_form_export_type(), 'text' where
 *               the pages' fields differ), and 'retired' => true when no
 *               page asks the question any more, and 'types' => field id =>
 *               type where the pages' fields differ in it
 */
function pg_submitted_form_export_merge($page_ids, $rows)
{
    $fields = array();
    $index = array();
    $types = array();

    foreach ($page_ids as $page_id) {
        foreach ($rows as $row) {
            if ((string) $row['page_id'] !== (string) $page_id) {
                continue;
            }

            $name = (string) $row['name'];

            if (!isset($index[$name])) {
                $index[$name] = count($fields);
                $fields[] = array('id' => (string) $row['id'], 'name' => $name, 'ids' => array(), 'label' => (string) ($row['label'] ?? ''), 'type' => (string) ($row['type'] ?? ''), 'excel' => pg_submitted_form_export_type($row))
                    + (!empty($row['retired']) ? array('retired' => true) : array());
            } elseif ($fields[$index[$name]]['excel'] !== pg_submitted_form_export_type($row)) {
                $fields[$index[$name]]['excel'] = 'text';
            }

            if (empty($row['retired'])) {
                unset($fields[$index[$name]]['retired']);
            }

            $fields[$index[$name]]['ids'][] = (string) $row['id'];
            $types[$index[$name]][(string) $row['id']] = (string) ($row['type'] ?? '');
        }
    }

    foreach ($types as $place => $of) {
        if (count(array_unique($of)) > 1) {
            $fields[$place]['types'] = $of;
        }
    }

    return $fields;
}

/**
 * What a field's answers are in the Excel files: the number of a rating, a
 * scale or a Number field, a date, else text. A text box stays text whatever
 * was typed, so a phone number keeps its first 0. Pure.
 *
 * @param array $field a form_fields row (type, rules, collection_kind)
 * @return string 'number', 'date' or 'text', as pg_list_excel_capture() takes
 */
function pg_submitted_form_export_type($field)
{
    if (in_array($field['type'] ?? '', array('date', 'date and time'), true)) {
        return 'date';
    }

    if (pg_coll_field_kind($field['collection_kind'] ?? '', (string) ($field['type'] ?? '')) === 'number') {
        return 'number';
    }

    return in_array(pg_cf_field_kind($field)['is'], array('rating', 'scale'), true) ? 'number' : 'text';
}

/**
 * The Excel export's column types by place: the record's own columns, then
 * the fields. By place, not by heading: a field may be named "submitted".
 * Pure.
 *
 * @param bool  $quiz   whether the quiz score follows the record's columns
 * @param array $fields pg_submitted_form_export_fields()'s answer
 * @return string[] a type for every column
 */
function pg_submitted_form_export_types($quiz, $fields)
{
    $types = array();

    foreach (pg_submitted_form_export_columns() as $column) {
        $types[] = in_array($column, array('submitted', 'last_modified'), true) ? 'date' : 'text';
    }

    if ($quiz) {
        $types[] = 'number';
    }

    return array_merge($types, array_column($fields, 'excel'));
}

/**
 * One record's field cells for the export, one per column of $fields: the
 * field's stored values joined with ', ' (a check box group keeps a row per
 * ticked box), '' for a field the record has no value for. Values of a
 * field that is not a column are left out. Pure.
 *
 * @param array $fields pg_submitted_form_export_fields()'s answer
 * @param array $values field id => list of stored values
 * @return array list of strings, not CSV-escaped
 */
function pg_submitted_form_export_row($fields, $values)
{
    $cells = array();

    foreach ($fields as $field) {
        // A column of a form name holds a field of each page; a record has
        // values for its own page's one.
        $found = array();

        foreach ((isset($field['ids']) ? $field['ids'] : array($field['id'])) as $id) {
            if (isset($values[(string) $id])) {
                $found = array_merge($found, array_map('strval', (array) $values[(string) $id]));
            }
        }

        $cells[] = implode(', ', $found);
    }

    return $cells;
}

/**
 * The pages whose answers the list offers as columns: the list narrowed to
 * one page, to the pages of one form name or to the Page filter's pick;
 * none for every form or for several forms. Pure.
 *
 * @param array $state  the list's session filters
 * @param array $groups pg_submitted_form_list_groups()'s answer
 * @return string[]
 */
function pg_submitted_form_list_one_form($state, $groups)
{
    $pages = (array) pg_submitted_form_list_reply_forms($state);

    if (count($pages) < 2) {
        return $pages;
    }

    foreach ($groups as $group) {
        if (!array_diff($pages, $group['page_ids'])) {
            return $pages;
        }
    }

    return array();
}

/**
 * The answers the list offers as columns: the field columns of the export
 * (pg_submitted_form_export_fields(): no upload, no information block), so
 * the list never offers one the export leaves out.
 *
 * @param string[] $page_ids pg_submitted_form_list_one_form()'s answer
 * @return array column key => field of pg_submitted_form_export_fields()
 */
function pg_submitted_form_answer_fields($page_ids)
{
    $fields = array();

    foreach ($page_ids ? pg_submitted_form_export_fields($page_ids) : array() as $field) {
        $fields['answer_' . $field['id']] = $field;
    }

    return $fields;
}

/**
 * The list's columns with the answers right before Action, each headed by
 * its field's label. A heading the list has already (another field's label,
 * or "Status") is followed by the field's name. Pure.
 *
 * @param array $columns the list's column specs
 * @param array $fields  pg_submitted_form_answer_fields()
 * @return array
 */
function pg_submitted_form_answer_columns($columns, $fields)
{
    if (!$fields) {
        return $columns;
    }

    $used = array();
    $headings = array();

    foreach ($columns as $column) {
        $used[] = mb_strtolower($column['heading'], 'UTF-8');
    }

    foreach ($fields as $key => $field) {
        $headings[$key] = pg_submitted_form_list_field_label($field['label'], $field['name'], 40)['text'];
        $used[] = mb_strtolower($headings[$key], 'UTF-8');
    }

    $used = array_count_values($used);
    $answers = array();

    foreach ($fields as $key => $field) {
        $twin = ($used[mb_strtolower($headings[$key], 'UTF-8')] > 1) && ($headings[$key] !== $field['name']);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answers.php');
        $answers[$key] = array(
            'heading' => pg_form_answers_label($headings[$key] . ($twin ? ' (' . $field['name'] . ')' : ''), !empty($field['retired'])),
            'width' => ($field['type'] === 'text area') ? '16rem' : '12rem',
            'lazy' => true,
        );
    }

    $actions = array_intersect_key($columns, array('actions' => true));

    return array_diff_key($columns, $actions) + $answers + $actions;
}

/**
 * The answer cells of a batch of submissions, read with one query.
 *
 * @param array $fields column key => field (pg_submitted_form_answer_fields()),
 *                      the shown columns
 * @param array $ids    submissions of the list, read with its folder rule
 * @return array|false id => column key => pg_list_cell(); false when the
 *                     query failed
 */
function pg_submitted_form_answer_cells($fields, $ids)
{
    $field_ids = $fields ? array_merge(...array_values(array_column($fields, 'ids'))) : array();

    if (!$field_ids || !$ids) {
        return array();
    }

    $result = db_q(
        'SELECT form_id, form_field_id, ' . pg_submitted_form_answer_text_sql() . ' AS data, type
        FROM form_data
        WHERE (form_id IN (' . implode(', ', array_fill(0, count($ids), '?')) . '))
            AND (form_field_id IN (' . implode(', ', array_fill(0, count($field_ids), '?')) . '))
        ORDER BY id',
        array_map('strval', array_merge(array_values($ids), $field_ids)));

    if (!$result) {
        return false;
    }

    $stored = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $stored[(int) $row['form_id']][(string) $row['form_field_id']][] = $row;
    }

    $cells = array();
    $kinds = pg_submitted_form_reference_kinds($field_ids);

    // The names of the batch are read together, not one query an answer.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/reference_labels.php');

    foreach ($kinds as $field_id => $kind) {
        pg_reference_labels_prepare($kind, array_column(array_merge(array(), ...array_column($stored, $field_id)), 'data'));
    }

    foreach ($stored as $id => $values) {
        foreach ($fields as $key => $field) {
            $cells[$id][$key] = pg_submitted_form_answer_cell(pg_submitted_form_answer_field_of($field, $values, $kinds), $values);
        }
    }

    return $cells;
}

/**
 * A column's field as one record's own page has it: a column of a form name
 * holds a field of each page, and one page's may be a date or name a record
 * where another's is text. The first page's for a record without an answer.
 * Pure.
 *
 * @param array $field  a field of pg_submitted_form_export_fields()
 * @param array $values field id => the record's stored answers
 * @param array $kinds  pg_submitted_form_reference_kinds()
 * @return array $field with that field's 'type', and its 'reference' if any
 */
function pg_submitted_form_answer_field_of($field, $values, $kinds)
{
    foreach ($field['ids'] as $id) {
        if (isset($values[(string) $id])) {
            $field['type'] = $field['types'][(string) $id] ?? $field['type'];

            return $field + (isset($kinds[(int) $id]) ? array('reference' => $kinds[(int) $id]) : array());
        }
    }

    return $field;
}

/**
 * The fields among $field_ids whose answer is the code of a record or the
 * id of a product or a page.
 *
 * @param array $field_ids form_fields ids
 * @return array field id => array('kind', 'reference_page_id')
 */
function pg_submitted_form_reference_kinds($field_ids)
{
    if (!$field_ids || !pg_coll_ready()) {
        return array();
    }

    $kinds = array();
    $result = db_q(
        "SELECT id, type, collection_kind, reference_page_id
        FROM form_fields
        WHERE (collection_kind IN ('reference', 'product', 'page')) AND (id IN (" . implode(', ', array_fill(0, count($field_ids), '?')) . "))",
        array_map('strval', array_values($field_ids)));

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        if (pg_coll_field_kind($row['collection_kind'], $row['type']) !== '') {
            $kinds[(int) $row['id']] = array('kind' => $row['collection_kind'], 'reference_page_id' => (int) $row['reference_page_id']);
        }
    }

    return $kinds;
}

/**
 * A stored reference as people read it: the title of each record, product
 * or page it names; what names nothing any more stays as it is stored.
 *
 * @param array    $kind     one of pg_submitted_form_reference_kinds()
 * @param string   $data     the stored answer, one code or several
 * @param callable $label_of ($kind, $code) => label or null
 * @return string
 */
function pg_submitted_form_reference_text($kind, $data, $label_of = 'pg_sw_feed_reference_label')
{
    $labels = array();

    foreach (pg_coll_ref_codes($data) as $code) {
        $label = trim((string) $label_of($kind, $code));
        $labels[] = ($label !== '') ? $label : $code;
    }

    return $labels ? implode(', ', $labels) : (string) $data;
}

/**
 * One answer as a cell of the list: its stored values as the export joins
 * them (pg_submitted_form_export_row()), a date and a time in the site's
 * format, a rich text answer as its words. The cell holds the first 500
 * characters; "Export this view to Excel" writes the whole answer, a single
 * date as a date, the number of a rating, a scale or a Number field as a
 * number.
 *
 * @param array $field  a field of pg_submitted_form_export_fields(), with
 *                      'reference' (pg_submitted_form_reference_kinds()) the
 *                      title of the record it names is shown
 * @param array $values field id => list of form_data rows (data, type)
 * @return array pg_list_cell()
 */
function pg_submitted_form_answer_cell($field, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_view_export.php');

    $shapes = array(
        'date' => '/^\d{4}-\d{2}-\d{2}$/',
        'date and time' => '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/',
        'time' => '/^\d{2}:\d{2}(:\d{2})?$/',
    );
    $shown = array();

    foreach ($values as $id => $rows) {
        foreach ($rows as $row) {
            $data = (string) $row['data'];

            if (isset($field['reference'])) {
                $data = pg_submitted_form_reference_text($field['reference'], $data);
            } elseif ($row['type'] === 'html') {
                $data = pg_list_view_export_text($data);
            } elseif (isset($shapes[$field['type']]) && preg_match($shapes[$field['type']], $data)) {
                $data = (string) prepare_form_data_for_output($data, $field['type'], false);
            }

            $shown[(string) $id][] = $data;
        }
    }

    $text = trim(pg_submitted_form_export_row(array($field), $shown)[0]);
    $cell = pg_list_cell_export(
        pg_list_cell(h((mb_strlen($text, 'UTF-8') > 500) ? rtrim(mb_substr($text, 0, 499, 'UTF-8')) . '…' : $text)),
        'text', $text);

    // A number of more digits than Excel holds (15) stays text.
    if ((($field['excel'] ?? '') === 'number') && preg_match('/^-?[0-9]{1,15}(\.[0-9]+)?$/', $text, $decimals)) {
        $cell = pg_list_cell_export($cell, 'number', isset($decimals[1]) ? (float) $text : (int) $text);
    }

    if (in_array($field['type'], array('date', 'date and time'), true)) {
        $dates = pg_submitted_form_export_row(array($field), array_map(function ($rows) {
            return array_column($rows, 'data');
        }, $values))[0];
        $cell = pg_list_cell_export($cell, ($field['type'] === 'date') ? 'date' : 'datetime', $dates);
    }

    return $cell;
}

/**
 * How many leading headings of an imported file are the export's fixed
 * columns: all of them (and 'quiz_score' after them) when the file starts
 * with them in the export's order, else 0. Those columns describe the record,
 * not its fields, so a field named 'status' must not be filled from the
 * record's status.
 *
 * @param array $columns the file's headings
 * @return int
 */
function pg_submitted_form_import_fixed_columns($columns)
{
    $columns = array_values((array) $columns);
    $fixed = pg_submitted_form_export_columns();

    foreach ($fixed as $index => $name) {
        if (!isset($columns[$index]) || (mb_strtolower(trim((string) $columns[$index]), 'UTF-8') !== $name)) {
            return 0;
        }
    }

    $count = count($fixed);
    if (isset($columns[$count]) && (mb_strtolower(trim((string) $columns[$count]), 'UTF-8') === 'quiz_score')) {
        $count++;
    }

    return $count;
}

/**
 * The status words the export writes, in every panel language => the complete
 * flag: a file exported from a panel in one language is read in another.
 * Written out, as reading every language's wording for two words takes some
 * 80 MB. Folded as pg_submitted_form_import_complete() folds the cell.
 *
 * @return array
 */
function pg_submitted_form_import_status_words()
{
    return array(
        'complete' => '1', 'incomplete' => '0',
        'tamamlanmis' => '1', 'tamamlanmamis' => '0',
        'abgeschlossen' => '1', 'unvollstandig' => '0',
        'completo' => '1', 'incompleto' => '0',
        'termine' => '1', 'incomplet' => '0',
    );
}

/**
 * The complete flag of an imported record from the export's status cell, case
 * and accents aside: '1' or '0' for a status word of any panel language, '1'
 * for an empty cell, null for any other word.
 *
 * @param mixed $cell
 * @return string|null
 */
function pg_submitted_form_import_complete($cell)
{
    $status = mb_strtolower(pg_transliterate_to_ascii(trim((string) $cell)), 'UTF-8');

    if ($status === '') {
        return '1';
    }

    return pg_submitted_form_import_status_words()[$status] ?? null;
}

/**
 * The custom forms a submission may be added to: the ones whose page is not
 * in the Recycle Bin. The Forms screen's own filter keeps the binned ones,
 * their submissions are still listed. Pure.
 *
 * @param array $custom_forms pg_submitted_form_list_custom_forms()'s answer
 * @return array the same rows, binned ones left out
 */
function pg_submitted_form_live_forms($custom_forms)
{
    $live = array();

    foreach ((array) $custom_forms as $custom_form) {
        if (empty($custom_form['binned']) && empty($custom_form['gone'])) {
            $live[] = $custom_form;
        }
    }

    return $live;
}

/**
 * Why a submission may not be added to the form in a folder, '' when it may:
 * a form whose page is in the Recycle Bin takes no new submissions. Pure.
 *
 * @param int|string $folder_id      the form page's folder
 * @param array      $bin_folder_ids pg_recycle_bin_folder_ids()
 * @return string the message, not escaped
 */
function pg_submitted_form_add_refusal($folder_id, $bin_folder_ids)
{
    if (in_array((int) $folder_id, array_map('intval', (array) $bin_folder_ids), true)) {
        return lang('This form is in the Recycle Bin. Restore its page first.');
    }

    return '';
}

/**
 * The Forms screen's "Create": for a person who may add a visual page, a menu
 * of "New form" (the design chooser, pg_designer_target_modal(), whose new
 * page tab starts with a Form block placed) and "Add a submission"; for
 * anybody else the single "Add a submission" button. Pure.
 *
 * @param bool   $may_design pg_designer_is_full() of the signed-in user
 * @param string $add_url    add_submitted_form.php, with the picked form's page_id
 * @return string markup
 */
function pg_submitted_form_create_button($may_design, $add_url)
{
    if (!$may_design) {
        return '<a class="pg-button pg-button-fill" href="' . h($add_url) . '"><i class="bi bi-plus-circle" aria-hidden="true"></i>' . h(lang('Add a submission')) . '</a>';
    }

    return '<div class="pg-menu-wrap">'
        . '<button type="button" class="pg-button pg-button-fill" data-bs-toggle="menu" data-bs-display="static" aria-expanded="false">'
        . '<i class="bi bi-plus-circle" aria-hidden="true"></i>' . h(lang('Create')) . '<i class="bi bi-chevron-down" aria-hidden="true"></i></button>'
        . '<ul class="menu">'
        . '<li><button type="button" class="menu-item pg-link-body-emphasis" data-pg-design-target="add" data-place="form"><i class="bi bi-ui-checks me-3" aria-hidden="true"></i>' . h(lang('New form')) . '</button></li>'
        . '<li><a class="menu-item pg-link-body-emphasis" href="' . h($add_url) . '"><i class="bi bi-plus-circle me-3" aria-hidden="true"></i>' . h(lang('Add a submission')) . '</a></li>'
        . '</ul></div>';
}

/**
 * The list's empty place on a site with no form a submission may go to:
 * "No form yet.", with the "New form" button for a person who may add a
 * visual page. Pure.
 *
 * @param bool $may_design pg_designer_is_full() of the signed-in user
 * @return string markup
 */
function pg_submitted_form_list_no_form_empty($may_design)
{
    return h(lang('No form yet.'))
        . ($may_design ? ' <button type="button" class="pg-button pg-button-quiet pg-button-sm ms-2" data-pg-design-target="add" data-place="form"><i class="bi bi-ui-checks" aria-hidden="true"></i>' . h(lang('New form')) . '</button>' : '');
}

/**
 * The list's empty place when its dates leave older submissions out: a
 * search for an enquiry of months ago finds nothing in the default month,
 * so the list says so and offers every date. The range sent is a pick of
 * the viewer's like the period arrows'. Pure but for lang().
 *
 * @param int    $oldest   the oldest submission the viewer may see, 0 for none
 * @param int    $start    the first second of the list's dates
 * @param int    $now
 * @param string $list_tab pg_list_tab_keep()
 * @return string markup, '' when nothing is older
 */
function pg_submitted_form_list_older_empty($oldest, $start, $now, $list_tab)
{
    if (((int) $oldest < 1) || ((int) $oldest >= (int) $start)) {
        return '';
    }

    $url = 'view_submitted_forms.php?' . http_build_query(array(
        'start_month' => date('n', $oldest), 'start_day' => date('j', $oldest), 'start_year' => date('Y', $oldest),
        'stop_month' => date('n', $now), 'stop_day' => date('j', $now), 'stop_year' => date('Y', $now),
        'list_tab' => $list_tab,
    ), '', '&');

    return h(lang('No records found.')) . ' ' . h(lang('There are older submissions outside these dates.'))
        . ' <a class="pg-button pg-button-quiet pg-button-sm ms-2" href="' . h($url) . '">' . h(lang('Show all dates')) . '</a>';
}

/**
 * The oldest date of the submissions the viewer may see, by the date the
 * list's range filters.
 *
 * @param array  $user
 * @param string $date_type_column pg_submitted_form_list_filter()'s
 * @return int 0 for no submission
 */
function pg_submitted_form_list_oldest($user, $date_type_column)
{
    $column = ($date_type_column === 'submitted_timestamp') ? 'submitted_timestamp' : 'last_modified_timestamp';
    $access = pg_submitted_form_list_access($user);

    $result = db_q(
        'SELECT MIN(forms.' . $column . ') AS oldest
        FROM forms
        LEFT JOIN page ON forms.page_id = page.page_id
        WHERE (forms.' . $column . ' > 0)' . (($access['sql'] !== '') ? ' AND ' . $access['sql'] : ''),
        $access['params']);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    return (int) ($row['oldest'] ?? 0);
}

/**
 * The pick list of "Add a submission", or, when no form may take a
 * submission (only the "-Select-" row is left), "No form yet." with the
 * "New form" button by right (pg_submitted_form_list_no_form_empty()): an
 * empty pick list's Continue only drew the same screen again. Pure.
 *
 * @param array  $options    label => page id, the "-Select-" row first
 * @param string $field_html the pick list's markup
 * @param bool   $may_design pg_designer_is_full() of the signed-in user
 * @return string markup
 */
function pg_submitted_form_add_picker($options, $field_html, $may_design)
{
    foreach ((array) $options as $value) {
        if ((string) $value !== '') {
            return $field_html;
        }
    }

    return '<p class="mb-0">' . pg_submitted_form_list_no_form_empty($may_design) . '</p>';
}

/**
 * The pages the "Summary" tab sums up: the list narrowed to one form, or to
 * the pages of one form name (the Page filter narrows them to one). None —
 * no tabs — when the list is not narrowed, holds several forms, a form
 * whose page is gone, or a content form (the blog form, a collection).
 * Pure.
 *
 * @param string[]|null $narrowed    pg_submitted_form_list_narrowed_forms()
 * @param array         $groups      pg_submitted_form_list_groups()'s answer
 * @param string        $page_pick   pg_submitted_form_list_page_pick()
 * @param int[]         $content_ids the narrowed pages that are content forms
 * @return string[] page ids in ascending order
 */
function pg_submitted_form_list_summary_pages($narrowed, $groups, $page_pick, array $content_ids = array())
{
    $ids = array_values(array_unique(array_map('strval', (array) $narrowed)));

    if (!$ids || $content_ids) {
        return array();
    }

    sort($ids, SORT_NUMERIC);

    foreach ((array) $groups as $group) {
        if (!empty($group['gone']) || array_diff($ids, array_map('strval', $group['page_ids']))) {
            continue;
        }

        return (((string) $page_pick !== '') && in_array((string) $page_pick, $ids, true)) ? array((string) $page_pick) : $ids;
    }

    return array();
}

/**
 * The two tabs above a list narrowed to one form: "Submissions" (the list)
 * and "Summary", each a link, the open one marked. Pure but for lang().
 *
 * @param bool   $summary  whether the Summary tab is open
 * @param string $list_tab the key of the page's filters (pg_list_tab_keep())
 * @return string markup
 */
function pg_submitted_form_list_view_tabs($summary, $list_tab = '')
{
    $tab = function ($open, $href, $icon, $label) {
        return '<a class="pg-seg-item' . ($open ? ' is-active" aria-current="page' : '') . '" href="' . h($href) . '">'
            . '<i class="bi ' . $icon . '" aria-hidden="true"></i>' . h($label) . '</a>';
    };

    return '<nav class="pg-seg pg-list-seg mb-4" aria-label="' . h(lang('View')) . '">'
        . $tab(!$summary, 'view_submitted_forms.php' . (($list_tab !== '') ? '?list_tab=' . urlencode($list_tab) : ''), 'bi-list-ul', lang('Submissions'))
        . $tab($summary, 'view_submitted_forms.php?view=summary' . (($list_tab !== '') ? '&list_tab=' . urlencode($list_tab) : ''), 'bi-bar-chart', lang('Summary'))
        . '</nav>';
}
