<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The forms a visitor who is not signed in cannot send, because a required
 * reference field offers them nothing (pg_reference_shown_sql()): the
 * System Status line "Form Choices", with a link to each form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Forms named on the line; the rest are counted.
const PG_REFERENCE_CHOICE_NAMED = 20;

/**
 * The fields to look at, one row a form and field: a form's own required
 * reference field, and the one of a row it keeps in a rows field. Pure.
 *
 * @param array $references required reference fields: page_id, label,
 *                          reference_page_id
 * @param array $rows       rows fields: page_id, label, reference_page_id
 *                          (the form its rows are kept in)
 * @return array of array('page_id', 'label', 'reference_page_id')
 */
function pg_reference_choice_fields($references, $rows)
{
    $fields = array();
    $of = array();

    foreach ((array) $references as $field) {
        $fields[] = array('page_id' => (int) $field['page_id'], 'label' => (string) $field['label'], 'reference_page_id' => (int) $field['reference_page_id']);
        $of[(int) $field['page_id']][] = $field;
    }

    foreach ((array) $rows as $row) {
        foreach ($of[(int) $row['reference_page_id']] ?? array() as $field) {
            $fields[] = array(
                'page_id'           => (int) $row['page_id'],
                'label'             => $row['label'] . ' › ' . $field['label'],
                'reference_page_id' => (int) $field['reference_page_id'],
            );
        }
    }

    return $fields;
}

/**
 * The line's rows: each form once, by its name and the fields that offer
 * nothing, linked to where it is edited, and one row that counts those not
 * named. Pure.
 *
 * @param array  $fields pg_reference_choice_fields()
 * @param array  $forms  page id => array('name', 'href') of the forms
 *                       everyone may open
 * @param array  $offers form id => whether it offers a visitor a record
 * @param string $base   the panel's address, with a slash at its end
 * @return array array('count' => forms, 'rows' => array[])
 */
function pg_reference_choice_rows($fields, $forms, $offers, $base)
{
    $labels = array();

    foreach ($fields as $field) {
        if (isset($forms[$field['page_id']]) && empty($offers[$field['reference_page_id']])) {
            $labels[$field['page_id']][$field['label']] = $field['label'];
        }
    }

    $rows = array();

    foreach (array_slice($labels, 0, PG_REFERENCE_CHOICE_NAMED, true) as $page_id => $names) {
        $rows[] = array(
            'label' => $forms[$page_id]['name'] . ' (' . implode(', ', $names) . ')',
            'state' => 'warn',
            'when'  => '',
            'href'  => $base . $forms[$page_id]['href'],
        );
    }

    if (count($labels) > count($rows)) {
        $rows[] = array(
            'label' => lang(array('string' => '{var:1} more', 'vars' => pg_format_number(count($labels) - count($rows), 0))),
            'state' => 'info',
            'when'  => '',
        );
    }

    return array('count' => count($labels), 'rows' => $rows);
}

/**
 * The forms that are switched on, stand on a page a visitor may open without
 * signing in and have a required reference field that offers them nothing. A site without a required reference field costs one query.
 *
 * @return array|null pg_reference_choice_rows(), null when there is none
 */
function pg_reference_choice_status()
{
    if (!pg_coll_ready()) {
        return null;
    }

    $references = (array) db_items(
        "SELECT page_id, label, type, collection_kind, reference_page_id FROM form_fields
        WHERE collection_kind = 'reference' AND required = '1' AND office_use_only = '0' AND reference_page_id > 0
        ORDER BY page_id, sort_order, id");
    $references = array_filter($references, function ($field) {
        return pg_coll_field_kind($field['collection_kind'], $field['type']) === 'reference';
    });

    if (!$references) {
        return null;
    }

    $children = implode(',', array_unique(array_map('intval', array_column($references, 'page_id'))));
    $fields = pg_reference_choice_fields($references, db_items(
        "SELECT page_id, label, reference_page_id FROM form_fields
        WHERE collection_kind = 'rows' AND type = 'text box' AND office_use_only = '0' AND reference_page_id IN (" . $children . ")
        ORDER BY page_id, sort_order, id"));

    $forms = array();

    foreach ((array) db_items(
        "SELECT page.page_id, page.page_name, page.page_folder, page.page_style, custom_form_pages.form_name,
            " . (pg_multi_page_design_ready() ? "(page.page_tree_json <> '')" : '0') . " AS has_tree
        FROM custom_form_pages
        INNER JOIN page ON page.page_id = custom_form_pages.page_id
        INNER JOIN folder ON folder.folder_id = page.page_folder
        WHERE page.page_id IN (" . implode(',', array_unique(array_column($fields, 'page_id'))) . ")
            AND custom_form_pages.enabled = '1'
            AND folder.folder_archived = '0'" . pg_designer_not_binned_sql('page.page_folder')) as $page) {
        // A page that lets people go on as a guest is open to them too.
        if (!pg_page_is_draft((int) $page['page_folder']) && in_array(get_access_control_type((int) $page['page_folder']), array('public', 'guest'), true)) {
            $forms[(int) $page['page_id']] = array(
                'name' => ((string) $page['form_name'] !== '') ? (string) $page['form_name'] : (string) $page['page_name'],
                'href' => pg_page_edit_url($page),
            );
        }
    }

    $targets = array();

    foreach ($fields as $field) {
        if (isset($forms[$field['page_id']])) {
            $targets[$field['reference_page_id']] = $field['reference_page_id'];
        }
    }

    $offers = array();

    foreach ($targets as $target) {
        pg_reference_views($target, true, $targets);
        $shown = pg_reference_shown_sql($target, true);
        $offers[$target] = (int) db_value(
            "SELECT 1 FROM forms
            WHERE forms.page_id = '" . $target . "' AND forms.complete = 1 AND forms.reference_code != ''"
            . (($shown === null) ? '' : " AND $shown") . "
            LIMIT 1") === 1;
    }

    $status = pg_reference_choice_rows($fields, $forms, $offers, OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/');

    return $status['rows'] ? $status : null;
}
