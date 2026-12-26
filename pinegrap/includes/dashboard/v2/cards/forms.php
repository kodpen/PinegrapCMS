<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Form submissions card: the forms submitted in the period with the
 * change against the period before, the forms that brought most of them,
 * and how many wait for an answer. The counts are Submitted Forms' own: by
 * submission date, on the forms the viewer may see (the list's folder rule,
 * pg_submitted_form_list_access()); the waiting count is the Next up card's
 * Reply row (pg_submitted_form_list_waiting()). The page forms of one form
 * name are one row with their total (pg_dashboard_v2_forms_rows()). A content form (the blog, a
 * collection, pg_form_is_content()) keeps its count, waits for no reply,
 * carries the quiet tag "Content" and is listed after the other forms.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

/**
 * How many forms the card lists.
 */
if (!defined('PG_DASHBOARD_V2_FORMS_ROWS')) {
    define('PG_DASHBOARD_V2_FORMS_ROWS', 5);
}

/**
 * The card's period as timestamps: from its first midnight to the next
 * midnight after today, and the period before it, as long. With $now the
 * period before stops at the same time of day as the period has reached, so
 * today so far is not set against the whole of yesterday. Days are stepped
 * with strtotime(), so a clock change does not shift them. Pure.
 *
 * @param int      $period   index of pg_dashboard_v2_periods(); unknown is the week
 * @param int      $midnight today's midnight
 * @param int|null $now      the current time; null compares whole days
 * @return array from, to (exclusive), before and before_to (the period
 *               before, before_to exclusive), days
 */
function pg_dashboard_v2_forms_window($period, $midnight, $now = null)
{
    $lengths = array(0 => 1, 1 => 7, 2 => 30);
    $days = $lengths[$period] ?? 7;
    $from = (int) strtotime('-' . ($days - 1) . ' days', (int) $midnight);
    $to = (int) strtotime('+1 day', (int) $midnight);
    $end = ($now === null) ? $to : min($to, max((int) $midnight, (int) $now));

    return array(
        'from'      => $from,
        'to'        => $to,
        'before'    => (int) strtotime('-' . $days . ' days', $from),
        'before_to' => (int) strtotime('-' . $days . ' days', $end),
        'days'      => $days,
    );
}

/**
 * The card's rows: one row per form name, so the page forms of one name (a
 * form widget standing on several pages) are one bar with their total; a
 * page form without a form name is a row of its own, named after its page,
 * else "Custom Form". Names match as the form widget matches them, by their
 * trimmed text without case. The forms that may wait for a reply come first,
 * then the content forms, each part with most submissions first, at most
 * PG_DASHBOARD_V2_FORMS_ROWS. Pure.
 *
 * @param array[] $groups page_id, submissions, content (0 or 1); one per page
 * @param array   $names  page_id => array(form_name, page_name)
 * @return array[] page_id (the first of page_ids), page_ids, name,
 *                 submissions, content
 */
function pg_dashboard_v2_forms_rows(array $groups, array $names)
{
    $forms = array();

    foreach ($groups as $group) {
        $page_id = (int) $group['page_id'];
        $content = !empty($group['content']);
        $form_name = isset($names[$page_id]) ? trim((string) $names[$page_id]['form_name']) : '';

        if ($form_name !== '') {
            $name = $form_name;
            $key = ($content ? 'c' : 'w') . ':' . mb_strtolower($form_name, 'UTF-8');
        } else {
            $name = isset($names[$page_id]) ? trim((string) $names[$page_id]['page_name']) : '';
            $name = ($name !== '') ? $name : lang('Custom Form');
            $key = 'p:' . $page_id;
        }

        if (!isset($forms[$key])) {
            $forms[$key] = array('page_id' => $page_id, 'page_ids' => array(), 'name' => $name, 'submissions' => 0, 'content' => $content);
        }

        // The row carries the name as its first page writes it.
        if ($page_id < $forms[$key]['page_id']) {
            $forms[$key]['page_id'] = $page_id;
            $forms[$key]['name'] = $name;
        }

        $forms[$key]['page_ids'][] = $page_id;
        $forms[$key]['submissions'] += (int) $group['submissions'];
    }

    foreach ($forms as &$form) {
        sort($form['page_ids']);
    }

    unset($form);

    $forms = array_values($forms);

    usort($forms, function ($a, $b) {
        if ($a['content'] !== $b['content']) {
            return $a['content'] ? 1 : -1;
        }

        if ($a['submissions'] !== $b['submissions']) {
            return ($a['submissions'] > $b['submissions']) ? -1 : 1;
        }

        return $a['page_id'] - $b['page_id'];
    });

    return array_slice($forms, 0, PG_DASHBOARD_V2_FORMS_ROWS);
}

/**
 * What a row's link sets in Submitted Forms: a form on one page is the
 * chooser's form; a name on several pages is the advanced filters with those
 * pages checked, and every advanced filter that would narrow them further
 * (the boxes, the status, the fields' values) emptied, since the list keeps
 * its filters in the session. Pure.
 *
 * @param int[] $page_ids  the pages of the row's form name
 * @param int[] $field_ids the fields of those pages
 * @return array the query beside pg_dashboard_v2_forms_url()'s cleared ones
 */
function pg_dashboard_v2_forms_row_query(array $page_ids, array $field_ids)
{
    $page_ids = array_values(array_unique(array_map('intval', $page_ids)));

    if (count($page_ids) < 2) {
        return array('custom_form' => (string) ($page_ids[0] ?? '[All]'));
    }

    $query = array('advanced_filters' => 'true', 'custom_forms' => array_map('strval', $page_ids), 'status' => '');

    foreach (array('reference_code', 'tracking_code', 'affiliate_code', 'http_referer', 'ip_address', 'contact_name', 'username', 'form_editor', 'member_id') as $box) {
        $query[$box] = '';
    }

    foreach (array_unique(array_map('intval', $field_ids)) as $field_id) {
        $query['form_field_' . $field_id] = '';
    }

    return $query;
}

/**
 * Submitted Forms opened on what a part of the card counted: the list's
 * other filters cleared, the date range by submission over the given days.
 *
 * @param array $query the filters to set beside those cleared
 * @param int   $start
 * @param int   $stop
 * @return string
 */
function pg_dashboard_v2_forms_url(array $query, $start, $stop)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');

    return OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_dashboard_list_url('view_submitted_forms.php', array_merge(array(
        'advanced_filters' => 'false',
        'custom_form'      => '[All]',
        'query'            => '',
        'date_type'        => 'submitted',
        'unread'           => '0',
        'payment'          => 'any',
        'answered'         => '',
        'recent'           => '0',
        'sender'           => 'any',
    ), $query), $start, $stop);
}

function pg_dashboard_v2_card_forms($user, $period, $compare)
{
    if (!pg_dashboard_v2_gate('submitted_forms', $user)) {
        return array('status' => 'denied');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

    $now = time();
    $window = pg_dashboard_v2_forms_window($period, (int) strtotime(date('Y-m-d', $now)), $now);
    $access = pg_submitted_form_list_access($user);
    $where = '(forms.submitted_timestamp >= ?) AND (forms.submitted_timestamp < ?)' . (($access['sql'] !== '') ? ' AND ' . $access['sql'] : '');
    $from = 'FROM forms LEFT JOIN page ON forms.page_id = page.page_id WHERE ';

    $result = db_q(
        'SELECT SUM(CASE WHEN forms.submitted_timestamp >= ? THEN 1 ELSE 0 END) AS now_count, SUM(CASE WHEN forms.submitted_timestamp < ? THEN 1 ELSE 0 END) AS before_count ' . $from . $where,
        array_merge(array((string) $window['from'], (string) $window['before_to'], (string) $window['before'], (string) $window['to']), $access['params']));
    $sums = $result ? mysqli_fetch_assoc($result) : null;
    $total = (int) ($sums['now_count'] ?? 0);
    $before = (int) ($sums['before_count'] ?? 0);

    $groups = array();
    $result = db_q(
        'SELECT forms.page_id, COUNT(*) AS submissions, MAX(' . pg_form_content_sql('forms', pg_form_content_context()) . ') AS content ' . $from . $where
        . ' GROUP BY forms.page_id',
        array_merge(array((string) $window['from'], (string) $window['to']), $access['params']));

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $groups[] = $row;
    }

    $names = array();

    if ($groups) {
        $ids = array_map('intval', array_column($groups, 'page_id'));
        $result = db_q(
            'SELECT page.page_id, page.page_name, custom_form_pages.form_name FROM page
            LEFT JOIN custom_form_pages ON page.page_id = custom_form_pages.page_id
            WHERE page.page_id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')',
            array_map('strval', $ids));

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $row['page_name'] = pg_row_own_name($row['page_name'], $row['page_id']);
            $names[(int) $row['page_id']] = $row;
        }
    }

    $last = $window['to'] - 1;
    $rows = array();
    $forms = pg_dashboard_v2_forms_rows($groups, $names);

    // The fields of the names on several pages, to empty their filters.
    $fields = array();
    $shared = array();

    foreach ($forms as $form) {
        if (count($form['page_ids']) > 1) {
            $shared = array_merge($shared, $form['page_ids']);
        }
    }

    if ($shared) {
        $result = db_q('SELECT id, page_id FROM form_fields WHERE page_id IN (' . implode(', ', array_fill(0, count($shared), '?')) . ')', array_map('strval', $shared));

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $fields[(int) $row['page_id']][] = (int) $row['id'];
        }
    }

    foreach ($forms as $row) {
        $field_ids = array();

        if (count($row['page_ids']) > 1) {
            foreach ($row['page_ids'] as $page_id) {
                $field_ids = array_merge($field_ids, $fields[$page_id] ?? array());
            }
        }

        $rows[] = array(
            'text'  => $row['name'],
            'note'  => pg_format_number($row['submissions'], 0),
            'value' => $row['submissions'],
            'url'   => pg_dashboard_v2_forms_url(pg_dashboard_v2_forms_row_query($row['page_ids'], $field_ids), $window['from'], $last),
            'tag'   => $row['content'] ? lang('Content') : '',
        );
    }

    $waiting = pg_submitted_form_list_waiting($user, $now);
    $change = pg_dashboard_v2_change($total, $before);

    return array('status' => 'success', 'data' => array(
        'figure'     => pg_format_number($total, 0),
        'sub'        => ($total === 1) ? lang('submission') : lang('submissions'),
        // The card always sets its period against the one before it.
        'change'     => pg_dashboard_v2_change_text($change, $period, 0, $now),
        'tone'       => ($change === null) ? '' : $change['tone'],
        'rows_title' => lang('By form'),
        'rows'       => $rows,
        'none'       => lang('No form was submitted in this period.'),
        'waiting'    => ($waiting['count'] > 0)
            ? lang(array('string' => '{var:1} not answered in the last 24 hours', 'vars' => pg_format_number($waiting['count'], 0)))
            : '',
        'waiting_url' => ($waiting['count'] > 0)
            ? pg_dashboard_v2_forms_url(array('answered' => 'no', 'recent' => '1'), $now - 86400, $now)
            : '',
        'url'        => pg_dashboard_v2_forms_url(array(), $window['from'], $last),
        'link'       => lang('Submitted Forms'),
    ));
}
