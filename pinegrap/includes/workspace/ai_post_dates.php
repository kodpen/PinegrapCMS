<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - which posts of a form are its newest. A record's id says when
 * it was stored, not the date it carries: an imported post or one of a
 * template is stored later than its date. So the posts are taken in the order
 * the site's own list of them has: the date field its newest-first list is
 * ordered by, else the moment the record was sent, then the id.
 *
 * Loaded by the post tools where they read a form's posts.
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
 * The date a form's lists are ordered by, newest first. A list counts by the
 * first of its orders that is a date running down; an order that runs up
 * (coming events) names no newest one. A date field a list is ordered by
 * first wins over the sent moment, which a list has unless another is chosen;
 * a date that only breaks a tie (a "most read" list) comes after both. Of
 * equals the more used one, then the first met. Pure.
 *
 * @param array[] $lists  each the orders of one list: array(field name, down)
 * @param array[] $fields api_form_fields_present()
 * @return string a date field's name, '' for the moment the record was sent
 */
function ws_ai_pd_pick($lists, $fields)
{
    $dates = array();

    foreach ((array) $fields as $field) {
        if (in_array((string) ($field['type'] ?? ''), array('date', 'date and time'), true)) {
            $dates[mb_strtolower((string) $field['name'], 'UTF-8')] = (string) $field['name'];
        }
    }

    $score = array();

    foreach ((array) $lists as $orders) {
        foreach (array_values((array) $orders) as $level => $order) {
            $name = mb_strtolower((string) ($order[0] ?? ''), 'UTF-8');
            $sent = ($name === 'submitted_date_and_time');

            if (!$sent && !isset($dates[$name])) {
                continue;
            }

            if (!empty($order[1])) {
                $key = $sent ? '' : $dates[$name];
                $score[$key] = ($score[$key] ?? 0) + (($level === 0) ? ($sent ? 1000000 : 1000000000) : ($sent ? 1 : 1000));
            }

            break;
        }
    }

    $best = '';

    foreach ($score as $name => $points) {
        if (($best === '') ? ($points > ($score[''] ?? 0)) : ($points > $score[$best])) {
            $best = (string) $name;
        }
    }

    return $best;
}

/**
 * The orders of the public lists of a form's records, the designed ones and
 * the classic form list view pages.
 *
 * @param int $form_page_id
 * @return array[] ws_ai_pd_pick() lists
 */
function ws_ai_pd_lists($form_page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');

    $form_page_id = (int) $form_page_id;
    $lists = array();

    foreach (api_form_record_lists($form_page_id) as $page) {
        foreach (pg_sw_page_widgets($page['page_id']) as $widget) {
            $cfg = $widget['cfg'];

            if (!in_array($cfg['regionType'] ?? '', pg_sw_form_list_types(), true) || (pg_sw_form_widget_form_page_id($cfg) !== $form_page_id) || !pg_sw_form_widget_public($cfg)) {
                continue;
            }

            $lists[] = array(
                array((string) ($cfg['order_by_field'] ?? 'submitted_date_and_time'), strtoupper((string) ($cfg['order_by_direction'] ?? '')) !== 'ASC'),
                array((string) ($cfg['order_by_2_field'] ?? ''), strtoupper((string) ($cfg['order_by_2_direction'] ?? '')) !== 'ASC'),
            );
        }
    }

    $columns = array();
    $joins = array();

    foreach (array(1, 2, 3) as $level) {
        $columns[] = "form_list_view_pages.order_by_" . $level . "_standard_field, form_list_view_pages.order_by_" . $level . "_type, field_" . $level . ".name AS field_name_" . $level;
        $joins[] = "LEFT JOIN form_fields field_" . $level . " ON field_" . $level . ".id = form_list_view_pages.order_by_" . $level . "_form_field_id";
    }

    $rows = db_items("SELECT page.page_folder, " . implode(', ', $columns) . "
        FROM form_list_view_pages
        INNER JOIN page ON page.page_id = form_list_view_pages.page_id AND page.page_type = 'form list view'
        INNER JOIN folder ON folder.folder_id = page.page_folder AND folder.folder_archived = '0'
        " . implode(' ', $joins) . "
        WHERE form_list_view_pages.custom_form_page_id = '" . $form_page_id . "'
        ORDER BY form_list_view_pages.id");

    foreach (is_array($rows) ? $rows : array() as $row) {
        if (pg_page_is_draft((int) $row['page_folder']) || (get_access_control_type((int) $row['page_folder']) !== 'public')) {
            continue;
        }

        $orders = array();

        foreach (array(1, 2, 3) as $level) {
            $standard = (string) $row['order_by_' . $level . '_standard_field'];
            $orders[] = array(($standard !== '') ? $standard : (string) $row['field_name_' . $level], strpos((string) $row['order_by_' . $level . '_type'], 'descending') === 0);
        }

        $lists[] = $orders;
    }

    return $lists;
}

/**
 * The query of a form's sent records, newest first by the date field (a
 * record without that date last, as on the list), then by the moment sent and
 * the id. The date is read by the record and the field, so only this form's
 * records are gone through. Pure.
 *
 * @param int        $form_page_id
 * @param int        $field_id the date field, 0 for the moment sent
 * @param array|null $clause   api_form_visible_clause()
 * @param bool       $shown    those that show now, or those that do not
 * @param int        $count
 * @return string '' when there is none to read
 */
function ws_ai_pd_sql($form_page_id, $field_id, $clause, $shown, $count)
{
    if ($shown && ($clause === null)) {
        return '';
    }

    $date = ((int) $field_id > 0)
        ? "(SELECT SUBSTRING(MAX(post_date.data), 1, 19) FROM form_data post_date WHERE post_date.form_id = forms.id AND post_date.form_field_id = '" . (int) $field_id . "')"
        : "''";
    $of = "forms.page_id = '" . (int) $form_page_id . "' AND forms.complete = 1";
    $live = ($clause === null) ? '' : " AND forms.reference_code != '' " . $clause['where'];
    $from = ($clause === null) ? 'FROM forms' : 'FROM forms ' . $clause['join'];

    if (!$shown) {
        $hidden = ($clause === null) ? '' : " AND forms.id NOT IN (SELECT forms.id " . $from . " WHERE " . $of . $live . ")";
        $from = 'FROM forms';
        $live = $hidden;
    }

    return "SELECT forms.id, forms.submitted_timestamp, " . $date . " AS post_date
        " . $from . "
        WHERE " . $of . $live . "
        ORDER BY " . (((int) $field_id > 0) ? 'post_date DESC, ' : '') . "forms.submitted_timestamp DESC, forms.id DESC
        LIMIT " . max(1, (int) $count);
}

/**
 * The newest sent records of a home of posts, each read whole by the form
 * route in the caller's rights, with the date it stands by.
 *
 * @param array $caller ws_ai_posts_caller()
 * @param array $home   ws_ai_posts_all_homes() home, not article pages
 * @param int   $count
 * @param bool  $shown  the live ones, or those not on the site
 * @return array posts (FormSubmission with post_date), by (the date field, '' for the moment sent); or error
 */
function ws_ai_pd_read($caller, $home, $count, $shown = true)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');

    $form = (int) $home['home'];
    $by = ws_ai_pd_pick(ws_ai_pd_lists($form), $home['__fields']);
    $field_id = ($by === '') ? 0 : (int) db_value("SELECT id FROM form_fields WHERE page_id = '" . $form . "' AND name = '" . e($by) . "' ORDER BY id LIMIT 1");
    $sql = ws_ai_pd_sql($form, $field_id, api_form_visible_clause($form), $shown, $count);
    $rows = ($sql === '') ? array() : db_items($sql);

    if (!is_array($rows)) {
        return array('error' => 'The posts could not be read.');
    }

    $posts = array();

    foreach ($rows as $row) {
        $done = ws_ai_posts_route_run('forms.submission_get', array('id' => $form, 'submission_id' => (int) $row['id']), array(), $caller);

        // Deleted since it was listed.
        if ($done['status'] === 404) {
            continue;
        }

        if ($done['status'] !== 200) {
            return array('error' => ws_ai_posts_refusal($done, 'The posts could not be read'));
        }

        $posts[] = array('post_date' => ws_ai_pd_date($by, $row)) + (array) $done['body'];
    }

    return array('posts' => $posts, 'by' => $by);
}

/**
 * The date a post stands by, in the site's own time; '' for a post without
 * its home's date.
 *
 * @param string $by  the date field, '' for the moment sent
 * @param array  $row post_date, submitted_timestamp
 * @return string
 */
function ws_ai_pd_date($by, $row)
{
    if ($by !== '') {
        return trim((string) $row['post_date']);
    }

    return ((int) $row['submitted_timestamp'] > 0) ? date('Y-m-d H:i', (int) $row['submitted_timestamp']) : '';
}

/**
 * What the order of the posts read means. Pure.
 *
 * @param string      $home_kind blog, collection, form or page
 * @param string|null $by        ws_ai_pd_read() by
 * @return string
 */
function ws_ai_pd_told($home_kind, $by)
{
    if ($home_kind === 'page') {
        return 'posts are the live ones, newest first by written, which is when the page was last saved: the site keeps no date of publishing for a page, so say that when the last article is asked for.';
    }

    return 'posts are the live ones, newest first by date (' . (((string) $by === '') ? 'when the post was sent' : 'its field ' . $by . ', the one the site\'s own list is ordered by')
        . '): the first is the last post. A scheduled or a draft one is never the last post. Name the date with the post when it is to be changed or deleted.';
}
