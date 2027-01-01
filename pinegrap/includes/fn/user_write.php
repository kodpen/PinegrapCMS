<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The writes of a panel account: create, update and delete, with the checks
 * the user screens make before them (the role an editor may give, a username
 * and e-mail address that are free). add_user.php, edit_user.php and
 * delete_users.php call them, so every path that writes an account keeps the
 * same rules.
 *
 * $fields is shaped as the user form posts it: username, email, role,
 * home_page, badge, badge_label, reward_points, the right switches
 * (manage_contacts = 'yes', view_card_data = '1'...), set_page_type_<type>,
 * the access boxes (edit_<folder id>, view_<folder id>, menu_<id>...) and
 * contact_id. A field left out writes what an unticked box writes.
 *
 * Each function stops with output_error() on a failed query, as the screens
 * did; the caller writes its own site log line.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_number.php');

require_once(PG_FUNCTIONS_DIR . '/includes/user_permissions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/user_form.php');

/**
 * Whether an editor may give an account this role: an administrator any
 * role, anyone else only a role below their own. A role that is not there
 * (null) is refused to everyone but an administrator.
 *
 * @param int|string $editor_role
 * @param int|string|null $role
 * @return bool
 */
function pg_user_role_writable($editor_role, $role)
{
    return ($editor_role == 0) || ($editor_role < $role);
}

/**
 * The page types a user may be allowed to give a page, as the field names
 * after set_page_type_: the three that are always there, then those of the
 * modules that are on.
 *
 * @param bool $forms
 * @param bool $calendars
 * @param bool $ecommerce
 * @return string[]
 */
function pg_user_write_page_types($forms, $calendars, $ecommerce)
{
    $types = array('email_a_friend', 'folder_view', 'photo_gallery');

    if ($forms) {
        $types = array_merge($types, array('custom_form', 'custom_form_confirmation', 'form_list_view', 'form_item_view', 'form_view_directory'));
    }

    if ($calendars) {
        $types = array_merge($types, array('calendar_view', 'calendar_event_view'));
    }

    if ($ecommerce) {
        $types = array_merge($types, array(
            'catalog', 'catalog_detail', 'express_order', 'order_form', 'shopping_cart',
            'shipping_address_and_arrival', 'shipping_method', 'billing_information', 'order_preview', 'order_receipt'));
    }

    return $types;
}

/**
 * The page types of the modules switched on for this site.
 *
 * @return string[]
 */
function pg_user_write_site_page_types()
{
    return pg_user_write_page_types((FORMS == true), (CALENDARS == true), (ECOMMERCE == true));
}

/**
 * What stops a username and e-mail address from being written, or '':
 * username_required, email_invalid, username_taken, email_taken. A username
 * and an e-mail address share one namespace: either signs in, so neither may
 * be another account's username or address. $user_id is the account being
 * changed (0 for a new one), which may keep its own. $check names the values
 * to look at: a caller that writes only one of them back as stored leaves it
 * out.
 *
 * @param string $username  trimmed
 * @param string $email  trimmed
 * @param int $user_id
 * @param string[] $check  'username', 'email' or both
 * @return string
 */
function pg_user_write_problem($username, $email, $user_id = 0, $check = array('username', 'email'))
{
    $username = pg_email_one_spelling($username);
    $email = pg_email_one_spelling($email);
    $check_username = in_array('username', $check, true);
    $check_email = in_array('email', $check, true);

    if ($check_username && ((string) $username === '')) {
        return 'username_required';
    }

    if ($check_email && (validate_email_address($email) == false)) {
        return 'email_invalid';
    }

    $taken = function ($name) use ($user_id) {
        return "SELECT user_id FROM user WHERE ((" . pg_email_address_sql('user_username', $name) . ") OR (" . pg_email_address_sql('user_email', $name) . ")) AND (user_id != '" . (int) $user_id . "')";
    };

    if ($check_username) {
        $result = db_q($taken($username)) or output_error('Query failed.');

        if (mysqli_num_rows($result) > 0) {
            return 'username_taken';
        }
    }

    if ($check_email) {
        $result = db_q($taken($email)) or output_error('Query failed.');

        if (mysqli_num_rows($result) > 0) {
            return 'email_taken';
        }
    }

    return '';
}

/**
 * The sentence for a problem of pg_user_write_problem(), without a closing
 * full stop.
 *
 * @param string $problem
 * @return string
 */
function pg_user_write_problem_message($problem)
{
    switch ($problem) {
        case 'username_required':
            return lang(array('string' => '{var:1} is required', 'vars' => lang('Username')));
        case 'email_invalid':
            return lang(array('string' => '{var:1} is invalid', 'vars' => lang('The email address')));
        case 'username_taken':
            return lang('The username that you entered is already in use');
        case 'email_taken':
            return lang('The email address that you entered is already in use');
    }

    return '';
}

/**
 * Whether a contact record exists and the account already linked to it, for
 * pg_user_form_contact_problem(): 'found' => bool, 'username' => the linked
 * account's username, null when none. A contact has one account at most:
 * membership, the contact's user card and the user lookups read one.
 *
 * @param mixed $contact_id
 * @return array
 */
function pg_user_contact_holder($contact_id)
{
    $contact_id = (is_scalar($contact_id) && ctype_digit((string) $contact_id)) ? (string) (int) $contact_id : '0';

    $found = (db_value("SELECT COUNT(*) FROM contacts WHERE id = '" . e($contact_id) . "'") > 0);

    $result = db_q("SELECT user_username FROM user WHERE user_contact = ? ORDER BY user_id LIMIT 1", array($contact_id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    return array('found' => $found, 'username' => $row ? (string) $row['user_username'] : null);
}

/**
 * Whether no other enabled administrator than this account is left: such an
 * account keeps its role and is not deleted, or nobody could reach the
 * administrator-only screens.
 *
 * @param int $user_id
 * @return bool
 */
function pg_user_is_last_admin($user_id)
{
    $result = db_q(
        "SELECT user_id
        FROM user
        WHERE
            (user_role = '0')
            AND (user_id != ?)" . pg_user_enabled_sql(),
        array((string) (int) $user_id)) or output_error('Query failed.');

    return (mysqli_num_rows($result) == 0);
}

/**
 * Whether this account is the editor's own. One's own account is never
 * deleted from the panel (Edit User, Delete Selected) nor changed or deleted
 * by an application (the /users API), whatever other administrators exist.
 * Pure.
 *
 * @param int $user_id
 * @param int $editor_id
 * @return bool
 */
function pg_user_is_own_account($user_id, $editor_id)
{
    return ((int) $user_id > 0) && ((int) $user_id === (int) $editor_id);
}

/**
 * Why Edit User's Delete is locked on one's own account. Not escaped.
 *
 * @return string
 */
function pg_user_own_account_delete_message()
{
    return lang('You cannot delete your own account.');
}

/**
 * The line Delete Selected shows for one's own row, which it skips while it
 * deletes the others. Escaped.
 *
 * @param string $username
 * @return string
 */
function pg_user_own_account_skipped_message($username)
{
    return h(lang(array('string' => '{var:1} was not deleted: you cannot delete your own account.', 'vars' => array((string) $username))));
}

/**
 * Creates an account with a random password nobody is told (the user sets
 * their own through the set password link), its access records and its
 * audit line. The caller has checked the role (pg_user_role_writable()) and
 * the username and e-mail address (pg_user_write_problem()).
 *
 * @param array $fields
 * @param int $editor_id  The account that creates it
 * @return array  'id' => the new account
 */
function pg_user_create($fields, $editor_id)
{
    $random_password = get_random_string(array(
        'type' => 'lowercase_letters',
        'length' => 10));

    $sql_set_page_type_columns = '';
    $sql_set_page_type_values = '';

    foreach (pg_user_write_site_page_types() as $type) {
        $sql_set_page_type_columns .= " user_set_page_type_" . $type . ",";
        $sql_set_page_type_values .= " '" . escape($fields['set_page_type_' . $type] ?? '') . "',";
    }

    // Modern password hash plus the algo stamp; see pg_password_insert_fragments().
    $sql_password = pg_password_insert_fragments($random_password);

    // The workspace rights, when their columns exist.
    $sql_ws_columns = pg_user_permission_ws_sql('columns', $fields);
    $sql_ws_values = pg_user_permission_ws_sql('values', $fields);

    // The ERP's read-only right, when its column exists.
    $sql_erp_readonly_column = pg_user_erp_readonly_sql('columns', $fields);
    $sql_erp_readonly_value = pg_user_erp_readonly_sql('values', $fields);

    // The "Packing only" right, when its column exists.
    $sql_packing_column = pg_user_packing_sql('columns', $fields);
    $sql_packing_value = pg_user_packing_sql('values', $fields);

    // "May use assistants", when the form drew it; else the column's
    // default, on.
    $sql_assistants_column = pg_user_permission_assistants_sql('columns', $fields);
    $sql_assistants_value = pg_user_permission_assistants_sql('values', $fields);

    $user_id = pg_user_insert(
        "user_username,
            user_email,
            user_password,
            {$sql_password['algo_column']}
            user_role,
            user_home,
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
            $sql_erp_readonly_column
            $sql_packing_column
            $sql_assistants_column
            $sql_ws_columns
            user_set_offline_payment,
            user_publish_calendar_events,
            $sql_set_page_type_columns
            selected_appmenu_items_array,
            user_contact,
            user_timestamp,
            user_user",
        "'" . escape(pg_email_one_spelling($fields['username'] ?? '')) . "',
            '" . escape(pg_email_one_spelling($fields['email'] ?? '')) . "',
            " . $sql_password['password'] . ",
            {$sql_password['algo_value']}
            '" . escape($fields['role'] ?? '') . "',
            '" . (int) ($fields['home_page'] ?? 0) . "',
            '" . escape($fields['badge'] ?? '') . "',
            '" . escape($fields['badge_label'] ?? '') . "',
            '" . (int) pg_user_form_reward_points($fields['reward_points'] ?? null) . "',
            '" . escape($fields['manage_contacts'] ?? '') . "',
            '" . escape($fields['manage_visitors'] ?? '') . "',
            '" . escape($fields['create_pages'] ?? '') . "',
            '" . escape($fields['delete_pages'] ?? '') . "',
            '" . escape($fields['manage_forms'] ?? '') . "',
            '" . escape($fields['manage_calendars'] ?? '') . "',
            '" . escape($fields['manage_emails'] ?? '') . "',
            '" . escape($fields['manage_ecommerce'] ?? '') . "',
            '" . escape($fields['view_card_data'] ?? '') . "',
            '" . e($fields['manage_ecommerce_reports'] ?? '') . "',
            '" . e($fields['manage_erp'] ?? '') . "',
            '" . e($fields['manage_erp_cash'] ?? '') . "',
            '" . e($fields['manage_erp_settings'] ?? '') . "',
            $sql_erp_readonly_value
            $sql_packing_value
            $sql_assistants_value
            $sql_ws_values
            '" . escape($fields['set_offline_payment'] ?? '') . "',
            '" . escape($fields['publish_calendar_events'] ?? '') . "',
            $sql_set_page_type_values
            'default',
            " . pg_user_contact_sql($fields['contact_id'] ?? '') . ",
            UNIX_TIMESTAMP(),
            '" . (int) $editor_id . "'");

    // Offers that ask for a new customer read the creation date; user_timestamp
    // is rewritten on every save and cannot answer that.
    pg_user_created_stamp($user_id);

    // A new account starts with the notification history already read. Read
    // state is per person, so without this the first sign-in opens onto every
    // announcement the site has ever made, none of it theirs to act on.
    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
    pg_notification_seed_user($user_id);

    // A new account's password is as old as the account. Written after the
    // INSERT rather than inside it so the column list stays valid on a schema
    // that predates the 2026.4.4 step.
    if (pg_user_has_password_changed_at()) {
        db("UPDATE user SET user_password_changed_at = UNIX_TIMESTAMP() WHERE user_id = '" . e($user_id) . "'");
    }

    pg_user_form_save_access($user_id, $fields['role'] ?? 3, $fields, false, array('id' => (int) $editor_id));

    pg_audit_record('create', 'user', $user_id);

    return array('id' => $user_id);
}

/**
 * Sends a new account its "New Account" mail: the single-use set password
 * link and, when the account reaches the panel or has a start page, where to
 * sign in. The mail never carries a password. An account that reaches the
 * panel reads it in the panel's language, anyone else in the site's.
 *
 * @param int $user_id
 * @param array $fields  As the account was created
 * @return array  'sent' => bool, 'set_password_url' => the link, '' when none was issued
 */
function pg_user_new_account_mail($user_id, $fields)
{
    $login_url = '';
    $panel = false;

    // An administrator, designer or manager, a user with edit rights or a
    // panel right is sent to the panel; anyone else to their start page.
    if (
        (($fields['role'] ?? 3) < 3)
        || (no_acl_check($user_id) == true)
        || (($fields['manage_calendars'] ?? '') == 'yes')
        || (($fields['manage_forms'] ?? '') == 'yes')
        || (($fields['manage_visitors'] ?? '') == 'yes')
        || (($fields['manage_contacts'] ?? '') == 'yes')
        || (($fields['manage_emails'] ?? '') == 'yes')
        || (($fields['manage_ecommerce'] ?? '') == 'yes')
        || ($fields['manage_ecommerce_reports'] ?? '')
        || ($fields['manage_erp'] ?? '')
        || ($fields['manage_workspace'] ?? '')
        || ($fields['manage_packing'] ?? '')
        || (count(get_items_user_can_edit('ad_regions', $user_id)) > 0)
    ) {
        // The link leaves the request in an e-mail, so it is built from the
        // configured host name rather than the Host header of this request.
        // An invited accountant, whose only panel right is the ERP's read-only
        // one, is sent to the Accountant screen; signed out, it asks for the
        // sign-in and opens after it.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_accountant_access.php');

        $screen = erp_accountant_access_lands_on_screen(
            $fields,
            (no_acl_check($user_id) == true) || (count(get_items_user_can_edit('ad_regions', $user_id)) > 0),
            defined('ERP_ENABLED') && ERP_ENABLED
        ) ? 'erp_accountant.php' : '';

        $panel = true;
        $login_url = URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/' . $screen;

    } elseif (!empty($fields['home_page'])) {
        $login_url = URL_SCHEME . HOSTNAME_SETTING . pg_user_login_path($user_id, $fields['role'] ?? 3, $fields['home_page']);
    }

    // The link works for whoever reads it, so the e-mail is 'secret': a
    // failed delivery keeps its body out of the activity log and the
    // delivery-failed notice.
    $set_password_url = pg_set_password_link_issue($user_id) ? pg_set_password_link($user_id) : '';

    $build = function () use ($fields, $set_password_url, $login_url) {
        $login = ($login_url !== '') ? lang('Login') . ':' . "\n" . $login_url . "\n" : '';

        return array(lang('New Account'), pg_new_user_email_body($fields['email'] ?? '', $set_password_url, $login));
    };
    list($subject, $body) = $panel ? pg_staff_lang($build) : pg_site_lang($build);

    $sent = (bool) email(array(
        'to' => $fields['email'] ?? '',
        'from_name' => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject' => $subject,
        'body' => $body,
        'secret' => true));

    return array('sent' => $sent, 'set_password_url' => $set_password_url);
}

/**
 * Saves an existing account as the edit screen does: username, e-mail,
 * start page, badge, reward points, the rights and page types, and the role
 * (unless it is the last administrator's, or no role was given). The rights
 * of a module that is off, and the password hint while hints are off, are
 * left as stored. The "Account enabled" switch is written only when
 * account_enabled_drawn is set and pg_user_form_may_disable() allows it;
 * an account switched off loses its remembered devices. A new e-mail address
 * goes to the account's coming bookings as well, the old one is told and the
 * account's sessions end (pg_account_address_changed()). The access records
 * are replaced unless $save_access is false (the API, whose fields carry no
 * folder or item boxes). The caller has checked that the editor reaches the account,
 * the role (pg_user_role_writable()) and the username and e-mail address
 * (pg_user_write_problem()).
 *
 * @param int $user_id
 * @param array $fields
 * @param array $editor  'id' and 'role' of the account that saves
 * @param bool $save_access  Replace the folder and item access records
 * @return int  The role the account is saved with
 */
function pg_user_update($user_id, $fields, $editor, $save_access = true)
{
    $user_id = (int) $user_id;

    $result = db_q("SELECT user_role, user_username, user_email FROM user WHERE user_id = ?", array((string) $user_id)) or output_error('Query failed.');
    $stored = mysqli_fetch_assoc($result) ?: array('user_role' => null, 'user_username' => null, 'user_email' => null);
    $role = $stored['user_role'];

    // The last administrator keeps the role. The screen's role cards are
    // disabled then and post nothing; an empty role must not reach the
    // column, where a lenient server would store it as 0.
    $allow_role_change = !(($editor['role'] == 0) && ($role == 0) && pg_user_is_last_admin($user_id));

    if ($allow_role_change && isset($fields['role'])) {
        $sql_role = " user_role = '" . escape($fields['role']) . "',";
        $saved_role = (int) $fields['role'];
    } else {
        $sql_role = "";
        $saved_role = (int) $role;
    }

    // The optional modules' rights and the password hint, written only when
    // their rows are drawn (the same checks as the screen): a row that is not
    // drawn posts nothing, and writing its column would take the right away
    // while the module or hints are switched off.
    $sql_module_rights = '';

    $module_columns = pg_user_form_module_columns(array(
        'password_hint'   => (PASSWORD_HINT == true),
        'forms'           => (FORMS == true),
        'calendars'       => (CALENDARS == true),
        'ecommerce'       => (ECOMMERCE == true),
        'offline_payment' => (ECOMMERCE_OFFLINE_PAYMENT == true),
        'erp'             => (defined('ERP_ENABLED') && ERP_ENABLED),
    ));

    foreach ($module_columns as $column => $field) {
        $sql_module_rights .= " " . $column . " = '" . escape($fields[$field] ?? '') . "',";
    }

    $sql_set_page_types = '';

    foreach (pg_user_write_site_page_types() as $type) {
        $sql_set_page_types .= " user_set_page_type_" . $type . " = '" . escape($fields['set_page_type_' . $type] ?? '') . "',";
    }

    // The workspace rights, when their row is drawn.
    $sql_ws_rights = (pg_user_permission_ws_available() ? pg_user_permission_ws_sql('set', $fields) : '');

    // The ERP's read-only right, when the ERP row is drawn and the column
    // exists.
    $sql_erp_readonly = ((defined('ERP_ENABLED') && ERP_ENABLED) ? pg_user_erp_readonly_sql('set', $fields) : '');

    // The "Packing only" right, when its row is drawn (the store is on) and
    // the column exists.
    $sql_packing = ((ECOMMERCE == true) ? pg_user_packing_sql('set', $fields) : '');

    // "May use assistants", when the form drew it (any role's form does);
    // a write that did not draw it keeps the stored value.
    $sql_assistants = pg_user_permission_assistants_sql('set', $fields);

    // Switched off, the account is stamped once (one already disabled keeps
    // its date); switched on, the stamp is cleared.
    $sql_disabled = '';
    $disabling = false;

    if (pg_user_has_disabled_at() && isset($fields['account_enabled_drawn'])
        && pg_user_form_may_disable($user_id, $editor['id'])) {
        if (($fields['account_enabled'] ?? '') === '1') {
            $sql_disabled = " user_disabled_at = 0,";
        } else {
            $sql_disabled = " user_disabled_at = IF(user_disabled_at = 0, UNIX_TIMESTAMP(), user_disabled_at),";
            $disabling = !pg_user_id_is_disabled($user_id);
        }
    }

    // The only write to the user row in this save; the rest go to the
    // access lists.
    $audit_before = pg_audit_fetch('user', $user_id);

    // Read before the write, which takes the proof away.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_address_changed.php');
    $address_proven = pg_email_account_proven($user_id);

    // In the team before the save: an account the save takes out of it
    // (disabled, or a role without the Workspace) passes on the channels it
    // owns afterwards.
    $was_in_team = pg_user_ws_in_team($user_id);

    // A save that does not touch the name or address leaves them and what
    // hangs on them as they are: one written again would take today's spelling
    // and count as new. A new address ends a pending reset link that went to
    // the old one (pg_user_reset_link_clear_sql()).
    $sql_names = '';

    if (($stored['user_username'] === null) || ((string) ($fields['username'] ?? '') !== (string) $stored['user_username'])) {
        $sql_names .= "user_username = '" . escape(pg_email_one_spelling($fields['username'] ?? '')) . "', ";
    }

    if (($stored['user_email'] === null) || ((string) ($fields['email'] ?? '') !== (string) $stored['user_email'])) {
        $sql_names .= pg_user_reset_link_clear_sql($fields['email'] ?? '') . " user_email = '" . escape(pg_email_one_spelling($fields['email'] ?? '')) . "',";
    }

    $query =
        "UPDATE user
        SET
            $sql_names
            $sql_role
            $sql_disabled
            user_home = '" . (int) ($fields['home_page'] ?? 0) . "',
            user_badge = '" . escape($fields['badge'] ?? '') . "',
            user_badge_label = '" . escape($fields['badge_label'] ?? '') . "',
            " . pg_credit_points_staff_sql($fields['reward_points'] ?? null, $fields['reward_points_original'] ?? null) . "
            user_manage_contacts = '" . escape($fields['manage_contacts'] ?? '') . "',
            user_manage_visitors = '" . escape($fields['manage_visitors'] ?? '') . "',
            user_create_pages = '" . escape($fields['create_pages'] ?? '') . "',
            user_delete_pages = '" . escape($fields['delete_pages'] ?? '') . "',
            user_manage_emails = '" . escape($fields['manage_emails'] ?? '') . "',
            $sql_module_rights
            $sql_erp_readonly
            $sql_packing
            $sql_assistants
            $sql_ws_rights
            $sql_set_page_types
            user_user = '" . (int) $editor['id'] . "',
            user_timestamp = UNIX_TIMESTAMP()
        WHERE user_id = '" . $user_id . "'";
    mysqli_query(db::$con, $query) or output_error('Query failed.');

    pg_audit_record('update', 'user', $user_id, $audit_before);

    // The account's coming bookings are mailed at its new address.
    pg_email_move_bookings($user_id, $stored['user_email'], $fields['email'] ?? '');
    pg_account_address_changed($user_id, $stored['user_email'], $fields['email'] ?? '', $address_proven);

    if ($was_in_team && !pg_user_ws_in_team($user_id)) {
        ws_channels_user_left_team($user_id, (int) $editor['id']);
    }

    // A disabled account keeps no remembered device: its tokens are retired
    // with the switch, as a password reset retires them.
    if ($disabling) {
        pg_auth_token_revoke_user($user_id);
    }

    if ($save_access) {
        pg_user_form_save_access($user_id, $saved_role, $fields, true, array('id' => (int) $editor['id']));
    }

    return $saved_role;
}

/**
 * Is this account in the Workspace's team now? Loads the module when the
 * site has its tables; false without them.
 *
 * @param int $user_id
 * @return bool
 */
function pg_user_ws_in_team($user_id)
{
    return pg_user_ws_load() && ws_user_in_team_now((int) $user_id);
}

/**
 * Loads the Workspace module for an account's save or deletion, when the
 * site has its tables.
 *
 * @return bool loaded
 */
function pg_user_ws_load()
{
    if (!is_file(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    return ws_ready() && pg_schema_has('ws_channel_members');
}

/**
 * The writes that close a deleted account's doors which open without a
 * sign-in and name it by its id: its application keys (left without an
 * owner, as "Owner unavailable" already shows them), its calendar address
 * and its browsers' notifications; and those that take the Workspace rows
 * only it had: its profile, its assistant memory, its inbox, what it read,
 * hid, chose and is
 * reminded of, its place in departments, what was shared with it and the
 * holiday calendars it subscribed to, and what it allowed an assistant for
 * good, for itself, a channel or the site. None of them outlives the account.
 * Keyed by the table each needs. Pure.
 *
 * @param int $user_id
 * @return array table => query
 */
function pg_user_doors_close_queries($user_id)
{
    $id = (int) $user_id;
    $queries = array(
        'api_apps' => "UPDATE api_apps SET owner_user_id = 0 WHERE owner_user_id = '" . $id . "'",
    );

    foreach (array('ws_calendar_feeds', 'push_subscriptions', 'push_queue', 'ws_inbox', 'ws_mail_reads', 'ws_mail_reminders', 'ws_message_hides',
        'ws_assistant_memory_choices', 'ws_canvas_consents', 'ws_channel_memory', 'ws_department_members', 'ws_holiday_feeds', 'ws_profiles', 'ws_time_rates') as $table) {
        $queries[$table] = "DELETE FROM " . $table . " WHERE user_id = '" . $id . "'";
    }

    $queries['ws_standing_leaves'] = "DELETE FROM ws_standing_leaves WHERE user_id = '" . $id . "' OR given_by = '" . $id . "'";

    foreach (array('ws_flow_shares', 'ws_wtable_shares') as $table) {
        $queries[$table] = "DELETE FROM " . $table . " WHERE target_type = 'user' AND target_id = '" . $id . "'";
    }

    return $queries;
}

/**
 * Runs pg_user_doors_close_queries() on the tables and columns this site
 * has. Nothing for no account: a row with user_id 0 is the site's.
 *
 * @param int $user_id
 */
function pg_user_doors_close($user_id)
{
    if ((int) $user_id <= 0) {
        return;
    }

    foreach (pg_user_doors_close_queries($user_id) as $table => $query) {
        // Holiday calendars and the memory had no person at first.
        if (pg_schema_has($table) && (!in_array($table, array('ws_holiday_feeds', 'ws_channel_memory'), true) || pg_schema_has($table, 'user_id'))) {
            db($query);
        }
    }
}

/**
 * Deletes an account and everything that is only its own: sign-in tokens,
 * second factor and passkeys, linked identities, connected accounts, the
 * doors and Workspace rows of pg_user_doors_close_queries(), its
 * conversations with the assistants, the notes nobody else reads, favourites, back-in-stock requests, access records, address
 * book, messages and saved replies; open store credit is voided. The audit line keeps the row as it was. The caller has checked that the editor
 * reaches the account and that it is not the last administrator. It leaves
 * its Workspace channels as by leaving (ws_channels_user_deleted()).
 *
 * Its live flows are switched off and its waiting scheduled messages
 * cancelled (ws_gone_flows_user_deleted()).
 *
 * @param int $user_id
 * @param int $editor_id who deletes it; 0 for none
 * @return string what was closed with it, for the screen; plain text, '' for
 *                nothing
 */
function pg_user_delete($user_id, $editor_id = 0)
{
    $user_id = (int) $user_id;
    $id = (string) $user_id;

    // The account as it was, before anything that goes with it is removed.
    $audit_before = pg_audit_fetch('user', $user_id);

    // Sign-in tokens first: a token outliving its user is a row that still
    // names a user_id nobody owns any more, and the browser holding it keeps
    // presenting it on every request.
    pg_auth_token_revoke_user($user_id);

    // The second factor, its recovery codes and the account's passkeys go
    // with the account: MySQL 5.7 hands the highest id out again after a
    // restart, and a new account would inherit them.
    pg_mfa_reset($user_id);

    // The Microsoft and Apple identities go with the account.
    pg_signin_identities_forget($user_id);

    // Its own connected accounts (file picker, calendar, notes, MCP) are
    // ended and revoked: a later account given the same id must not use them.
    if (function_exists('pg_connect_forget_user')) {
        pg_connect_forget_user($user_id);
    }

    // So do its favourites and back-in-stock requests, and its likes of
    // comments, each liked comment counting one fewer, and of records.
    pg_wishlist_forget_user($user_id);
    pg_comment_likes_forget_user($user_id);
    pg_record_likes_forget_user($user_id);
    pg_stock_notify_forget_user($user_id);

    // The site's notifications to its browsers, and what it watched: a
    // watcher named by an account that is gone reaches nobody.
    pg_site_push_forget_user($user_id);
    db_q("DELETE FROM watchers WHERE user_id = ?", array($id));

    // Its comments stay under the name they were written with, but no longer
    // name the account: a later account given the same id would otherwise
    // be their writer, and could edit or delete them (comment_own.php).
    db_q("UPDATE comments SET created_user_id = 0 WHERE created_user_id = ?", array($id));

    // Nor is it named any longer on a Data table's site access.
    pg_data_site_forget_user($user_id);

    // Open store credit is voided with its note and audit line while the
    // account still exists: afterwards no screen could void it, and a
    // customer's card cannot be deleted from the gift card screen.
    if (function_exists('pg_credit_forget_user')) {
        pg_credit_forget_user($user_id);
    }

    // Course progress (lessons done, completions) is the member's alone: a
    // later account given the same id must not inherit it.
    if (function_exists('pg_course_forget_user')) {
        pg_course_forget_user($user_id);
    }

    // Out of its Workspace channels while its name can still be read: the
    // line names it in words, and a channel it owned passes on.
    $closed = '';

    if (pg_user_ws_load()) {
        // Its flows first: the channels it leaves are still named.
        $closed = ws_gone_flows_user_deleted($user_id, (int) $editor_id);
        // Its conversations with the assistants, which nobody else reads.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_talks.php');
        pg_privacy_own_talks_erase(array($user_id), true);
        ws_channels_user_deleted($user_id, (int) $editor_id);
    }

    // Its application keys, calendar address, browsers and own Workspace
    // rows: after the channels, as leaving reads its profile and can still
    // write a line for it.
    pg_user_doors_close($user_id);

    // The notes nobody else reads are deleted for good.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_notes.php');
    pg_privacy_own_notes_erase(array($user_id), true);

    db_q("DELETE FROM user WHERE user_id = ?", array($id)) or output_error('Query failed.');

    pg_audit_record('delete', 'user', $user_id, $audit_before);

    db_q("DELETE FROM aclfolder WHERE aclfolder_user = ?", array($id)) or output_error('Query failed.');
    db_q("DELETE FROM users_contact_groups_xref WHERE user_id = ?", array($id)) or output_error('Query failed.');
    db_q("DELETE FROM users_calendars_xref WHERE user_id = ?", array($id)) or output_error('Query failed.');
    db_q("DELETE FROM address_book WHERE user = ?", array($id)) or output_error('Query failed.');
    db_q("DELETE FROM users_ad_regions_xref WHERE user_id = ?", array($id)) or output_error('Query failed.');
    db_q("DELETE FROM users_common_regions_xref WHERE user_id = ?", array($id)) or output_error('Query failed.');
    db_q("DELETE FROM users_menus_xref WHERE user_id = ?", array($id)) or output_error('Query failed.');

    db("DELETE FROM users_messages_xref WHERE user_id = '" . $user_id . "'");

    // An import knows an author by this row: a later account given the same
    // id must not own the articles of the next upload.
    if (pg_schema_has('import_items', 'kind')) {
        db("DELETE FROM import_items WHERE kind = 'user' AND item_id = '" . $user_id . "'");
    }

    // A person's saved replies are theirs alone.
    if (pg_schema_has('ws_saved_replies')) {
        db("DELETE FROM ws_saved_replies WHERE user_id = '" . $user_id . "'");
    }

    // So are applications' answers to the person's / commands.
    if (pg_schema_has('ws_app_answers')) {
        db("DELETE FROM ws_app_answers WHERE user_id = '" . $user_id . "'");
    }

    // So do the highlights the person made on messages, for everyone and
    // for themselves.
    if (pg_schema_has('ws_highlights')) {
        db("DELETE FROM ws_highlights WHERE user_id = '" . $user_id . "'");
    }

    // A person's own plans go with the account, with the lines naming them,
    // and the account is taken off plans shared with it (personal_plans.php).
    if (is_file(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plans.php')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plans.php');
        ws_personal_plans_user_deleted((int) $user_id);
    }

    if (pg_schema_has('users_shared_components_xref')) {
        db("DELETE FROM users_shared_components_xref WHERE user_id = '" . $user_id . "'");
    }

    return $closed;
}
