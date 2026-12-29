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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');

validate_token_field();

// Each of these fields holds one value. One posted as a list counts as not
// given: page_id[] became the form's session key and stopped the request
// with a TypeError.
pg_request_single_values(array('page_id', 'id', 'item_id', 'item_type', 'action', 'username_or_email_address', 'management'));

include_once('liveform.class.php');
$liveform = new liveform('add_or_remove_watcher', $_POST['page_id'] ?? 0);
$liveform->add_fields_to_session();

// If the user is managing watchers instead of adding/removing him/herself, then set variable for that.
if ($liveform->get_field_value('management') == 'true') {
    $management = TRUE;

// Otherwise the user just adding/removing him/herself, so remember that.
} else {
    $management = FALSE;
}

// set values from form
$id = $liveform->get_field_value('id');
$send_to = $liveform->get_field_value('send_to');
$page_id = $liveform->get_field_value('page_id');
$item_id = $liveform->get_field_value('item_id');
$item_type = $liveform->get_field_value('item_type');
$action = $liveform->get_field_value('action');
$username_or_email_address = $liveform->get_field_value('username_or_email_address');

// get page properties
$query =
    "SELECT
        page_name,
        page_type,
        page_folder as folder_id,
        comments,
        comments_label,
        comments_watcher_email_page_id
    FROM page
    WHERE page_id = ?";
$result = db_q($query, array((string) $page_id)) or output_error('Query failed.');
$row = mysqli_fetch_assoc($result);

// A page the visitor may not open is answered as one that does not exist. One
// that opens to whoever signs in, or goes on as a guest, is asked for below.
if (!$row || (pg_page_for_visitor($page_id, '', true) === null)) {
    if ($row) {
        log_activity(pg_log_lang(array('string' => 'access denied to add or remove watcher for page ({var:1}) because user does not have access to view page', 'vars' => $row['page_name'])), $_SESSION['sessionusername'] ?? '');
    }

    pg_page_not_found();
}

$page_name = $row['page_name'];
$page_type = $row['page_type'];
$folder_id = $row['folder_id'];
$comments = $row['comments'];
$comments_label = $row['comments_label'];
$comments_watcher_email_page_id = $row['comments_watcher_email_page_id'];

// if comments are disabled for the page, log and output error
if ($comments == 0) {
    log_activity(pg_log_lang(array('string' => 'access denied to add or remove watcher for page ({var:1}) because comments are disabled', 'vars' => $page_name)), $_SESSION['sessionusername'] ?? '');
    output_error(lang('You do not have access to add or remove watchers because comments are disabled for the page. <a href="javascript:history.go(-1);">Go back</a>.'));
}

// if watching comments is disabled for the page, log and output error
if ($comments_watcher_email_page_id == 0) {
    log_activity(pg_log_lang(array('string' => 'access denied to add or remove watcher for page ({var:1}) because watching comments is disabled', 'vars' => $page_name)), $_SESSION['sessionusername'] ?? '');
    output_error(lang('You do not have access to add or remove watchers because watching comments is disabled for the page. <a href="javascript:history.go(-1);">Go back</a>.'));
}

// if the visitor is not logged in, log and output error
if (USER_LOGGED_IN == FALSE) {
    log_activity(pg_log_lang(array('string' => 'access denied to add or remove watcher for page ({var:1}) because visitor is not logged in', 'vars' => $page_name)), $_SESSION['sessionusername'] ?? '');
    output_error(lang('You do not have access to add or remove watchers because you are not logged in. <a href="javascript:history.go(-1);">Go back</a>.'));
}

// if user does not have access to view page then the user does not have access to add or remove him/herself as a watcher, so log and output error
if (pg_page_view_access($page_id, $folder_id) == false) {
    log_activity(pg_log_lang(array('string' => 'access denied to add or remove watcher for page ({var:1}) because user does not have access to view page', 'vars' => $page_name)), $_SESSION['sessionusername']);
    output_error(lang('You do not have access to add or remove watchers because you do not have access to view the page. <a href="javascript:history.go(-1);">Go back</a>.'));
}

$output_comment_label_lowercase = h(pg_comment_label_in_sentence(get_comment_label(array('label' => $comments_label))));

// The thread the post names (page, item type, item id) is checked as a posted
// comment's is: a legacy form item view page takes only a submitted form, a
// page with a form_item_view widget only the record it shows this visitor,
// any other page its own thread or a product, product group or calendar event
// it shows. The watchers.item_type enum stores another spelling of a type
// ("Submitted_Form") as that type, so only the accepted type and id are
// stored. A designed record page is a form item view page for the checks
// below, and the widget's access setting is its submitter security.
$watcher_thread = pg_comment_thread_verify($page_id, $page_type, $item_type, $item_id);
$watcher_record = $watcher_thread['record'];
if ($watcher_record !== null) {
    $page_type = 'form item view';
}

if ($watcher_thread['accept']) {
    $item_type = $watcher_thread['item_type'];
    $item_id = $watcher_thread['item_id'];

// A manager may add a watcher to a record of the widget's own form that the
// widget does not show them (its access setting or record filters hide it);
// the manager's right is checked below.
} else if (
    ($management == TRUE)
    && ($watcher_thread['refusal'] === 'record')
    && is_array($watcher_record['form'] ?? null)
    && is_scalar($item_id)
    && ((int) $item_id > 0)
    && ((int) $watcher_record['form']['id'] === (int) $item_id)
) {
    $item_type = 'submitted_form';
    $item_id = (int) $item_id;

// Removing a watcher row is not refused here: the remove paths delete only a
// row of this page, item type and item, which a thread hidden since then
// still has.
} else if ($action == 'add') {
    if ($watcher_thread['refusal'] === 'record') {
        log_activity(pg_log_lang(array('string' => 'access denied to add watcher to page ({var:1}) because the submitted form could not be found', 'vars' => $page_name)), $_SESSION['sessionusername'] ?? '');
        output_error(lang('Sorry, we could not add you as a watcher, because you do not have access to view that submitted form. <a href="javascript:history.go(-1);">Go back</a>.'));
    }

    // A record a legacy form item view page keeps from this visitor: the
    // answer of a record that is not there.
    if ($watcher_thread['refusal'] === 'missing') {
        log_activity(pg_log_lang(array('string' => 'access denied to add watcher to page ({var:1}) because the submitted form could not be found', 'vars' => $page_name)), $_SESSION['sessionusername'] ?? '');
        output_error(lang('Sorry, we could not add you as a watcher, because the submitted form could not be found. <a href="javascript:history.go(-1);">Go back</a>.'));
    }

    log_activity(pg_log_lang(array('string' => 'access denied to add watcher to page ({var:1}) because the item type was not valid for the page type', 'vars' => $page_name)), $_SESSION['sessionusername'] ?? '');
    output_error(lang('Sorry, we could not add you as a watcher, because the item type was not valid for the page type. <a href="javascript:history.go(-1);">Go back</a>.'));
}

// The pages whose watchers follow this thread: of a record that moved between
// pages of its form also those that no longer show it. A manager sees and
// changes the ones on pages they may open.
$watch_pages = array((int) $page_id);
$record_form = is_array($watcher_record['form'] ?? null) ? $watcher_record['form'] : null;

if (($record_form !== null) && ($item_type === 'submitted_form') && ((int) $record_form['id'] === (int) $item_id)) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_record_threads.php');
    $watch_pages = pg_comment_record_watch_pages($page_id, $record_form);

    if ($management == TRUE) {
        $watch_pages = pg_comment_record_watch_pages_open($page_id, $record_form, $watch_pages);
    }
}

$sql_watch_pages = implode(',', $watch_pages);

// If the user is attempting to manage watchers, then handle request in a certain way.
if ($management == TRUE) {
    // Assume that the visitor does not have access to manage watchers, until we find out otherwise.
    $watcher_management_access = FALSE;

    // If the visitor is logged in, then continue to check if user has access to manage watchers.
    if (USER_LOGGED_IN == TRUE) {
        // If the user has edit access to this page then user has access to manage watchers.
        if (pg_page_edit_access($page_id, $folder_id) == true) {
            $watcher_management_access = TRUE;

        // Otherwise, if this item is a submitted form, then check if user has access in a different way
        } else if ($item_type == 'submitted_form') {
            // get information for submitted form
            $query =
                "SELECT
                    form_editor_user_id,
                    user_id
                FROM forms
                WHERE id = ?";
            $result = db_q($query, array((string) $item_id)) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);

            $form_editor_user_id = $row['form_editor_user_id'];
            $form_submitter_user_id = $row['user_id'];

            // If this user is the form editor for this submitted form,
            // then the user has access to manage watchers.
            if (USER_ID == $form_editor_user_id) {
                $watcher_management_access = TRUE;

            // Otherwise this user is not the form editor, so determine if the submitter is allowed to manage watchers for this page.
            } else {
                $query = "SELECT comments_watchers_managed_by_submitter FROM page WHERE page_id = ?";
                $result = db_q($query, array((string) $page_id)) or output_error('Query failed.');
                $row = mysqli_fetch_assoc($result);
                $comments_watchers_managed_by_submitter = $row['comments_watchers_managed_by_submitter'];
                
                // If the form submitter is allowed to manage watchers for this page, then check if this user is the submitter.
                if ($comments_watchers_managed_by_submitter == 1) {
                    // If this user has the same user id as the user that submitted the form,
                    // then this user is allowed to manage watchers.
                    if (USER_ID == $form_submitter_user_id) {
                        $watcher_management_access = TRUE;

                    // Otherwise this user does not have the same id, so check if this user's e-mail address
                    // is the same as the connect-to-contact e-mail address field value for this submitted form.
                    } else {
                        $query =
                            "SELECT form_data.data
                            FROM form_data
                            LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
                            WHERE
                                (form_data.form_id = ?)
                                AND (form_fields.contact_field = 'email_address')";
                        $result = db_q($query, array((string) $item_id)) or output_error('Query failed.');
                        $row = mysqli_fetch_assoc($result);
                        $submitter_email_address = is_array($row) ? $row['data'] : '';

                        // If this user has the same e-mail address as the connect-to-contact e-mail address
                        // field value for this submitted form, then the user has access to manage watchers.
                        // A submission without that field gives no row: no address, no match.
                        if (pg_email_address_matches(pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS), $submitter_email_address)) {
                            $watcher_management_access = TRUE;
                        }
                    }
                }
            }
        }
    }

    // If this user does not have access to manage watchers, then output error.
    if ($watcher_management_access == FALSE) {
        log_activity(pg_log_lang(array('string' => 'access denied to manage watchers for page ({var:1})', 'vars' => $page_name)), $_SESSION['sessionusername']);
        output_error(lang('You do not have access to manage watchers. <a href="javascript:history.go(-1);">Go back</a>.'));
    }

    // If the manager requested to add a watcher, then do that
    if ($action == 'add') {
        // An empty box names nobody: the lookup below would match an account
        // without a stored address.
        if (trim((string) $username_or_email_address) === '') {
            $liveform->mark_error('username_or_email_address', lang('Sorry, the username or e-mail address that you entered is not valid.'));
            header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to) . '#software_watcher');
            exit();
        }

        // Try to find a user for the username or e-mail address that the manager entered.
        $query = 
            "SELECT user_id, user_email
            FROM user
            WHERE
                (" . pg_email_address_sql('user_username', $username_or_email_address) . ")
                OR (" . pg_email_address_sql('user_email', $username_or_email_address) . ")";
        $result = db_q($query) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);

        // On a site that does not say whether an address has an account, a
        // typed address stays the address that was typed, and a username is
        // not compared with the addresses on the list.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_opening.php');
        $address_quiet = pg_account_opening_quiet();

        if ($address_quiet && validate_email_address($username_or_email_address)) {
            $row = null;
        }

        // If a user was found, then determine if we should add watcher in a certain way.
        if ($row) {
            $watcher_user_id = $row['user_id'];

            // Check if the user is already a watcher, by user id or by a row
            // carrying the user's address.
            $query = 
                "SELECT COUNT(*)
                FROM watchers
                WHERE
                    (
                        (user_id = ?)
                        " . ($address_quiet ? '' : "OR ((" . pg_email_address_sql('email_address', $row['user_email']) . ") AND (email_address != ''))") . "
                    )
                    AND (page_id IN (" . $sql_watch_pages . "))
                    AND (item_id = ?)
                    AND (item_type = ?)";
            $result = db_q($query, array(
                (string) $watcher_user_id,
                (string) $item_id,
                (string) $item_type)) or output_error('Query failed.');
            $row = mysqli_fetch_row($result);
            
            // If the user is already a watcher, then output error.
            if ($row[0] > 0) {
                $liveform->mark_error('username_or_email_address', lang('Sorry, that watcher has already been added.'));
                header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to) . '#software_watcher');
                exit();
            }

            // Add record in database for watcher.
            $query = 
                "INSERT INTO watchers (
                    user_id,
                    page_id,
                    item_id,
                    item_type)
                 VALUES (
                    ?,
                    ?,
                    ?,
                    ?)";
            $result = db_q($query, array(
                (string) $watcher_user_id,
                (string) $page_id,
                (string) $item_id,
                (string) $item_type)) or output_error('Query failed.');

        // Otherwise a user was not found, so check if value is a valid e-mail address.
        } else {
            // If the value that was entered is not a valid e-mail address then output error.
            if (validate_email_address($username_or_email_address) == FALSE) {
                $liveform->mark_error('username_or_email_address', lang('Sorry, the username or e-mail address that you entered is not valid.'));
                header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to) . '#software_watcher');
                exit();
            }

            // Check if there is already a watcher with the entered e-mail address.
            $query = 
                "SELECT COUNT(*)
                FROM watchers
                WHERE
                    (page_id IN (" . $sql_watch_pages . "))
                    AND (item_id = ?)
                    AND (item_type = ?)
                    AND (" . pg_email_address_sql('email_address', $username_or_email_address) . ")";
            $result = db_q($query, array(
                (string) $item_id,
                (string) $item_type)) or output_error('Query failed.');
            $row = mysqli_fetch_row($result);
            
            // If there is already a watcher for the entered e-mail address, then output error.
            if ($row[0] > 0) {
                $liveform->mark_error('username_or_email_address', lang('Sorry, that watcher has already been added.'));
                header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to) . '#software_watcher');
                exit();
            }

            // Add record in database for watcher.
            $query = 
                "INSERT INTO watchers (
                    email_address,
                    page_id,
                    item_id,
                    item_type)
                 VALUES (
                    ?,
                    ?,
                    ?,
                    ?)";
            $result = db_q($query, array(
                (string) $username_or_email_address,
                (string) $page_id,
                (string) $item_id,
                (string) $item_type)) or output_error('Query failed.');
        }
        
        // Remove form so that we get fresh values when we take the visitor back to the previous page.
        $liveform->remove_form();
        
        // Create liveform in order to add notice.
        $liveform = new liveform('add_or_remove_watcher', $_POST['page_id']);
        
        // Add notice to let the manager know that the watcher has been added.
        $liveform->add_notice(lang(array('string' => 'The watcher has been added and will be notified via e-mail when a {var:1} is added in the future.', 'vars' => $output_comment_label_lowercase)));

        // send user back to previous page
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to) . '#software_watcher');
        exit();

    // Otherwise the manager requested to remove a watcher, so do that.
    } else {
        // Check to make sure that the watcher exists.
        $query = 
            "SELECT COUNT(*)
            FROM watchers
            WHERE
                (id = ?)
                AND (page_id IN (" . $sql_watch_pages . "))
                AND (item_id = ?)
                AND (item_type = ?)";
        $result = db_q($query, array(
            (string) $id,
            (string) $item_id,
            (string) $item_type)) or output_error('Query failed.');
        $row = mysqli_fetch_row($result);
        
        // If the watcher does not exist, then output error.
        if ($row[0] == 0) {
            $liveform->mark_error('', lang('Sorry, that watcher does not exist.'));
            header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to) . '#software_watcher');
            exit();
        }
        
        // Delete record for watcher in database, with those the same person has
        // on the other pages of the thread.
        $removed = db_item("SELECT user_id, email_address FROM watchers WHERE id = '" . (int) $id . "'");
        $query = "DELETE FROM watchers WHERE id = ?";
        $result = db_q($query, array((string) $id)) or output_error('Query failed.');

        if ((count($watch_pages) > 1) && $removed) {
            $same = ((int) $removed['user_id'] > 0)
                ? "(user_id = '" . (int) $removed['user_id'] . "')"
                : "((user_id = 0) AND (email_address != '') AND " . pg_email_address_sql('email_address', $removed['email_address']) . ")";
            db_q("DELETE FROM watchers WHERE " . $same . " AND (page_id IN (" . $sql_watch_pages . ")) AND (item_id = ?) AND (item_type = ?)",
                array((string) $item_id, (string) $item_type)) or output_error('Query failed.');
        }
        
        // Remove form so that we get fresh values when we take the visitor back to the previous page.
        $liveform->remove_form();
        
        // Create liveform in order to add notice.
        $liveform = new liveform('add_or_remove_watcher', $_POST['page_id']);
        
        // Add notice to let the manager know that the watcher has been removed.
        $liveform->add_notice(lang('The watcher has been removed.'));

        // send user back to previous page
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to) . '#software_watcher');
        exit();
    }

// Otherwise the user is just attempting to add/remove him/herself, so handle request in a different way.
} else {
    // if the user selected to add him/herself as a watcher, then do that
    if ($action == 'add') {
        // If the item type is submitted form then check if visitor has view access to it.
        if ($item_type == 'submitted_form') {
            // Get various info for the submitted form.
            $submitted_form = db_item(
                "SELECT
                    forms.id,
                    forms.reference_code,
                    forms.form_editor_user_id,
                    forms.user_id AS submitter_user_id,
                    forms.page_id AS custom_form_page_id,
                    page.page_folder AS custom_form_folder_id
                FROM forms
                LEFT JOIN page ON forms.page_id = page.page_id
                WHERE forms.id = '" . escape($item_id) . "'");

            // If the submitted form was not found, then log and output error.
            if (!$submitted_form['id']) {
                log_activity(pg_log_lang(array('string' => 'access denied to add watcher to page ({var:1}) because the submitted form could not be found', 'vars' => $page_name)), $_SESSION['sessionusername']);
                output_error(lang('Sorry, we could not add you as a watcher, because the submitted form could not be found. <a href="javascript:history.go(-1);">Go back</a>.'));
            }

            // Get submitter security for form item view. A designed page
            // answers through its widget, by the same rule.
            if ($watcher_record !== null) {
                $form_item_view = array('submitter_security' => ($watcher_record['visible'] ? 0 : 1));
            } else {
                $form_item_view = db_item(
                    "SELECT submitter_security
                    FROM form_item_view_pages
                    WHERE
                        (page_id = '" . escape($page_id) . "')
                        AND (collection = 'a')");
            }

            // If submitter security is enabled for the form item view,
            // then check if the viewer is authorized to view the submitted form.
            if ($form_item_view['submitter_security'] == 1) {
                // Assume that this visitor does not have access to view the submitted form
                // until we find out otherwise.
                $view_access = false;

                // If this visitor submitted this form during this browser session, then grant access.
                if (
                    (is_array($_SESSION['software']['submitted_form_reference_codes']) == true)
                    && (in_array($submitted_form['reference_code'], $_SESSION['software']['submitted_form_reference_codes']) == true)
                ) {
                    $view_access = true;

                // Otherwise, if this visitor is logged in, then continue to check if visitor has view access.
                } else if (USER_LOGGED_IN == TRUE) {
                    // If this user has edit access to the custom form,
                    // or is the form editor for this submitted form,
                    // or is the submitter by direct user id connection,
                    // then the user has view access.
                    if (
                        (pg_page_edit_access($submitted_form['custom_form_page_id'], $submitted_form['custom_form_folder_id']) == true)
                        || (USER_ID == $submitted_form['form_editor_user_id'])
                        || (USER_ID == $submitted_form['submitter_user_id'])
                    ) {
                        $view_access = true;

                    // Otherwise this user does not have access through those ways
                    // so check if user has access in other ways.
                    } else {
                        $submitter_email_address = db_value(
                            "SELECT form_data.data
                            FROM form_data
                            LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
                            WHERE
                                (form_data.form_id = '" . $submitted_form['id'] . "')
                                AND (form_fields.contact_field = 'email_address')");

                        // If this user has the same e-mail address as the connect-to-contact e-mail address
                        // field value for this submitted form, then the user has view access.
                        if (pg_email_address_matches(pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS), $submitter_email_address)) {
                            $view_access = true;

                        // Otherwise this user is not the submitter, but if they are a watcher,
                        // then grant access.
                        } else if (
                            db_value(
                                "SELECT COUNT(*)
                                FROM watchers
                                WHERE
                                    (
                                        (user_id = '" . USER_ID . "')
                                        OR ((" . pg_email_address_sql('email_address', pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS)) . ") AND (email_address != ''))
                                    )
                                    AND (page_id = '" . escape($page_id) . "')
                                    AND (item_id = '" . $submitted_form['id'] . "')
                                    AND (item_type = 'submitted_form')")
                            > 0
                        ) {
                            $view_access = true;
                        }
                    }
                }

                // If this visitor does not have view access to the submitted form.
                // then log and output error.
                if ($view_access == false) {
                    log_activity(pg_log_lang(array('string' => 'access denied to add watcher to page ({var:1}) because the visitor did not have view access to submitted form ({var:2})', 'vars' => array($page_name, $submitted_form['reference_code']))), $_SESSION['sessionusername']);
                    output_error(lang('Sorry, we could not add you as a watcher, because you do not have access to view that submitted form. <a href="javascript:history.go(-1);">Go back</a>.'));
                }
            }
        }

        // check if the user is already a watcher
        $query = 
            "SELECT id
            FROM watchers
            WHERE
                (
                    (user_id = ?)
                    || ((" . pg_email_address_sql('email_address', pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS)) . ") && (email_address != ''))
                )
                AND (page_id IN (" . $sql_watch_pages . "))
                AND (item_id = ?)
                AND (item_type = ?)";
        $result = db_q($query, array(
            (string) USER_ID,
            (string) $item_id,
            (string) $item_type)) or output_error('Query failed.');
        
        // if the user is already a watcher, then output error
        if (mysqli_num_rows($result) > 0) {
            output_error(lang('You may not add yourself as a watcher because you are already a watcher. <a href="javascript:history.go(-1);">Go back</a>.'));
        }
        
        // add record in database for watcher
        $query = 
            "INSERT INTO watchers (
                user_id,
                page_id,
                item_id,
                item_type)
             VALUES (
                ?,
                ?,
                ?,
                ?)";
        $result = db_q($query, array(
            (string) USER_ID,
            (string) $page_id,
            (string) $item_id,
            (string) $item_type)) or output_error('Query failed.');
        
        // remove form so that we get fresh values when we take the visitor back to the previous page
        $liveform->remove_form();
        
        // create liveform in order to add notice
        $liveform = new liveform('add_or_remove_watcher', $_POST['page_id']);
        
        // add notice to let the user know that they have been added
        $liveform->add_notice(lang(array('string' => 'You will now be notified when a {var:1} is added.', 'vars' => $output_comment_label_lowercase)));
        
    // else the user selected to remove him/herself from being a watcher, so do that
    } else {
        // check to make sure that the user is already a watcher
        $query = 
            "SELECT id
            FROM watchers
            WHERE
                (
                    (user_id = ?)
                    || ((" . pg_email_address_sql('email_address', pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS)) . ") && (email_address != ''))
                )
                AND (page_id IN (" . $sql_watch_pages . "))
                AND (item_id = ?)
                AND (item_type = ?)";
        $result = db_q($query, array(
            (string) USER_ID,
            (string) $item_id,
            (string) $item_type)) or output_error('Query failed.');
        
        // if the user is not already a watcher, then output error
        if (mysqli_num_rows($result) == 0) {
            output_error(lang('You may not remove yourself as a watcher because you are not currently a watcher. <a href="javascript:history.go(-1);">Go back</a>.'));
        }
        
        // delete record for watcher in database
        // The extra checks to make sure that the user id and email address are not blank
        // should not be necessary, howevever we are just doing them in case a bug ever happens
        // and many watchers are deleted incorrectly.
        $query = 
            "DELETE FROM watchers
            WHERE
                (
                    ((user_id = ?) && (user_id != ''))
                    || ((" . pg_email_address_sql('email_address', pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS)) . ") && (email_address != ''))
                )
                AND (page_id IN (" . $sql_watch_pages . "))
                AND (item_id = ?)
                AND (item_type = ?)";
        $result = db_q($query, array(
            (string) USER_ID,
            (string) $item_id,
            (string) $item_type)) or output_error('Query failed.');
        
        // remove form so that we get fresh values when we take the visitor back to the previous page
        $liveform->remove_form();
        
        // create liveform in order to add notice
        $liveform = new liveform('add_or_remove_watcher', $_POST['page_id']);
        
        // add notice to let the user know that they have been removed
        $liveform->add_notice(lang(array('string' => 'You will no longer be notified when a {var:1} is added.', 'vars' => $output_comment_label_lowercase)));
    }

    // send user back to previous page
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to) . '#software_watcher');
    exit();
}
?>