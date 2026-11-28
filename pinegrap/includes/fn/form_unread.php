<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The person's unread form submissions: the "A custom form was submitted"
 * bell rows (action form_submited) they have not read. The main menu's Forms
 * row counts them, its "Unread" entry opens Submitted Forms narrowed to them
 * (the list's 'unread' filter, pg_submitted_form_list_filter()), and opening
 * a submission in Edit Submitted Form marks its rows read for the person.
 *
 * The read state is the bell's own: notification_reads, a row a person
 * (includes/notifications.php). Who may see a submission is the list's
 * folder rule (pg_submitted_form_list_access()), the same rule the bell's
 * ladder asks of a form_submited row (pg_notification_form_visible()).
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

require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

/**
 * The condition that keeps the submitted forms with a form_submited bell row
 * the person has not read. A subquery, not a list of ids: a site whose bell
 * nobody reads holds thousands of them. Pure.
 *
 * @param int  $user_id
 * @param bool $reads_ready   pg_notification_reads_available(); without the
 *                            table the shared readed flag is the read state
 * @param bool $targets_ready pg_notification_targets_available()
 * @return string SQL on the forms table, without bound values
 */
function pg_form_unread_condition($user_id, $reads_ready, $targets_ready)
{
    $user_id = (int) $user_id;

    if (!$reads_ready) {
        return "(forms.id IN (SELECT notifications.form_id FROM notifications
            WHERE notifications.action = 'form_submited' AND notifications.readed = 0))";
    }

    return "(forms.id IN (SELECT notifications.form_id FROM notifications
            LEFT JOIN notification_reads
                ON notification_reads.notification_id = notifications.id
                AND notification_reads.user_id = '" . $user_id . "'
            WHERE notifications.action = 'form_submited'
                AND notification_reads.notification_id IS NULL"
        . ($targets_ready ? " AND notifications.target_user_id IN (0, '" . $user_id . "')" : '') . "))";
}

/**
 * Where the Forms panel's "Unread" entry leads: Submitted Forms on the
 * unread filter with the other filters cleared, its period from the oldest
 * unread submission (when older than the list's default month) to today, so
 * the list shows every submission the menu counted. All six date parts go,
 * so a range picked earlier does not hide one. Pure.
 *
 * @param int $oldest the submitted time of the oldest unread submission; 0
 *                    when none
 * @param int $now    Unix time
 * @return string a URL relative to the panel's directory
 */
function pg_form_unread_menu_url($oldest, $now)
{
    $range = pg_list_period_default((int) $now);
    $oldest = (int) $oldest;

    if (($oldest > 0) && (date('Y-m-d', $oldest) < $range['start_year'] . '-' . $range['start_month'] . '-' . $range['start_day'])) {
        $range['start_month'] = date('m', $oldest);
        $range['start_day'] = date('d', $oldest);
        $range['start_year'] = date('Y', $oldest);
    }

    return 'view_submitted_forms.php?' . http_build_query(array(
        'unread' => '1',
        'custom_form' => '[All]',
        'query' => '',
        'payment' => 'any',
        'advanced_filters' => 'false',
    ) + $range);
}

/**
 * The main menu's Forms count: the person's unread submissions they may
 * open, with the submitted time of the oldest. Read once a page and kept in
 * the session for a minute; opening a submission clears it
 * (pg_form_unread_mark_read()), so the count falls at once there.
 *
 * @param array $user the viewer (validate_user())
 * @return array array('count' => int, 'oldest' => int Unix time or 0)
 */
function pg_form_unread_menu_count($user)
{
    static $result = null;

    if ($result !== null) {
        return $result;
    }

    $kept = $_SESSION['software']['menu_counts']['forms_unread'] ?? null;

    if (is_array($kept) && (($kept['at'] ?? 0) > (time() - 60)) && (($kept['at'] ?? 0) <= time())) {
        $result = array('count' => (int) ($kept['count'] ?? 0), 'oldest' => (int) ($kept['oldest'] ?? 0));
        return $result;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

    $conditions = array(pg_form_unread_condition((int) $user['id'], pg_notification_reads_available(), pg_notification_targets_available()));
    $access = pg_submitted_form_list_access($user);

    if ($access['sql'] !== '') {
        $conditions[] = $access['sql'];
    }

    $query = db_q("SELECT COUNT(*) AS n, MIN(forms.submitted_timestamp) AS oldest
        FROM forms
        LEFT JOIN page ON forms.page_id = page.page_id
        WHERE " . implode(' AND ', $conditions), $access['params']);
    $row = ($query) ? mysqli_fetch_assoc($query) : null;

    $result = array('count' => (int) ($row['n'] ?? 0), 'oldest' => (int) ($row['oldest'] ?? 0));

    if (isset($_SESSION)) {
        $_SESSION['software']['menu_counts']['forms_unread'] = $result + array('at' => time());
    }

    return $result;
}

/**
 * Marks a submission's bell rows read for the person who opened it in Edit
 * Submitted Form, and drops the kept menu count so the page drawn next
 * counts again.
 *
 * @param int $form_id
 * @param int $user_id
 * @return void
 */
function pg_form_unread_mark_read($form_id, $user_id)
{
    $ids = db_values("SELECT id FROM notifications
        WHERE action = 'form_submited' AND form_id = '" . (int) $form_id . "'");

    if ($ids) {
        pg_notification_mark_read($ids, (int) $user_id);
    }

    unset($_SESSION['software']['menu_counts']['forms_unread']);
}
