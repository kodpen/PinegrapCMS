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
include_once('includes/user_permissions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/user_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_records.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_ways_in.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/time_rates_cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');
$liveform_view_users = new liveform('view_users');
$liveform = new liveform('edit_user');
$liveform_credit = new liveform('edit_user_store_credit');
$user = validate_user();
validate_area_access($user, 'manager');

// The username and e-mail are one value each; one posted as an array
// (username[]=x) counts as not given ("Username is required") instead of an
// error page from trim().
pg_request_single_values(array('username', 'email'));

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile): a "not found" screen instead
// of a half-empty form and PHP notices from the unchecked row below.
//
// The record and role checks run on the id the handlers further down read:
// $_POST for a submit, $_GET for the form. $_REQUEST can also be fed by a
// cookie of the same name, which would let the role check pass on one user
// while the submit deletes or changes another (an administrator).
$requested_user_id = $_POST ? ($_POST['id'] ?? '') : ($_GET['id'] ?? '');
$id = is_scalar($requested_user_id) ? (int) $requested_user_id : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM user WHERE user_id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// if editor is less than an administrator role, check to make sure that editor has access to edit user
if ($user['role'] > 0) {
    // get role of user that is being edited
    $query =
        "SELECT user_role
        FROM user
        WHERE user_id = ?";
    $result = db_q($query, array((string) $id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    $role = $row['user_role'];
    
    // if the editor's role is less than or equal to the user that the editor is trying to edit, then output error
    if ($user['role'] >= $role) {
        log_activity(lang('access denied because user does not have access to edit user'), $_SESSION['sessionusername']);
        output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' .  lang('Go back') . '</a>.');
    }
}

// Manual sign-in unlock.
//
// Handled ahead of the edit form's own POST branch because it is not part of
// saving the user: it clears this account's throttle counters and comes
// straight back to the screen, so it must not fall through into the save.
if (isset($_POST['unlock_sign_in'])) {

    validate_token_field();

    $unlock_user = db_item(
        "SELECT user_username, user_email
        FROM user
        WHERE user_id = '" . escape($_POST['id'] ?? '') . "'");

    if ($unlock_user) {

        pg_login_unlock($unlock_user['user_username'], $unlock_user['user_email']);

        log_activity(
            lang(array(
                'string' => 'sign-in lock lifted for {var:1}',
                'vars'   => $unlock_user['user_username'])),
            $_SESSION['sessionusername']);
    }

    $unlock_send_to = '';

    if ((isset($_POST['send_to'])) && ($_POST['send_to'] != '')) {
        $unlock_send_to = '&send_to=' . urlencode($_POST['send_to']);
    }

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY
        . '/edit_user.php?id=' . urlencode($_POST['id'] ?? '') . $unlock_send_to);

    exit();
}

// Disconnect Google from this account.
//
// The link is the Google subject - a permanent id - not the email address.
// That is deliberate: either side's email can change (the member renames their
// Gmail, the operator edits the account's email) and a link that broke on that
// would lock people out of their own accounts. So changing the email here does
// NOT unlink Google, and this button is how the link is actually removed -
// when an account changes hands, or the wrong Google account was connected.
//
// Handled ahead of the edit form's own POST branch, like unlock_sign_in above:
// it is not part of saving the user and must not fall through into the save.
if (isset($_POST['pg_unlink_google']) || isset($_POST['pg_unlink_identity'])) {

    validate_token_field();

    // A provider of signin.php; pg_unlink_google is the older form of
    // pg_unlink_identity=google.
    $unlink_provider = (isset($_POST['pg_unlink_identity']) && is_string($_POST['pg_unlink_identity'])) ? $_POST['pg_unlink_identity'] : 'google';
    $unlink_label = pg_signin_provider_label($unlink_provider);

    $unlink_user_id = (int) ($_POST['id'] ?? 0);
    $unlink_user = db_item(
        "SELECT user_username, user_role, user_password_algo
        FROM user
        WHERE user_id = '" . $unlink_user_id . "'");

    if ($unlink_user) {

        // Same rule as "login as user": a non-administrator may only act on an
        // account with a lower-privileged role, and always on their own.
        if (($unlink_user_id !== (int) USER_ID) && (USER_ROLE > 0) && (USER_ROLE >= (int) $unlink_user['user_role'])) {
            log_activity(lang(array(
                'string' => 'access denied to disconnect {var:1} for a higher-role user ({var:2})',
                'vars'   => array($unlink_label, $unlink_user['user_username']))), USER_USERNAME);
            output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        // An account left with no other way in would be locked out entirely.
        if (!pg_signin_can_remove($unlink_user_id, $unlink_provider)) {
            output_error(lang(array(
                    'string' => 'This account signs in with {var:1} only. Give it a password first, or disconnecting {var:1} would lock it out.',
                    'vars'   => $unlink_label))
                . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        pg_signin_identity_remove($unlink_user_id, $unlink_provider);

        log_activity(lang(array(
            'string' => '{var:1} connection removed from user ({var:2})',
            'vars'   => array($unlink_label, $unlink_user['user_username']))), $_SESSION['sessionusername'] ?? '');
    }

    $unlink_send_to = '';

    if ((isset($_POST['send_to'])) && ($_POST['send_to'] != '')) {
        $unlink_send_to = '&send_to=' . urlencode($_POST['send_to']);
    }

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY
        . '/edit_user.php?id=' . urlencode($_POST['id'] ?? '') . $unlink_send_to);

    exit();
}

// Turn off two-step verification, another person's or one's own: the way
// back in for a person who lost both the authenticator app and the recovery
// codes. Removes the second factor and its codes and signs the account out
// everywhere else; the person signs in with the password alone afterwards
// (and is asked to set it up again if their role requires it). No password
// or code is asked for here: this is already a signed-in panel session, and
// for an administrator who lost the device this screen is the only way out.
// The account page, open to every member, keeps asking for both. Turning it
// on is not offered here: the key has to be confirmed on the person's own
// device. Handled ahead of the save, like the two above.
// Store credit: issue a card or void one from the Store Credit card
// (pg_credit_staff_post()). Commerce rights as on the gift card screens; the
// role check above already covers this user.
if (isset($_POST['pg_credit_action'])) {

    validate_token_field();

    if (!pg_credit_staff_allowed($user)) {
        output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    $credit_result = pg_credit_staff_post($id, $_POST, (int) $user['id']);

    // The card has a form of its own: the answer is printed on the card, where
    // the screen opens again (#store_credit), and a refusal keeps what was
    // typed there.
    $liveform_credit->remove_form();

    if ($credit_result['ok']) {
        $liveform_credit->add_notice(h($credit_result['message']));
    } else {
        $liveform_credit->add_fields_to_session();
        $liveform_credit->mark_error(($credit_result['field'] !== '') ? $credit_result['field'] : '_error', h($credit_result['message']));
    }

    // For this account only: another account's card draws without it.
    $liveform_credit->assign_field_value('id', (string) $id);

    $credit_send_to = ((isset($_POST['send_to'])) && is_string($_POST['send_to']) && ($_POST['send_to'] != '')) ? '&send_to=' . urlencode($_POST['send_to']) : '';

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY
        . '/edit_user.php?id=' . $id . $credit_send_to . '#store_credit');

    exit();
}

// The person's own hourly rate, a form of its own (time_rates_cards.php).
if (($_POST['step'] ?? '') === 'time_rates') {

    validate_token_field();

    if (!ws_time_rates_card_may($user, (int) $id)) {
        output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    ws_time_rates_card_post('user_id', $id, $_POST, (int) $user['id']);

    $rate_send_to = (is_string($_POST['send_to'] ?? null) && ($_POST['send_to'] !== '')) ? '&send_to=' . urlencode($_POST['send_to']) : '';

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_user.php?id=' . $id . $rate_send_to . '#time_rates');

    exit();
}

if (isset($_POST['pg_mfa_reset'])) {

    validate_token_field();

    $mfa_reset_user_id = (int) ($_POST['id'] ?? 0);
    $mfa_reset_self = ($mfa_reset_user_id === (int) USER_ID);
    $mfa_reset_user = db_item(
        "SELECT user_username, user_role
        FROM user
        WHERE user_id = '" . $mfa_reset_user_id . "'");

    if ($mfa_reset_user) {

        // An operator signed in as this person cannot change the person's
        // second factor, here or on the account page.
        if ($mfa_reset_self && !empty($_SESSION['software']['logged_in_as_different_user'])) {
            output_error(lang('Two-step verification cannot be changed while signed in as another user.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        // Same rule as disconnecting Google: one's own account always, another
        // one only below one's own role (administrators: any).
        if (!$mfa_reset_self && (USER_ROLE > 0) && (USER_ROLE >= (int) $mfa_reset_user['user_role'])) {
            log_activity(lang(array(
                'string' => 'access denied to turn off two-step verification for a higher-role user ({var:1})',
                'vars'   => array($mfa_reset_user['user_username']))), USER_USERNAME);
            output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        pg_mfa_reset($mfa_reset_user_id);

        if ($mfa_reset_self) {
            unset($_SESSION['software']['mfa_codes_show']);
            log_activity(lang('user turned off two-step verification'), USER_USERNAME);
        } else {
            log_activity(lang(array(
                'string' => 'two-step verification turned off for user ({var:1})',
                'vars'   => array($mfa_reset_user['user_username']))), $_SESSION['sessionusername'] ?? '');
        }
    }

    $mfa_reset_send_to = '';

    if ((isset($_POST['send_to'])) && ($_POST['send_to'] != '')) {
        $mfa_reset_send_to = '&send_to=' . urlencode($_POST['send_to']);
    }

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY
        . '/edit_user.php?id=' . urlencode($_POST['id'] ?? '') . $mfa_reset_send_to);

    exit();
}

// The button of the notice a save shows when it gave another person's account
// a new e-mail address (pg_user_ways_in_notice()). Acts at once, like the
// buttons above, and checks their rights again.
if (isset($_POST['pg_remove_ways_in'])) {

    validate_token_field();

    $ways_in_result = pg_user_ways_in_press($id, $user, $_SESSION['sessionusername'] ?? '');

    if ($ways_in_result['refusal'] !== '') {
        output_error((($ways_in_result['message'] !== '') ? h($ways_in_result['message']) : lang('Access denied.'))
            . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    $liveform->add_notice(h($ways_in_result['message']));

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_user.php?id=' . $id);

    exit();
}

if (!$_POST) {
    // Read before the rights below are, so a change between the two is
    // refused at the save rather than missed.
    $rights_digest = pg_user_form_stored_rights_digest($id);

    $set_page_type_values = array();
    
    $query =
        "SELECT
            user_id,
            user_username,
            user_email,
            user_role,
            user_home,
            user_password_hint,
            user_badge,
            user_badge_label,
            user_reward_points,
            user_manage_contacts,
            user_manage_visitors,
            user_create_pages,
            user_delete_pages,
            user_manage_forms,
            user_manage_calendars,
            user_manage_emails,
            user_manage_ecommerce,
            user_view_card_data,
            manage_ecommerce_reports,
            manage_erp,
            manage_erp_cash,
            manage_erp_settings,
            user_set_offline_payment,
            user_publish_calendar_events,
            user_set_page_type_email_a_friend,
            user_set_page_type_folder_view,
            user_set_page_type_photo_gallery,
            user_set_page_type_custom_form,
            user_set_page_type_custom_form_confirmation,
            user_set_page_type_form_list_view,
            user_set_page_type_form_item_view,
            user_set_page_type_form_view_directory,
            user_set_page_type_calendar_view,
            user_set_page_type_calendar_event_view,
            user_set_page_type_catalog,
            user_set_page_type_catalog_detail,
            user_set_page_type_express_order,
            user_set_page_type_order_form,
            user_set_page_type_shopping_cart,
            user_set_page_type_shipping_address_and_arrival,
            user_set_page_type_shipping_method,
            user_set_page_type_billing_information,
            user_set_page_type_order_preview,
            user_set_page_type_order_receipt,
            contacts.first_name,
            contacts.last_name,
            contacts.business_country" . (pg_user_has_disabled_at() ? ", user.user_disabled_at" : "") . "
        FROM user
        LEFT JOIN contacts ON user.user_contact = contacts.id
        WHERE user_id = ?";
    $result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    
    $id = $row['user_id'];
    $username = $row['user_username'];
    $email = $row['user_email'];
    $user_identities = pg_signin_identities((int) $id);
    $role = $row['user_role'];
    $home = $row['user_home'];
    $password_hint = $row['user_password_hint'];
    $badge = $row['user_badge'];
    $badge_label = $row['user_badge_label'];
    $reward_points = $row['user_reward_points'];
    $manage_contacts = $row['user_manage_contacts'];
    $manage_visitors = $row['user_manage_visitors'];
    $create_pages = $row['user_create_pages'];
    $delete_pages = $row['user_delete_pages'];
    $manage_forms = $row['user_manage_forms'];
    $manage_calendars = $row['user_manage_calendars'];
    $manage_emails = $row['user_manage_emails'];
    $manage_ecommerce = $row['user_manage_ecommerce'];
    $view_card_data = $row['user_view_card_data'];
    $manage_ecommerce_reports = $row['manage_ecommerce_reports'];
    $manage_erp = $row['manage_erp'] ?? 0;
    $manage_erp_cash = $row['manage_erp_cash'] ?? 0;
    $manage_erp_settings = $row['manage_erp_settings'] ?? 0;
    $manage_erp_readonly = pg_user_has_erp_readonly_column()
        ? (int) db_value("SELECT manage_erp_readonly FROM user WHERE user_id = '" . (int) $_GET['id'] . "' LIMIT 1")
        : 0;
    $manage_packing = pg_user_has_packing_column()
        ? (int) db_value("SELECT manage_packing FROM user WHERE user_id = '" . (int) $_GET['id'] . "' LIMIT 1")
        : 0;
    $ws_rights = pg_user_permission_ws_values((int) $_GET['id']);
    $set_offline_payment = $row['user_set_offline_payment'];
    $publish_calendar_events = $row['user_publish_calendar_events'];
    $set_page_type_values['set_page_type_email_a_friend'] = $row['user_set_page_type_email_a_friend'];
    $set_page_type_values['set_page_type_folder_view'] = $row['user_set_page_type_folder_view'];
    $set_page_type_values['set_page_type_photo_gallery'] = $row['user_set_page_type_photo_gallery'];
    $set_page_type_values['set_page_type_custom_form'] = $row['user_set_page_type_custom_form'];
    $set_page_type_values['set_page_type_custom_form_confirmation'] = $row['user_set_page_type_custom_form_confirmation'];
    $set_page_type_values['set_page_type_form_list_view'] = $row['user_set_page_type_form_list_view'];
    $set_page_type_values['set_page_type_form_item_view'] = $row['user_set_page_type_form_item_view'];
    $set_page_type_values['set_page_type_form_view_directory'] = $row['user_set_page_type_form_view_directory'];
    $set_page_type_values['set_page_type_calendar_view'] = $row['user_set_page_type_calendar_view'];
    $set_page_type_values['set_page_type_calendar_event_view'] = $row['user_set_page_type_calendar_event_view'];
    $set_page_type_values['set_page_type_catalog'] = $row['user_set_page_type_catalog'];
    $set_page_type_values['set_page_type_catalog_detail'] = $row['user_set_page_type_catalog_detail'];
    $set_page_type_values['set_page_type_express_order'] = $row['user_set_page_type_express_order'];
    $set_page_type_values['set_page_type_order_form'] = $row['user_set_page_type_order_form'];
    $set_page_type_values['set_page_type_shopping_cart'] = $row['user_set_page_type_shopping_cart'];
    $set_page_type_values['set_page_type_shipping_address_and_arrival'] = $row['user_set_page_type_shipping_address_and_arrival'];
    $set_page_type_values['set_page_type_shipping_method'] = $row['user_set_page_type_shipping_method'];
    $set_page_type_values['set_page_type_billing_information'] = $row['user_set_page_type_billing_information'];
    $set_page_type_values['set_page_type_order_preview'] = $row['user_set_page_type_order_preview'];
    $set_page_type_values['set_page_type_order_receipt'] = $row['user_set_page_type_order_receipt'];
    // Contact columns come from a LEFT JOIN and are NULL for a user without a contact.
    $first_name = trim((string) $row['first_name']);
    $last_name = trim((string) $row['last_name']);
    $contact_country = (string) $row['business_country'];
    $person_records = pg_person_records('user_account', $id, array('direct_names' => true) + pg_person_viewer($user));

    $output_login_as_user_button = '';

    // If this user is not the editor, then output button to allow editor to login as user.
    // There is not an important reason why we don't allow a user to login as him/herself,
    // however we just decided to prevent this because there is really no reason to allow it and
    // it might cause confusing log messages eventually (e.g. "example_username -> example_username").
    // It might also cause confusion for the user about what happens if they do that.
    // Not offered for a disabled account, which login_as_user.php refuses.
    if (($id != USER_ID) && !pg_user_is_disabled($row)) {
        $output_login_as_user_button = '<a class="pg-button pg-button-quiet pg-button-sm" href="login_as_user.php?id=' . h($_GET['id']) . get_token_query_string_field() . '"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>' . lang('Login as User') . '</a>';
    }

    // Resetting a password revokes every remembered session of that account
    // (reset_password.php -> pg_auth_token_revoke_user), so an editor who does
    // it to his/her own account is signed out on the next request - before the
    // screen carrying the new password gets to render it. The password then
    // only exists in the e-mail, and where mail is not configured it exists
    // nowhere at all, which is how an administrator locks the site's last
    // administrator out of it. The gate that counts is in reset_password.php;
    // here the button simply is not offered, and the change password screen -
    // which keeps the browser signed in - is offered in its place.
    // A disabled account is not offered it either: set_password.php refuses
    // the link of a disabled account, so the mail would carry a dead link
    // (reset_password.php refuses it too).
    $output_reset_password_button = '';
    $output_reset_password_form   = '';
    $reset_offer = pg_user_form_reset_offer($id, USER_ID, pg_user_is_disabled($row));

    if ($reset_offer === 'disabled') {
        $output_reset_password_button = '<span class="fg-secondary small">' . h(lang('Enable the account first to send a set password link.')) . '</span>';

    } elseif ($reset_offer === 'offer') {
        $output_reset_password_button = pg_user_form_reset_password_button();

        $output_reset_password_form =
            '<form name="reset_password_form" action="reset_password.php" method="post">'
            . get_token_field()
            . '<input type="hidden" name="send_to" value="' . (isset($_REQUEST['send_to']) ? h($_REQUEST['send_to']) : '') . '" />'
            . '<input type="hidden" name="user_id" value="' . h($_GET['id']) . '">'
            . '</form>';

    } else {
        $output_reset_password_button = '<span class="fg-secondary small">' . h(lang('You cannot reset your own password here.')) . '</span>';

        // Linked only where the site actually has a change password page: a
        // button pointing at a page that is not there is worse than no button.
        $own_password_url = get_page_type_url('change password');

        if ($own_password_url) {
            $output_reset_password_button .= '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h($own_password_url) . '"><i class="bi bi-key" aria-hidden="true"></i>' . lang('Change Password') . '</a>';
        }
    }

    // The last administrator may not be demoted or deleted: the site would be
    // left with nobody who can reach the admin-only screens.
    $allow_delete       = true;
    $allow_role_change  = true;
    $role_cards_disabled = true;

    if ($user['role'] <= 1) {

        $role_cards_disabled = false;

        if (($user['role'] == 0) && ($role == 0)) {

            $another_administrator = db_value("SELECT user_id FROM user
                WHERE (user_role = '0') AND (user_id != '" . escape($id) . "')" . pg_user_enabled_sql() . " LIMIT 1");

            if ($another_administrator == '') {
                $allow_role_change   = false;
                $allow_delete        = false;
                $role_cards_disabled = true;
            }
        }
    }

    // The "Account enabled" switch, once the column exists. A disabled
    // account matches no credential (pg_user_is_disabled()). One's own
    // account and the last enabled administrator cannot be switched off: the
    // switch is drawn locked, posts nothing, and the save checks again.
    $output_account_enabled_field = '';

    if (pg_user_has_disabled_at()) {
        $account_enabled = !pg_user_is_disabled($row);
        $may_disable = pg_user_form_may_disable($id, USER_ID);

        $output_account_enabled_field =
            '<div class="card mb-5">
            <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                <span>' . lang('Status') . '</span>
            </div>
            <div class="card-body">
                ' . ($may_disable ? '<input type="hidden" name="account_enabled_drawn" value="1" />' : '') . '
                <div class="form-field">
                    <div class="switch"><input type="checkbox"' . ($account_enabled ? ' checked="checked"' : '') . ($may_disable ? '' : ' disabled="disabled"') . ' id="account_enabled" name="account_enabled" value="1"/></div>
                    <label for="account_enabled">' . lang('Account enabled') . '</label>
                </div>
                <div class="form-text">' . ($may_disable
                    ? lang('A disabled account cannot sign in by any means; its content stays.')
                    : lang('You cannot disable your own account or the last enabled administrator.')) . '</div>
            </div>
            </div>';
    }

    // One's own account is never deleted from the panel, whatever other
    // administrators exist (the /users API refuses it the same way).
    $delete_note = '';

    if (pg_user_is_own_account($id, USER_ID)) {
        $allow_delete = false;
        $delete_note  = pg_user_own_account_delete_message();
    }

    // The question names what stops or stays closed with the account, where
    // its stored address is still a recipient of the site's e-mails, what the
    // person still has with the shop, and their records the site shows.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_left_behind.php');
    $left_behind = pg_user_left_behind($id);
    $still_has = pg_user_still_has($id, $allow_delete ? $user : null);
    $output_delete_button = pg_user_form_delete_button($allow_delete, $delete_note);
    // Where each count leads, and the tasks among them this editor cannot see.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_held.php');
    $held = pg_user_held_ways($id, $left_behind, $user);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_hand_over.php');
    $hand_over_sentence = pg_user_hand_over_sentence($held['hand_over']);
    $hand_over_words = array('hand_over' => lang('Hand over the work'));
    $held['ways']['hand_over'] = $held['hand_over'];
    $output_hand_over_button = ($held['hand_over'] !== '')
        ? '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h($held['hand_over']) . '"><i class="bi bi-person-check" aria-hidden="true"></i>' . h($hand_over_words['hand_over']) . '</a>'
        : '';

    if ($allow_delete) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_recipients.php');
        $left_text = trim(pg_user_left_behind_text($left_behind, $held['hidden']) . ' ' . implode(' ', pg_mail_recipients_left_lines(pg_mail_recipients_left(array($row['user_email'] ?? '')))) . ' ' . $hand_over_sentence);
        $output_delete_button = pg_user_delete_question_button($output_delete_button, $left_text, $still_has,
            pg_user_left_behind_links(pg_user_left_behind_phrases($left_behind, 'delete', $held['hidden']) + $hand_over_words, $held['ways']));
    }

    // Save asks the same before it disables the account, when there is
    // something to tell: the question is on the button only while the switch
    // is off.
    $output_disable_question_script = '';

    if (($output_account_enabled_field !== '') && $account_enabled && $may_disable) {
        $disable_question = trim(pg_user_disable_question($left_behind, $still_has, $held['hidden']) . ' ' . $hand_over_sentence);

        if ($disable_question !== '') {
            $disable_links = pg_user_left_behind_links(pg_user_left_behind_phrases($left_behind, 'disable', $held['hidden']) + $hand_over_words, $held['ways']);
            $output_disable_question_script = '
                <script>
                    (function () {
                        var box = document.getElementById("account_enabled");
                        var save = document.getElementById("create_button");
                        var question = ' . json_encode($disable_question, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ';
                        var links = ' . json_encode($disable_links, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ';
                        var ask = function () {
                            if (box.checked) {
                                save.removeAttribute("data-confirm-content");
                                save.removeAttribute("data-confirm-links");
                            } else {
                                save.setAttribute("data-confirm-content", question);
                                save.setAttribute("data-confirm-links", links);
                            }
                        };

                        box.addEventListener("change", ask);
                        ask();
                    }());
                </script>';
        }
    }

    $output_password_hint_field = "";

    // Find out if password hint is enabled in the settings
    if (PASSWORD_HINT == TRUE) {
        $output_password_hint_field = 
            '<div class="col-12 xl:col-6 my-3">
                <label for="password_hint" class="form-label">' . lang('User Password Hint') . '</label>
                <input value="' . h($password_hint) . '" type="text" name="password_hint" id="password_hint" class="form-control" maxlength="100" />
            </div>';
    }

    $badge_checked = '';
    
    // If badge is enabled, then check check box and show badge label row.
    if ($badge == 1) {
        $badge_checked = ' checked="checked"';
    }

    // Folders this user may edit or view. Read before the panels are built
    // because both the folder trees and the row summaries need them.
    $folders_that_user_has_edit_access_to = array();

    $result = db_q("SELECT aclfolder_folder as folder_id FROM aclfolder
        WHERE (aclfolder_user = ?) AND (aclfolder_rights = '2')", array((string) $_GET['id'])) or output_error('Query failed.');

    while ($row = mysqli_fetch_assoc($result)) {
        $folders_that_user_has_edit_access_to[] = $row['folder_id'];
    }

    $folders_that_user_has_view_access_to = array();

    $result = db_q("SELECT aclfolder_folder as folder_id FROM aclfolder
        WHERE (aclfolder_user = ?) AND (aclfolder_rights = '1')", array((string) $_GET['id'])) or output_error('Query failed.');

    while ($row = mysqli_fetch_assoc($result)) {
        $folders_that_user_has_view_access_to[] = $row['folder_id'];
    }

    $common_regions_user_can_edit = get_items_user_can_edit('common_regions', $_GET['id']);
    $shared_components_user_can_edit = get_items_user_can_edit('shared_components', $_GET['id']);
    $menus_user_can_edit          = get_items_user_can_edit('menus', $_GET['id']);

    $output_hidden_role = '';

    // A manager may only manage users, so the role cards are read-only and the
    // role travels in a hidden field - a disabled control posts nothing.
    if ($user['role'] == 2) {
        $output_hidden_role = '<input type="hidden" name="role" value="3" />';
    }

    // Selection markup for the permission panels, built with this user's current
    // selections so the panels open on what they already have.
    $permission_panels = array(
        'edit_tree'      => pg_user_form_folders_shown_field($user) . get_acl_folder_tree('edit', 0, 0, array(), $folders_that_user_has_edit_access_to),
        'page_types'     => get_page_type_checkboxes_and_labels($set_page_type_values),
        'common_regions' => get_checkboxes_for_items_user_can_edit('common_regions', $common_regions_user_can_edit),
        'shared_components' => get_checkboxes_for_items_user_can_edit('shared_components', $shared_components_user_can_edit),
        'menus'          => get_checkboxes_for_items_user_can_edit('menus', $menus_user_can_edit),
        'view_tree'      => get_date_picker_format() . get_acl_folder_tree('view', 0, 0, array(), $folders_that_user_has_view_access_to, $_GET['id']),
    );

    if (FORMS == true) {
        $permission_panels['manage_forms_switch'] = pg_user_permission_switch(
            'manage_forms', 'yes', ($manage_forms == 'yes'), lang('Reach the data submitted through forms'));
    }

    // Calendars this user may post to, counted as the checkboxes are built.
    $calendar_count = 0;

    if (CALENDARS == true) {

        $output_calendars = '';

        $calendars_user_can_edit = array_flip(get_items_user_can_edit('calendars', $_GET['id']));

        $result = mysqli_query(db::$con, "SELECT id, name FROM calendars ORDER BY name") or output_error('Query failed.');

        while ($calendar = mysqli_fetch_assoc($result)) {

            $calendar_checked = isset($calendars_user_can_edit[$calendar['id']]);

            if ($calendar_checked) {
                $calendar_count++;
            }

            $output_calendars .= '<div class="form-field"><input type="checkbox" name="calendar_' . $calendar['id'] . '" id="calendar_' . $calendar['id'] . '" value="1" class="check multiselect-checkbox"' . ($calendar_checked ? ' checked="checked"' : '') . ' /><label class="" for="calendar_' . $calendar['id'] . '"> ' . h($calendar['name']) . '</label></div>';
        }

        $permission_panels['calendars'] = $output_calendars;
    }

    if (ECOMMERCE == true) {

        $output_commerce_switches =
            pg_user_permission_switch('view_card_data', '1', ($view_card_data == 1), lang('View card data'))
            . pg_user_permission_switch('manage_ecommerce_reports', '1', ($manage_ecommerce_reports == 1), lang('Manage commerce reports'), lang('Order reports and the shipping report.'));

        if (ECOMMERCE_OFFLINE_PAYMENT == TRUE) {
            $output_commerce_switches .= pg_user_permission_switch('set_offline_payment', '1', ($set_offline_payment == 1), lang('Set the offline payment option on orders'));
        }

        $permission_panels['commerce_switches'] = $output_commerce_switches;
    }

    if (defined('ERP_ENABLED') && ERP_ENABLED) {

        // manage_erp is the gate and is rendered by the row itself; only the two
        // rights that sit behind it belong in the panel.
        $permission_panels['erp_switches'] =
            pg_user_permission_switch('manage_erp_cash', '1', ($manage_erp_cash == 1), lang('See cash and bank'), lang('Balances, receipts and payments.'))
            . pg_user_permission_switch('manage_erp_settings', '1', ($manage_erp_settings == 1), lang('Change ERP settings'), lang('Numbering, default accounts and the Parasut connection.'))
            . (pg_user_has_erp_readonly_column() ? pg_user_permission_switch('manage_erp_readonly', '1', ($manage_erp_readonly == 1), lang('Read only (accountant)'), lang('Every ERP screen to read and the accountant\'s pack to download; nothing can be issued, paid or changed.')) : '');
    }

    if (pg_user_permission_ws_available()) {
        // Loads the registry that holds the category's gate.
        pg_settings_link('workspace_team');

        $permission_panels['workspace_switches'] = pg_user_permission_ws_switches($ws_rights)
            . pg_user_permission_ws_team_note(pg_settings_may_open('workspace_team', $user));
    }

    if (ADS === true) {
        $ad_regions_user_can_edit = get_items_user_can_edit('ad_regions', $_GET['id']);
        $permission_panels['ad_regions'] = get_checkboxes_for_items_user_can_edit('ad_regions', $ad_regions_user_can_edit);
    }

    // Contact groups. The checked state was computed here before and then left
    // out of the markup, so every group came up empty on this screen no matter
    // what the user actually had.
    $output_contact_groups = '';
    $contact_group_count   = 0;

    $contact_groups_user_can_edit = array_flip(get_items_user_can_edit('contact_groups', $_GET['id']));

    $result = mysqli_query(db::$con, "SELECT id, name FROM contact_groups ORDER BY name") or output_error('Query failed.');

    while ($contact_group = mysqli_fetch_assoc($result)) {

        $contact_group_checked = isset($contact_groups_user_can_edit[$contact_group['id']]);

        if ($contact_group_checked) {
            $contact_group_count++;
        }

        $output_contact_groups .= '<div class="form-field"><input type="checkbox" name="contact_group_' . $contact_group['id'] . '" id="contact_group_' . $contact_group['id'] . '" value="1" class="check multiselect-checkbox"' . ($contact_group_checked ? ' checked="checked"' : '') . ' /><label class="" for="contact_group_' . $contact_group['id'] . '">' . h($contact_group['name']) . '</label></div>';
    }

    $permission_panels['contact_groups'] = $output_contact_groups;

    // How many page types are set. The generator treats "no value at all" as
    // every type allowed, which is what a row saved before page types existed
    // looks like, so the same rule decides the count.
    $page_type_count = 0;

    foreach ($set_page_type_values as $set_page_type_value) {
        if (($set_page_type_value == 1) || ($set_page_type_value === '') || ($set_page_type_value === null)) {
            $page_type_count++;
        }
    }

    $permission_ui = pg_user_permission_ui(array(
        'values' => array(
            'create_pages'            => ($create_pages == 1) ? '1' : '',
            'delete_pages'            => ($delete_pages == 1) ? '1' : '',
            'manage_forms'            => $manage_forms,
            'manage_calendars'        => $manage_calendars,
            'publish_calendar_events' => $publish_calendar_events,
            'manage_visitors'         => $manage_visitors,
            'manage_contacts'         => $manage_contacts,
            'manage_emails'           => $manage_emails,
            'manage_ecommerce'        => $manage_ecommerce,
            // The two prefix-less gates store '1'. Without them here the rows
            // drew switched off and a save cleared the right.
            'manage_erp'              => ($manage_erp == 1) ? '1' : '',
            'manage_workspace'        => ($ws_rights['manage_workspace'] == 1) ? '1' : '',
            'manage_packing'          => ($manage_packing == 1) ? '1' : '',
        ),
        'panels' => $permission_panels,
        'counts' => array(
            'edit_folders'   => count($folders_that_user_has_edit_access_to),
            'view_folders'   => count($folders_that_user_has_view_access_to),
            'page_types'     => $page_type_count,
            'common_regions' => count($common_regions_user_can_edit),
            'shared_components' => count($shared_components_user_can_edit),
            'menus'          => count($menus_user_can_edit),
            'calendars'      => $calendar_count,
            'contact_groups' => $contact_group_count,
            'ad_regions'     => isset($ad_regions_user_can_edit) ? count($ad_regions_user_can_edit) : 0,
        ),
        // "May use assistants", drawn for every role.
        'assistants' => pg_user_permission_assistants_value((int) $_GET['id']),
    ));

    $output_badge_label_info = '';
    $output_badge_label_placeholder = lang('Badge Label');

    // If there is a default badge label in the site settings,
    // then output info about how field can be left blank for default.
    if (BADGE_LABEL != '') {
        $output_badge_label_info = '<div class="form-text">(' . lang('leave blank for default') . ': "' . h(BADGE_LABEL) . '")</div>';
        $output_badge_label_placeholder = h(BADGE_LABEL);
    }

    // ── Identity header ──────────────────────────────────────────────────
    //
    // Who this account is, and the actions that act on the account rather than
    // on the form. They used to be a row of link buttons above the form with no
    // frame around them and no picture to anchor them.
    $identity_name = pg_person_name($first_name, $last_name, $contact_country);

    if ($identity_name == '') {
        $identity_name = $username;
    }

    $identity_photo = pg_person_contact_photo($person_records['contact']);

    if ($identity_photo != '') {
        $output_identity_picture = '<img class="pg-identity-pic" src="' . h($identity_photo) . '" alt="" />';
    } else {
        $output_identity_picture = '<span class="pg-identity-pic">' . h(pg_initials_upper(mb_substr($identity_name, 0, 1, 'UTF-8'))) . '</span>';
    }

    // ── Sessions ─────────────────────────────────────────────────────────
    //
    // Rendered as rows rather than a table: six columns wrap the device name
    // onto three lines inside a panel this wide.
    $edit_user_sessions_back  = 'edit_user.php?id=' . (int) $_GET['id']
        . (isset($_REQUEST['send_to']) ? '&send_to=' . urlencode($_REQUEST['send_to']) : '');
    $edit_user_sessions_count = 0;
    $edit_user_session_rows   = '';
    $edit_user_session_latest = 0;

    $edit_user_current_selector = pg_sign_in_cookie_selector();

    $edit_user_pin_column = pg_schema_has('auth_tokens', 'pinned');

    $edit_user_sessions = db_items(
        "SELECT selector, user_agent, ip_address, created_at, last_used_at, expires_at"
        . ($edit_user_pin_column ? ", pinned" : "") . (pg_auth_tokens_have_kind() ? ", kind" : "") . "
        FROM auth_tokens
        WHERE user_id = '" . escape($_GET['id']) . "' AND expires_at > '" . time() . "'
        ORDER BY GREATEST(last_used_at, created_at) DESC");

    if ($edit_user_sessions) {

        pg_widget_load('account');

        foreach ($edit_user_sessions as $edit_user_session) {

            $edit_user_sessions_count++;

            $edit_user_session_fresh = max((int) $edit_user_session['last_used_at'], (int) $edit_user_session['created_at']);

            if ($edit_user_session_fresh > $edit_user_session_latest) {
                $edit_user_session_latest = $edit_user_session_fresh;
            }

            $edit_user_session_tags = '';

            if (($edit_user_current_selector !== '') && hash_equals((string) $edit_user_session['selector'], $edit_user_current_selector)) {
                $edit_user_session_tags .= '<span class="badge theme-success fw-light">' . h(lang('This device')) . '</span>';
            }

            if ((time() - $edit_user_session_fresh) < 300) {
                $edit_user_session_tags .= '<span class="badge theme-success fw-light">' . h(lang('Online')) . '</span>';
            }

            // A customer session a shop application holds is listed with
            // them, so it can be ended here; only a browser can be locked.
            $edit_user_session_web = pg_auth_token_row_is_web($edit_user_session);

            $edit_user_session_pinned = ($edit_user_session_web && $edit_user_pin_column && isset($edit_user_session['pinned']) && (((int) $edit_user_session['pinned']) === 1));

            if ($edit_user_session_pinned) {
                $edit_user_session_tags .= '<span class="badge theme-secondary fw-light" title="' . h(lang('Locked by the site owner: the device limit cannot evict it and the member cannot sign it out.')) . '"><i class="bi bi-pin-angle-fill"></i> ' . h(lang('Locked')) . '</span>';
            }

            $edit_user_session_pin_button = '';

            if ($edit_user_session_web && $edit_user_pin_column) {
                $edit_user_session_pin_button =
                    '<form method="post" action="view_sessions.php" style="margin:0">' . get_token_field()
                    . '<input type="hidden" name="pg_session_action" value="' . ($edit_user_session_pinned ? 'unpin' : 'pin') . '"/>'
                    . '<input type="hidden" name="pg_selector" value="' . h((string) $edit_user_session['selector']) . '"/>'
                    . '<input type="hidden" name="send_back" value="' . h($edit_user_sessions_back) . '"/>'
                    . '<button type="submit" class="btn btn-sm btn-text theme-secondary" title="' . h($edit_user_session_pinned ? lang('Unlock') : lang('Lock')) . '"><i class="bi ' . ($edit_user_session_pinned ? 'bi-pin-angle-fill' : 'bi-pin-angle') . '"></i></button>'
                    . '</form>';
            }

            $edit_user_session_rows .=
                '<div class="pg-session">'
                . '<i class="bi ' . (!$edit_user_session_web ? 'bi-bag' : (preg_match('/(iphone|android|mobile|ipad)/i', (string) $edit_user_session['user_agent']) ? 'bi-phone' : 'bi-laptop')) . '"></i>'
                . '<div class="pg-session-text">'
                . '<div class="pg-session-name">' . h(pg_account_session_label($edit_user_session)) . $edit_user_session_tags . '</div>'
                . '<div class="pg-session-meta">' . h((string) $edit_user_session['ip_address'])
                . ' &middot; ' . h(lang(array('string' => 'Opened {var:1}', 'vars' => get_absolute_time(array('timestamp' => (int) $edit_user_session['created_at'], 'format' => 'plain_text')))))
                . ' &middot; ' . h(lang(array('string' => 'Expires {var:1}', 'vars' => get_absolute_time(array('timestamp' => (int) $edit_user_session['expires_at'], 'format' => 'plain_text')))))
                . '</div></div>'
                . '<div class="pg-session-actions">' . $edit_user_session_pin_button
                . '<form method="post" action="view_sessions.php" style="margin:0">' . get_token_field()
                . '<input type="hidden" name="pg_session_action" value="revoke"/>'
                . '<input type="hidden" name="pg_selector" value="' . h((string) $edit_user_session['selector']) . '"/>'
                . '<input type="hidden" name="send_back" value="' . h($edit_user_sessions_back) . '"/>'
                . '<button type="submit" class="btn btn-sm btn-outline theme-danger">' . h(lang('Sign out')) . '</button>'
                . '</form></div></div>';
        }
    }

    // ── Sign-in lockout ──────────────────────────────────────────────────
    $output_sign_in_lock_notice = '';
    $output_sign_in_unlock_form = '';
    $output_identity_lock_tag   = '';

    $sign_in_lock = pg_login_lock_state($username, $email);

    if ($sign_in_lock['locked']) {

        $sign_in_lock_minutes = max(1, (int) ceil(($sign_in_lock['until'] - time()) / 60));

        $output_identity_lock_tag = '<span class="badge theme-danger fw-light"><i class="bi bi-lock-fill me-1"></i>' . h(lang('Sign-in Locked')) . '</span>';

        $output_sign_in_lock_notice =
            '<div class="alert theme-danger d-flex flex-wrap align-items-center gap-3 py-3">'
            . '<i class="bi bi-lock-fill"></i>'
            . '<span class="flex-grow-1 min-w-0" style="flex-basis: 10rem"><b>' . h(lang('Sign-in is locked.')) . '</b> ' . h(lang(array(
                'string' => 'Too many failed attempts. Clears on its own in {var:1} minutes.',
                'vars'   => $sign_in_lock_minutes))) . '</span>'
            . '<button type="submit" form="unlock_sign_in_form" class="btn btn-sm btn-outline theme-danger rounded-pill px-5 ms-auto"><i class="bi bi-unlock me-1"></i>' . h(lang('Unlock Sign-in')) . '</button>'
            . '</div>';

        $output_sign_in_unlock_form =
            '<form id="unlock_sign_in_form" name="unlock_sign_in_form" action="edit_user.php" method="post">'
            . get_token_field()
            . '<input type="hidden" name="unlock_sign_in" value="1">'
            . '<input type="hidden" name="id" value="' . h($_GET['id']) . '">'
            . '<input type="hidden" name="send_to" value="' . (isset($_REQUEST['send_to']) ? h($_REQUEST['send_to']) : '') . '" />'
            . '</form>';
    }

    // ── Identity tags ────────────────────────────────────────────────────
    $output_identity_tags =
        '<span class="badge theme-primary fw-light">' . h(pg_user_role_name($role)) . '</span>'
        . implode('', array_map(function ($identity_provider) {
            $identity_definition = pg_connect_provider($identity_provider);
            $identity_label = pg_signin_provider_label($identity_provider);
            return '<span class="badge badge-subtle theme-secondary border fw-light" title="' . h(lang(array('string' => 'This account can sign in with {var:1}.', 'vars' => $identity_label))) . '">'
                . '<i class="bi ' . h(is_array($identity_definition) ? $identity_definition['icon'] : 'bi-person-badge') . ' me-1"></i>' . h($identity_label) . '</span>';
        }, array_keys($user_identities)))
        . ((($edit_user_session_latest > 0) && ((time() - $edit_user_session_latest) < 300)) ? '<span class="badge theme-success fw-light">' . h(lang('Online')) . '</span>' : '')
        . $output_identity_lock_tag;

    // ── Connected records ────────────────────────────────────────────────
    //
    // The contact goes by the name in the head of this screen.
    if (is_array($person_records['contact']) && $person_records['contact']['known']) {
        $person_records['contact']['name'] = $identity_name;
    }

    // This button is printed inside the main form, and Return in a field
    // presses the form's first submit button. The form therefore opens
    // with a hidden nameless submit, which reaches the save branch (the
    // final else, which reads no button name). The button itself also
    // reaches that branch: it saves the form, then creates the contact.
    $output_create_contact =
        '<p class="small fg-secondary mb-3">' . h(lang('This User does not currently have a Contact connected to it. Connecting a Contact to this User is required to use the Membership features. A Contact will be created and connected to this User automatically when the User performs certain actions (e.g. updates his/her profile, submits a Custom Form, submits an Order, and etc.). However, if for any reason, you would like to do this now, you can.')) . '</p>'
        . '<button type="submit" id="submit_create_contact" name="submit_create_contact" value="Create Contact" class="btn btn-sm btn-outline theme-secondary rounded-pill px-5"><i class="bi bi-person-plus me-1"></i><span class="pg-btn-label">' . h(lang('Create Contact')) . '</span></button>';

    // Submits the form as Create Contact does.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_own_contact.php');

    $output_contact_card = pg_person_records_card_html($person_records, array(
        'class'        => 'mb-5',
        'send_to'      => get_request_uri(),
        'open_account' => pg_person_may_open_account($user),
        'missing'      => '<div>' . $output_create_contact . '</div>',
        'below'        => validate_contacts_access($user, true) ? pg_user_own_contact_html(pg_user_shared_contact($id)) : '',
    ));

    // ── Sign-in and sessions card ────────────────────────────────────────
    //
    // The password date needs the column the 2026.4.4 step adds; a row that
    // predates it carries 0, which is honestly "not known" rather than a date
    // guessed from the log.
    $password_changed_at = pg_user_has_password_changed_at()
        ? (int) db_value("SELECT user_password_changed_at FROM user WHERE user_id = '" . escape($_GET['id']) . "'")
        : 0;

    // A set password link the panel issued and nobody has used yet means the
    // account holds only the random password it was given: no date of a
    // password of the owner's own.
    $password_link_issued_at = pg_set_password_link_issued_at((int) $_GET['id']);

    switch (pg_user_password_state($password_changed_at, $password_link_issued_at, time())) {
        case 'link_waiting':
            $output_password_note = lang(array('string' => 'Not set yet. The set password link works until {var:1}.', 'vars' => get_absolute_time(array('timestamp' => $password_link_issued_at + 86400, 'format' => 'plain_text'))));
            break;
        case 'link_expired':
            $output_password_note = lang('Not set yet. The set password link has expired; send a new one with Reset Password & Send Link.');
            break;
        case 'changed':
            $output_password_note = lang(array('string' => 'Last changed {var:1}', 'vars' => get_absolute_time(array('timestamp' => $password_changed_at, 'type' => 'date', 'format' => 'plain_text'))));
            break;
        default:
            $output_password_note = lang('Change date not recorded');
    }

    $output_identity_rows = $user_identities
        ? ''
        : '<div class="pg-fact">
                <span class="pg-fact-icon"><i class="bi bi-key"></i></span>
                <div class="pg-fact-text"><b>' . h(lang('Signs in with a password only')) . '</b><span>' . h(lang('No Google, Microsoft or Apple account is connected.')) . '</span></div>
            </div>';

    foreach ($user_identities as $identity_provider => $identity) {
        $identity_definition = pg_connect_provider($identity_provider);
        $output_identity_rows .= '<div class="pg-fact">
                <span class="pg-fact-icon"><i class="bi ' . h(is_array($identity_definition) ? $identity_definition['icon'] : 'bi-person-badge') . '"></i></span>
                <div class="pg-fact-text"><b>' . h(lang(array('string' => 'Sign in with {var:1}', 'vars' => pg_signin_provider_label($identity_provider)))) . '</b><span>' . h(lang('Connected'))
                    . (((string) $identity['email'] !== '') ? ' &middot; ' . h($identity['email']) : '') . '</span></div>
            </div>';
    }

    // One's own account: a provider that is on and not connected yet can be
    // connected from here, whatever its e-mail address (signin.php,
    // &connect=). Not for another person's account: the provider account
    // would be the editor's.
    if ((int) $id === (int) USER_ID) {
        $output_connect_buttons = pg_signin_connect_buttons((int) $id, get_request_uri(), true);

        if ($output_connect_buttons !== '') {
            $output_identity_rows .= '<div class="pg-fact">
                <span class="pg-fact-icon"><i class="bi bi-link-45deg"></i></span>
                <div class="pg-fact-text"><b>' . h(lang('Connect a sign-in')) . '</b><span>' . h(lang('Connect your own account at a provider to sign in with it too.')) . '</span>'
                    . $output_connect_buttons . '</div>
            </div>';
        }
    }

    $output_sessions_row = ($edit_user_sessions_count > 0)
        ? '<div class="pg-fact">
                <span class="pg-fact-icon"><i class="bi bi-laptop"></i></span>
                <div class="pg-fact-text"><b>' . h(lang(array('string' => '{var:1} active session{suffix:1}', 'vars' => $edit_user_sessions_count, 'suffix' => (($edit_user_sessions_count == 1) ? '' : 's')))) . '</b><span>' . h(lang('Last used')) . ' ' . get_relative_time(array('timestamp' => $edit_user_session_latest)) . '</span></div>
                <button type="button" class="btn btn-sm btn-text theme-secondary pg-fact-action" data-bs-toggle="drawer" data-bs-target="#pg_sessions_panel">' . h(lang('Manage')) . '<i class="bi bi-chevron-right ms-1"></i></button>
            </div>'
        : '<div class="pg-fact">
                <span class="pg-fact-icon"><i class="bi bi-laptop"></i></span>
                <div class="pg-fact-text"><b>' . h(lang('No active sessions')) . '</b></div>
                ' . ($user_identities ? '<button type="button" class="btn btn-sm btn-text theme-secondary pg-fact-action" data-bs-toggle="drawer" data-bs-target="#pg_sessions_panel">' . h(lang('Manage')) . '<i class="bi bi-chevron-right ms-1"></i></button>' : '') . '
            </div>';

    // Two-step verification: a fact row, and turning it off in the side
    // panel. Absent until the 8.40 upgrade has created the tables. There is
    // no way to turn it on here: the key is confirmed on the person's own
    // device, from their account page.
    $edit_user_mfa_on = pg_mfa_table_exists() && pg_mfa_has_factor((int) $_GET['id']);
    $edit_user_mfa_self = ((int) $_GET['id'] === (int) USER_ID);

    $output_mfa_state = h($edit_user_mfa_on ? lang('On') : lang('Off'));

    if (!$edit_user_mfa_on && $edit_user_mfa_self && pg_mfa_table_exists() && pg_mfa_available()) {
        $edit_user_mfa_account_url = pg_mfa_account_url();

        $output_mfa_state .= ' &middot; ' . (($edit_user_mfa_account_url !== '')
            ? '<a href="' . h($edit_user_mfa_account_url) . '">' . h(lang('Turn it on from your account page.')) . '</a>'
            : h(lang('Turn it on from your account page.')));
    }

    $output_mfa_row = pg_mfa_table_exists()
        ? '<div class="pg-fact">
                <span class="pg-fact-icon"><i class="bi bi-shield-lock"></i></span>
                <div class="pg-fact-text"><b>' . h(lang('Two-step verification')) . '</b><span>' . $output_mfa_state . '</span></div>
                ' . ($edit_user_mfa_on ? '<button type="button" class="btn btn-sm btn-text theme-secondary pg-fact-action" data-bs-toggle="drawer" data-bs-target="#pg_sessions_panel">' . h(lang('Manage')) . '<i class="bi bi-chevron-right ms-1"></i></button>' : '') . '
            </div>'
        : '';

    $output_sign_in_card =
        '<div class="card mb-5">
            <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                <span>' . h(lang('Sign-in and Sessions')) . '</span>
            </div>
            <div class="card-body">
                <div class="pg-fact">
                    <span class="pg-fact-icon"><i class="bi bi-key"></i></span>
                    <div class="pg-fact-text"><b>' . h(lang('Password')) . '</b><span>' . h($output_password_note) . '</span></div>
                </div>
                ' . $output_identity_rows . $output_mfa_row . $output_sessions_row . '
            </div>
        </div>';

    // ── Recent activity ──────────────────────────────────────────────────
    // The drawer lists the last 100 entries; the button counts them all, so
    // it says how many of the total the drawer holds.
    $log_all   = db_items("SELECT log_description, log_ip, log_timestamp FROM log
        WHERE log_user = '" . escape($username) . "' ORDER BY log_id DESC LIMIT 100");
    $result    = db_q("SELECT COUNT(*) AS total FROM log WHERE log_user = ?", array((string) $username));
    $log_total = $result ? (int) (mysqli_fetch_assoc($result)['total'] ?? 0) : 0;

    $log_recent_rows = '';
    $log_panel_rows  = '';
    $log_count       = 0;

    if ($log_all) {

        foreach ($log_all as $log_row) {

            $log_count++;

            $log_line =
                '<div class="pg-log-line">'
                . '<span class="pg-log-when">' . get_relative_time(array('timestamp' => $log_row['log_timestamp'])) . '</span>'
                . '<span class="pg-log-what">' . convert_text_to_html($log_row['log_description']) . '</span>'
                . '<span class="pg-log-ip">' . h($log_row['log_ip']) . '</span>'
                . '</div>';

            if ($log_count <= 5) {
                $log_recent_rows .= $log_line;
            }

            $log_panel_rows .= $log_line;
        }
    }

    $output_activity_card =
        '<div class="card mb-5">
            <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                <span>' . h(lang('Recent Activity')) . '</span>
                ' . (($log_count > 5) ? '<button type="button" class="btn btn-sm btn-text theme-secondary" data-bs-toggle="drawer" data-bs-target="#pg_activity_panel">' . h(($log_total > $log_count) ? lang(array('string' => 'Last {var:1} of {var:2}', 'vars' => array($log_count, pg_format_number($log_total, 0)))) : lang(array('string' => 'All ({var:1})', 'vars' => $log_count))) . '</button>' : '') . '
            </div>
            <div class="card-body">
                ' . (($log_count > 0) ? $log_recent_rows : '<p class="small fg-secondary mb-0">' . h(lang('No activity recorded yet.')) . '</p>') . '
            </div>
        </div>';

    // ── The panels that live outside the form ────────────────────────────
    //
    // Sessions and the sign-in connections are their own forms, and forms
    // cannot nest, so these sit after the main form closes. The panel says as
    // much: the buttons in it act at once rather than on Save.
    $output_identity_panel = '';

    foreach ($user_identities as $identity_provider => $identity) {
        $identity_definition = pg_connect_provider($identity_provider);
        $identity_label = pg_signin_provider_label($identity_provider);
        $output_identity_panel .= '<div class="pg-perm-block">
                <div class="pg-perm-block-title">' . h(lang(array('string' => 'Sign in with {var:1}', 'vars' => $identity_label))) . '</div>
                <div class="d-flex flex-wrap align-items-start gap-5 border rounded-4 p-5">
                    <span class="pg-fact-icon"><i class="bi ' . h(is_array($identity_definition) ? $identity_definition['icon'] : 'bi-person-badge') . '"></i></span>
                    <div class="flex-grow-1 min-w-0" style="flex-basis: 10rem">
                        <p class="small mb-0">' . h(lang(array('string' => 'The connection is tied to the {var:1} account itself, not to the email address - changing the email here does not remove it.', 'vars' => $identity_label))) . '</p>
                    </div>
                    <form method="post" action="edit_user.php" class="disable_shortcut" style="margin:0">' . get_token_field()
                        . '<input type="hidden" name="pg_unlink_identity" value="' . h($identity_provider) . '"/>'
                        . '<input type="hidden" name="id" value="' . h($_GET['id']) . '"/>'
                        . '<input type="hidden" name="send_to" value="' . (isset($_REQUEST['send_to']) ? h($_REQUEST['send_to']) : '') . '"/>'
                        . '<button type="submit" class="btn btn-sm btn-outline theme-danger" data-confirm-content="' . h(lang(array('string' => 'Disconnect {var:2} from {var:1}? {var:1} can no longer sign in with {var:2} until they connect it again themselves.', 'vars' => array($username, $identity_label)))) . '">' . h(lang(array('string' => 'Disconnect {var:1}', 'vars' => $identity_label))) . '</button>'
                    . '</form>
                </div>
            </div>';
    }

    // Turned off at once, one's own account included; see the handler above.
    // Not offered on one's own account while signed in as another user.
    $output_mfa_panel = '';

    if ($edit_user_mfa_on && $edit_user_mfa_self && !empty($_SESSION['software']['logged_in_as_different_user'])) {
        $output_mfa_panel =
            '<div class="pg-perm-block">
                <div class="pg-perm-block-title">' . h(lang('Two-step verification')) . '</div>
                <p class="small fg-secondary mb-0">' . h(lang('Two-step verification cannot be changed while signed in as another user.')) . '</p>
            </div>';

    } elseif ($edit_user_mfa_on) {
        // Turning it off removes the passkeys, and the sessions they opened
        // end with them: this browser's too when it signed in with one.
        $edit_user_mfa_ends_here = false;

        if ($edit_user_mfa_self && ($edit_user_current_selector !== '') && pg_auth_tokens_have_passkey()) {
            $edit_user_mfa_ends_here = pg_passkeys_forget_ends_session(db_item(
                "SELECT passkey_id" . ($edit_user_pin_column ? ", pinned" : "") . "
                FROM auth_tokens
                WHERE selector = '" . escape($edit_user_current_selector) . "' AND user_id = '" . (int) USER_ID . "'"));
        }

        $output_mfa_note = $edit_user_mfa_self
            ? ($edit_user_mfa_ends_here
                ? lang('Turning it off also signs out your other devices and this browser, because it signed in with a passkey.')
                : lang('Turning it off also signs out your other devices.'))
                . (pg_mfa_required_for_user((int) USER_ID) ? ' ' . lang('Your role requires two-step verification; after you turn it off you will be asked to set it up again at your next sign-in.') : '')
            : lang('Turns off the person\'s second step and signs them out everywhere. Use it when they lost their authenticator app and recovery codes; they sign in with the password alone afterwards and can set it up again.');

        $output_mfa_panel =
            '<div class="pg-perm-block">
                <div class="pg-perm-block-title">' . h(lang('Two-step verification')) . '</div>
                <div class="d-flex flex-wrap align-items-start gap-5 border rounded-4 p-5">
                    <span class="pg-fact-icon"><i class="bi bi-shield-lock"></i></span>
                    <div class="flex-grow-1 min-w-0" style="flex-basis: 10rem">
                        <p class="small mb-0">' . h($output_mfa_note) . '</p>
                    </div>
                    <form method="post" action="edit_user.php" class="disable_shortcut" style="margin:0">' . get_token_field()
                        . '<input type="hidden" name="pg_mfa_reset" value="1"/>'
                        . '<input type="hidden" name="id" value="' . h($_GET['id']) . '"/>'
                        . '<input type="hidden" name="send_to" value="' . (isset($_REQUEST['send_to']) ? h($_REQUEST['send_to']) : '') . '"/>'
                        . '<button type="submit" class="btn btn-sm btn-outline theme-danger" data-confirm-content="' . h($edit_user_mfa_self
                            ? ($edit_user_mfa_ends_here
                                ? lang('Turn off two-step verification for your account? Your authenticator key, passkeys and recovery codes are deleted and your other devices are signed out. This browser signed in with a passkey, so it is signed out too. This cannot be undone.')
                                : lang('Turn off two-step verification for your account? Your authenticator key, passkeys and recovery codes are deleted and your other devices are signed out. This cannot be undone.'))
                            : lang(array('string' => 'Turn off two-step verification for {var:1}? Their authenticator key, passkeys and recovery codes are deleted and they are signed out everywhere. This cannot be undone.', 'vars' => $username))) . '">' . h(lang('Turn off two-step verification')) . '</button>'
                    . '</form>
                </div>
            </div>';
    }

    $output_sessions_list = ($edit_user_sessions_count > 0)
        ? '<div class="pg-perm-block">
                <div class="pg-perm-block-title">' . h(lang(array('string' => '{var:1} active session{suffix:1}', 'vars' => $edit_user_sessions_count, 'suffix' => (($edit_user_sessions_count == 1) ? '' : 's')))) . '</div>
                <div class="card"><div class="card-body p-0">' . $edit_user_session_rows . '</div></div>
                <form method="post" action="view_sessions.php" class="mt-3 disable_shortcut">' . get_token_field()
                    . '<input type="hidden" name="pg_session_action" value="revoke_user"/>'
                    . '<input type="hidden" name="pg_user_id" value="' . (int) $_GET['id'] . '"/>'
                    . '<input type="hidden" name="send_back" value="' . h($edit_user_sessions_back) . '"/>'
                    . '<button type="submit" class="btn btn-sm btn-outline theme-danger" data-confirm-content="' . h($edit_user_mfa_self
                        ? lang(array('string' => 'Sign out all {var:1} sessions of your account? This browser is signed out too.', 'vars' => $edit_user_sessions_count))
                        : lang(array('string' => 'Sign out all {var:1} sessions of {var:2}? They have to sign in again everywhere.', 'vars' => array($edit_user_sessions_count, $username)))) . '"><i class="bi bi-box-arrow-right me-1"></i>' . h(lang('Sign out all sessions')) . '</button>'
                . '</form>
            </div>'
        : '<p class="small fg-secondary">' . h(lang('No active sessions.')) . '</p>';

    $output_sessions_panel =
        '<dialog class="drawer drawer-end pg-perm-panel" id="pg_sessions_panel" aria-labelledby="pg_sessions_panel_title">
            <div class="drawer-header">
                <span class="pg-perm-icon" style="--pg-perm-color:#64b5f6"><i class="bi bi-shield-lock"></i></span>
                <h5 class="drawer-title ms-3" id="pg_sessions_panel_title">' . h(lang('Sign-in and Sessions')) . '</h5>
                <button type="button" class="btn-close" data-bs-dismiss="drawer" aria-label="' . h(lang('Close')) . '"></button>
            </div>
            <div class="drawer-body">
                <p class="pg-perm-panel-lead">' . h(lang('These act at once and do not wait for Save.')) . '</p>
                ' . $output_sessions_list . $output_identity_panel . $output_mfa_panel . '
            </div>
            <div class="drawer-footer">
                <div class="pg-perm-panel-count">' . h(lang('Sessions expire on their own after 30 days.')) . '</div>
                <button type="button" class="pg-button pg-button-fill" data-bs-dismiss="drawer">' . h(lang('Done')) . '</button>
            </div>
        </dialog>'
        . (($log_count > 5)
            ? '<dialog class="drawer drawer-end pg-perm-panel" id="pg_activity_panel" aria-labelledby="pg_activity_panel_title">
                <div class="drawer-header">
                    <span class="pg-perm-icon" style="--pg-perm-color:#9aa3ab"><i class="bi bi-clock-history"></i></span>
                    <h5 class="drawer-title ms-3" id="pg_activity_panel_title">' . h(lang('Recent Activity')) . '</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="drawer" aria-label="' . h(lang('Close')) . '"></button>
                </div>
                <div class="drawer-body">' . $log_panel_rows . '</div>
            </dialog>'
            : '');

    // Where it was talked about in the workspace, and the tasks about it.
    $output_workspace_button = '';

    if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        $output_workspace_button = ws_record_button($user, 'user_account', (int) $_GET['id'], (string) $username, 'pg-button pg-button-quiet pg-button-sm');
    }

    // The record this screen shows, named to the top bar's "Ask the assistant".
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
    pg_assistant_panel_subject('user_account', $_GET['id'] ?? 0);

    $output_page_shell =
    pg_page_shell(
        array(
            'title'=> lang('Edit User') . ' : ' . h($username),
            'extra classes'=>'users pg-measure-edit',
            'icon'=>'account',
            'heading'=>lang('Edit User'),
            'heading_description' => lang('Update this user\'s role and rights, or e-mail a link to set a new password.'),
            'cancel' => array('enable' => 'true', 'url' => pg_send_to_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_users.php')),
            'breadcrumb' => array(
                array('label' => lang('Users'), 'url' => pg_send_to_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_users.php')),
                array('label' => $username),
            ),
        )
    );

    $output_main = '
<main id="content" class="container-fluid">
            <div class="row">
            <div class="col-12">
                <div class="card pg-card mb-5" data-pg-records-part="head">
                    <div class="card-body py-5">
                        <div class="pg-identity">
                            ' . $output_identity_picture . '
                            <div class="pg-identity-who">
                                <div class="pg-identity-name">' . h($identity_name) . $output_identity_tags . '</div>
                                <div class="pg-identity-meta">' . h($username) . ' &middot; ' . h($email) . '</div>
                            </div>
                            <div class="pg-identity-actions">
                                ' . $output_login_as_user_button . '
                                ' . $output_reset_password_button . '
                                ' . $output_hand_over_button . '
                                ' . $output_workspace_button . '
                            </div>
                        </div>
                    </div>
                </div>
                ' . $output_sign_in_lock_notice . '
                ' . $output_sign_in_unlock_form . '
                ' . $output_reset_password_form . '
                ' . $liveform->output_errors() . '
                ' . $liveform->output_notices() . '
                <form name="form" action="edit_user.php" method="post"' . pg_record_form_attributes('user_account', $id, $liveform->field_in_session('opened_values')) . '>
                    ' . get_token_field() . '
                    <button type="submit" class="visually-hidden" tabindex="-1" aria-hidden="true"></button>
                    <input type="hidden" name="id" value="' . h($_GET['id']) . '">
                    ' . $output_hidden_role . '
                    <input type="hidden" id="send_to" name="send_to" value="' . (isset($_REQUEST['send_to']) ? h($_REQUEST['send_to']) : '') . '" />
                    <input type="hidden" name="current_url" value="' . h(get_request_uri()) . '" />
                    <input type="hidden" name="rights_was" value="' . $rights_digest . '" />
                    ' . pg_form_opened_field($liveform->field_in_session('opened_values')
                        ? $liveform->get_field_value('opened_values')
                        : pg_form_opened_text(pg_user_form_opened_row($_GET['id']), pg_user_form_opened_kinds())) . '
                    ' . pg_user_form_layout('

                            <div class="card mb-5">
                                <div class="card-header bg-reset border-0 pg-title-section d-flex flex-wrap justify-content-between align-items-center gap-3 row-gap-1">
                                    <span>' . lang('Role') . '</span>
                                    <span class="small fw-normal fg-secondary">' . h(pg_user_form_role_hint($role_cards_disabled, $user['role'])) . '</span>
                                </div>
                                <div class="card-body">
                                    ' . pg_user_role_cards($role, $user['role'], $role_cards_disabled) . pg_user_rights_summary() . '
                                </div>
                            </div>

                            <div class="card mb-5">
                                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                                    <span>' . lang('Account') . '</span>
                                </div>
                                <div class="card-body">
                                    <div class="row g-5">
                                        <div class="col-12 lg:col-4">
                                            <label for="username" class="form-label">' . lang('Username') . '</label>
                                            <input value="' . h($username) . '" type="text" name="username" placeholder="' . lang('Username') . '" id="username" maxlength="100" class="form-control"' . (($username !== '') ? ' required' : '') . pg_user_form_no_autofill(true) . ' />
                                            <div class="form-text">' . lang('Used when signing in.') . '</div>
                                        </div>
                                        <div class="col-12 lg:col-4">
                                            <label class="form-label" for="email">' . lang('User Email') . '</label>
                                            <input value="' . h($email) . '" class="form-control" id="email" name="email" maxlength="100"' . pg_user_form_email_attributes($email) . pg_user_form_no_autofill() . '/>
                                            <div class="form-text">' . lang('Password reset goes to this address.') . '</div>
                                        </div>
                                        <div class="col-12 lg:col-4">
                                            <label for="home_page" class="form-label">' . lang('User Start Page') . '</label>
                                            ' . pg_picker_field('page', 'home_page', $home) . pg_picker_script() . '
                                            <div class="form-text">' . lang('Opened after signing in.') . '</div>
                                        </div>
                                    </div>

                                    <hr class="border-subtle-secondary opacity-50 my-5">
                                    <div class="pg-group-label mb-3">' . lang('Optional') . '</div>

                                    <div class="row g-5">
                                        ' . $output_password_hint_field . '
                                        <div class="col-12 sm:col-6 lg:col-4">
                                            <label class="form-label" for="reward_points">' . lang('Reward Program, Reward Points') . '</label>
                                            <input value="' . h($reward_points) . '" type="number" min="0" max="4294967295" step="1" class="form-control" id="reward_points" name="reward_points"/>
                                            <input type="hidden" name="reward_points_original" value="' . h($reward_points) . '"/>
                                        </div>
                                        <div class="col-12">
                                            <div class="form-field">
                                                <div class="switch"><input type="checkbox"' . $badge_checked . ' id="badge" name="badge" value="1" class="collapse-switcher" data-bs-target="#badge_row"/></div>
                                                <label class="" for="badge">' . lang('Show badge next to username') . '</label>
                                            </div>
                                            <div class="collapse ms-7 mt-1 mb-3' . (($badge_checked != '') ? ' show' : '') . '" id="badge_row" style="max-width:22rem">
                                                <input value="' . h($badge_label) . '" type="text" name="badge_label" placeholder="' . $output_badge_label_placeholder . '" id="badge_label" aria-label="' . h(lang('Badge Label')) . '" class="form-control form-control-sm" size="20" maxlength="100" />
                                                ' . $output_badge_label_info . '
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            ' . pg_user_form_rights_cards($permission_ui['rows'], $permission_ui['assistants']), '
                            ' . $output_account_enabled_field . '
                            ' . $output_contact_card . '
                            ' . $output_sign_in_card . '
                            ' . $output_activity_card, '
                                <button type="submit" id="create_button" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><span class="bi bi-floppy me-3"></span><span class="pg-btn-label">' . lang(array('string'=>'Save') ) . '</span></button>
                                ' . $output_delete_button,
                        // The contact, sign-in and activity cards together are
                        // taller than the window: pinned, their bottom would
                        // never come into view.
                        false) . '

                    ' . $permission_ui['panels'] . '
                </form>
                ' . $output_disable_question_script . '
                ' . $output_sessions_panel . '
                ' . (ws_time_rates_card_may($user, (int) $id) ? ws_time_rates_card_html('user_id', $id, 'edit_user.php', is_string($_REQUEST['send_to'] ?? null) ? $_REQUEST['send_to'] : '') : '') . '
                ' . (pg_credit_staff_allowed($user) ? pg_credit_staff_panel_html($id, isset($_REQUEST['send_to']) && is_string($_REQUEST['send_to']) ? $_REQUEST['send_to'] : '', time(), ($liveform_credit->get_field_value('id') === (string) $id) ? $liveform_credit : null) : '') . '
            </div>
        </div>
    
</main>';

    // A refused save comes back here with what was sent, for this account
    // only: another account's screen draws its own values.
    $sent_values = pg_user_form_sent_values('edit_user');

    if ($sent_values && ((string) ($sent_values['id'] ?? '') === (string) $_GET['id'])) {
        // Refused because the rights changed meanwhile: they are drawn as
        // stored, and only the account's own fields as typed.
        $output_main = pg_user_form_refill($output_main, $sent_values,
            empty($sent_values['rights_changed']) ? null : pg_user_form_account_fields());
    }

    print $output_page_shell . $output_main . output_footer();

    $liveform->remove_form();
    $liveform_credit->remove_form();
        
} else {
    validate_token_field();

    // It makes a contact: asked before anything is saved.
    if (isset($_POST['submit_own_contact']) && !validate_contacts_access($user)) {
        output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    // The account this request changes, as the audit trail names it.
    $audit_user_id = (isset($_POST['id']) && is_scalar($_POST['id'])) ? (int) $_POST['id'] : 0;
    
    // if user was selected for delete
    if (($_POST['submit_delete'] ?? '') == 'Delete') {
        $result = db_q("SELECT user_role, user_username FROM user WHERE user_id = ?", array((string) $audit_user_id)) or output_error('Query failed.');
        $deleted_user = mysqli_fetch_assoc($result) ?: array('user_role' => null, 'user_username' => '');
        $role = $deleted_user['user_role'];

        // The Site Log names the account as stored: the Username field may
        // hold an unsaved edit, or nothing at all.
        $deleted_username = (string) $deleted_user['user_username'];

        // One's own account and the last enabled administrator are not
        // deleted; the drawn Delete is locked for both, a forged post is
        // refused here.
        $own_account = pg_user_is_own_account($audit_user_id, $user['id']);
        $allow_delete = !$own_account && !(($user['role'] == 0) && ($role == 0) && pg_user_is_last_admin($audit_user_id));

        // if the user is allowed to be deleted
        if ($allow_delete == true) {
            // Each of its tables is handed over or deleted; until all have
            // their answer the question is shown and nothing below runs.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_tables_left.php');
            $tables_left = pg_user_tables_answered(array($audit_user_id), array(
                'action' => 'edit_user.php',
                'fields' => array('id' => $audit_user_id, 'submit_delete' => 'Delete', 'cancel_subscriptions' => $_POST['cancel_subscriptions'] ?? '', 'send_to' => $_REQUEST['send_to'] ?? ''),
                'button' => lang('Delete the user'),
                'back'   => 'edit_user.php?id=' . $audit_user_id,
            ));

            // The switch in the question: the subscriptions are cancelled
            // first, and the account stays when one of them goes on.
            $cancelled = array('cancelled' => 0, 'reason' => '', 'notes' => array());

            if (($_POST['cancel_subscriptions'] ?? '') === '1') {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_left_behind.php');
                $cancelled = pg_user_cancel_subscriptions(pg_subscription_operator_detail($user), pg_user_running_subscription_ids($audit_user_id));

                foreach ($cancelled['notes'] as $cancel_note) {
                    $liveform_view_users->add_warning(h($cancel_note));
                }

                if ($cancelled['reason'] !== '') {
                    $liveform_view_users->add_error(h(pg_user_cancel_refused_text($deleted_username, $cancelled)));
                    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($_REQUEST['send_to'] ?? '', PATH . SOFTWARE_DIRECTORY . '/view_users.php'));
                    exit();
                }
            }

            $tables_handed = pg_user_tables_hand_over($tables_left['answer'], $tables_left['tables'], (int) $user['id'], (string) $_SESSION['sessionusername']);
            $closed = pg_user_delete($audit_user_id, (int) $user['id']);
            $tables_deleted = pg_user_tables_delete($tables_left['answer'], $tables_left['tables'], (string) $_SESSION['sessionusername']);

            log_activity(lang(array('string'=>'user ({var:1}) was deleted','vars'=>$deleted_username)), $_SESSION['sessionusername']);
            
            $liveform_view_users->add_notice(lang('The user has been deleted.'));

            $tables_text = pg_user_tables_done_text(count($tables_handed), $tables_deleted, $tables_left['to_name']);

            if ($tables_text !== '') {
                $liveform_view_users->add_notice(h($tables_text));
            }

            if ($cancelled['cancelled'] > 0) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_left_behind.php');
                $liveform_view_users->add_notice(h(pg_user_cancelled_text($cancelled['cancelled'])));
            }

            // Its flows switched off and its scheduled messages cancelled.
            if ($closed !== '') {
                $liveform_view_users->add_notice(h($closed));
            }
            
            // If there is a send to value then send user back to that screen
            if ((isset($_REQUEST['send_to']) == TRUE) && ($_REQUEST['send_to'] != '')) {
                header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path(($_REQUEST['send_to'] ?? '')));
                
            // else send user to the default view
            } else {
                header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_users.php');
            }
            exit();
            
		// else user is not allowed to be deleted, so output error
        } else {
            $liveform_view_users->add_notice($own_account
                ? h(pg_user_own_account_delete_message())
                : lang('The user may not be deleted because it is the only administrator.'));
            
            // If there is a send to value then send user back to that screen
            if ((isset($_REQUEST['send_to']) == TRUE) && ($_REQUEST['send_to'] != '')) {
                header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path(($_REQUEST['send_to'] ?? '')));
                
            // else send user to the default view
            } else {
                header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_users.php');
            }
            exit();
        }

    // else the user is being edited
    } else {

        // Only a whole number from 0 to 3 is a role: text such as 'abc'
        // would cast to 0 (administrator). The last administrator's role
        // cards are disabled and post nothing, which keeps the stored role.
        if (isset($_POST['role'])) {
            $_POST['role'] = pg_user_form_role($_POST['role']);

            if ($_POST['role'] === null) {
                log_activity(lang('access denied because user does not have access to set the requested role for a user'), $_SESSION['sessionusername']);
                output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
            }
        }

        // A role at or above the editor's own is refused, and so is a save
        // without a role, except to an administrator (the last
        // administrator's form posts no role).
        if (!pg_user_role_writable($user['role'], $_POST['role'] ?? null)) {
            log_activity(lang('access denied because user does not have access to set the requested role for a user'), $_SESSION['sessionusername']);
            output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        // A field of the account nobody changed here stands for what is
        // stored now, in the checks and in everything the save sets off.
        $stored_names = pg_user_form_opened_row($audit_user_id);
        $_POST = pg_user_form_posted_names($_POST, $stored_names);

        // The save writes every right anew, so it is refused when they are no
        // longer the ones the screen opened with. A form without the field
        // (opened before it existed) saves as before.
        $rights_was = $_POST['rights_was'] ?? null;

        if (is_string($rights_was) && ($rights_was !== pg_user_form_stored_rights_digest($audit_user_id))) {
            $liveform->mark_error('rights_changed', lang('The role or the rights of this user changed while the screen was open. Nothing was saved: check them and save again.'));
        }

        // Points out of range and texts longer than their column, a blank
        // username, an invalid e-mail address, or one another account
        // already uses, where this save changes it: the form opens again with
        // the error and what was sent.
        foreach (pg_user_form_field_problems($_POST) as $field => $field_problem) {
            $liveform->mark_error($field, pg_user_form_field_problem_message($field, $field_problem));
        }

        if (!$liveform->check_form_errors()) {
            $problem = pg_user_write_problem($_POST['username'], $_POST['email'], $audit_user_id, pg_user_form_names_to_check($_POST, $stored_names));

            if ($problem !== '') {
                $liveform->mark_error(($problem === 'email_invalid' || $problem === 'email_taken') ? 'email' : 'username',
                    h(pg_user_write_problem_message($problem)) . '.');
            }
        }

        if ($liveform->check_form_errors()) {
            $liveform->add_fields_to_session();

            if ($liveform->check_field_error('rights_changed')) {
                $liveform->assign_field_value('rights_changed', '1');
            }

            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_user.php?' . http_build_query(array_filter(array(
                'id' => (string) $audit_user_id,
                'send_to' => (string) ($_REQUEST['send_to'] ?? '')), 'strlen')));
            exit();
        }

        // A checked private folder whose date is not one stops here, before
        // anything is written; a date already gone is named after the save.
        $past_expiry_folders = pg_user_form_check_expiry_dates($_POST, $audit_user_id);
        $rights_left_out = pg_user_form_rights_left_out($audit_user_id, $_POST['role'] ?? db_value("SELECT user_role FROM user WHERE user_id = '" . $audit_user_id . "'"), $_POST, $user);

        $username = $_POST['username'];

        $was_in_panel = pg_panel_entry_open($audit_user_id);
        $was_disabled = pg_user_id_is_disabled($audit_user_id);
        $was_email = (string) db_value("SELECT user_email FROM user WHERE user_id = '" . $audit_user_id . "'");

        pg_user_update($audit_user_id, $_POST, array('id' => $user['id'], 'role' => $user['role']));

        // A member of the site raised to the panel starts, as a new account
        // does, with the notifications kept so far read: none of them waited
        // for this person.
        if (!$was_in_panel && pg_panel_entry_open($audit_user_id)) {
            include_once(dirname(__FILE__) . '/includes/notifications.php');
            pg_notification_seed_user($audit_user_id);
        }

        // The session keeps its own copy of the username from sign-in; the
        // greeting, the account menu, the Site Log and the developer lock
        // read it, so a rename of your own account must update it here.
        if ($audit_user_id === (int) USER_ID) {
            $_SESSION['sessionusername'] = (string) $username;
        }

        log_activity(lang(array('string'=>'user ({var:1}) was modified','vars'=>$username)), $_SESSION['sessionusername']);

        // A save that disabled the account says in the same notice what stops
        // meanwhile and where its address still gets the site's e-mails.
        $disabled_text = '';
        $disabled_link = '';

        if (!$was_disabled && pg_user_id_is_disabled($audit_user_id)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_left_behind.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_recipients.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_held.php');
            $disabled_left = pg_user_left_behind($audit_user_id);
            $disabled_text = pg_user_disabled_text($disabled_left, pg_mail_recipients_left(array($_POST['email'])));
            $disabled_link = pg_user_bookings_link($audit_user_id);
            $hand_over_way = pg_user_held_ways($audit_user_id, $disabled_left, $user)['hand_over'];

            if ($hand_over_way !== '') {
                $disabled_link .= (($disabled_link !== '') ? ' · ' : '') . '<a href="' . h($hand_over_way) . '">' . h(lang('Hand over the work')) . '</a>';
            }
        }

        // Another address on another person's account: the ways in it keeps.
        $ways_in_notice = pg_user_ways_in_notice($audit_user_id, $user, $was_email, $_POST['email']);

        // What the save says, on the screen the person is sent to: the users
        // list, or the contact that Create Contact opens.
        $say_saved = function ($screen) use ($disabled_text, $disabled_link, $past_expiry_folders, $rights_left_out, $audit_user_id, $ways_in_notice) {
            $screen->add_notice(lang('The user has been saved.') . (($disabled_text !== '') ? ' ' . h($disabled_text) : '') . (($disabled_link !== '') ? ' ' . $disabled_link : ''));

            if ($ways_in_notice !== '') {
                $screen->add_warning($ways_in_notice);
            }

            if ($past_expiry_folders) {
                $screen->add_warning(pg_user_form_past_expiry_warning($past_expiry_folders));
            }

            if ($rights_left_out) {
                $screen->add_warning(pg_user_form_rights_left_out_warning());
            }

            // A right with nothing chosen for it, or a start page the user cannot
            // view, was saved as asked and opens nothing yet.
            foreach (pg_user_rights_warnings($audit_user_id) as $rights_warning) {
                $screen->add_warning(h($rights_warning));
            }
        };

        // Create Contact is a submit of this form: the edits above are saved
        // first, with every check of this branch, and only then is the
        // contact created and opened, so nothing typed is dropped.
        if (($_POST['submit_create_contact'] ?? '') == 'Create Contact') {
            $result = db_q("SELECT user_email, user_contact FROM user WHERE user_id = ?", array((string) ($_POST['id'] ?? ''))) or output_error('Query failed.');
            $saved_user = mysqli_fetch_assoc($result);
            $contact_id = (int) ($saved_user['user_contact'] ?? 0);

            // A second press (Back, then the button again) opens the contact
            // the first one created instead of creating another.
            $result = db_q("SELECT COUNT(*) AS found FROM contacts WHERE id = ?", array((string) $contact_id)) or output_error('Query failed.');
            $contact_found = (int) (mysqli_fetch_assoc($result)['found'] ?? 0);

            // Nobody was asked for an opt-in, so the new contact starts opted
            // out; a refusal of the address reaches all of its contacts.
            if (($contact_id < 1) || ($contact_found < 1)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_own_contact.php');
                $contact_id = pg_user_contact_make($audit_user_id, (string) ($saved_user['user_email'] ?? ''), (int) $user['id']);

                if ($contact_id < 1) {
                    output_error('Query failed.');
                }
            }

            $say_saved(new liveform('edit_contact'));

            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_contact.php?id=' . $contact_id . '&send_to=' . urlencode((string) ($_POST['current_url'] ?? '')));
            exit();
        }

        // So is "Give this account its own contact", which opens the new
        // contact to be filled in.
        if (isset($_POST['submit_own_contact'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_own_contact.php');
            $own_contact = pg_user_own_contact_give($audit_user_id, (int) $user['id']);

            if ($own_contact['contact_id'] > 0) {
                log_activity(lang(array(
                    'string' => 'user ({var:1}) was given a contact of its own: contact #{var:2} was left, contact #{var:3} was created',
                    'vars'   => array($own_contact['username'], $own_contact['left_contact_id'], $own_contact['contact_id']))), $_SESSION['sessionusername']);

                $say_saved(new liveform('edit_contact'));

                header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_contact.php?id=' . $own_contact['contact_id'] . '&send_to=' . urlencode((string) ($_POST['current_url'] ?? '')));
                exit();
            }

            $liveform_view_users->add_warning(h(lang('No contact was created: no other account has this account\'s contact.')));
        }

        $say_saved($liveform_view_users);

        // If there is a send to value then send user back to that screen
        if ((isset($_REQUEST['send_to']) == TRUE) && ($_REQUEST['send_to'] != '')) {
            header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path(($_REQUEST['send_to'] ?? '')));
            
        // else send user to the default view
        } else {
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_users.php');
        }
        
        exit();
    }
}