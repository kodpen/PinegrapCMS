<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether a form record was sent by a visitor or a customer, or made by
 * staff: the installer's sample posts, a post staff write through a form, an
 * import. The dashboard's greeting counts by it and Submitted Forms filters
 * by it, so a sentence and the list it opens hold the same records.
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
 * @return string SQL: number, recent
 */
function pg_form_visitor_count_sql($since, $recent)
{
    return "SELECT COUNT(*) AS number,
            SUM(CASE WHEN forms.submitted_timestamp >= " . (int) $recent . " THEN 1 ELSE 0 END) AS recent
        FROM forms
        WHERE (forms.submitted_timestamp >= " . (int) $since . ") AND " . pg_form_visitor_sql();
}

/**
 * What visitors sent since a time, on every form: for roles above User, who
 * see every form.
 *
 * @param int $since  unix time
 * @param int $recent unix time, at or after $since; 0 counts none apart
 * @return array count, recent
 */
function pg_form_visitor_count($since, $recent = 0)
{
    $row = db_item(pg_form_visitor_count_sql($since, ((int) $recent > 0) ? $recent : $since));

    return array(
        'count'  => (int) ($row['number'] ?? 0),
        'recent' => (int) ($row['recent'] ?? 0),
    );
}

/**
 * Submitted Forms opened on what pg_form_visitor_count() counted. The list
 * keeps its range, form, search, date type and other filters in the session,
 * so each is set here; one left there would hide counted records. Pure.
 *
 * @param int $start
 * @param int $now
 * @return string a URL relative to the panel's directory
 */
function pg_form_visitor_list_url($start, $now)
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
        'recent'           => '0',
        'sender'           => 'visitors',
    ), (int) $start, (int) $now);
}
