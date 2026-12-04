<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Form submissions card: the forms submitted in the period with the
 * change against the period before, the forms that brought most of them,
 * and how many wait for an answer. The counts are Submitted Forms' own: by
 * submission date, on the forms the viewer may see (the list's folder rule,
 * pg_submitted_form_list_access()); the waiting count is the Next up card's
 * Reply row (pg_submitted_form_list_waiting()). A content form (the blog, a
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
 * midnight after today, and the start of the period before it, as long.
 * Days are stepped with strtotime(), so a clock change does not shift them.
 * Pure.
 *
 * @param int $period   index of pg_dashboard_v2_periods(); unknown is the week
 * @param int $midnight today's midnight
 * @return array from, to (exclusive), before (start of the period before), days
 */
function pg_dashboard_v2_forms_window($period, $midnight)
{
    $lengths = array(0 => 1, 1 => 7, 2 => 30);
    $days = $lengths[$period] ?? 7;
    $from = (int) strtotime('-' . ($days - 1) . ' days', (int) $midnight);

    return array(
        'from'   => $from,
        'to'     => (int) strtotime('+1 day', (int) $midnight),
        'before' => (int) strtotime('-' . $days . ' days', $from),
        'days'   => $days,
    );
}

/**
 * The card's rows: the forms that may wait for a reply first, then the
 * content forms, each part with most submissions first, at most
 * PG_DASHBOARD_V2_FORMS_ROWS, each named as Submitted Forms names it (the
 * form's name, else its page's, else "Custom Form"). Pure.
 *
 * @param array[] $groups page_id, submissions, content (0 or 1); most first
 * @param array   $names  page_id => array(form_name, page_name)
 * @return array[] page_id, name, submissions, content
 */
function pg_dashboard_v2_forms_rows(array $groups, array $names)
{
    $rows = array();
    $waiting = array();
    $content = array();

    foreach ($groups as $group) {
        if (!empty($group['content'])) {
            $content[] = $group;
        } else {
            $waiting[] = $group;
        }
    }

    foreach (array_slice(array_merge($waiting, $content), 0, PG_DASHBOARD_V2_FORMS_ROWS) as $group) {
        $page_id = (int) $group['page_id'];
        $name = isset($names[$page_id]) ? trim((string) $names[$page_id]['form_name']) : '';

        if (($name === '') && isset($names[$page_id])) {
            $name = trim((string) $names[$page_id]['page_name']);
        }

        $rows[] = array(
            'page_id'     => $page_id,
            'name'        => ($name !== '') ? $name : lang('Custom Form'),
            'submissions' => (int) $group['submissions'],
            'content'     => !empty($group['content']),
        );
    }

    return $rows;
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
    $window = pg_dashboard_v2_forms_window($period, (int) strtotime(date('Y-m-d', $now)));
    $access = pg_submitted_form_list_access($user);
    $where = '(forms.submitted_timestamp >= ?) AND (forms.submitted_timestamp < ?)' . (($access['sql'] !== '') ? ' AND ' . $access['sql'] : '');
    $from = 'FROM forms LEFT JOIN page ON forms.page_id = page.page_id WHERE ';

    $result = db_q(
        'SELECT SUM(CASE WHEN forms.submitted_timestamp >= ? THEN 1 ELSE 0 END) AS now_count, SUM(CASE WHEN forms.submitted_timestamp < ? THEN 1 ELSE 0 END) AS before_count ' . $from . $where,
        array_merge(array((string) $window['from'], (string) $window['from'], (string) $window['before'], (string) $window['to']), $access['params']));
    $sums = $result ? mysqli_fetch_assoc($result) : null;
    $total = (int) ($sums['now_count'] ?? 0);
    $before = (int) ($sums['before_count'] ?? 0);

    $groups = array();
    $result = db_q(
        'SELECT forms.page_id, COUNT(*) AS submissions, MAX(' . pg_form_content_sql('forms', pg_form_content_context()) . ') AS content ' . $from . $where
        . ' GROUP BY forms.page_id ORDER BY content ASC, submissions DESC, forms.page_id ASC LIMIT ' . (int) PG_DASHBOARD_V2_FORMS_ROWS,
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
            $names[(int) $row['page_id']] = $row;
        }
    }

    $last = $window['to'] - 1;
    $rows = array();

    foreach (pg_dashboard_v2_forms_rows($groups, $names) as $row) {
        $rows[] = array(
            'text'  => $row['name'],
            'note'  => pg_format_number($row['submissions'], 0),
            'value' => $row['submissions'],
            'url'   => pg_dashboard_v2_forms_url(array('custom_form' => (string) $row['page_id']), $window['from'], $last),
            'tag'   => $row['content'] ? lang('Content') : '',
        );
    }

    $waiting = pg_submitted_form_list_waiting($user, $now);
    $change = pg_dashboard_v2_change($total, $before);

    return array('status' => 'success', 'data' => array(
        'figure'     => pg_format_number($total, 0),
        'sub'        => ($total === 1) ? lang('submission') : lang('submissions'),
        'change'     => ($change === null) ? '' : $change['text'],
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
