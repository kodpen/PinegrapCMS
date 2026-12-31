<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether a page built in the visual editor shows a file uploaded with a
 * submitted form to the visitor asking for it.
 *
 * get_file.php serves such a file (files.attachment = 1) to a visitor who may
 * edit its folder or the form's records, and to a visitor whom a classic
 * 'form list view' page or form item view layout shows it to. A designed page
 * shows a record through a form_item_view or form_list_view widget instead,
 * so every picture uploaded through a designed form stayed closed to the
 * readers of the page that printed it: a visitor was sent to sign in, a member
 * got 403, og:image and the RSS enclosure named a closed file.
 * pg_record_file_designed_access() gives get_file.php the missing answer.
 *
 * The form's RSS media field counts as printed by every view that shows the
 * record, classic or designed: the software publishes that field's address
 * as the record's picture (og:image, the feed's enclosure) wherever the
 * record is shown. pg_record_file_anonymous_access() answers for a visitor
 * who is not signed in, so that og:image and the enclosure (seo.php,
 * get_page.php) leave out an upload such a visitor cannot open.
 *
 * The user who sent a record opens the files sent with it also where nobody
 * else does, out of a private upload folder included
 * (pg_record_file_own_access()).
 *
 * Loaded by get_file.php on the path where it would otherwise refuse the
 * file, and by pg_file_open_to_everyone() of includes/fn/seo.php;
 * tests/record_files_test.php loads it for the tests. get_file.php never
 * loads functions.php (router.php dispatches it that way on purpose), so the
 * widget helpers of includes/fn/widgets.php are not there. What the answer
 * needs from them is carried here, and the test file holds each copy to its
 * original:
 *
 *   pg_record_file_widget_public()    pg_sw_form_widget_public()
 *   pg_record_file_view_complete_only()
 *                                    pg_sw_record_view_complete_only()
 *   pg_record_file_sql_operation()    prepare_sql_operation()
 *   pg_record_file_filter_sql()       pg_sw_form_list_filter_sql() and
 *                                     pg_sw_filter_sql_closed(), for the
 *                                     filters it can build (see there)
 *   pg_record_file_tree_shared_ids()  pg_sw_page_widgets()' walk
 *   pg_record_file_loop_children()    _split_widget_tree()'s loop_area search
 *   pg_record_file_classic_view_shows() get_file.php's list and item view
 *                                     checks, for a visitor not signed in
 *   pg_record_file_classic_standard_sql()
 *                                     get_standard_fields_for_view()
 *   pg_record_file_page_view()        pg_sw_page_widget() for the record view
 *   pg_record_file_page_view_access(), pg_record_file_page_view_form()
 *                                     what pg_sw_record_comment_context()
 *                                     reads of that widget
 *   pg_record_file_page_view_records() pg_sw_record_filter_state()
 *   pg_record_file_page_standard()    pg_sw_standard_fields(), and
 *                                     pg_sw_form_yields() for the names a
 *                                     form's own field takes
 *   pg_record_file_slug()             pg_sw_slugify()
 *   pg_record_file_site_date()        prepare_form_data_for_input(), 'date'
 *   pg_record_file_reference_code()   pg_coll_reference_lookup()
 *   pg_record_file_classic_filter_sql() the filters get_form_list_view.php
 *                                     builds from form_list_view_filters, and
 *                                     pg_form_list_view_filters_closed()
 *
 * CONTRACT - the functions in this file may only call each other, escape()
 * (both includers define it), check_view_access(), get_access_control_type()
 * and pg_auth_column_exists() of includes/authentication.php, get_file.php's
 * initialize_timezone() behind function_exists(), pg_site_datetime_sql() and
 * pg_site_session_zone_set() of includes/fn/site_time_sql.php (which needs
 * nothing else and is loaded where it is used), the pure functions of
 * includes/fn/duration_field.php (the same), pg_form_payment_stands_sql() of
 * includes/fn/form_payments.php (the same), pg_cf_option_answers() and
 * pg_cf_option_answers_sql() of includes/fn/form_option_answers.php (the
 * same), and PHP itself. Queries go
 * through pg_record_file_rows(), which answers a failed query with no rows,
 * so a database without the visual editor's tables keeps the file closed
 * instead of ending the request.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR') && !defined('PG_GET_FILE')) {
    exit;
}

/**
 * The widget types that show a form's records, as their renderer knows them
 * (_expand_system_widgets()): the record view, and the list under its current
 * and older names.
 *
 * @return array regionType => 'form_item_view' | 'form_list_view'
 */
function pg_record_file_widget_types()
{
    return array(
        'form_item_view'       => 'form_item_view',
        'form_list_view'       => 'form_list_view',
        'submitted_forms_list' => 'form_list_view',
        'form_list'            => 'form_list_view',
        'blog_list'            => 'form_list_view',
    );
}

/**
 * Whether a form widget shows the same records to every visitor: its access
 * setting is public and, for a list, the viewer filter is off. The rule of
 * pg_sw_form_widget_public().
 *
 * @param mixed $cfg the widget's system_region_config
 * @return bool
 */
function pg_record_file_widget_public($cfg)
{
    if (!is_array($cfg)) return false;
    $access = isset($cfg['access_control']) ? (string)$cfg['access_control'] : 'public';
    if ($access !== '' && $access !== 'public') return false;
    if (isset($cfg['regionType']) && $cfg['regionType'] === 'form_item_view') return true;
    return empty($cfg['viewer_filter']);
}

/**
 * Whether a record view shows Complete records only: it is not for the
 * submitter or signed-in visitors and no filter of it compares a field with
 * the viewer. The rule of pg_sw_record_view_complete_only().
 *
 * @param mixed $cfg the widget's system_region_config
 * @return bool
 */
function pg_record_file_view_complete_only($cfg)
{
    if (!is_array($cfg)) return true;
    $access = isset($cfg['access_control']) ? $cfg['access_control'] : 'public';
    if ($access === 'submitter_only' || $access === 'logged_in') return false;
    foreach (pg_record_file_merge_filters(array(), $cfg) as $filter) {
        $field   = isset($filter['field']) ? trim((string)$filter['field']) : '';
        $value   = isset($filter['value']) ? (string)$filter['value'] : '';
        $dynamic = isset($filter['dynamic_value']) ? (string)$filter['dynamic_value'] : '';
        if ($field === '' || $value !== '') continue;
        if ($dynamic === 'viewer' || $dynamic === 'viewers email address') return false;
    }
    return true;
}

/**
 * Whether a form widget shows a record to the user who sent it: its access
 * setting is one that lets the submitter in
 * (pg_sw_submitted_form_visible()), and a list filtered by the viewer counts
 * submitters among them, as it does unless that is switched off. An access
 * setting not known here shows it to nobody.
 *
 * @param mixed $cfg the widget's system_region_config
 * @return bool
 */
function pg_record_file_widget_own($cfg)
{
    if (!is_array($cfg)) return false;
    $access = isset($cfg['access_control']) ? $cfg['access_control'] : 'public';
    if (!in_array($access, array('', 'public', 'submitter_only', 'logged_in'), true)) return false;
    if (isset($cfg['regionType']) && $cfg['regionType'] === 'form_item_view') return true;
    if (empty($cfg['viewer_filter'])) return true;
    return !isset($cfg['viewer_filter_submitter']) || !empty($cfg['viewer_filter_submitter']);
}

/**
 * Whether a widget's config names the custom form $form_page_id, read the way
 * pg_sw_form_widget_form_page_id() reads it: custom_form_page_id, the older
 * form_page_id, or the source_page name (page names compare without case, as
 * the page table does).
 *
 * @param mixed  $cfg
 * @param int    $form_page_id
 * @param string $form_page_name
 * @return bool
 */
function pg_record_file_widget_form_matches($cfg, $form_page_id, $form_page_name)
{
    $form_page_id = (int)$form_page_id;
    if (!is_array($cfg) || $form_page_id <= 0) return false;
    if (!empty($cfg['custom_form_page_id'])) return (int)$cfg['custom_form_page_id'] === $form_page_id;
    if (!empty($cfg['form_page_id'])) return (int)$cfg['form_page_id'] === $form_page_id;
    if (!empty($cfg['source_page']) && is_scalar($cfg['source_page'])) {
        $name = (string)$form_page_name;
        return $name !== '' && mb_strtolower((string)$cfg['source_page'], 'UTF-8') === mb_strtolower($name, 'UTF-8');
    }
    return false;
}

/**
 * The identifiers a widget may name the attachment's field by, lower-cased:
 * the field name, the name without the characters a binding drops, and the
 * label. pg_sw_index_form_data() answers the same identifiers (and the
 * slugified label, which is left out here: a token written that way keeps
 * the file closed).
 *
 * @param string $name  form_fields.name
 * @param string $label form_fields.label
 * @return array identifier => true
 */
function pg_record_file_field_identifiers($name, $label = '')
{
    $out = array();
    $name = (string)$name;
    $candidates = array($name, preg_replace('/[^a-z0-9_]/i', '', $name), (string)$label);
    foreach ($candidates as $candidate) {
        $key = mb_strtolower(trim((string)$candidate), 'UTF-8');
        if ($key !== '') $out[$key] = true;
    }
    return $out;
}

/**
 * Whether a widget's tree prints the field: a text, html, src, alt, href,
 * value or poster (a video's picture) binding naming it (_apply_bindings()
 * turns each into its token), or its ^^token^^ written anywhere in the
 * tree, with or without a %%format%% suffix. The classic rule is the same:
 * the field's variable in the layout.
 * An attachments list (a loop_area with props.source 'form_record.files',
 * includes/fn/widgets_lists.php) prints the field its sourceArg names, and,
 * naming none, every upload field not kept for office use: $listed says
 * the field is one of those.
 *
 * @param mixed $tree        the decoded tree, or its JSON
 * @param array $identifiers pg_record_file_field_identifiers()
 * @param bool  $listed      a file upload field not kept for office use
 * @return bool
 */
function pg_record_file_tree_binds($tree, $identifiers, $listed = false)
{
    if (is_string($tree)) $tree = json_decode($tree, true);
    if (!is_array($tree) || !is_array($identifiers) || !$identifiers) return false;

    $renderable = array('text' => true, 'html' => true, 'src' => true, 'alt' => true, 'href' => true, 'value' => true, 'poster' => true);
    $stack = array($tree);
    while ($stack) {
        $node = array_pop($stack);
        if (isset($node['type'], $node['props']['source']) && $node['type'] === 'loop_area'
            && $node['props']['source'] === 'form_record.files') {
            $arg = (isset($node['props']['sourceArg']) && is_scalar($node['props']['sourceArg']) && !is_bool($node['props']['sourceArg']))
                ? mb_strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string)$node['props']['sourceArg']), 'UTF-8') : '';
            if ($arg === '' ? $listed : isset($identifiers[$arg])) return true;
        }
        foreach ($node as $key => $value) {
            if ($key === '_bindings' && is_array($value)) {
                foreach ($value as $prop => $field) {
                    if (!isset($renderable[$prop]) || !is_scalar($field)) continue;
                    $safe = mb_strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string)$field), 'UTF-8');
                    if ($safe !== '' && isset($identifiers[$safe])) return true;
                }
                continue;
            }
            if (is_array($value)) {
                $stack[] = $value;
            } elseif (is_string($value) && strpos($value, '^^') !== false
                && preg_match_all('/\^\^(.*?)\^\^/', $value, $matches)) {
                foreach ($matches[1] as $token) {
                    if (isset($identifiers[mb_strtolower(trim($token), 'UTF-8')])) return true;
                }
            }
        }
    }
    return false;
}

/**
 * The children of a tree's first loop_area that is not a list (a list has a
 * non-empty string props.source and holds no main loop, so it is skipped
 * with everything in it), found depth first in child order from the root's
 * children: the record template _split_widget_tree() cuts out. Null when
 * the tree has none.
 *
 * @param mixed $tree the decoded tree, or its JSON
 * @return array|null
 */
function pg_record_file_loop_children($tree)
{
    if (is_string($tree)) $tree = json_decode($tree, true);
    if (!is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) return null;
    // Pre-order, the first child walked first; the root itself is not a
    // candidate.
    $stack = array_reverse($tree['children']);
    while ($stack) {
        $node = array_pop($stack);
        if (!is_array($node)) continue;
        if (isset($node['type']) && $node['type'] === 'loop_area' && isset($node['props']) && is_array($node['props'])
            && isset($node['props']['source']) && is_string($node['props']['source']) && $node['props']['source'] !== '') {
            continue;
        }
        if (isset($node['type']) && $node['type'] === 'loop_area') {
            return (isset($node['children']) && is_array($node['children'])) ? $node['children'] : array();
        }
        if (!empty($node['children']) && is_array($node['children'])) {
            foreach (array_reverse($node['children']) as $child) $stack[] = $child;
        }
    }
    return null;
}

/**
 * Whether a form widget prints the field for a record
 * (pg_record_file_tree_binds()) in the part of its tree that receives the
 * record's values. A list draws its surround once, with no record, and sweeps
 * the identifiers left there, so only its loop_area counts. A record view
 * fills its surround with the record too, and a tree with no loop_area is
 * the record template as a whole: there the whole tree counts.
 *
 * @param mixed $cfg         the widget's system_region_config
 * @param mixed $tree        the decoded tree, or its JSON
 * @param array $identifiers pg_record_file_field_identifiers()
 * @param bool  $listed      a file upload field not kept for office use
 * @return bool
 */
function pg_record_file_widget_binds($cfg, $tree, $identifiers, $listed = false)
{
    if (is_string($tree)) $tree = json_decode($tree, true);
    $types = pg_record_file_widget_types();
    $type  = (is_array($cfg) && isset($cfg['regionType']) && is_string($cfg['regionType'])) ? $cfg['regionType'] : '';
    if (isset($types[$type]) && $types[$type] === 'form_list_view') {
        $loop = pg_record_file_loop_children($tree);
        if ($loop !== null) $tree = array('children' => $loop);
    }
    return pg_record_file_tree_binds($tree, $identifiers, $listed);
}

/**
 * The shared components a page tree places, in tree order, without looking
 * inside them: the walk pg_sw_page_widgets() makes. A widget nested in
 * another shared component is not found there either.
 *
 * @param mixed $tree the decoded tree, or its JSON
 * @return int[]
 */
function pg_record_file_tree_shared_ids($tree)
{
    if (is_string($tree)) $tree = json_decode($tree, true);
    $ids = array();
    if (!is_array($tree)) return $ids;
    $stack = array($tree);
    while ($stack) {
        $node = array_pop($stack);
        if (!is_array($node)) continue;
        if (isset($node['type']) && $node['type'] === 'shared_ref') {
            $sid = (int)(isset($node['props']['sharedId']) ? $node['props']['sharedId'] : 0);
            if ($sid > 0 && !in_array($sid, $ids, true)) $ids[] = $sid;
            continue;
        }
        if (!empty($node['children']) && is_array($node['children'])) {
            // Pushed in reverse so the first child is walked first.
            foreach (array_reverse($node['children']) as $child) $stack[] = $child;
        }
    }
    return $ids;
}

/**
 * Standard field names: pg_sw_standard_fields() and the names the list
 * template answers itself. A filter on one of them reads joined tables this
 * file does not build, so pg_record_file_filter_sql() gives no answer for it
 * without its $page.
 * The test keeps this list a superset of pg_sw_standard_fields().
 *
 * @return string[]
 */
function pg_record_file_standard_names()
{
    return array(
        'reference_code', 'complete', 'address_name', 'tracking_code', 'affiliate_code', 'referring_url',
        'submitter', 'submitted_date_and_time', 'last_modifier', 'last_modified_date_and_time',
        'number_of_views', 'number_of_comments', 'recent_views', 'newest_comment_name', 'newest_comment',
        'newest_comment_date_and_time', 'newest_comment_id', 'newest_activity_date_and_time',
        'comment_attachments', 'form_item_view', 'submitted_form_id', 'submitter_user_id', 'submitter_name',
    );
}

/**
 * The standard fields read from the record's own row (or its fee order), so
 * a query over `forms` alone can filter by them.
 *
 * @return string[]
 */
function pg_record_file_row_standard_names()
{
    return array(
        'reference_code', 'complete', 'address_name', 'tracking_code', 'affiliate_code', 'referring_url',
        'submitted_date_and_time', 'last_modified_date_and_time', 'order_number', 'paid',
    );
}

/**
 * One filter comparison, as prepare_sql_operation() writes it.
 *
 * @param string $operator
 * @param string $operand_1 SQL
 * @param string $operand_2 value
 * @return string
 */
function pg_record_file_sql_operation($operator, $operand_1, $operand_2)
{
    $operand_2 = (string)$operand_2;
    $size  = array('is less than', 'is less than or equal to', 'is greater than', 'is greater than or equal to');
    $quote = (in_array($operator, $size, true) && !is_numeric($operand_2)) ? "'" : '';
    // escape_like(): the backslash first, or a value holding one escapes the
    // letter after it and matches other rows than the list shows.
    $like  = str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $operand_2);
    switch ($operator) {
        case 'does not contain':
            return "IFNULL(" . $operand_1 . ", '') NOT LIKE '%" . escape($like) . "%'";
        case 'is equal to':
            return "IFNULL(" . $operand_1 . ", '') = '" . escape($operand_2) . "'";
        case 'is not equal to':
            return "IFNULL(" . $operand_1 . ", '') != '" . escape($operand_2) . "'";
        case 'is less than':
            return "IFNULL(" . $operand_1 . ", '') < " . $quote . escape($operand_2) . $quote;
        case 'is less than or equal to':
            return "IFNULL(" . $operand_1 . ", '') <= " . $quote . escape($operand_2) . $quote;
        case 'is greater than':
            return "IFNULL(" . $operand_1 . ", '') > " . $quote . escape($operand_2) . $quote;
        case 'is greater than or equal to':
            return "IFNULL(" . $operand_1 . ", '') >= " . $quote . escape($operand_2) . $quote;
        case 'contains':
        default:
            return "IFNULL(" . $operand_1 . ", '') LIKE '%" . escape($like) . "%'";
    }
}

/**
 * The WHERE that holds a form's records to a list of filters, for a query
 * over `forms`, with no address: the SQL pg_sw_form_list_filter_sql() writes
 * for the same filters, and its fail-closed rule (pg_sw_filter_sql_closed()).
 *
 * `closed` is true when a filter names an unknown operator, comes after the
 * fiftieth, or names a field the form does not have; with $strict (a record
 * view) also for a filter valued from the address, which a list leaves out.
 * It is also true for a filter this file does not build without $page: one
 * on a standard field, one compared with the viewer or the viewer's e-mail
 * address, a date typed in the site's own format, and a collection's
 * reference field compared with "is (not) equal to" a value. Those keep the
 * file closed, never open.
 *
 * With $page they are built too. Without its viewer (a form field's own
 * upload, pg_record_file_filter_verdict()) a filter that compares the person
 * reading still closes, and so does a standard field that needs the joins of
 * pg_record_file_page_view_records()' query (pg_record_file_row_standard_names()).
 *
 * @param mixed $filters the widget's `filters`
 * @param array $fields  the form's fields keyed by lower-case name (id, name,
 *                       type, multiple, and collection_kind with
 *                       reference_page_id where the columns exist),
 *                       information blocks and nameless fields left out
 *                       (pg_sw_filter_form_fields())
 * @param bool  $strict
 * @param array|null $page form_page_id, and viewer
 *                       (pg_record_file_classic_filter_sql()'s) where the
 *                       reader is known and the query has the joins
 * @return array where (string), closed (bool)
 */
function pg_record_file_filter_sql($filters, $fields, $strict = false, $page = null)
{
    $out    = array('where' => '', 'closed' => false);
    $closed = array('where' => ' AND (0 = 1)', 'closed' => true);
    if (!is_array($filters) || !$filters) return $out;
    if (!is_array($fields)) $fields = array();

    $operators = array(
        'contains', 'does not contain', 'is equal to', 'is not equal to',
        'is less than', 'is less than or equal to', 'is greater than', 'is greater than or equal to',
    );
    $dynamic_values = array(
        'current date', 'current date and time', 'current time', 'days ago',
        'viewer', 'viewers email address', 'url parameter', 'shown record', 'shown record rows',
    );
    $standard = array_flip(pg_record_file_standard_names());

    foreach (array_values($filters) as $position => $filter) {
        if (!is_array($filter)) continue;
        // A field or value that is not text names nothing the form has.
        if ((isset($filter['field']) && !is_scalar($filter['field']))
            || (isset($filter['value']) && !is_scalar($filter['value']))) return $closed;
        $field    = isset($filter['field']) ? trim((string)$filter['field']) : '';
        $operator = (isset($filter['operator']) && is_scalar($filter['operator'])) ? (string)$filter['operator'] : '';
        if ($field === '') continue;
        if ($position >= 50 || !in_array($operator, $operators, true)) return $closed;

        $value   = isset($filter['value']) ? (string)$filter['value'] : '';
        $dynamic = (isset($filter['dynamic_value']) && is_scalar($filter['dynamic_value'])) ? (string)$filter['dynamic_value'] : '';
        if (!in_array($dynamic, $dynamic_values, true)) $dynamic = '';

        // The shown record's rows take only reference_code compared with
        // "is equal to"; any other such filter closes the list.
        if ($dynamic === 'shown record rows' && $value === ''
            && (mb_strtolower($field, 'UTF-8') !== 'reference_code' || $operator !== 'is equal to')) {
            return $closed;
        }

        // A value from the address (a parameter, the shown record or its
        // rows): a fixed value wins over it; without one a list leaves the
        // filter out and a record view shows nothing.
        if ($dynamic === 'url parameter' || $dynamic === 'shown record' || $dynamic === 'shown record rows') {
            $dynamic = '';
            if ($value === '') {
                if ($strict) return $closed;
                continue;
            }
        }

        $key = mb_strtolower($field, 'UTF-8');
        $own = ($page === null) ? null : pg_record_file_page_standard($field, $page['form_page_id']);
        if ($own !== null && !isset($page['viewer']) && !in_array($field, pg_record_file_row_standard_names(), true)) return $closed;
        if ($own === null && (($page === null && isset($standard[$key])) || !isset($fields[$key]) || !is_array($fields[$key]))) return $closed;

        $row      = ($own === null) ? $fields[$key] : array('id' => 0, 'type' => $own['type']);
        $field_id = (int)$row['id'];
        $type     = isset($row['type']) ? (string)$row['type'] : '';
        $multiple = isset($row['multiple']) ? (int)$row['multiple'] : 0;

        // A collection's reference field compared with a value: the forms
        // module looks the value up among the target form's records and
        // asks whether a text box's list of codes holds it. Without $page
        // that is not asked, and the raw text would pass records the page
        // keeps out.
        $reference = null;
        if (($operator === 'is equal to' || $operator === 'is not equal to') && $value !== ''
            && pg_record_file_reference_field($row)) {
            if ($page === null) return $closed;
            $reference = pg_record_file_reference_code($row['reference_page_id'], $value);
            if ($reference !== null) $value = $reference;
        }

        // A length of time is compared by its seconds, as the list does it.
        $kind = (isset($row['collection_kind']) && is_string($row['collection_kind'])) ? $row['collection_kind'] : '';
        if ($type === 'text box' && stripos($kind, 'duration') !== false) {
            require_once(dirname(__FILE__) . '/fn/duration_field.php');
            $duration_sql = pg_duration_filter_sql($field_id, pg_duration_unit($kind), $operator, $value);
            if ($duration_sql !== '') {
                $out['where'] .= ' AND ' . $duration_sql;
                continue;
            }
        }

        // A renamed option finds the answers under every value it had, as the
        // list does it, so the list and its files open for the same records.
        $option = null;
        if ($own === null && $reference === null && $value !== '' && !empty($row['rules'])
            && ($operator === 'is equal to' || $operator === 'is not equal to')
            && in_array($type, array('pick list', 'radio button', 'check box'), true)) {
            require_once(dirname(__FILE__) . '/fn/form_option_answers.php');
            $option = pg_cf_option_answers(array('rules' => $row['rules']), array_column(pg_record_file_rows(
                "SELECT value FROM form_field_options WHERE form_field_id = '" . $field_id . "'"), 'value'), $value);
        }

        if ($own !== null) {
            $operand_1 = $own['sql'];
        } elseif ($option !== null) {
            $operand_1 = pg_cf_option_answers_sql($option, $field_id, 'escape');
            $operator  = ($operator === 'is equal to') ? 'is greater than' : 'is equal to';
            $value     = '0';
            $dynamic   = '';
        } elseif (($type === 'pick list' && $multiple === 1) || $type === 'check box') {
            if ($operator === 'is equal to' || $operator === 'is not equal to') {
                $operand_1 = "(SELECT COUNT(*) FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '$field_id') AND (form_data.data = '" . escape($value) . "'))";
                $operator  = ($operator === 'is equal to') ? 'is greater than' : 'is equal to';
                $value     = '0';
                $dynamic   = '';
            } else {
                $operand_1 = "(SELECT GROUP_CONCAT(form_data.data ORDER BY form_data.id ASC SEPARATOR ', ') FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '$field_id'))";
            }
        } elseif ($reference !== null && $type === 'text box') {
            $operand_1 = "(FIND_IN_SET('" . escape($value) . "', REPLACE(IFNULL(" . pg_record_file_answer_sql($field_id) . ", ''), ' ', '')) > 0)";
            $value     = '1';
            $dynamic   = '';
        } elseif ($type === 'file upload' || $type === 'signature') {
            $operand_1 = "(SELECT files.name FROM form_data LEFT JOIN files ON form_data.file_id = files.id WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '$field_id') LIMIT 1)";
        } else {
            $operand_1 = "(SELECT form_data.data FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '$field_id') LIMIT 1)";
        }

        if ($value !== '') {
            // A date typed in the site's format is compared as stored.
            if ($type === 'date' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && preg_match('/^\d{1,2}[-\/.]\d{1,2}[-\/.]\d{4}$/', $value)) {
                if ($page === null) return $closed;
                $value = pg_record_file_site_date($value);
            }
            if ($type === 'date and time') {
                $value = str_replace('T', ' ', $value);
                if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)) $value .= ':00';
            }
            $operand_2 = $value;
        } elseif ($dynamic !== '') {
            $attribute = isset($filter['dynamic_value_attribute']) && is_scalar($filter['dynamic_value_attribute'])
                ? (int)$filter['dynamic_value_attribute'] : 0;
            switch ($dynamic) {
                case 'current date':
                    $operand_2 = date('Y-m-d');
                    break;
                case 'current date and time':
                    $operand_2 = date('Y-m-d H:i:s');
                    break;
                case 'current time':
                    $operand_2 = date('H:i:s');
                    break;
                case 'days ago':
                    $operand_2 = date('Y-m-d H:i:s', time() - (86400 * $attribute));
                    break;
                default:
                    // The viewer and the viewer's e-mail address. One who is
                    // not known equals no value.
                    if (!isset($page['viewer'])) return $closed;
                    $operand_2 = (string)$page['viewer'][($dynamic === 'viewer') ? 'username' : 'email_address'];
                    if (trim($operand_2) === '') {
                        $out['where'] .= ($operator === 'is not equal to' || $operator === 'does not contain')
                            ? ' AND ((TRUE = TRUE))' : ' AND ((TRUE = FALSE))';
                        continue 2;
                    }
            }
        } else {
            $operand_2 = '';
        }

        // A record without the number is neither below nor above one, as in
        // the list.
        $answered = ($own === null && $type === 'text box' && strtolower(trim($kind)) === 'number' && is_numeric($operand_2)
            && in_array($operator, array('is less than', 'is less than or equal to', 'is greater than', 'is greater than or equal to'), true))
            ? "IFNULL(" . $operand_1 . ", '') != '' AND " : '';

        $out['where'] .= ' AND (' . $answered . pg_record_file_sql_operation($operator, $operand_1, $operand_2) . ')';
    }

    return $out;
}

/**
 * The SQL of a record's one answer in a field.
 *
 * @param int $field_id
 * @return string
 */
function pg_record_file_answer_sql($field_id)
{
    return "(SELECT form_data.data FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . (int)$field_id . "') LIMIT 1)";
}

/**
 * The standard field a designed page's filter names, by its exact name, or
 * null when it names none: also for a name the form's own field takes
 * (pg_sw_form_field_wins()), and for the names with no SQL of their own.
 *
 * @param string $name
 * @param int    $form_page_id
 * @return array|null sql, type ('date and time' or '')
 */
function pg_record_file_page_standard($name, $form_page_id)
{
    $name = (string)$name;
    if (in_array($name, array('submitter_name', 'order_number', 'paid'), true)) {
        if ($name !== 'submitter_name') {
            foreach (array('custom_form_pages' => 'payment', 'forms' => 'order_id') as $table => $column) {
                if (!pg_auth_column_exists($table, $column)) return null;
            }
            if (!pg_auth_column_exists('forms', 'paid_at')) return null;
        }
        foreach (pg_record_file_rows("SELECT name, label FROM form_fields WHERE page_id = '" . (int)$form_page_id . "'") as $row) {
            $own = pg_record_file_field_identifiers(trim((string)$row['name']), trim((string)$row['label']));
            if (isset($own[$name]) || pg_record_file_slug($row['label']) === $name) return null;
        }
        if ($name === 'order_number') {
            $sql = '(SELECT orders.order_number FROM orders WHERE (forms.order_id != 0) AND (orders.id = forms.order_id) AND (orders.order_number != 0))';
        } elseif ($name === 'paid') {
            if (!function_exists('pg_form_payment_stands_sql')) require_once(dirname(__FILE__) . '/fn/form_payments.php');
            $sql = 'CASE WHEN ' . pg_form_payment_stands_sql('forms') . ' THEN "Paid" ELSE "" END';
        } else {
            $sql = "IFNULL(NULLIF(TRIM(CONCAT_WS(' ', NULLIF(TRIM(submitter_contact.first_name), ''), NULLIF(TRIM(submitter_contact.last_name), ''))), ''),"
                . " IFNULL(TRIM(submitter_contact.nickname), ''))";
        }
        return array('sql' => $sql, 'type' => '');
    }
    $standard = pg_record_file_classic_standard_sql();
    if (!isset($standard[$name])) return null;
    return array('sql' => $standard[$name], 'type' => (substr($name, -14) === '_date_and_time') ? 'date and time' : '');
}

/**
 * A label as the identifier a template may name it by (pg_sw_slugify()).
 * Read only for the few standard names that yield to a form's field, which
 * never yield to the spelling with plain letters.
 *
 * @param mixed $label
 * @return string
 */
function pg_record_file_slug($label)
{
    $label = strtr(mb_strtolower(trim((string)$label), 'UTF-8'), array(
        'ı' => 'i', 'İ' => 'i', 'ğ' => 'g', 'Ğ' => 'g',
        'ü' => 'u', 'Ü' => 'u', 'ş' => 's', 'Ş' => 's',
        'ö' => 'o', 'Ö' => 'o', 'ç' => 'c', 'Ç' => 'c',
        'â' => 'a', 'î' => 'i', 'û' => 'u',
    ));
    return trim(preg_replace('/[^a-z0-9_]+/', '_', $label), '_');
}

/**
 * A date typed in the site's own order (31.12.2026 or 12/31/2026) as it is
 * stored. get_file.php defines no DATE_FORMAT, so the setting is read there.
 *
 * @param string      $value three numbers, the year last
 * @param string|null $format config.date_format; null reads the site's
 * @return string
 */
function pg_record_file_site_date($value, $format = null)
{
    if ($format === null) {
        if (defined('DATE_FORMAT')) {
            $format = DATE_FORMAT;
        } else {
            $config = pg_record_file_rows("SELECT date_format FROM config LIMIT 1");
            $format = $config ? $config[0]['date_format'] : '';
        }
    }
    $parts = preg_split('/[-\/.]/', (string)$value) + array('', '', '');
    $month = ($format == 'month_day') ? $parts[0] : $parts[1];
    $day   = ($format == 'month_day') ? $parts[1] : $parts[0];
    return str_pad($parts[2], 4, '0', STR_PAD_LEFT) . '-' . str_pad($month, 2, '0', STR_PAD_LEFT) . '-' . str_pad($day, 2, '0', STR_PAD_LEFT);
}

/**
 * The code of the complete record of a form a filter value names, by address
 * name (one it had before too) or by reference code; null when none has it.
 *
 * @param int    $form_page_id
 * @param string $value
 * @return string|null
 */
function pg_record_file_reference_code($form_page_id, $value)
{
    $form_page_id = (int)$form_page_id;
    $value        = (string)$value;
    if ($form_page_id <= 0 || $value === '' || strlen($value) > 255) return null;
    $same = "= CAST('" . escape($value) . "' AS BINARY)";
    $rows = pg_record_file_rows(
        "SELECT forms.reference_code FROM forms
         WHERE forms.page_id = '" . $form_page_id . "'
           AND forms.complete = 1
           AND forms.reference_code != ''
           AND (CAST(forms.address_name AS BINARY) $same OR CAST(forms.reference_code AS BINARY) $same)
         ORDER BY (CAST(forms.address_name AS BINARY) $same) DESC, forms.id ASC
         LIMIT 1");
    if (!$rows && trim($value) !== '') {
        $same = "= CAST('" . escape(trim($value)) . "' AS BINARY)";
        $rows = pg_record_file_rows(
            "SELECT forms.reference_code FROM form_old_address
             INNER JOIN forms ON forms.id = form_old_address.form_id AND forms.page_id = form_old_address.page_id
             WHERE form_old_address.page_id = '" . $form_page_id . "'
               AND CAST(form_old_address.address_name AS BINARY) $same
               AND forms.address_name != form_old_address.address_name
               AND forms.complete = 1
               AND forms.reference_code != ''
             ORDER BY form_old_address.id DESC
             LIMIT 1");
    }
    return $rows ? (string)$rows[0]['reference_code'] : null;
}

/**
 * The field types a collection's reference kind takes (pg_coll_kinds()).
 *
 * @return string[]
 */
function pg_record_file_reference_types()
{
    return array('text box', 'pick list', 'radio button', 'check box');
}

/**
 * Whether a form field is a collection's reference to another form, read
 * as pg_sw_form_list_filter_sql() reads it (pg_coll_field_kind()): kind
 * 'reference' on a type that kind takes, naming a target form.
 *
 * @param mixed $field a row of pg_record_file_filter_sql()'s $fields
 * @return bool
 */
function pg_record_file_reference_field($field)
{
    if (!is_array($field) || empty($field['reference_page_id'])) return false;
    $kind = (isset($field['collection_kind']) && is_string($field['collection_kind'])) ? strtolower(trim($field['collection_kind'])) : '';
    $type = isset($field['type']) ? (string)$field['type'] : '';
    return $kind === 'reference' && in_array($type, pg_record_file_reference_types(), true);
}

/**
 * The filters a list's records go through when each is addressed on its
 * detail page: the record view's first, then the list's
 * (pg_sw_merge_record_filters()). Rows that are not arrays are dropped, as
 * pg_sw_record_view_filters() drops them.
 *
 * @param mixed $list_cfg
 * @param mixed $view_cfg
 * @return array
 */
function pg_record_file_merge_filters($list_cfg, $view_cfg)
{
    $view = array();
    if (is_array($view_cfg) && isset($view_cfg['filters']) && is_array($view_cfg['filters'])) {
        foreach ($view_cfg['filters'] as $filter) {
            if (is_array($filter)) $view[] = $filter;
        }
    }
    $list = (is_array($list_cfg) && isset($list_cfg['filters']) && is_array($list_cfg['filters']))
        ? array_values($list_cfg['filters']) : array();
    return array_merge($view, $list);
}

/**
 * Whether one form widget shows the record's file to this visitor - the
 * decision itself, over facts gathered beforehand:
 *
 *   cfg, tree                      the widget's config and tree
 *   form_page_id, form_page_name   the record's custom form
 *   identifiers                    pg_record_file_field_identifiers()
 *   listed                         the field is an upload not kept for
 *                                  office use (pg_record_file_tree_binds())
 *   media                          the field is the form's RSS media field, not
 *                                  for office use (pg_record_file_media_open())
 *   pages                          the pages carrying the widget, each
 *                                  array('binned', 'draft', 'viewable')
 *   filters                        'pass', 'fail' or 'closed' for the record
 *   own                            the visitor is the user who sent the
 *                                  record (pg_record_file_own_access())
 *
 * It does: a record view or a list of that form, public
 * (pg_record_file_widget_public()), whose tree prints the field (the media
 * field counts as printed by every view of the record), on at least one page
 * that is neither in the recycle bin nor among the drafts and that the
 * visitor may view, and whose filters the record passes. For the visitor's
 * own record the widget need not be public, only show it to its sender
 * (pg_record_file_widget_own()); the rest holds as for everybody.
 *
 * @param array $facts
 * @return bool
 */
function pg_record_file_view_grants($facts)
{
    if (!is_array($facts) || !isset($facts['cfg']) || !is_array($facts['cfg'])) return false;
    $cfg   = $facts['cfg'];
    $types = pg_record_file_widget_types();
    $type  = isset($cfg['regionType']) && is_string($cfg['regionType']) ? $cfg['regionType'] : '';
    if (!isset($types[$type])) return false;
    if (!pg_record_file_widget_form_matches($cfg,
            isset($facts['form_page_id']) ? $facts['form_page_id'] : 0,
            isset($facts['form_page_name']) ? $facts['form_page_name'] : '')) return false;
    if (!(empty($facts['own']) ? pg_record_file_widget_public($cfg) : pg_record_file_widget_own($cfg))) return false;
    if (empty($facts['media']) && !pg_record_file_widget_binds($cfg, isset($facts['tree']) ? $facts['tree'] : null,
            isset($facts['identifiers']) ? $facts['identifiers'] : array(), !empty($facts['listed']))) return false;
    if (!isset($facts['filters']) || $facts['filters'] !== 'pass') return false;
    return pg_record_file_open_page(isset($facts['pages']) ? $facts['pages'] : array());
}

/**
 * Whether one of a widget's pages shows it to this visitor: neither in the
 * recycle bin nor among the drafts, and viewable.
 *
 * @param mixed $pages list of array('binned', 'draft', 'viewable')
 * @return bool
 */
function pg_record_file_open_page($pages)
{
    if (!is_array($pages)) return false;
    foreach ($pages as $page) {
        if (!is_array($page)) continue;
        if (!empty($page['binned']) || !empty($page['draft'])) continue;
        if (!empty($page['viewable'])) return true;
    }
    return false;
}

/**
 * Rows of a query, or none when it fails: this file runs inside a file
 * request, where a failed query must keep the file closed, not end the
 * request.
 *
 * @param string $query
 * @param bool   $failed set to whether it failed
 * @return array
 */
function pg_record_file_rows($query, &$failed = false)
{
    $failed = true;
    if (!class_exists('db', false) || !isset(db::$con) || !db::$con) return array();
    $result = @mysqli_query(db::$con, $query);
    if (!$result || $result === true) return array();
    $failed = false;
    $rows = array();
    while ($row = mysqli_fetch_assoc($result)) $rows[] = $row;
    return $rows;
}

/**
 * Which of these records a query lets through, 500 of them asked at a time.
 * Null when it failed for any of them: then none is known to pass.
 *
 * @param int[]    $form_ids forms.id
 * @param callable $query    the ids as SQL => the query, whose rows hold the
 *                           id of each record that passes
 * @return array|null form id => true
 */
function pg_record_file_records_passing($form_ids, $query)
{
    $passing = array();
    foreach (array_chunk(array_unique(array_map('intval', $form_ids)), 500) as $some) {
        $rows = pg_record_file_rows($query(implode(',', $some)), $failed);
        if ($failed) return null;
        foreach ($rows as $row) $passing[(int)$row['id']] = true;
    }
    return $passing;
}

/**
 * The file that took the place of an upload only the History still holds
 * (the Preview's picture change, a restore): the one the same field of the
 * same complete record has now (form_old_file), when a visitor who is not
 * signed in may open it (pg_record_file_anonymous_access(), the answer
 * get_file.php gives). '' in every other case, also before the table exists.
 *
 * @param int    $file_id files.id of the upload asked for
 * @param string $name    its files.name
 * @return string the name of the file of today
 */
function pg_record_file_replaced_by($file_id, $name)
{
    $rows = pg_record_file_rows(
        "SELECT files.id, files.name
        FROM form_old_file
        INNER JOIN forms ON forms.id = form_old_file.form_id AND forms.complete = 1
        INNER JOIN form_data ON form_data.form_id = form_old_file.form_id AND form_data.form_field_id = form_old_file.form_field_id
        INNER JOIN files ON files.id = form_data.file_id
        WHERE form_old_file.file_name = '" . escape((string) $name) . "'
          AND files.id != '" . (int) $file_id . "'
        ORDER BY form_old_file.id DESC
        LIMIT 1");
    return ($rows && pg_record_file_anonymous_access($rows[0]['id'])) ? (string) $rows[0]['name'] : '';
}

/**
 * The SQL expression of a page's layout tree: its own, else its style's
 * (pg_page_tree_sql_expr()).
 *
 * @return string
 */
function pg_record_file_tree_sql()
{
    static $expr = null;
    if ($expr === null) {
        $expr = pg_auth_column_exists('page', 'page_tree_json')
            ? "COALESCE(NULLIF(page.page_tree_json, ''), style.style_tree_json)"
            : 'style.style_tree_json';
    }
    return $expr;
}

/**
 * The folders a page may not be shown from: the recycle bin with every
 * folder under it, and the drafts folder.
 *
 * @return array 'binned' => int[], 'draft' => int
 */
function pg_record_file_closed_folders()
{
    static $out = null;
    if ($out !== null) return $out;
    $out = array('binned' => array(), 'draft' => 0);

    $columns = array();
    foreach (array('recycle_folder_id', 'draft_folder_id') as $column) {
        if (pg_auth_column_exists('config', $column)) $columns[] = $column;
    }
    if (!$columns) return $out;
    $config = pg_record_file_rows("SELECT " . implode(', ', $columns) . " FROM config LIMIT 1");
    $config = $config ? $config[0] : array();

    $bin = isset($config['recycle_folder_id']) ? (int)$config['recycle_folder_id'] : 0;
    if ($bin > 0) {
        $children = array();
        foreach (pg_record_file_rows("SELECT folder_id, folder_parent FROM folder") as $row) {
            $children[(int)$row['folder_parent']][] = (int)$row['folder_id'];
        }
        $out['binned'] = array($bin);
        $stack = array($bin);
        while ($stack) {
            $folder = array_pop($stack);
            if (empty($children[$folder])) continue;
            foreach ($children[$folder] as $child) {
                if (in_array($child, $out['binned'], true)) continue;
                $out['binned'][] = $child;
                $stack[] = $child;
            }
        }
    }
    $out['draft'] = isset($config['draft_folder_id']) ? (int)$config['draft_folder_id'] : 0;
    return $out;
}

/**
 * The query that finds the pages carrying any of the shared components: one
 * column per component (s<id>) telling whether the page's tree places it.
 * With $page_ids (an array) it reads only those pages and the home page; a
 * list's detail page and the home page are where record views and lists
 * usually sit. Without it, it scans every page tree with one LIKE per
 * component, a prefix of the exact pair the columns test, so the trees are
 * read once per component; the exact pair runs only on the rows found.
 *
 * @param int[]      $sids     component ids, each > 0
 * @param string     $expr     pg_record_file_tree_sql()
 * @param int[]|null $page_ids
 * @return string '' when there is no component
 */
function pg_record_file_pages_sql($sids, $expr, $page_ids = null)
{
    $columns = array();
    $likes   = array();
    foreach ((array)$sids as $sid) {
        $sid = (int)$sid;
        if ($sid <= 0) continue;
        $columns[] = "($expr LIKE '%\"sharedId\":" . $sid . ",%' OR $expr LIKE '%\"sharedId\":" . $sid . "}%') AS s" . $sid;
        $likes[]   = "$expr LIKE '%\"sharedId\":" . $sid . "%'";
    }
    if (!$columns) return '';
    if (is_array($page_ids)) {
        $ids = array();
        foreach ($page_ids as $page_id) {
            if ((int)$page_id > 0) $ids[(int)$page_id] = (int)$page_id;
        }
        $where = ($ids ? "page.page_id IN (" . implode(',', $ids) . ") OR " : '') . "page.page_home = 'yes'";
    } else {
        $where = implode(' OR ', $likes);
    }
    return "SELECT page.page_id, page.page_folder, " . implode(', ', $columns) . "
         FROM page
         INNER JOIN style ON page.page_style = style.style_id
         WHERE " . $where;
}

/**
 * The pages carrying any of the shared components, each with the facts
 * pg_record_file_view_grants() reads, keyed by component id: those of
 * $page_ids and the home page, or with null every page, in one scan of the
 * page trees (pg_record_file_pages_sql()). A page is viewable when this
 * visitor may view its folder; with $anonymous, when the folder is public.
 *
 * @param int[]      $sids
 * @param int[]|null $page_ids
 * @param bool       $anonymous judge the pages for a visitor not signed in
 * @return array sid => list of array('page_id', 'binned', 'draft', 'viewable')
 */
function pg_record_file_widget_pages($sids, $page_ids = null, $anonymous = false)
{
    static $views = array();
    $mode = $anonymous ? 'a' : 'v';
    $out = array();
    foreach ((array)$sids as $sid) {
        if ((int)$sid > 0) $out[(int)$sid] = array();
    }
    $sql = pg_record_file_pages_sql(array_keys($out), pg_record_file_tree_sql(), $page_ids);
    if ($sql === '') return $out;
    $closed = pg_record_file_closed_folders();
    foreach (pg_record_file_rows($sql) as $row) {
        $folder = (int)$row['page_folder'];
        $binned = in_array($folder, $closed['binned'], true);
        $draft  = $closed['draft'] > 0 && $folder === $closed['draft'];
        $page   = null;
        foreach (array_keys($out) as $sid) {
            // A row the prefix found for another id (12 for 123) places none.
            if (empty($row['s' . $sid])) continue;
            if ($page === null) {
                if (!$binned && !$draft && !isset($views[$mode . $folder])) {
                    // The folder check of the classic branch, or for a
                    // visitor not signed in the folder's own setting;
                    // skipped for a page that is closed anyway.
                    $views[$mode . $folder] = $anonymous ? pg_record_file_folder_public($folder) : (check_view_access($folder) == true);
                }
                $page = array(
                    'page_id'  => (int)$row['page_id'],
                    'binned'   => $binned,
                    'draft'    => $draft,
                    'viewable' => (!$binned && !$draft) ? $views[$mode . $folder] : false,
                );
            }
            $out[$sid][] = $page;
        }
    }
    return $out;
}

/**
 * The record view a list's records are addressed on: the first form_item_view
 * on the list's detail page that shows the same form, as the list's feed
 * picks it. Its config, or an empty array.
 *
 * @param int    $detail_page_id
 * @param int    $form_page_id
 * @param string $form_page_name
 * @return array
 */
function pg_record_file_detail_view($detail_page_id, $form_page_id, $form_page_name)
{
    static $cache = array();
    $detail_page_id = (int)$detail_page_id;
    if ($detail_page_id <= 0) return array();
    $key = $detail_page_id . '|' . (int)$form_page_id;
    if (!isset($cache[$key])) $cache[$key] = pg_record_file_find_detail_view($detail_page_id, $form_page_id, $form_page_name);
    return $cache[$key];
}

/**
 * pg_record_file_detail_view() without its memo.
 *
 * @param int    $detail_page_id
 * @param int    $form_page_id
 * @param string $form_page_name
 * @return array
 */
function pg_record_file_find_detail_view($detail_page_id, $form_page_id, $form_page_name)
{
    $tree = pg_record_file_rows(
        "SELECT " . pg_record_file_tree_sql() . " AS tree
         FROM page
         INNER JOIN style ON page.page_style = style.style_id
         WHERE page.page_id = '" . $detail_page_id . "' LIMIT 1");
    $sids = $tree ? pg_record_file_tree_shared_ids((string)$tree[0]['tree']) : array();
    if (!$sids) return array();
    $configs = array();
    foreach (pg_record_file_rows(
        "SELECT id, system_region_config FROM shared_components
         WHERE id IN (" . implode(',', $sids) . ")
           AND system_region_config IS NOT NULL AND system_region_config != ''") as $row) {
        $configs[(int)$row['id']] = json_decode((string)$row['system_region_config'], true);
    }
    foreach ($sids as $sid) {
        $cfg = isset($configs[$sid]) ? $configs[$sid] : null;
        if (!is_array($cfg) || !isset($cfg['regionType']) || $cfg['regionType'] !== 'form_item_view') continue;
        if (pg_record_file_widget_form_matches($cfg, $form_page_id, $form_page_name)) return $cfg;
    }
    return array();
}

/**
 * The config of the record view a designed page shows its records with: the
 * first form_item_view placed on it, the one its comments and watchers belong
 * to. Null for a page without one, and when a query fails.
 *
 * @param int $page_id
 * @return array|null
 */
function pg_record_file_page_view($page_id)
{
    $tree = pg_record_file_rows(
        "SELECT " . pg_record_file_tree_sql() . " AS tree
         FROM page
         INNER JOIN style ON page.page_style = style.style_id
         WHERE page.page_id = '" . (int)$page_id . "' LIMIT 1");
    $sids = $tree ? pg_record_file_tree_shared_ids((string)$tree[0]['tree']) : array();
    if (!$sids) return null;
    $configs = array();
    foreach (pg_record_file_rows(
        "SELECT id, system_region_config FROM shared_components
         WHERE id IN (" . implode(',', $sids) . ")
           AND system_region_config IS NOT NULL AND system_region_config != ''") as $row) {
        $configs[(int)$row['id']] = json_decode((string)$row['system_region_config'], true);
    }
    foreach ($sids as $sid) {
        if (isset($configs[$sid]['regionType']) && $configs[$sid]['regionType'] === 'form_item_view') return $configs[$sid];
    }
    return null;
}

/**
 * Who a record view shows its records to: 'public', 'logged_in' or
 * 'submitter_only'. A setting the page does not know is drawn as public.
 *
 * @param array $cfg
 * @return string
 */
function pg_record_file_page_view_access($cfg)
{
    return (isset($cfg['access_control']) && in_array($cfg['access_control'], array('public', 'submitter_only', 'logged_in'), true))
        ? $cfg['access_control'] : 'public';
}

/**
 * The custom form whose records a record view's comments belong to
 * (pg_sw_record_view_form_page_id()), 0 when it names none.
 *
 * @param array $cfg
 * @return int
 */
function pg_record_file_page_view_form($cfg)
{
    foreach (array('custom_form_page_id', 'form_page_id') as $key) {
        if (!empty($cfg[$key])) return is_scalar($cfg[$key]) ? (int)$cfg[$key] : 0;
    }
    return 0;
}

/**
 * The filters' dates are the site's: PHP's zone, and the database session's
 * as init.php sets it.
 */
function pg_record_file_site_zone()
{
    if (!function_exists('pg_site_session_zone_set')) {
        require_once(dirname(__FILE__) . '/fn/site_time_sql.php');
    }
    if (function_exists('initialize_timezone')) initialize_timezone();
    pg_site_session_zone_set();
}

/**
 * pg_contact_since_sql() for the records asked about, so a record of an
 * earlier holder of its contact's number has no sender here either, as in the
 * widget (pg_sw_standard_sql()). get_file.php has none of what it asks: it is
 * loaded only for a filter that reads the contact.
 *
 * @param string $ids   the forms.id list, as SQL
 * @param string $where the filters' condition
 * @return string ' AND …', '' when no number was given again
 */
function pg_record_file_contact_since_sql($ids, $where)
{
    if (strpos($where, 'submitter_contact.') === false) return '';
    foreach (array('audit' => 'pg_audit_ready', 'privacy' => 'pg_privacy_normalize_email', 'contact_number_since' => 'pg_contact_since_sql') as $file => $function) {
        if (!function_exists($function)) require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php');
    }
    $contacts = array_column(pg_record_file_rows("SELECT DISTINCT contact_id FROM forms WHERE (id IN (" . $ids . ")) AND (contact_id > 0)"), 'contact_id');
    return $contacts ? pg_contact_since_sql('forms', $contacts) : '';
}

/**
 * The records of its form a record view's filters, and its rule on records
 * that are not complete, let through for one reader. Its access setting is
 * the caller's to ask.
 *
 * @param array $cfg      the widget's config (pg_record_file_page_view())
 * @param int   $page_id  the page it is on, whose counters a standard field reads
 * @param int[] $form_ids the records asked about (forms.id)
 * @param array $viewer   username and email_address (proven), blank for a
 *                        reader who is not known
 * @return array|null form id => true, null when the query failed
 */
function pg_record_file_page_view_records($cfg, $page_id, $form_ids, $viewer)
{
    $form_page_id  = pg_record_file_page_view_form($cfg);
    $filters       = pg_record_file_merge_filters(array(), $cfg);
    $complete_only = pg_record_file_view_complete_only($cfg);
    $form_ids      = array_filter(array_map('intval', $form_ids), function ($id) { return $id > 0; });
    if ($form_page_id <= 0 || !$form_ids) return array();
    if (!$filters) {
        if (!$complete_only) return array_fill_keys($form_ids, true);
        $clause = array('where' => '');
    } else {
        pg_record_file_site_zone();
        $clause = pg_record_file_filter_sql($filters, pg_record_file_form_fields($form_page_id), true, array(
            'viewer'       => $viewer,
            'form_page_id' => $form_page_id,
        ));
        if ($clause['closed']) return array();
        if ($clause['where'] === '' && !$complete_only) return array_fill_keys($form_ids, true);
    }
    return pg_record_file_records_passing($form_ids, function ($ids) use ($clause, $page_id, $form_page_id, $complete_only) {
        return "SELECT forms.id FROM forms" . ($clause['where'] === '' ? '' : "
         LEFT JOIN user AS submitter ON forms.user_id = submitter.user_id
         LEFT JOIN user AS last_modifier ON forms.last_modified_user_id = last_modifier.user_id
         LEFT JOIN contacts AS submitter_contact ON (forms.contact_id = submitter_contact.id) AND (forms.contact_id > 0)" . pg_record_file_contact_since_sql($ids, $clause['where']) . "
         LEFT JOIN submitted_form_info ON ((forms.id = submitted_form_info.submitted_form_id) AND (submitted_form_info.page_id = '" . (int)$page_id . "'))
         LEFT JOIN comments AS newest_comment ON submitted_form_info.newest_comment_id = newest_comment.id") . "
         WHERE (forms.id IN (" . $ids . "))
           AND (forms.page_id = '" . $form_page_id . "')" . ($complete_only ? '
           AND (forms.complete = 1)' : '') . $clause['where'];
    });
}

/**
 * Whether a filter of a record view compares a field with the person reading
 * (pg_sw_filters_compare_viewer()).
 *
 * @param array $cfg
 * @return bool
 */
function pg_record_file_view_compares_reader($cfg)
{
    foreach (pg_record_file_merge_filters(array(), $cfg) as $filter) {
        if (is_array($filter) && in_array($filter['dynamic_value'] ?? '', array('viewer', 'viewers email address'), true)) return true;
    }
    return false;
}

/**
 * Whether a record view can keep a record of its form out for everybody: it
 * is not for the records' own people, its filters can be read, and none
 * compares the person reading. A record that then does not pass for a reader
 * who is not known (pg_record_file_page_view_records()) is refused; the twin
 * of pg_comment_record_refuses().
 *
 * @param array $cfg
 * @return bool
 */
function pg_record_file_page_view_refuses($cfg)
{
    if (pg_record_file_page_view_access($cfg) === 'submitter_only') return false;
    if (pg_record_file_view_compares_reader($cfg)) return false;
    $filters = pg_record_file_merge_filters(array(), $cfg);
    if (!$filters) return true;
    $form_page_id = pg_record_file_page_view_form($cfg);
    pg_record_file_site_zone();
    $clause = pg_record_file_filter_sql($filters, pg_record_file_form_fields($form_page_id), true, array(
        'viewer'       => array('username' => '', 'email_address' => ''),
        'form_page_id' => $form_page_id,
    ));
    return !$clause['closed'];
}

/**
 * Whether a record view has a filter about the record itself, so its page
 * takes the comments of pages the record left (pg_comment_record_takes()).
 *
 * @param array $cfg
 * @return bool
 */
function pg_record_file_view_filters_records($cfg)
{
    foreach (pg_record_file_merge_filters(array(), $cfg) as $filter) {
        if (is_array($filter) && (string)($filter['field'] ?? '') !== ''
            && !in_array($filter['dynamic_value'] ?? '', array('viewer', 'viewers email address'), true)) return true;
    }
    return false;
}

/**
 * The live pages that carry a record view of a form and have their comments
 * on, and whether this visitor may view each.
 *
 * @param int $form_page_id
 * @return array page id => bool
 */
function pg_record_file_view_pages($form_page_id)
{
    $sids = array();
    foreach (pg_record_file_rows(
        "SELECT id, system_region_config FROM shared_components
         WHERE system_region_config LIKE '%\"regionType\":\"form_item_view\"%'") as $row) {
        $cfg = json_decode((string)$row['system_region_config'], true);
        if (is_array($cfg) && pg_record_file_page_view_form($cfg) === (int)$form_page_id) $sids[] = (int)$row['id'];
    }
    $ids = array();
    foreach (pg_record_file_widget_pages($sids) as $pages) {
        foreach ($pages as $page) {
            if (!$page['binned'] && !$page['draft']) $ids[$page['page_id']] = (bool)$page['viewable'];
        }
    }
    if (!$ids) return array();
    $live = array_column(pg_record_file_rows(
        "SELECT page_id FROM page
         INNER JOIN folder ON page.page_folder = folder.folder_id
         WHERE page_id IN (" . implode(',', array_keys($ids)) . ") AND comments = 1"
            . (pg_auth_column_exists('folder', 'folder_archived') ? " AND folder.folder_archived = '0'" : '')
            . (pg_auth_column_exists('page', 'unpublish_at') ? " AND ((unpublish_at = 0) OR (unpublish_at > '" . time() . "'))" : '')), 'page_id');
    return array_intersect_key($ids, array_flip(array_map('intval', $live)));
}

/**
 * A form's fields as pg_record_file_filter_sql() takes them.
 *
 * @param int $form_page_id
 * @return array lower-case name => row
 */
function pg_record_file_form_fields($form_page_id)
{
    $fields = array();
    $kinds  = (pg_auth_column_exists('form_fields', 'collection_kind') && pg_auth_column_exists('form_fields', 'reference_page_id'))
        ? ', collection_kind, reference_page_id' : '';
    if (pg_auth_column_exists('form_fields', 'rules')) $kinds .= ", IF(rules LIKE '%\"earlier\"%', rules, '') AS rules";
    foreach (pg_record_file_rows(
        "SELECT id, name, type, multiple" . $kinds . " FROM form_fields
         WHERE page_id = '" . (int)$form_page_id . "'
           AND type != 'information'
           AND name != ''") as $row) {
        $fields[mb_strtolower((string)$row['name'], 'UTF-8')] = $row;
    }
    return $fields;
}

/**
 * The query that tells which records pass a widget's filter clause
 * (pg_record_file_filter_sql()), or '' when nothing needs asking. A list and
 * a public record view show Complete records only, so they always ask; a
 * record view where people read their own records
 * (pg_record_file_view_complete_only()) passes with no filter.
 *
 * @param bool  $complete_only
 * @param array $clause       where (string), closed (bool)
 * @param int   $form_page_id
 * @param int[] $form_ids
 * @return string
 */
function pg_record_file_filter_records_sql($complete_only, $clause, $form_page_id, $form_ids)
{
    $where = (is_array($clause) && isset($clause['where'])) ? (string)$clause['where'] : '';
    if (!$complete_only && $where === '') return '';
    return "SELECT forms.id FROM forms
         WHERE forms.id IN (" . implode(',', array_map('intval', $form_ids)) . ")
           AND forms.page_id = '" . (int)$form_page_id . "'"
           . ($complete_only ? "
           AND forms.complete = 1" : '') . "
           " . $where;
}

/**
 * Whether the record passes a widget's filters: 'pass', 'fail' or 'closed'.
 * A record view applies its own (strict), and shows only complete records
 * when it is public (pg_record_file_view_complete_only()); a list applies its
 * detail view's strictly first, then those together with its own, its address filters left
 * out (pg_sw_list_record_filter_clause() with no request), and shows only
 * complete records. A failed query counts as 'fail'. Widgets with the same
 * filters share one answer for the request. The records of $together not
 * answered yet are asked with this one.
 *
 * @param array  $cfg
 * @param int    $form_page_id
 * @param string $form_page_name
 * @param int    $form_id
 * @param array  $fields pg_record_file_filter_sql()'s $fields
 * @param int[]  $together
 * @return string
 */
function pg_record_file_filter_verdict($cfg, $form_page_id, $form_page_name, $form_id, $fields, $together = array())
{
    static $cache = array();
    $is_list = !(isset($cfg['regionType']) && $cfg['regionType'] === 'form_item_view');
    $complete_only = $is_list || pg_record_file_view_complete_only($cfg);
    $key = json_encode(array(
        (int)$form_page_id, $is_list, $complete_only,
        isset($cfg['filters']) ? $cfg['filters'] : null,
        ($is_list && isset($cfg['detail_page_id'])) ? (int)$cfg['detail_page_id'] : 0,
    ));
    if ($key !== false && isset($cache[$key][(int)$form_id])) return $cache[$key][(int)$form_id];
    $asked = array((int)$form_id);
    foreach ($key !== false ? $together : array() as $id) {
        if (!isset($cache[$key][(int)$id])) $asked[] = (int)$id;
    }
    $asked = array_unique($asked);

    // A filter on a moment of the record reads it in the site's time zone.
    $page = array('form_page_id' => (int)$form_page_id);
    pg_record_file_site_zone();

    if (!$is_list) {
        $clause = pg_record_file_filter_sql(pg_record_file_merge_filters(array(), $cfg), $fields, true, $page);
    } else {
        $view   = pg_record_file_detail_view(isset($cfg['detail_page_id']) ? $cfg['detail_page_id'] : 0, $form_page_id, $form_page_name);
        $clause = pg_record_file_filter_sql(pg_record_file_merge_filters(array(), $view), $fields, true, $page);
        if (!$clause['closed']) {
            $clause = pg_record_file_filter_sql(pg_record_file_merge_filters($cfg, $view), $fields, false, $page);
        }
    }
    if ($clause['closed']) {
        $verdicts = array_fill_keys($asked, 'closed');
    } elseif (pg_record_file_filter_records_sql($complete_only, $clause, $form_page_id, $asked) === '') {
        $verdicts = array_fill_keys($asked, 'pass');
    } else {
        $passing  = pg_record_file_records_passing($asked, function ($ids) use ($complete_only, $clause, $form_page_id) {
            return pg_record_file_filter_records_sql($complete_only, $clause, $form_page_id, explode(',', $ids));
        });
        $verdicts = array();
        foreach ($asked as $id) $verdicts[$id] = isset($passing[$id]) ? 'pass' : 'fail';
    }
    if ($key !== false) $cache[$key] = $verdicts + (isset($cache[$key]) ? $cache[$key] : array());
    return $verdicts[(int)$form_id];
}

/**
 * Whether a page built in the visual editor shows this visitor the file a
 * submitted form holds in one of its fields: a public record view or list of
 * the form, placed on a page the visitor may view (not binned, not a draft),
 * printing that field (or the field is the form's RSS media field, which
 * every view of the record counts as printing), for a record that passes the
 * widget's filters (pg_record_file_view_grants()). get_file.php asks after
 * its classic checks have refused the file; with $anonymous the pages are
 * judged for a visitor who is not signed in, whoever is asking
 * (pg_record_file_anonymous_access()).
 *
 * The widgets and their bindings come first, in two small queries. Then the
 * pages: those the form's lists name as their detail page and the home page,
 * read by id; one scan of every page tree only for the widgets not found
 * there on a page the visitor may view. The record's filters are asked only
 * for a widget on such a page, so how long a refusal takes never tells
 * whether a record on a page closed to the visitor passes its filters. The
 * first widget that shows the file ends the search; the answer is kept for
 * the request. The records of $together are answered with this one, so a
 * caller with many files reads the widgets, the pages and the filters once a
 * form and field.
 *
 * A file opened here depends on the visitor (the page's folder) and on the
 * record as it is now (its filters), so get_file.php sends it as private:
 * no shared cache may keep it.
 *
 * @param int    $custom_form_page_id the record's custom form (page id)
 * @param int    $form_id             the record (forms.id)
 * @param string $field_name          the field holding the file
 * @param bool   $anonymous           for a visitor who is not signed in
 * @param bool   $own                 for the user who sent the record: the
 *                                    widgets that show it to its sender
 *                                    count, and the field has to be printed,
 *                                    the RSS media field too
 * @param int[]  $together            the records of the other files asked about
 * @return bool
 */
function pg_record_file_designed_access($custom_form_page_id, $form_id, $field_name, $anonymous = false, $own = false, $together = array())
{
    static $cache = array();
    $custom_form_page_id = (int)$custom_form_page_id;
    $form_id             = (int)$form_id;
    $field_name          = (string)$field_name;
    $anonymous           = (bool)$anonymous;
    $own                 = (bool)$own && !$anonymous;
    if ($custom_form_page_id <= 0 || $form_id <= 0 || $field_name === '') return false;
    $key = ($anonymous ? 'a' : ($own ? 'o' : 'v')) . '|' . $custom_form_page_id . '|' . $field_name;
    if (isset($cache[$key][$form_id])) return $cache[$key][$form_id];
    // The records not shown yet: closed until a widget shows them.
    $left = array($form_id => $form_id);
    $cache[$key][$form_id] = false;
    foreach ($together as $id) {
        $id = (int)$id;
        if ($id <= 0 || isset($cache[$key][$id])) continue;
        $left[$id] = $id;
        $cache[$key][$id] = false;
    }

    $form = pg_record_file_rows(
        "SELECT page.page_name, form_fields.label, form_fields.type, form_fields.office_use_only, form_fields.rss_field
         FROM page
         LEFT JOIN form_fields ON (form_fields.page_id = page.page_id) AND (form_fields.name = '" . escape($field_name) . "')
         WHERE page.page_id = '" . $custom_form_page_id . "'
         LIMIT 1");
    if (!$form) return false;
    $form_page_name = (string)$form[0]['page_name'];
    // A filter compared with today's date reads the site's time zone, which
    // get_file.php sets only when it needs a date.
    if (function_exists('initialize_timezone')) initialize_timezone();
    $identifiers    = pg_record_file_field_identifiers($field_name, (string)$form[0]['label']);
    // An attachments list that names no field prints this one when it is
    // an upload field not kept for office use.
    $listed         = isset($form[0]['type'], $form[0]['office_use_only'])
        && (string)$form[0]['type'] === 'file upload' && (string)$form[0]['office_use_only'] === '0';
    // The form's RSS media field: every view of the record counts as
    // printing it.
    $media = pg_record_file_media_open($form[0]['rss_field'], $form[0]['office_use_only']);
    if ($own) $media = false;

    // The widgets of this form that show its records to everyone (or this
    // record to its sender), and the detail pages its lists name.
    $likes = array();
    foreach (array_keys(pg_record_file_widget_types()) as $type) {
        $likes[] = "system_region_config LIKE '%\"regionType\":\"" . $type . "\"%'";
    }
    $candidates = array();
    $known      = array();
    foreach (pg_record_file_rows(
        "SELECT id, system_region_config FROM shared_components
         WHERE " . implode(' OR ', $likes) . "
         ORDER BY id ASC") as $widget) {
        $cfg = json_decode((string)$widget['system_region_config'], true);
        if (!is_array($cfg) || !pg_record_file_widget_form_matches($cfg, $custom_form_page_id, $form_page_name)) continue;
        if (!empty($cfg['detail_page_id']) && is_scalar($cfg['detail_page_id'])) $known[] = (int)$cfg['detail_page_id'];
        if (!($own ? pg_record_file_widget_own($cfg) : pg_record_file_widget_public($cfg))) continue;
        $candidates[(int)$widget['id']] = array(
            'cfg'            => $cfg,
            'tree'           => '',
            'form_page_id'   => $custom_form_page_id,
            'form_page_name' => $form_page_name,
            'identifiers'    => $identifiers,
            'listed'         => $listed,
            'media'          => $media,
            'own'            => $own,
            'pages'          => array(),
            'filters'        => 'fail',
        );
    }
    if (!$candidates) return false;

    // Those that print the field, their trees read in one query; the media
    // field needs no tree, every one of them prints it.
    if (!$media) {
        foreach (pg_record_file_rows(
            "SELECT id, tree_json FROM shared_components
             WHERE id IN (" . implode(',', array_keys($candidates)) . ")") as $row) {
            $sid = (int)$row['id'];
            if (isset($candidates[$sid])) $candidates[$sid]['tree'] = (string)$row['tree_json'];
        }
        foreach ($candidates as $sid => $facts) {
            if (!pg_record_file_widget_binds($facts['cfg'], $facts['tree'], $identifiers, $listed)) unset($candidates[$sid]);
        }
        if (!$candidates) return false;
    }

    $fields = pg_record_file_form_fields($custom_form_page_id);

    // The pages the widgets usually sit on, read by id; the widgets not
    // found there on a page the visitor may view go to one scan of every
    // page tree. A widget's filters are asked only once it is known to be on
    // such a page.
    $rest = $candidates;
    foreach (array(pg_record_file_unique_ids($known), null) as $page_ids) {
        if (!$rest || !$left) break;
        $pages = pg_record_file_widget_pages(array_keys($rest), $page_ids, $anonymous);
        foreach ($rest as $sid => $facts) {
            $facts['pages'] = isset($pages[$sid]) ? $pages[$sid] : array();
            if (!pg_record_file_open_page($facts['pages'])) continue;
            unset($rest[$sid]);
            foreach ($left as $id) {
                $facts['filters'] = pg_record_file_filter_verdict($facts['cfg'], $custom_form_page_id, $form_page_name, $id, $fields, $left);
                if (!pg_record_file_view_grants($facts)) continue;
                $cache[$key][$id] = true;
                unset($left[$id]);
            }
            if (!$left) break;
        }
    }
    return $cache[$key][$form_id];
}

/**
 * The records a file opens for to one user, of the rows holding it: those
 * the user sent, by user id (a record sent without signing in names no user,
 * whatever e-mail address it holds), in a field not kept for office use, of
 * a form whose page is neither in the recycle bin nor among the drafts.
 *
 * @param array $rows    each id, user_id, custom_form_page_id, folder_id
 *                       (the form page's, null when it is gone), field_name,
 *                       office_use_only
 * @param int   $user_id
 * @param array $closed  pg_record_file_closed_folders()
 * @return array the rows that remain
 */
function pg_record_file_own_records($rows, $user_id, $closed)
{
    $user_id = (int)$user_id;
    $out     = array();
    if ($user_id <= 0) return $out;
    foreach ($rows as $row) {
        if ((int)$row['user_id'] !== $user_id) continue;
        if ((int)$row['id'] <= 0 || (int)$row['custom_form_page_id'] <= 0 || (string)$row['field_name'] === '') continue;
        if ((string)$row['office_use_only'] !== '0' || $row['folder_id'] === null) continue;
        $folder = (int)$row['folder_id'];
        if (in_array($folder, $closed['binned'], true) || ($closed['draft'] > 0 && $folder === $closed['draft'])) continue;
        $out[] = $row;
    }
    return $out;
}

/**
 * Whether a signed-in user may open a file because they sent it: it is an
 * attachment of a record they submitted (pg_record_file_own_records()), and
 * a widget showing that record to its sender prints the field on a page they
 * may view (pg_record_file_designed_access()). get_file.php asks where it
 * would refuse the file, so it answers also for a private upload folder the
 * user has no access to. The answer is kept for the request. The records of
 * the files of $together are read with this one's.
 *
 * @param int   $file_id  files.id
 * @param int   $user_id  the signed-in user, 0 for none
 * @param int[] $together the other files asked about
 * @return bool
 */
function pg_record_file_own_access($file_id, $user_id, $together = array())
{
    static $cache = array();
    static $sent = array();
    static $records = array();
    $file_id = (int)$file_id;
    $user_id = (int)$user_id;
    if ($file_id <= 0 || $user_id <= 0) return false;
    $key = $file_id . '|' . $user_id;
    if (isset($cache[$key])) return $cache[$key];
    $cache[$key] = false;

    if (!isset($sent[$user_id][$file_id])) {
        $asked = array($file_id => $file_id);
        foreach ($together as $id) {
            if ((int)$id > 0 && !isset($sent[$user_id][(int)$id])) $asked[(int)$id] = (int)$id;
        }
        foreach (array_chunk($asked, 500) as $some) {
            foreach ($some as $id) $sent[$user_id][$id] = array();
            foreach (pg_record_file_rows(
                "SELECT form_data.file_id, forms.id, forms.user_id, forms.page_id AS custom_form_page_id, page.page_folder AS folder_id,
                        form_fields.name AS field_name, form_fields.office_use_only
                 FROM form_data
                 INNER JOIN files ON form_data.file_id = files.id
                 INNER JOIN forms ON form_data.form_id = forms.id
                 INNER JOIN form_fields ON form_data.form_field_id = form_fields.id
                 LEFT JOIN page ON forms.page_id = page.page_id
                 WHERE form_data.file_id IN (" . implode(',', $some) . ")
                   AND files.attachment = '1'
                   AND forms.user_id = '" . $user_id . "'") as $row) {
                $sent[$user_id][(int)$row['file_id']][] = $row;
                $records[$user_id][(int)$row['id']] = (int)$row['id'];
            }
        }
    }
    $rows = $sent[$user_id][$file_id];
    if (!$rows) return false;
    foreach (pg_record_file_own_records($rows, $user_id, pg_record_file_closed_folders()) as $row) {
        if (pg_record_file_designed_access($row['custom_form_page_id'], $row['id'], $row['field_name'], false, true, $records[$user_id])) {
            return $cache[$key] = true;
        }
    }
    return false;
}

/**
 * The files among these that were sent through an image field of a form or
 * as the photo of a comment or a review (pg_comment_file_is_image()): the
 * attachments that have smaller copies (?w=, ?f=). It says what the file is,
 * never who may open it: get_file.php asks it after its own access check, and
 * the pages ask it to know whether a srcset leads anywhere.
 *
 * A signature's drawing, a message's attachment, a comment's document, a product
 * form's upload (form_id 0) and an upload field that is no image field are
 * none of them. Before the upgrade that brings the field kinds the query
 * fails and no file is one.
 *
 * @param array $file_ids files.id
 * @return int[]
 */
function pg_record_file_photo_ids($file_ids)
{
    $ids = pg_record_file_unique_ids($file_ids);
    if (!$ids) return array();
    $photos = array_column(pg_record_file_rows(
        "SELECT DISTINCT form_data.file_id
         FROM form_data
         INNER JOIN form_fields ON form_data.form_field_id = form_fields.id
         WHERE form_data.file_id IN (" . implode(',', $ids) . ")
           AND form_data.form_id > 0
           AND form_fields.type = 'file upload'
           AND form_fields.collection_kind = 'image'"), 'file_id');
    // The kinds of pg_review_photo_extensions().
    $comment_photos = array_column(pg_record_file_rows(
        "SELECT DISTINCT comments.file_id
         FROM comments
         INNER JOIN files ON comments.file_id = files.id
         WHERE comments.file_id IN (" . implode(',', $ids) . ")
           AND files.type IN ('jpg', 'jpeg', 'png', 'gif', 'webp')"), 'file_id');
    return pg_record_file_unique_ids(array_merge($photos, $comment_photos));
}

/**
 * Positive ids, each once, in their first order.
 *
 * @param mixed $ids
 * @return int[]
 */
function pg_record_file_unique_ids($ids)
{
    $out = array();
    foreach ((array)$ids as $id) {
        $id = (int)$id;
        if ($id > 0 && !in_array($id, $out, true)) $out[] = $id;
    }
    return $out;
}

/**
 * Whether a field's file counts as shown by every view of its record: the
 * form's RSS media field, whose file the software publishes as the record's
 * picture, unless the field is for office use only.
 *
 * @param mixed $rss_field       form_fields.rss_field
 * @param mixed $office_use_only form_fields.office_use_only
 * @return bool
 */
function pg_record_file_media_open($rss_field, $office_use_only)
{
    return ((string)$rss_field === 'media') && empty($office_use_only);
}

/**
 * Whether a classic layout prints the field: its ^^variable^^ in the layout
 * (the rule of get_file.php's list and item view checks: without case, the
 * name quoted), or the field being the form's RSS media field, which every
 * view of the record counts as printing.
 *
 * @param string $layout
 * @param string $field_name
 * @param bool   $media
 * @return bool
 */
function pg_record_file_layout_prints($layout, $field_name, $media = false)
{
    if ($media) return true;
    $field_name = (string)$field_name;
    if ($field_name === '') return false;
    return preg_match('/\^\^' . preg_quote($field_name, '/') . '\^\^/i', (string)$layout) === 1;
}

/**
 * The SQL of the standard fields a classic form list view may filter by, as
 * get_standard_fields_for_view() names them, by field. Order Number and Paid
 * are left out: a view does not filter by them (pg_form_list_view_field_values()).
 *
 * @return array value => SQL expression
 */
function pg_record_file_classic_standard_sql()
{
    if (!function_exists('pg_site_datetime_sql')) {
        require_once(dirname(__FILE__) . '/fn/site_time_sql.php');
    }
    return array(
        'reference_code'                => 'forms.reference_code',
        'complete'                      => 'CASE WHEN (forms.complete) THEN "Complete" ELSE "" END',
        'address_name'                  => 'forms.address_name',
        'tracking_code'                 => 'forms.tracking_code',
        'affiliate_code'                => 'forms.affiliate_code',
        'referring_url'                 => 'forms.http_referer',
        'submitter'                     => 'submitter.user_username',
        'submitted_date_and_time'       => pg_site_datetime_sql('forms.submitted_timestamp'),
        'last_modifier'                 => 'last_modifier.user_username',
        'last_modified_date_and_time'   => pg_site_datetime_sql('forms.last_modified_timestamp'),
        'number_of_views'               => "(SELECT ROUND(SUM(pg_seen.number_of_views / (SELECT COUNT(*) FROM submitted_form_info AS pg_twin
                WHERE pg_twin.submitted_form_id = pg_seen.submitted_form_id AND pg_twin.page_id = pg_seen.page_id)))
            FROM submitted_form_info AS pg_seen WHERE pg_seen.submitted_form_id = forms.id)",
        'number_of_comments'            => 'submitted_form_info.number_of_comments',
        'newest_comment_name'           => 'newest_comment.name',
        'newest_comment'                => 'newest_comment.message',
        'newest_comment_date_and_time'  => pg_site_datetime_sql('newest_comment.created_timestamp'),
        'newest_comment_id'             => 'newest_comment.id',
        'newest_activity_date_and_time' => pg_site_datetime_sql('GREATEST(forms.submitted_timestamp, IFNULL(newest_comment.created_timestamp, 0))'),
        'comment_attachments'           => "(SELECT GROUP_CONCAT(files.name ORDER BY comments.id ASC SEPARATOR '||')
            FROM comments
            LEFT JOIN files ON files.id = comments.file_id
            WHERE
                (comments.page_id = submitted_form_info.page_id)
                AND (comments.item_id = forms.id)
                AND (comments.item_type = 'submitted_form')
                AND (comments.published = 1)
                AND (comments.file_id != 0))",
    );
}

/**
 * The WHERE a classic form list view's stored filters
 * (form_list_view_filters) make, as get_form_list_view.php builds it, and
 * whether they close the list (pg_form_list_view_filters_closed()): a filter
 * on a field the form does not have, or an operator outside the list.
 *
 * @param array $filters  the view's rows
 * @param array $fields   the form's fields by id, each with type and multiple
 * @param array $standard pg_record_file_classic_standard_sql()
 * @param array $viewer   username and email_address (proven) of the visitor,
 *                        blank for one who is not known: such a visitor
 *                        equals no value, so only the two operators asking for
 *                        a difference hold
 * @return array where (string), closed (bool)
 */
function pg_record_file_classic_filter_sql($filters, $fields, $standard, $viewer)
{
    $closed    = array('where' => ' AND (0 = 1)', 'closed' => true);
    $where     = '';
    $operators = array(
        'contains', 'does not contain', 'is equal to', 'is not equal to',
        'is less than', 'is less than or equal to', 'is greater than', 'is greater than or equal to',
    );
    foreach ($filters as $filter) {
        $name     = (string)$filter['standard_field'];
        $field_id = (int)$filter['form_field_id'];
        $operator = (string)$filter['operator'];
        $value    = (string)$filter['value'];
        // A row with no field is blank.
        if ($name === '' && $field_id === 0) continue;
        if (!in_array($operator, $operators, true)) return $closed;

        if ($name !== '') {
            if (!isset($standard[$name])) return $closed;
            $operand_1 = $standard[$name];
        } else {
            if (!isset($fields[$field_id])) return $closed;
            $type = (string)$fields[$field_id]['type'];
            if (($type === 'pick list' && (int)$fields[$field_id]['multiple'] === 1) || $type === 'check box') {
                if ($operator === 'is equal to' || $operator === 'is not equal to') {
                    $operand_1 = "(SELECT COUNT(*) FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '$field_id') AND (form_data.data = '" . escape($value) . "'))";
                    $operator  = ($operator === 'is equal to') ? 'is greater than' : 'is equal to';
                    $value     = '0';
                } else {
                    $operand_1 = "(SELECT GROUP_CONCAT(form_data.data ORDER BY form_data.id ASC SEPARATOR ', ') FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '$field_id'))";
                }
            } elseif ($type === 'file upload' || $type === 'signature') {
                $operand_1 = "(SELECT files.name FROM form_data LEFT JOIN files ON form_data.file_id = files.id WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '$field_id') LIMIT 1)";
            } else {
                $operand_1 = "(SELECT form_data.data FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '$field_id') LIMIT 1)";
            }
        }

        // A fixed value wins over a dynamic one (get_dynamic_value()).
        $operand_2 = $value;
        if ($value === '') {
            switch ((string)$filter['dynamic_value']) {
                case 'current date':
                    $operand_2 = date('Y-m-d');
                    break;
                case 'current date and time':
                    $operand_2 = date('Y-m-d H:i:s');
                    break;
                case 'current time':
                    $operand_2 = date('H:i:s');
                    break;
                case 'days ago':
                    $operand_2 = date('Y-m-d H:i:s', time() - (86400 * (int)$filter['dynamic_value_attribute']));
                    break;
                case 'viewer':
                case 'viewers email address':
                    $key       = ((string)$filter['dynamic_value'] === 'viewer') ? 'username' : 'email_address';
                    $operand_2 = isset($viewer[$key]) ? (string)$viewer[$key] : '';
                    if (trim($operand_2) === '') {
                        $where .= ($operator === 'is not equal to' || $operator === 'does not contain')
                            ? ' AND ((TRUE = TRUE))' : ' AND ((TRUE = FALSE))';
                        continue 2;
                    }
                    break;
            }
        }
        $where .= ' AND (' . pg_record_file_sql_operation($operator, $operand_1, $operand_2) . ')';
    }
    return array('where' => $where, 'closed' => false);
}

/**
 * Whether a classic form list view shows the record
 * (pg_record_file_classic_list_records()).
 *
 * @param array $list
 * @param int   $form_page_id
 * @param int   $form_id
 * @param array $viewer
 * @return bool
 */
function pg_record_file_classic_list_shows($list, $form_page_id, $form_id, $viewer = array())
{
    $shown = pg_record_file_classic_list_records($list, $form_page_id, array($form_id), $viewer);
    return isset($shown[(int)$form_id]);
}

/**
 * The records a classic form list view shows: each passes the view's
 * stored filters and, unless the list is filtered by the viewer, is complete
 * (pg_form_list_view_complete_sql()). The viewer filter itself is the
 * caller's. What a visitor narrows the list by (search, browse) and how many
 * records it holds are not asked. A failed query shows none.
 *
 * @param array $list         page_id, form_item_view_page_id, viewer_filter
 * @param int   $form_page_id the records' custom form
 * @param int[] $form_ids     the records asked about (forms.id)
 * @param array $viewer       pg_record_file_classic_filter_sql()'s, empty for
 *                            a visitor who is not signed in
 * @return array|null form id => true, null when a query failed
 */
function pg_record_file_classic_list_records($list, $form_page_id, $form_ids, $viewer = array())
{
    $list_page_id = (int)$list['page_id'];
    $form_page_id = (int)$form_page_id;
    $form_ids     = array_filter(array_map('intval', $form_ids), function ($id) { return $id > 0; });
    if ($list_page_id <= 0 || $form_page_id <= 0 || !$form_ids) return array();

    if (function_exists('initialize_timezone')) pg_record_file_site_zone();

    // The count tells no filters from a query that failed.
    $count = pg_record_file_rows("SELECT COUNT(*) AS filters FROM form_list_view_filters WHERE page_id = '" . $list_page_id . "'");
    if (!$count) return null;
    $where = '';
    if ((int)$count[0]['filters'] > 0) {
        $filters = pg_record_file_rows(
            "SELECT form_field_id, standard_field, operator, value, dynamic_value, dynamic_value_attribute
             FROM form_list_view_filters
             WHERE page_id = '" . $list_page_id . "'
             ORDER BY form_field_id ASC");
        if (!$filters) return null;
        $fields = array();
        foreach (pg_record_file_rows("SELECT id, type, multiple FROM form_fields WHERE page_id = '" . $form_page_id . "'") as $row) {
            $fields[(int)$row['id']] = $row;
        }
        $clause = pg_record_file_classic_filter_sql($filters, $fields, pg_record_file_classic_standard_sql(), $viewer);
        if ($clause['closed']) return array();
        $where = $clause['where'];
    }
    if ((int)$list['viewer_filter'] !== 1) $where = ' AND (forms.complete = 1)' . $where;

    return pg_record_file_records_passing($form_ids, function ($ids) use ($list, $form_page_id, $where) {
        return "SELECT forms.id FROM forms
         LEFT JOIN user AS submitter ON forms.user_id = submitter.user_id
         LEFT JOIN user AS last_modifier ON forms.last_modified_user_id = last_modifier.user_id
         LEFT JOIN submitted_form_info ON ((forms.id = submitted_form_info.submitted_form_id) AND (submitted_form_info.page_id = '" . (int)$list['form_item_view_page_id'] . "'))
         LEFT JOIN comments AS newest_comment ON submitted_form_info.newest_comment_id = newest_comment.id
         WHERE (forms.id IN (" . $ids . "))
           AND (forms.page_id = '" . $form_page_id . "')" . $where;
    });
}

/**
 * Whether a classic form list view, or the form item view it names, shows
 * the record's file to a visitor who is not signed in: the rule get_file.php
 * applies to such a visitor, over the view's facts:
 *
 *   layout, folder_public, viewer_filter   the list view
 *   shows                                  the list shows the record
 *                                          (pg_record_file_classic_list_shows())
 *   item                                   the item view the list names, or
 *                                          null: layout, folder_public,
 *                                          submitter_security
 *   complete                               the record is Complete
 *
 * The list shows it when its layout prints the field
 * (pg_record_file_layout_prints()), its folder is public, it has no viewer
 * filter (only a signed-in visitor passes one, and there is no way past it)
 * and it shows the record. Otherwise the item view shows it when that prints
 * the field, in a public folder, without submitter security, and the record
 * is Complete (pg_classic_record_shown()).
 *
 * @param mixed  $view
 * @param string $field_name
 * @param bool   $media the field is the form's RSS media field
 * @return bool
 */
function pg_record_file_classic_view_shows($view, $field_name, $media = false)
{
    if (!is_array($view)) return false;
    $layout = isset($view['layout']) ? (string)$view['layout'] : '';
    if (pg_record_file_layout_prints($layout, $field_name, $media) && !empty($view['folder_public'])) {
        if ((int)(isset($view['viewer_filter']) ? $view['viewer_filter'] : 0) === 1) return false;
        if (!empty($view['shows'])) return true;
    }
    $item = isset($view['item']) ? $view['item'] : null;
    if (!is_array($item) || empty($view['complete'])) return false;
    return pg_record_file_layout_prints(isset($item['layout']) ? (string)$item['layout'] : '', $field_name, $media)
        && !empty($item['folder_public'])
        && (int)(isset($item['submitter_security']) ? $item['submitter_security'] : 0) !== 1;
}

/**
 * Whether a folder is open to a visitor who is not signed in: its access
 * control is public (get_file.php serves such a visitor a file from no
 * other kind of folder).
 *
 * @param mixed $folder_id
 * @return bool
 */
function pg_record_file_folder_public($folder_id)
{
    $type = (string)get_access_control_type($folder_id);
    return $type === 'public' || $type === '';
}

/**
 * The facts of the item view a classic list view names, from its row
 * (layout, submitter_security, folder_id), or null when its page is gone:
 * the list keeps naming a deleted item view and its form_item_view_pages
 * row stays, but a missing page has no folder, and a missing folder reads
 * as public. get_file.php skips such a row in the same way.
 *
 * @param mixed $row
 * @return array|null layout, folder_public, submitter_security
 */
function pg_record_file_classic_item($row)
{
    if (!is_array($row) || !isset($row['folder_id'])) return null;
    return array(
        'layout'             => isset($row['layout']) ? (string)$row['layout'] : '',
        'folder_public'      => pg_record_file_folder_public($row['folder_id']),
        'submitter_security' => isset($row['submitter_security']) ? (int)$row['submitter_security'] : 0,
    );
}

/**
 * Whether a classic 'form list view' page of the form, or the form item
 * view one of them names, shows the field's file to a visitor who is not
 * signed in: the rows get_file.php reads, each judged by
 * pg_record_file_classic_view_shows().
 *
 * @param int    $custom_form_page_id
 * @param int    $form_id    the record (forms.id)
 * @param string $field_name
 * @param bool   $media the field is the form's RSS media field
 * @return bool
 */
function pg_record_file_classic_anonymous_access($custom_form_page_id, $form_id, $field_name, $media = false)
{
    $custom_form_page_id = (int)$custom_form_page_id;
    if ($custom_form_page_id <= 0) return false;
    $record = pg_record_file_rows("SELECT complete FROM forms WHERE id = '" . (int)$form_id . "'");
    $complete = $record && (int)$record[0]['complete'] === 1;
    $views = pg_record_file_rows(
        "SELECT page.page_id, form_list_view_pages.layout, form_list_view_pages.form_item_view_page_id,
                form_list_view_pages.viewer_filter, page.page_folder AS folder_id
         FROM page
         LEFT JOIN form_list_view_pages ON page.page_id = form_list_view_pages.page_id
         WHERE (page.page_type = 'form list view')
           AND (form_list_view_pages.custom_form_page_id = '" . $custom_form_page_id . "')");
    foreach ($views as $row) {
        $view = array(
            'layout'        => (string)$row['layout'],
            'folder_public' => pg_record_file_folder_public($row['folder_id']),
            'viewer_filter' => (int)$row['viewer_filter'],
            'item'          => null,
            'complete'      => $complete,
        );
        // Asked only of a list that would open the file.
        $view['shows'] = $view['folder_public'] && $view['viewer_filter'] !== 1
            && pg_record_file_layout_prints($view['layout'], $field_name, $media)
            && pg_record_file_classic_list_shows($row, $custom_form_page_id, $form_id);
        if ((int)$row['form_item_view_page_id'] > 0) {
            $item = pg_record_file_rows(
                "SELECT form_item_view_pages.layout, form_item_view_pages.submitter_security, page.page_folder AS folder_id
                 FROM form_item_view_pages
                 LEFT JOIN page ON form_item_view_pages.page_id = page.page_id
                 WHERE (form_item_view_pages.page_id = '" . (int)$row['form_item_view_page_id'] . "')
                   AND (form_item_view_pages.collection = 'a')");
            $view['item'] = $item ? pg_record_file_classic_item($item[0]) : null;
        }
        if (pg_record_file_classic_view_shows($view, $field_name, $media)) return true;
    }
    return false;
}

/**
 * Whether a visitor who is not signed in may open a file: the answer
 * get_file.php gives such a visitor, for the places that publish a file's
 * address to everyone, og:image and the feed's enclosure
 * (pg_file_open_to_everyone() in includes/fn/seo.php), so that neither
 * carries an address that answers with the sign-in screen. The file's
 * folder must be public; a submitted form's upload (files.attachment = 1)
 * must also be shown by a public view of its record, classic
 * (pg_record_file_classic_anonymous_access()) or designed
 * (pg_record_file_designed_access() for such a visitor). A comment
 * attachment, a file no record holds and a file whose row cannot be read
 * stay closed. The answer is kept for the request.
 *
 * The gates get_file.php keeps for files that are never form uploads (the
 * DKIM key, ERP documents, workspace files) are not asked here.
 *
 * @param int $file_id files.id
 * @return bool
 */
function pg_record_file_anonymous_access($file_id)
{
    static $cache = array();
    $file_id = (int)$file_id;
    if ($file_id <= 0) return false;
    if (isset($cache[$file_id])) return $cache[$file_id];
    $cache[$file_id] = false;

    // A picture's copy in a language of the site is as open as its source.
    $copy = pg_record_file_rows(
        "SELECT files.id AS source_id FROM file_translation
         LEFT JOIN files ON files.id = file_translation.file_id
         WHERE file_translation.picture_file_id = '" . $file_id . "' LIMIT 1");
    if ($copy) return $cache[$file_id] = pg_record_file_anonymous_access((int)$copy[0]['source_id']);

    $file = pg_record_file_rows("SELECT folder, attachment FROM files WHERE id = '" . $file_id . "' LIMIT 1");
    if (!$file || !pg_record_file_folder_public($file[0]['folder'])) return false;
    if ((int)$file[0]['attachment'] !== 1) return $cache[$file_id] = true;
    // A comment attachment opens through its comment, which is not judged
    // here.
    if (pg_record_file_rows("SELECT 1 FROM comments WHERE file_id = '" . $file_id . "' LIMIT 1")) return false;

    $record = pg_record_file_rows(
        "SELECT forms.id, forms.page_id AS custom_form_page_id, form_fields.name AS field_name, form_fields.rss_field, form_fields.office_use_only
         FROM form_data
         LEFT JOIN forms ON form_data.form_id = forms.id
         LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
         WHERE form_data.file_id = '" . $file_id . "'
         LIMIT 1");
    if (!$record) return false;
    $form_page_id = (int)$record[0]['custom_form_page_id'];
    $form_id      = (int)$record[0]['id'];
    $field_name   = (string)$record[0]['field_name'];
    $media        = pg_record_file_media_open($record[0]['rss_field'], $record[0]['office_use_only']);
    if ($form_page_id <= 0 || $form_id <= 0 || $field_name === '') return false;

    $open = pg_record_file_classic_anonymous_access($form_page_id, $form_id, $field_name, $media)
        || pg_record_file_designed_access($form_page_id, $form_id, $field_name, true);
    return $cache[$file_id] = $open;
}
