<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The records a reference field offers a visitor, and the ones it may name
 * to them: where the form it points into has a record view of any kind,
 * those a record view of that form shows the visitor; a form with none keeps
 * all its choices. The panel's screens offer every complete record
 * (pg_coll_reference_options()).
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
 * has no record view at all, or a view the visitor may open shows every
 * record. A record counts when any view the visitor may open shows it. Pure.
 *
 * @param bool     $has_view  the form has a record view, wherever it stands
 *                            (pg_form_reference_has_record_page())
 * @param array    $views     pg_reference_views()
 * @param bool     $signed_in the visitor is signed in
 * @param string   $own_sql   the condition of the visitor's own records, ''
 *                            when they have none
 * @param callable $clause_of view => the condition of its filters, '' for none
 * @return string|null
 */
function pg_reference_shown_condition($has_view, $views, $signed_in, $own_sql, $clause_of)
{
    if (!$has_view) {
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
 * @param int   $form_page_id
 * @param bool  $for_everyone judge the pages for a visitor not signed in
 * @param int[] $with         other forms asked for next: read along, so the
 *                            pages' layout trees are read once for all
 * @return array of array('access' => 'public', 'logged_in' or
 *               'submitter_only', 'viewable' => this visitor may open its
 *               page, 'page_id', 'filters')
 */
function pg_reference_views($form_page_id, $for_everyone, $with = array())
{
    static $cache = array();

    $form_page_id = (int) $form_page_id;
    $mode = $for_everyone ? 'a' : 'v';

    if (isset($cache[$mode][$form_page_id])) {
        return $cache[$mode][$form_page_id];
    }

    $forms = array();

    foreach (array_merge(array($form_page_id), (array) $with) as $id) {
        if (!isset($cache[$mode][(int) $id])) {
            $forms[(int) $id] = (int) $id;
        }
    }

    $cache[$mode] = pg_reference_views_read($forms, $for_everyone) + ($cache[$mode] ?? array());

    return $cache[$mode][$form_page_id];
}

/**
 * pg_reference_views() of several forms, read at once.
 *
 * @param int[] $forms
 * @param bool  $for_everyone
 * @return array form id => its views
 */
function pg_reference_views_read($forms, $for_everyone)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');

    $forms = array_map('intval', $forms);
    $views = array_fill_keys($forms, array());
    $form_of = array();

    foreach ($forms as $form) {
        $form_of += array_fill_keys(pg_ap_record_view_ids($form), $form);
    }

    if ($form_of) {
        $ids = array_keys($form_of);

        // One form's views are looked for in the page trees; those of several
        // are taken from the index of all pages, one read whatever their number.
        if (count($forms) > 1) {
            $pages = $open = pg_reference_indexed_pages($ids, $for_everyone);
        } else {
            $pages = pg_record_file_widget_pages($ids, null, true);
            $open = $for_everyone ? $pages : pg_record_file_widget_pages($ids, array_unique(array_column(array_merge(array(), ...array_values($pages)), 'page_id')));
        }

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
                $views[$form_of[(int) $row['id']]][] = array(
                    'access'   => in_array($access, array('logged_in', 'submitter_only'), true) ? $access : 'public',
                    'viewable' => !empty($viewable[$page['page_id']]),
                    'page_id'  => $page['page_id'],
                    'filters'  => pg_sw_record_view_filters($cfg),
                );
            }
        }
    }

    foreach ((array) db_items(
        "SELECT form_item_view_pages.custom_form_page_id, page.page_id, page.page_folder, form_item_view_pages.submitter_security
        FROM form_item_view_pages
        INNER JOIN page ON page.page_id = form_item_view_pages.page_id
        INNER JOIN folder ON folder.folder_id = page.page_folder
        WHERE form_item_view_pages.custom_form_page_id IN (" . implode(',', $forms) . ")
            AND form_item_view_pages.collection = 'a'
            AND page.page_type = 'form item view'
            AND folder.folder_archived = '0'" . pg_designer_not_binned_sql('page.page_folder')) as $row) {
        $folder = (int) $row['page_folder'];

        if (pg_page_is_draft($folder)) {
            continue;
        }

        $views[(int) $row['custom_form_page_id']][] = array(
            'access'   => ((int) $row['submitter_security'] === 1) ? 'submitter_only' : 'public',
            'viewable' => $for_everyone ? pg_record_file_folder_public($folder) : (check_view_access($folder) == true),
            'page_id'  => (int) $row['page_id'],
            'filters'  => array(),
        );
    }

    return $views;
}

/**
 * pg_record_file_widget_pages() of many components, from the request's index
 * of the pages outside the recycle bin (pg_sw_widget_page_index()).
 *
 * @param int[] $ids
 * @param bool  $for_everyone
 * @return array component id => list of array('page_id', 'binned', 'draft', 'viewable')
 */
function pg_reference_indexed_pages($ids, $for_everyone)
{
    $index = pg_sw_widget_page_index();
    $out = array_fill_keys($ids, array());

    foreach ($ids as $id) {
        foreach ($index['by_sid'][$id] ?? array() as $position) {
            $page = $index['pages'][$position];
            $folder = (int) $page['page_folder'];
            $draft = pg_page_is_draft($folder);
            $out[$id][] = array(
                'page_id'  => (int) $page['page_id'],
                'binned'   => false,
                'draft'    => $draft,
                'viewable' => !$draft && ($for_everyone ? pg_record_file_folder_public($folder) : (check_view_access($folder) == true)),
            );
        }
    }

    return $out;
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
 * @param int       $form_page_id
 * @param bool|null $for_everyone judge it for a visitor not signed in, null
 *                                to ask pg_reference_for_everyone()
 * @return string|null
 */
function pg_reference_shown_sql($form_page_id, $for_everyone = null)
{
    static $cache = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reference_titles.php');

    $form_page_id = (int) $form_page_id;
    $for_everyone = ($for_everyone === null) ? pg_reference_for_everyone() : (bool) $for_everyone;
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
        pg_form_reference_has_record_page($form_page_id), pg_reference_views($form_page_id, $for_everyone), $viewer['signed_in'], $own ? '(' . implode(' OR ', $own) . ')' : '',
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
 * the 500 newest they are shown (pg_coll_reference_options()), and an older
 * one that is asked for by itself.
 *
 * @param int   $form_page_id
 * @param array $stored codes the record holds already: each stays a choice,
 *                      named by its code where the visitor is not shown it
 * @param mixed $asked  the value a visitor sends, or an address gives: a
 *                      record it names is a choice when they are shown it
 * @return array
 */
function pg_reference_visitor_options($form_page_id, $stored = array(), $asked = array())
{
    $options = pg_coll_reference_options($form_page_id, pg_reference_shown_sql($form_page_id));
    $options = pg_reference_with_asked($options, $asked, function ($codes) use ($form_page_id) {
        return pg_reference_offered($form_page_id, $codes);
    });

    return pg_reference_with_stored($options, $stored, function ($code) use ($form_page_id) {
        return pg_reference_told($form_page_id, $code) ? (pg_coll_reference_lookup($form_page_id, $code)['label'] ?? $code) : $code;
    });
}

/**
 * Whether one of a form's record views waits behind a sign-in: a view for
 * signed-in people or for the submitter, one on a page this visitor may not
 * open, or one whose filters compare the record with its reader. Pure.
 *
 * @param array $views pg_reference_views()
 * @return bool
 */
function pg_reference_behind_sign_in($views)
{
    foreach ((array) $views as $view) {
        if (($view['access'] !== 'public') || empty($view['viewable']) || pg_sw_filters_compare_viewer($view['filters'])) {
            return true;
        }
    }

    return false;
}

/**
 * The line beside a reference field that has nothing to choose, as HTML: a
 * link to the sign-in page that comes back here. '' where a sign-in gives no
 * choice, to somebody signed in, and in what is drawn for other people.
 *
 * @param int   $form_page_id the form the field points into
 * @param array $choices      what the field offers
 * @return string
 */
/* @pg-site-output */
function pg_reference_sign_in_hint($form_page_id, $choices)
{
    if ($choices || pg_reference_for_everyone() || pg_preview_as_viewer()['signed_in']
        || !pg_reference_behind_sign_in(pg_reference_views($form_page_id, false))) {
        return '';
    }

    $back = pg_visitor_return_url();
    $url = pg_sw_sign_in_url($back, pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/index.php', $back)));

    return '<span class="form-text d-block pg-reference-sign-in"><a href="' . h($url) . '" rel="nofollow">' . h(lang('Sign in to see the choices of this field.')) . '</a></span>';
}

/**
 * Choices with the records a value names that they lack, as far as those are
 * offered. Pure.
 *
 * @param array    $options    code => label
 * @param mixed    $asked      one value or a list of them, each one code or
 *                             several with commas
 * @param callable $offered_of codes => code => label of those offered
 * @return array
 */
function pg_reference_with_asked($options, $asked, $offered_of)
{
    $codes = array();

    foreach (is_array($asked) ? $asked : array($asked) as $value) {
        foreach (is_scalar($value) ? explode(',', (string) $value) : array() as $code) {
            $code = trim($code);

            if (($code !== '') && !isset($options[$code])) {
                $codes[$code] = $code;
            }
        }
    }

    return $codes ? $options + call_user_func($offered_of, array_values(array_map('strval', $codes))) : $options;
}

/**
 * The records among $codes the visitor is offered, reference code => label,
 * by the condition of the list without its limit. At most 500 are asked for.
 *
 * @param int      $form_page_id
 * @param string[] $codes
 * @return array
 */
function pg_reference_offered($form_page_id, $codes)
{
    // Ten characters are the column's width: a longer text is no code.
    $codes = array_slice(array_filter($codes, function ($code) {
        return strlen($code) <= 10;
    }), 0, 500);

    if (!$codes) {
        return array();
    }

    return pg_coll_reference_options($form_page_id, implode(' AND ', array_filter(array(
        "forms.reference_code IN ('" . implode("','", array_map('e', $codes)) . "')",
        (string) pg_reference_shown_sql($form_page_id),
    ), 'strlen')));
}

/**
 * Choices as form_field_options rows, for a form drawn from those. Pure.
 *
 * @param int|string $field_id
 * @param array      $options  code => label
 * @return array rows: id, label, value, default_selected
 */
function pg_reference_option_rows($field_id, $options)
{
    $rows = array();

    foreach ($options as $code => $label) {
        $rows[] = array('id' => $field_id . '_ref' . count($rows), 'label' => (string) $label, 'value' => (string) $code, 'default_selected' => 0);
    }

    return $rows;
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
 * @param liveform|null $liveform holds the values sent, which are asked for
 *                      by themselves (pg_reference_visitor_options())
 * @return array
 */
function pg_reference_visitor_kinds($kinds, $stored = array(), $liveform = null)
{
    foreach ((array) $kinds as $id => $kind) {
        if (($kind['kind'] === 'reference') && ((int) $kind['reference_page_id'] > 0)) {
            $kinds[$id]['options'] = pg_reference_visitor_options($kind['reference_page_id'], $stored[$id] ?? array(),
                $liveform ? $liveform->get_field_value($id) : array());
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
 * @param array|null $posted the rows sent, 'values' => field id => value each
 * @return array
 */
function pg_reference_visitor_rows_spec($spec, $kept = array(), $posted = array())
{
    foreach (empty($spec['ok']) ? array() : $spec['fields'] as $i => $field) {
        if (isset($field['choices']) && (($field['collection_kind'] ?? '') === 'reference')) {
            $stored = $asked = array();

            foreach ((array) $kept as $row) {
                $stored = array_merge($stored, array_values((array) ($row[(int) $field['id']] ?? array())));
            }

            foreach ((array) $posted as $row) {
                $value = (is_array($row) && is_array($row['values'] ?? null)) ? ($row['values'][(int) $field['id']] ?? '') : '';
                $asked = array_merge($asked, array_values((array) $value));
            }

            $spec['fields'][$i]['choices'] = pg_reference_visitor_options($field['reference_page_id'], $stored, $asked);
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
