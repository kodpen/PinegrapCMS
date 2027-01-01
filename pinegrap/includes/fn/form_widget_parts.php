<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A page has one form, and more than one form widget may draw it: each draws
 * some of its fields and sends those alone. Here is which fields a widget
 * draws, which widget a post came from, and which one a stored record was
 * sent with.
 *
 * The post names its widget (pg_form_widget); the fields are read from the
 * page's stored layout. A post that names none of the page's widgets is held
 * to every field of the page.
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
 * The form widgets a visitor of the page may be shown: those of its layout
 * and, while an experiment runs, those of its variants.
 *
 * @param int $page_id
 * @return array[] _pg_cf_page_form_widgets()
 */
function pg_form_part_widgets($page_id)
{
    $page_id = (int) $page_id;
    $widgets = _pg_cf_page_form_widgets($page_id);
    $experiment = function_exists('pg_experiment_for_page') ? pg_experiment_for_page($page_id) : null;

    foreach ($experiment ? $experiment['variants'] : array() as $variant) {
        $tree = ($variant['draft_page_id'] > 0) ? json_decode((string) pg_page_tree_json($variant['draft_page_id']), true) : null;

        if (is_array($tree)) {
            $widgets = array_merge($widgets, _pg_cf_page_form_widgets($page_id, $tree));
        }
    }

    return $widgets;
}

/**
 * The fields of the page a widget's tree draws. A control posts the field of
 * its name (pg_cf_apply_field_bindings()); only where there is none of the
 * name does the row it is stamped with count. Pure.
 *
 * @param array   $tree
 * @param int     $page_id
 * @param array[] $rows    form_fields rows of the page: id, name
 * @return int[]
 */
function pg_form_part_drawn($tree, $page_id, $rows)
{
    $named = array();

    foreach ((array) $rows as $row) {
        $named[mb_strtolower((string) $row['name'], 'UTF-8')] = (int) $row['id'];
    }

    $ids = array();

    foreach (_pg_cf_wanted_fields(array(array('tree' => $tree)), (int) $page_id, $rows) as $key => $field) {
        $id = $named[$key] ?? (int) $field['id'];

        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    return array_values($ids);
}

/**
 * The fields the sent form asks for and takes.
 *
 * @param int        $page_id
 * @param mixed      $key     the post's pg_form_widget
 * @param array[]    $rows    form_fields rows of the page: id, name
 * @param array|null $widgets pg_form_part_widgets(), null to read them
 * @return array widget (0 when the post names none of the page's that draws
 *               a field) and fields (its rows; then all of them)
 */
function pg_form_part_sent($page_id, $key, $rows, $widgets = null)
{
    $rows = array_values((array) $rows);

    if (is_string($key) && preg_match('/^[1-9]\d{0,9}\z/', $key)) {
        foreach (($widgets !== null) ? $widgets : pg_form_part_widgets($page_id) as $widget) {
            if ((int) $widget['id'] !== (int) $key) {
                continue;
            }

            $ids = array_flip(pg_form_part_drawn($widget['tree'], $page_id, $rows));

            if ($ids) {
                return array('widget' => (int) $key, 'fields' => array_values(array_filter($rows, function ($row) use ($ids) {
                    return isset($ids[(int) $row['id']]);
                })));
            }
        }
    }

    return array('widget' => 0, 'fields' => $rows);
}

/**
 * Takes the fields the sent form does not draw out of the request, whatever
 * was posted for them.
 *
 * @param object  $liveform
 * @param array[] $rows     form_fields rows: id
 */
function pg_form_part_drop($liveform, $rows)
{
    foreach ($rows as $row) {
        foreach (array($row['id'], $row['id'] . '_other', $row['id'] . '_strokes', 'rows_' . $row['id']) as $name) {
            unset($_POST[$name], $_REQUEST[$name], $_FILES[$name]);

            if ($liveform->field_in_session($name)) {
                $liveform->assign_field_value($name, '');
            }
        }
    }
}

/**
 * Whether another form widget of the page was sent last and its answers or
 * messages still wait to be drawn: this one is then drawn as a form nobody
 * filled in, and leaves the messages to the other.
 *
 * @param object|null $liveform
 * @param int         $page_id
 * @param int         $widget_id
 * @return bool
 */
function pg_form_part_other_sent($liveform, $page_id, $widget_id)
{
    $sent = $liveform ? $liveform->get_field_value('pg_form_widget') : '';

    return is_string($sent) && ((int) $sent > 0) && ((int) $sent !== (int) $widget_id)
        && in_array((int) $sent, array_map('intval', array_column(pg_form_part_widgets($page_id), 'id')), true);
}

/**
 * What the address of the confirmation carries beside it: the widget that was
 * sent, where the page shows another form widget too, so that its thanks do
 * not take the other form's place. Empty on a page with one form widget.
 *
 * @param int        $page_id
 * @param int        $widget_id pg_form_part_sent()'s widget
 * @param array|null $widgets   pg_form_part_widgets(), null to read them
 * @return array parameter => value
 */
function pg_form_part_confirmation($page_id, $widget_id, $widgets = null)
{
    if ((int) $widget_id <= 0) {
        return array();
    }

    $ids = array_map('intval', array_column(($widgets !== null) ? $widgets : pg_form_part_widgets($page_id), 'id'));

    return array_diff($ids, array((int) $widget_id)) ? array((int) $page_id . '_form' => (int) $widget_id) : array();
}

/**
 * Whether the confirmation in the address is another form widget's of the
 * page: this one is then drawn as the form it is.
 *
 * @param array      $get       $_GET
 * @param int        $page_id
 * @param int        $widget_id
 * @param array|null $widgets   pg_form_part_widgets(), null to read them
 * @return bool
 */
function pg_form_part_other_confirmed($get, $page_id, $widget_id, $widgets = null)
{
    $sent = $get[(int) $page_id . '_form'] ?? '';

    if (!is_string($sent) || !preg_match('/^[1-9]\d{0,9}\z/', $sent) || ((int) $sent === (int) $widget_id)) {
        return false;
    }

    return in_array((int) $sent, array_map('intval', array_column(($widgets !== null) ? $widgets : pg_form_part_widgets($page_id), 'id')), true);
}

/**
 * The widget a stored record was sent with. A sent form stores a row for each
 * field it asks for, so the record's fields all belong to its widget. Where
 * they fit several, it is the one that lies inside all the others; the
 * larger ones would have stored more. A question no widget draws any more,
 * its answers kept, tells nothing. 0 when that is not clear. Pure.
 *
 * @param array $parts  widget id => field ids
 * @param array $stored the field ids the record has rows for
 * @return int
 */
function pg_form_part_of_record($parts, $stored)
{
    $stored = array_intersect(array_unique(array_map('intval', $stored)), $parts ? array_merge(...array_values($parts)) : array());

    $fits = $stored ? array_filter($parts, function ($ids) use ($stored) {
        return !array_diff($stored, $ids);
    }) : array();

    foreach ($fits as $widget => $ids) {
        foreach ($fits as $other) {
            if (array_diff($ids, $other)) {
                continue 2;
            }
        }

        return (int) $widget;
    }

    return 0;
}

/**
 * The fields other widgets of the page ask for and the one a record was sent
 * with does not. Pure.
 *
 * @param array   $parts  widget id => field ids
 * @param array[] $rows   form_fields rows of the page: id
 * @param array   $stored the field ids the record has rows for
 * @return array field id => true
 */
function pg_form_part_left_out($parts, $rows, $stored)
{
    $widget = (count($parts) > 1) ? pg_form_part_of_record($parts, $stored) : 0;

    if ($widget <= 0) {
        return array();
    }

    $others = array_diff(array_merge(...array_values($parts)), $parts[$widget]);

    return array_fill_keys(array_intersect(array_map('intval', array_column($rows, 'id')), $others), true);
}

/**
 * The fields a record was not asked for, because it was sent with another
 * form widget of its page.
 *
 * @param int     $page_id the form's page
 * @param int     $form_id forms.id, 0 for a record not written yet
 * @param array[] $rows    form_fields rows of the page: id, name
 * @return array field id => true
 */
function pg_form_part_not_asked($page_id, $form_id, $rows)
{
    // A list or an import asks for many records of one form.
    static $pages = array();

    $page_id = (int) $page_id;

    if (((int) $form_id <= 0) || !$rows) {
        return array();
    }

    if (!isset($pages[$page_id])) {
        $pages[$page_id] = array();

        foreach (pg_form_part_widgets($page_id) as $widget) {
            $ids = pg_form_part_drawn($widget['tree'], $page_id, $rows);

            if ($ids) {
                $pages[$page_id][(int) $widget['id']] = $ids;
            }
        }
    }

    if (count($pages[$page_id]) < 2) {
        return array();
    }

    return pg_form_part_left_out($pages[$page_id], $rows,
        (array) db_values("SELECT DISTINCT form_field_id FROM form_data WHERE form_id = '" . (int) $form_id . "'"));
}

/**
 * The plain text body of a record's e-mail. An automatic list of the page's
 * fields keeps the lines of the form the record was sent with: whoever wrote
 * through the contact form in the footer reads nothing of the application
 * form above it. A body somebody wrote stays as written.
 *
 * @param string     $body
 * @param int        $page_id   the form's page
 * @param int        $form_id   forms.id
 * @param array|null $fields    form_fields rows: id, name; null to read them
 * @param array|null $not_asked pg_form_part_not_asked(), null to read it
 * @return string
 */
function pg_form_part_mail_list($body, $page_id, $form_id, $fields = null, $not_asked = null)
{
    if (!pg_cf_is_field_list($body)) {
        return $body;
    }

    if ($fields === null) {
        $fields = (array) db_items("SELECT id, name FROM form_fields WHERE (page_id = '" . (int) $page_id . "') AND (type != 'information') ORDER BY sort_order");
    }

    if ($not_asked === null) {
        $not_asked = pg_form_part_not_asked($page_id, $form_id, $fields);
    }

    if (!$not_asked) {
        return $body;
    }

    // pg_cf_sender_list() leaves out the lines of the fields marked so.
    $left = pg_cf_sender_list($body, array_map(function ($field) use ($not_asked) {
        return array('name' => $field['name'], 'office_use_only' => isset($not_asked[(int) $field['id']]));
    }, $fields));

    return (trim($left) !== '') ? $left : $body;
}
