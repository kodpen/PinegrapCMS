<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Who enters the panel, and what a given right opens there: the ways into
 * the panel that no column of the user row carries (a record names the
 * person), whether an account is in the panel at all, and the rights and the
 * start page of a saved account that open nothing yet.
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
 * Whether a record on its own lets a User-role person into the panel: an
 * enabled booking staff row (Calendars > Bookings), a volunteer programme
 * they coordinate or an application programme they review. The checks are the
 * ones the main menu draws these entries by. False for roles 0-2, whose role
 * lets them in already.
 *
 * @param array $user id and role
 * @return bool
 */
function pg_panel_entry_by_record($user)
{
    if (!is_array($user) || ((int) ($user['role'] ?? 0) !== 3) || ((int) ($user['id'] ?? 0) <= 0)) {
        return false;
    }

    $person = array('id' => (int) $user['id'], 'role' => 3);

    return pg_menu_bookings_open($person)
        || pg_volunteer_coordinator($person['id'])
        || pg_application_review_member($person['id']);
}

/**
 * The columns of the user table that each open the panel to a User-role
 * person.
 *
 * @return string[]
 */
function pg_panel_entry_columns()
{
    return array(
        'user_manage_calendars', 'user_manage_forms', 'user_manage_visitors', 'user_manage_contacts',
        'user_manage_emails', 'user_manage_ecommerce', 'manage_ecommerce_reports', 'manage_erp',
        'manage_workspace', 'manage_packing',
    );
}

/**
 * Whether a user row's role or one of its columns opens the panel. Pure.
 *
 * @param array $row user_role and the pg_panel_entry_columns() the site has
 * @return bool
 */
function pg_panel_entry_by_row($row)
{
    if ((int) ($row['user_role'] ?? 3) < 3) {
        return true;
    }

    foreach (pg_panel_entry_columns() as $column) {
        if (in_array((string) ($row[$column] ?? ''), array('yes', '1'), true)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether an account is in the panel now: by its role, a right, a folder or
 * an ad region it edits, or a record that names it.
 *
 * @param int $user_id
 * @return bool
 */
function pg_panel_entry_open($user_id)
{
    $user_id = (int) $user_id;
    $row = ($user_id > 0) ? db_item("SELECT * FROM user WHERE user_id = '" . $user_id . "'") : array();

    if (!$row) {
        return false;
    }

    return pg_panel_entry_by_row($row)
        || no_acl_check($user_id)
        || pg_waiting_user_is_staff(array('id' => $user_id, 'role' => 3))
        || (count(get_items_user_can_edit('ad_regions', $user_id)) > 0);
}

/**
 * The rights of a User-role account that open nothing yet, as nothing is
 * chosen for them. Pure.
 *
 * @param array $rights calendars, contacts, forms: the right is on
 * @param array $chosen calendars, contacts, forms: how many calendars,
 *                      contact groups and folders to edit the account has
 * @return string[] of 'calendars', 'contacts', 'forms'
 */
function pg_user_empty_rights($rights, $chosen)
{
    $empty = array();

    foreach (array('calendars', 'contacts', 'forms') as $right) {
        if (!empty($rights[$right]) && ((int) ($chosen[$right] ?? 0) === 0)) {
            $empty[] = $right;
        }
    }

    return $empty;
}

/**
 * What the administrator reads after saving an account that has a right with
 * nothing chosen for it, or a start page it cannot open: one sentence each.
 *
 * @param int $user_id the saved account
 * @return string[] plain text
 */
function pg_user_rights_warnings($user_id)
{
    $user_id = (int) $user_id;
    $row = db_item("SELECT user_role, user_home, user_manage_calendars, user_manage_contacts, user_manage_forms FROM user WHERE user_id = '" . $user_id . "'");

    if (!$row || ((int) $row['user_role'] !== 3)) {
        return array();
    }

    $words = array(
        'calendars' => lang('Calendars is on, but no calendar is chosen: this user cannot open the calendars yet.'),
        'contacts' => lang('Contacts and Campaigns is on, but no contact group is chosen: this user cannot open the contacts yet.'),
        'forms' => lang('"Reach the data submitted through forms" is on, but no folder to edit is chosen: this user sees no form entries yet.'),
    );
    $warnings = array();

    $empty = pg_user_empty_rights(
        array(
            'calendars' => (CALENDARS == true) && ($row['user_manage_calendars'] === 'yes'),
            'contacts' => ($row['user_manage_contacts'] === 'yes'),
            'forms' => (FORMS === true) && ($row['user_manage_forms'] === 'yes'),
        ),
        array(
            'calendars' => db_value("SELECT COUNT(*) FROM users_calendars_xref WHERE user_id = '" . $user_id . "'"),
            'contacts' => db_value("SELECT COUNT(*) FROM users_contact_groups_xref WHERE user_id = '" . $user_id . "'"),
            'forms' => no_acl_check($user_id) ? 1 : 0,
        )
    );

    foreach ($empty as $right) {
        $warnings[] = $words[$right];
    }

    $page_name = pg_live_page_name($row['user_home']);

    if (($page_name !== '') && !pg_user_opens_page($user_id, (int) $row['user_home'])) {
        $warnings[] = pg_user_page_for_members((int) $row['user_home'])
            ? lang(array(
                'string' => 'The start page {var:1} is for members and this user has no membership that runs, so signing in passes it over until the membership runs.',
                'vars' => array($page_name),
            ))
            : lang(array(
                'string' => 'The start page {var:1} is in a private folder this user cannot view, so signing in passes it over. Give access to its folder or choose another start page.',
                'vars' => array($page_name),
            ));
    }

    return $warnings;
}

/**
 * Whether a page lies in a membership folder.
 *
 * @param int $page_id
 * @return bool
 */
function pg_user_page_for_members($page_id)
{
    return get_access_control_type((int) db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $page_id . "'")) === 'membership';
}

/**
 * Whether a User-role account may view a page now: one in a private folder
 * with access that runs, one in a membership folder with a membership that
 * runs (pg_membership_user_refusal(), the rule get_page.php asks) or the
 * right to edit the folder. The other folders open to every account.
 *
 * @param int $user_id
 * @param int $page_id
 * @return bool
 */
function pg_user_opens_page($user_id, $page_id)
{
    $folder_id = (int) db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $page_id . "'");

    $type = get_access_control_type($folder_id);

    if ($type === 'membership') {
        return pg_folder_edit_access($folder_id, (int) $user_id, 3) || (pg_membership_user_refusal($user_id) === '');
    }

    if ($type !== 'private') {
        return true;
    }

    $access = pg_folder_private_access($folder_id, (int) $user_id, 3);

    return ($access['access'] == true);
}

/**
 * The page a link chose as the start page of the account being opened
 * (do.php?action=set_start_page), when the visitor may open it now or with this
 * sign-up: a registration or guest folder opens to every account, a membership
 * folder to one whose contact has a membership that runs. 0 for none.
 *
 * @param int $contact_id the member's contact a membership sign-up belongs to
 * @return int
 */
function pg_sign_up_start_page_id($contact_id = 0)
{
    $page_id = (int) ($_SESSION['software']['start_page_id'] ?? 0);

    if ($page_id <= 0) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');

    if (pg_page_for_visitor($page_id, '', true) !== null) {
        return $page_id;
    }

    $page = db_item("SELECT page.page_folder, folder.folder_archived
        FROM page
        LEFT JOIN folder ON page.page_folder = folder.folder_id
        WHERE page.page_id = '" . $page_id . "'");
    $contact = ($page && ((int) $contact_id > 0) && !pg_page_put_away($page['page_folder'], $page['folder_archived']) && pg_user_page_for_members($page_id))
        ? db_item("SELECT member_id, expiration_date FROM contacts WHERE id = '" . (int) $contact_id . "'")
        : null;

    return ($contact && (pg_membership_refusal($contact['member_id'], $contact['expiration_date'], date('Y-m-d')) === '')) ? $page_id : 0;
}

/**
 * The name of the page an account starts on, for the address a sign-in goes
 * to and every link to it: '' when none is set, it was deleted, it lies in
 * the Recycle Bin, or it is in a private folder a User-role person cannot
 * open now. The stored start page is not touched, so access given again
 * brings it back.
 *
 * @param int $user_id
 * @param int $user_role
 * @param mixed $page_id the stored start page
 * @return string
 */
function pg_user_start_page_name($user_id, $user_role, $page_id)
{
    $page_name = pg_live_page_name($page_id);

    // The role of a manager or above opens every folder.
    if (($page_name === '') || ((int) $user_role < 3)) {
        return $page_name;
    }

    return pg_user_opens_page($user_id, $page_id) ? $page_name : '';
}

/**
 * Where an e-mail's Login line leads an account that has a start page: that
 * page, or My Account while the sign-in passes it over.
 *
 * @param int $user_id
 * @param int $user_role
 * @param int $page_id the start page
 * @return string a path from the site's root
 */
function pg_user_login_path($user_id, $user_role, $page_id)
{
    $page_name = pg_user_start_page_name($user_id, $user_role, $page_id);

    return ($page_name !== '')
        ? PATH . encode_url_path($page_name)
        : pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY);
}

/**
 * Notes, while a sign-in form is drawn, that the page it leads to is the
 * site's own choice and not one the visitor asked for. The visitor's session
 * keeps it through the second step or a provider's screen.
 *
 * @param int    $page_id the form's page after the sign-in, 0 for none
 * @param string $url     its address, as the form sends it
 * @param string $asked   the address the visitor asked for, '' for none
 * @return void
 */
function pg_sign_in_site_page_note($page_id, $url, $asked)
{
    if (((int) $page_id > 0) && ((string) $url !== '') && ((string) $asked !== (string) $url)) {
        $_SESSION['software']['sign_in_site_page'] = array('id' => (int) $page_id, 'url' => (string) $url);
    } else {
        unset($_SESSION['software']['sign_in_site_page']);
    }
}

/**
 * Whether the page a sign-in goes on to is the site's own choice and closed
 * to this account now, so that the sign-in passes it over like a start page.
 * A page the visitor asked for answers for itself.
 *
 * @param int    $user_id
 * @param int    $user_role
 * @param string $send_to
 * @return bool
 */
function pg_sign_in_site_page_closed($user_id, $user_role, $send_to)
{
    $page = $_SESSION['software']['sign_in_site_page'] ?? null;

    return is_array($page)
        && is_string($send_to)
        && ($page['url'] === $send_to)
        && (pg_user_start_page_name($user_id, $user_role, $page['id']) === '');
}
