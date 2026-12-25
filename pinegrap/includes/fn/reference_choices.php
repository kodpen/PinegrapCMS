<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The records a reference field offers a visitor, and the ones it may name
 * to them: where the form it points into has a public record view, those a
 * record view of that form shows the visitor. The panel's screens offer
 * every complete record (pg_coll_reference_options()).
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
 * The condition that holds a query over `forms` to the records a form's
 * record views show one visitor, or null when it holds back none: the form
 * has no public record view, or a view the visitor may open shows every
 * record. A record counts when any view the visitor may open shows it. Pure.
 *
 * @param array    $views     pg_reference_views()
 * @param bool     $signed_in the visitor is signed in
 * @param string   $own_sql   the condition of the visitor's own records, ''
 *                            when they have none
 * @param callable $clause_of view => the condition of its filters, '' for none
 * @return string|null
 */
function pg_reference_shown_condition($views, $signed_in, $own_sql, $clause_of)
{
    if (!array_filter(array_column((array) $views, 'public'))) {
        return null;
    }

    $any = array();

    foreach ($views as $view) {
        if (empty($view['viewable']) || (($view['access'] === 'logged_in') && !$signed_in)) {
            continue;
        }

        $own = ($view['access'] === 'submitter_only') ? (string) $own_sql : null;

        if ($own === '') {
            continue;
        }

        $all = array_filter(array((string) $own, (string) call_user_func($clause_of, $view)), 'strlen');

        if (!$all) {
            return null;
        }

        $any[] = '(' . implode(' AND ', $all) . ')';
    }

    return $any ? '(' . implode(' OR ', array_unique($any)) . ')' : '(0 = 1)';
}

/**
 * Whether what is drawn now goes to somebody other than the person signed
 * in: the search index, an SEO pass, an e-mail. It is judged for a visitor
 * who is not signed in.
 *
 * @return bool
 */
function pg_reference_for_everyone()
{
    return pg_seo_rendering()
        || (defined('UPDATE_SEARCH_INDEX') && (UPDATE_SEARCH_INDEX === true))
        || !empty(pg_sw_render_context()['email']);
}

/**
 * A form's record views, designed and classic, on pages that are neither in
 * the recycle bin, among the drafts nor archived. Read once per form.
 *
 * @param int  $form_page_id
 * @param bool $for_everyone judge the pages for a visitor not signed in
 * @return array of array('access' => 'public', 'logged_in' or
 *               'submitter_only', 'public' => everyone may open it,
 *               'viewable' => this visitor may open its page, 'page_id',
 *               'filters')
 */
function pg_reference_views($form_page_id, $for_everyone)
{
    static $cache = array();

    $form_page_id = (int) $form_page_id;
    $key = $form_page_id . ($for_everyone ? 'a' : 'v');

    if (isset($cache[$key])) {
        return $cache[$key];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');

    $views = array();
    $ids = pg_ap_record_view_ids($form_page_id);

    if ($ids) {
        $pages = pg_record_file_widget_pages($ids, null, true);
        $open = $for_everyone ? $pages : pg_record_file_widget_pages($ids, array_unique(array_column(array_merge(array(), ...array_values($pages)), 'page_id')));
        $archived = pg_reference_archived_pages(array_merge(array(), ...array_values($pages)));

        foreach ((array) db_items("SELECT id, system_region_config FROM shared_components WHERE id IN (" . implode(',', $ids) . ")") as $row) {
            $cfg = json_decode((string) $row['system_region_config'], true);

            if (!is_array($cfg)) {
                continue;
            }

            $access = isset($cfg['access_control']) ? $cfg['access_control'] : 'public';

            foreach ($pages[(int) $row['id']] ?? array() as $page) {
                if ($page['binned'] || $page['draft'] || isset($archived[$page['page_id']])) {
                    continue;
                }

                $viewable = array_column($open[(int) $row['id']] ?? array(), 'viewable', 'page_id');
                $views[] = array(
                    'access'   => in_array($access, array('logged_in', 'submitter_only'), true) ? $access : 'public',
                    'public'   => $page['viewable'] && pg_sw_form_widget_public($cfg),
                    'viewable' => !empty($viewable[$page['page_id']]),
                    'page_id'  => $page['page_id'],
                    'filters'  => pg_sw_record_view_filters($cfg),
                );
            }
        }
    }

    foreach ((array) db_items(
        "SELECT page.page_id, page.page_folder, form_item_view_pages.submitter_security
        FROM form_item_view_pages
        INNER JOIN page ON page.page_id = form_item_view_pages.page_id
        INNER JOIN folder ON folder.folder_id = page.page_folder
        WHERE form_item_view_pages.custom_form_page_id = '" . $form_page_id . "'
            AND form_item_view_pages.collection = 'a'
            AND page.page_type = 'form item view'
            AND folder.folder_archived = '0'" . pg_designer_not_binned_sql('page.page_folder')) as $row) {
        $folder = (int) $row['page_folder'];

        if (pg_page_is_draft($folder)) {
            continue;
        }

        $own = ((int) $row['submitter_security'] === 1);
        $public = pg_record_file_folder_public($folder);
        $views[] = array(
            'access'   => $own ? 'submitter_only' : 'public',
            'public'   => $public && !$own,
            'viewable' => $for_everyone ? $public : (check_view_access($folder) == true),
            'page_id'  => (int) $row['page_id'],
            'filters'  => array(),
        );
    }

    return $cache[$key] = $views;
}

/**
 * The ids of the pages that stand in an archived folder.
 *
 * @param array $pages rows with page_id
 * @return array page id => true
 */
function pg_reference_archived_pages($pages)
{
    $ids = array_unique(array_map('intval', array_column($pages, 'page_id')));

    return $ids ? array_fill_keys(array_map('intval', (array) db_values(
        "SELECT page.page_id FROM page
        INNER JOIN folder ON folder.folder_id = page.page_folder
        WHERE page.page_id IN (" . implode(',', $ids) . ") AND folder.folder_archived = '1'")), true) : array();
}

/**
 * pg_reference_shown_condition() of a form for the visitor of this request.
 * The filters are asked in the query it is put into, at that moment.
 *
 * @param int $form_page_id
 * @return string|null
 */
function pg_reference_shown_sql($form_page_id)
{
    static $cache = array();

    $form_page_id = (int) $form_page_id;
    $for_everyone = pg_reference_for_everyone();
    $key = $form_page_id . ($for_everyone ? 'a' : 'v');

    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    $viewer = $for_everyone ? array('signed_in' => false, 'id' => 0) : pg_preview_as_viewer();
    $own = array();

    if ($viewer['signed_in'] && ((int) $viewer['id'] > 0)) {
        $own[] = "forms.user_id = '" . (int) $viewer['id'] . "' OR forms.form_editor_user_id = '" . (int) $viewer['id'] . "'";
    }

    $sent = $for_everyone ? array() : ($_SESSION['software']['submitted_form_reference_codes'] ?? array());
    $sent = is_array($sent) ? array_filter($sent, 'is_scalar') : array();

    if ($sent) {
        $own[] = "forms.reference_code IN ('" . implode("','", array_map('e', array_map('strval', $sent))) . "')";
    }

    return $cache[$key] = pg_reference_shown_condition(
        pg_reference_views($form_page_id, $for_everyone), $viewer['signed_in'], $own ? '(' . implode(' OR ', $own) . ')' : '',
        function ($view) use ($form_page_id, $for_everyone) {
            // Each reader is shown their own records: everyone, none.
            if ($for_everyone && pg_sw_filters_compare_viewer($view['filters'])) {
                return '(0 = 1)';
            }

            $clause = pg_sw_record_filter_clause($form_page_id, $view['filters'], $view['page_id'], true);

            if ($clause['where'] === '') {
                return '';
            }

            // The joins of a standard field have aliases of their own, so
            // each view with one is a query of its own.
            return ($clause['join'] === '')
                ? '(1 = 1' . $clause['where'] . ')'
                : "forms.id IN (SELECT forms.id FROM forms {$clause['join']} WHERE forms.page_id = '" . $form_page_id . "'" . $clause['where'] . ')';
        });
}

/**
 * The records a reference field offers a visitor, reference code => label:
 * the 500 newest they are shown (pg_coll_reference_options()).
 *
 * @param int   $form_page_id
 * @param array $stored codes the record holds already: each stays a choice,
 *                      named by its code where the visitor is not shown it
 * @return array
 */
function pg_reference_visitor_options($form_page_id, $stored = array())
{
    $options = pg_coll_reference_options($form_page_id, pg_reference_shown_sql($form_page_id));

    return pg_reference_with_stored($options, $stored, function ($code) use ($form_page_id) {
        return pg_reference_told($form_page_id, $code) ? (pg_coll_reference_lookup($form_page_id, $code)['label'] ?? $code) : $code;
    });
}

/**
 * Choices with the stored codes they lack after them. Pure.
 *
 * @param array    $options  code => label
 * @param array    $stored   stored values, each one code or several with commas
 * @param callable $label_of code => label
 * @return array
 */
function pg_reference_with_stored($options, $stored, $label_of)
{
    foreach ((array) $stored as $value) {
        foreach (is_scalar($value) ? explode(',', (string) $value) : array() as $code) {
            $code = trim($code);

            if (($code !== '') && !isset($options[$code])) {
                $options[$code] = call_user_func($label_of, $code);
            }
        }
    }

    return $options;
}

/**
 * The kinds of a form's fields (pg_coll_field_kinds()) as a visitor's form
 * draws and checks them: a reference carries the choices offered to them.
 *
 * @param array $kinds  field id => array('kind', 'reference_page_id')
 * @param array $stored field id => values the record holds already
 * @return array
 */
function pg_reference_visitor_kinds($kinds, $stored = array())
{
    foreach ((array) $kinds as $id => $kind) {
        if (($kind['kind'] === 'reference') && ((int) $kind['reference_page_id'] > 0)) {
            $kinds[$id]['options'] = pg_reference_visitor_options($kind['reference_page_id'], $stored[$id] ?? array());
        }
    }

    return $kinds;
}

/**
 * A rows field's spec (pg_coll_rows_spec()) as a visitor's form draws and
 * checks it: the reference fields of a row offer what a visitor is offered.
 *
 * @param array $spec
 * @param array $kept the stored rows, code => field id => value
 *                    (pg_coll_rows_kept_values())
 * @return array
 */
function pg_reference_visitor_rows_spec($spec, $kept = array())
{
    foreach (empty($spec['ok']) ? array() : $spec['fields'] as $i => $field) {
        if (isset($field['choices']) && (($field['collection_kind'] ?? '') === 'reference')) {
            $stored = array();

            foreach ((array) $kept as $row) {
                $stored = array_merge($stored, array_values((array) ($row[(int) $field['id']] ?? array())));
            }

            $spec['fields'][$i]['choices'] = pg_reference_visitor_options($field['reference_page_id'], $stored);
        }
    }

    return $spec;
}

/**
 * Which of some records a page may name to whoever reads it: those the
 * form's record views show them, and all of them to somebody who may edit
 * the form's records.
 *
 * @param int   $form_page_id
 * @param array $names reference codes or address names
 * @return array the reference codes and address names of the records named, name => true
 */
function pg_reference_told_names($form_page_id, $names)
{
    $form_page_id = (int) $form_page_id;
    $names = array_values(array_unique(array_filter(array_map('strval', (array) $names), 'strlen')));

    if (!$names || ($form_page_id <= 0)) {
        return array();
    }

    $shown = pg_sw_can_edit_submitted_forms($form_page_id) ? null : pg_reference_shown_sql($form_page_id);

    if ($shown === null) {
        return array_fill_keys($names, true);
    }

    $in = "'" . implode("','", array_map('e', $names)) . "'";
    $told = array();

    foreach ((array) db_items(
        "SELECT forms.reference_code, forms.address_name
        FROM forms
        WHERE forms.page_id = '" . $form_page_id . "' AND forms.complete = 1
            AND (forms.reference_code IN ($in) OR forms.address_name IN ($in))
            AND $shown") as $row) {
        $told[(string) $row['reference_code']] = true;
        $told[(string) $row['address_name']] = true;
    }

    unset($told['']);

    return $told;
}

/**
 * Whether a page may name one record to whoever reads it. Asked once a
 * record and request.
 *
 * @param int    $form_page_id
 * @param string $code reference code
 * @return bool
 */
function pg_reference_told($form_page_id, $code)
{
    static $known = array();

    $key = (pg_reference_for_everyone() ? 'a' : 'v') . (int) $form_page_id . ':' . $code;

    if (!isset($known[$key])) {
        $known[$key] = isset(pg_reference_told_names($form_page_id, array($code))[(string) $code]);
    }

    return $known[$key];
}

/**
 * pg_coll_ref_load()'s records without those a page may not name to whoever
 * reads it.
 *
 * @param int   $form_page_id
 * @param array $loaded 'codes' => name => record id, 'rows', 'records'
 * @return array
 */
function pg_reference_told_loaded($form_page_id, $loaded)
{
    if (!empty($loaded['codes'])) {
        $loaded['codes'] = array_intersect_key($loaded['codes'], pg_reference_told_names($form_page_id, array_keys($loaded['codes'])));
    }

    return $loaded;
}

/**
 * The label a feed or a page's structured data prints for a stored choice
 * (pg_sw_feed_reference_label()), null for a record it may not name.
 *
 * @param array  $spec pg_coll_field_kinds() entry
 * @param string $code
 * @return string|null
 */
function pg_reference_told_label($spec, $code)
{
    $label = pg_sw_feed_reference_label($spec, $code);

    if (($label === null) || (($spec['kind'] ?? '') !== 'reference')) {
        return $label;
    }

    $record = pg_coll_reference_lookup((int) $spec['reference_page_id'], $code);

    return ($record && pg_reference_told($spec['reference_page_id'], $record['code'])) ? $label : null;
}
