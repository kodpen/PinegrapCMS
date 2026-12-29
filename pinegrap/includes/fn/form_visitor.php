<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether a form record was sent by a visitor or a customer, or made by
 * staff: the installer's sample posts, a post staff write through a form, an
 * import. The dashboard's counts of what came in and a flow's count of new
 * submissions ask it, and Submitted Forms filters by it, so a number and the
 * list it opens hold the same records.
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
 * The condition of a record a visitor or a customer sent: sent whole, and not
 * made by an account above the role User. A staff account's record that names
 * the contact of somebody else is that person's (a counter sale's form, a
 * submission typed in for a customer). A record without an account, or whose
 * account is gone, counts: nothing says that staff made it. Pure.
 *
 * @param string $forms_alias the forms table's name in the query
 * @return string SQL without bound values
 */
function pg_form_visitor_sql($forms_alias = 'forms')
{
    return "((" . $forms_alias . ".complete = '1') AND NOT EXISTS (
        SELECT 1 FROM user AS staff_sender
        WHERE (staff_sender.user_id = " . $forms_alias . ".user_id)
            AND (staff_sender.user_role < 3)
            AND ((" . $forms_alias . ".contact_id = 0) OR (" . $forms_alias . ".contact_id = COALESCE(staff_sender.user_contact, 0)))))";
}

/**
 * The query counting what visitors sent since a time, and how much of it is
 * from a later time on. Pure.
 *
 * @param int $since  unix time
 * @param int $recent unix time, at or after $since
 * @param int $before unix time, the first one not counted; 0 for no end
 * @return string SQL: number, recent, oldest (null with none)
 */
function pg_form_visitor_count_sql($since, $recent, $before = 0)
{
    return "SELECT COUNT(*) AS number,
            SUM(CASE WHEN forms.submitted_timestamp >= " . (int) $recent . " THEN 1 ELSE 0 END) AS recent,
            MIN(forms.submitted_timestamp) AS oldest
        FROM forms
        WHERE (forms.submitted_timestamp >= " . (int) $since . ") AND "
        . (((int) $before > 0) ? "(forms.submitted_timestamp < " . (int) $before . ") AND " : '') . pg_form_visitor_sql();
}

/**
 * What visitors sent since a time, on every form: for roles above User, who
 * see every form.
 *
 * @param int $since  unix time
 * @param int $recent unix time, at or after $since; 0 counts none apart
 * @param int $before unix time, the first one not counted; 0 for no end
 * @return array count, recent, oldest (the first one's submitted time, 0 with none)
 */
function pg_form_visitor_count($since, $recent = 0, $before = 0)
{
    $row = db_item(pg_form_visitor_count_sql($since, ((int) $recent > 0) ? $recent : $since, $before));

    return array(
        'count'  => (int) ($row['number'] ?? 0),
        'recent' => (int) ($row['recent'] ?? 0),
        'oldest' => (int) ($row['oldest'] ?? 0),
    );
}

/**
 * Submitted Forms opened on what pg_form_visitor_count() counted. The list
 * keeps its range, form, search, date type and other filters in the session,
 * so each is set here; one left there would hide counted records. The range
 * is in whole days, so a count of the last 24 hours asks for that filter too.
 * Pure.
 *
 * @param int  $start
 * @param int  $now
 * @param bool $day   the count is of the last 24 hours
 * @return string a URL relative to the panel's directory
 */
function pg_form_visitor_list_url($start, $now, $day = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');

    return pg_dashboard_list_url('view_submitted_forms.php', array(
        'advanced_filters' => 'false',
        'custom_form'      => '[All]',
        'query'            => '',
        'date_type'        => 'submitted',
        'unread'           => '0',
        'payment'          => 'any',
        'answered'         => 'any',
        'recent'           => $day ? '1' : '0',
        'sender'           => 'visitors',
    ), (int) $start, (int) $now);
}

/**
 * Submitted Forms opened on every submission of the given form pages, whoever
 * sent it and whatever the list was left on. By the last change: a submission
 * saved for later has no sending date. Pure.
 *
 * @param array $page_ids form page ids; none opens every form
 * @param int   $start
 * @param int   $now
 * @return string a URL relative to the panel's directory
 */
function pg_form_pages_list_url(array $page_ids, $start, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');

    $ids = array_values(array_unique(array_filter(array_map('intval', $page_ids), function ($id) {
        return $id > 0;
    })));
    sort($ids, SORT_NUMERIC);

    return pg_dashboard_list_url('view_submitted_forms.php', array(
        'advanced_filters' => 'false',
        'custom_form'      => $ids ? implode(',', $ids) : '[All]',
        'query'            => '',
        'date_type'        => 'last modified',
        'unread'           => '0',
        'payment'          => 'any',
        'answered'         => 'any',
        'recent'           => '0',
        'sender'           => 'any',
    ), (int) $start, (int) $now);
}

/** The oldest change of any submission, now when there is none: a list's start. */
function pg_form_oldest_change($now)
{
    $oldest = (int) db_value('SELECT MIN(last_modified_timestamp) FROM forms WHERE last_modified_timestamp > 0');

    return ($oldest > 0) ? min($oldest, (int) $now) : (int) $now;
}
