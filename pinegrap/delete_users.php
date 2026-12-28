<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */


include('init.php');
include_once('liveform.class.php');
$liveform_view_users = new liveform('view_users');
$user = validate_user();
validate_area_access($user, 'manager');

validate_token_field();

// The users list sends its selection as the list table driver keeps it: the
// users picked, or the whole view by its condition less the exceptions. It
// is read back with the list's own query and the user's rights
// (pg_user_list_selected_ids()).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');
$user_ids = pg_user_list_selected_ids($user, $_POST['selection'] ?? '', $_POST['list_params'] ?? '');

if ($user_ids === false) {
    output_error(lang('Query failed.'));
}

if ($user_ids === null) {
    output_error(lang('Too many users are selected. Select fewer users and try again.') . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
}

// Users picked that the list no longer holds are counted aloud.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
$bulk_gone_text = pg_bulk_result_gone_text($_POST['selection'] ?? '', $user_ids);

if ($bulk_gone_text !== '') {
    $liveform_view_users->add_warning(h($bulk_gone_text));
}

// if at least one user was selected
if ($user_ids) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_left_behind.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_tables_left.php');

    // Each table of the accounts that will go is handed over or deleted;
    // until all have their answer the question is shown and nobody is deleted.
    $tables_left = pg_user_tables_answered(pg_user_deletable_ids($user, $user_ids), array(
        'action' => 'delete_users.php',
        'fields' => array('selection' => $_POST['selection'] ?? '', 'list_params' => $_POST['list_params'] ?? '', 'cancel_subscriptions' => $_POST['cancel_subscriptions'] ?? '', 'send_to' => $_REQUEST['send_to'] ?? ''),
        'button' => lang('Delete the users'),
        'back'   => 'view_users.php',
    ));
    $tables_handed = 0;
    $tables_deleted = 0;
    $number_of_users = 0;
    $number_of_cancelled = 0;
    $left_behind = array();
    $closed_texts = array();
    $deleted_addresses = array();

    foreach ($user_ids as $user_id) {
        // get user's role so that we can determine if this logged-in user has access to delete this user
        $query = "SELECT user_role, user_username, user_email FROM user WHERE user_id = ?";
        $result = db_q($query, array((string) $user_id)) or output_error(lang('Query failed.'));
        $row = mysqli_fetch_assoc($result);

        // A user deleted meanwhile (in another tab, by another
        // administrator) is skipped: its missing role would read as an
        // administrator and be counted as deleted.
        if (!$row) {
            continue;
        }

        $user_role = $row['user_role'];

        // One's own account is never deleted from the panel: its row is
        // named and skipped, the others are deleted.
        if (pg_user_is_own_account($user_id, $user['id'])) {
            $liveform_view_users->add_error(pg_user_own_account_skipped_message($row['user_username']));
            continue;
        }

        // if logged-in user's role is administrator or if logged-in user's role is above this user's role,
        // then logged-in user has access to delete this user, so continue to delete user
        if (($user['role'] == 0) || ($user['role'] < $user_role)) {
            // The last enabled administrator is not deleted, the same rule as
            // the edit screen (pg_user_is_last_admin()): a disabled
            // administrator cannot sign in, so it does not count as another
            // one. Asked per user, after the deletions before it.
            if (($user_role != 0) || !pg_user_is_last_admin($user_id)) {
                // The switch in the question: the person's subscriptions are
                // cancelled first; when one of them goes on, the account
                // stays and the next one is taken.
                if (($_POST['cancel_subscriptions'] ?? '') === '1') {
                    $cancelled = pg_user_cancel_subscriptions(pg_subscription_operator_detail($user), pg_user_running_subscription_ids($user_id));

                    foreach ($cancelled['notes'] as $cancel_note) {
                        $liveform_view_users->add_warning(h($cancel_note));
                    }

                    if ($cancelled['reason'] !== '') {
                        $liveform_view_users->add_error(h(pg_user_cancel_refused_text($row['user_username'], $cancelled)));
                        continue;
                    }

                    $number_of_cancelled += $cancelled['cancelled'];
                }

                // What is closed with the account is said by the deletion.
                $left_behind[] = array_diff_key(pg_user_left_behind($user_id), array('flows' => 0, 'waiting' => 0, 'tables' => 0));
                $tables_handed += count(pg_user_tables_hand_over($tables_left['answer'], $tables_left['tables'], (int) $user['id'], (string) $_SESSION['sessionusername'], (int) $user_id));
                $closed = pg_user_delete($user_id, (int) $user['id']);
                $tables_deleted += pg_user_tables_delete($tables_left['answer'], $tables_left['tables'], (string) $_SESSION['sessionusername'], (int) $user_id);

                if ($closed !== '') {
                    $closed_texts[] = $closed;
                }

                $deleted_addresses[] = $row['user_email'];
                $number_of_users++;

            } else {
                $liveform_view_users->add_error(lang('A user could not be deleted because it was the only administrator.'));
            }
        }
    }
    
    // if more than one user was deleted, then log activity and add notice
    if ($number_of_users > 0) {
        $users_deleted_text = ($number_of_users == 1)
            ? lang(array('string' => '{var:1} user was deleted', 'vars' => pg_format_number($number_of_users, 0)))
            : lang(array('string' => '{var:1} users were deleted', 'vars' => pg_format_number($number_of_users, 0)));

        log_activity($users_deleted_text, $_SESSION['sessionusername']);
        $liveform_view_users->add_notice($users_deleted_text);

        if ($number_of_cancelled > 0) {
            $liveform_view_users->add_notice(h(pg_user_cancelled_text($number_of_cancelled)));
        }

        foreach ($closed_texts as $closed_text) {
            $liveform_view_users->add_notice(h($closed_text));
        }

        $tables_text = pg_user_tables_done_text($tables_handed, $tables_deleted, $tables_left['to_name']);

        if ($tables_text !== '') {
            $liveform_view_users->add_notice(h($tables_text));
        }

        $left_behind_text = pg_user_left_behind_text(pg_user_left_behind_sum($left_behind));

        if ($left_behind_text !== '') {
            $liveform_view_users->add_notice(h($left_behind_text));
        }

        // The site's e-mails go on to an address typed somewhere as a
        // recipient, whether or not its account is there.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_recipients.php');

        foreach (pg_mail_recipients_left_lines(pg_mail_recipients_left($deleted_addresses)) as $recipient_line) {
            $liveform_view_users->add_warning(h($recipient_line));
        }
    }
}

// If there is a send to value then send user back to that screen
if ((isset($_REQUEST['send_to']) == TRUE) && ($_REQUEST['send_to'] != '')) {
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path(($_REQUEST['send_to'] ?? '')));
    
// else send user to the default view
} else {
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_users.php');
}
?>