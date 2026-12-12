<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The checks of the Accountant screen's "The accountant" row: who may invite
 * an accountant, what an invitation is refused for, the account it creates,
 * whose access may be renewed or removed, and the state each person and the
 * row show. Pure: the reads and writes are in includes/erp/accountant.php,
 * the screen is erp_accountant.php.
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
 * Whether an account may invite an accountant, send the invitation again or
 * remove the access: it must be able to add users (role 2 or above: a manager
 * creates role 3 users) and change ERP settings, and the site's schema must
 * carry the read-only right, or the invited account would get the whole ERP.
 *
 * @param int|string $role          the editor's role
 * @param bool       $can_settings  may change ERP settings (and is not read-only)
 * @param bool       $has_column    user.manage_erp_readonly exists
 * @return bool
 */
function erp_accountant_access_may_invite($role, $can_settings, $has_column)
{
    return is_numeric($role) && ((int) $role <= 2) && (bool) $can_settings && (bool) $has_column;
}

/**
 * What stops an invitation, or '': email_invalid, email_taken (a user already
 * has the address, as e-mail or username), name_long (over the column's 100
 * characters, counted as characters), name_taken (the name is another user's username or address).
 * The name is the account's username; left
 * blank, the address is.
 *
 * @param string     $name           trimmed
 * @param string     $email          trimmed
 * @param bool       $email_valid    validate_email_address() of $email
 * @param array|null $email_holder   the user holding the address (id, username), null for none
 * @param array|null $name_holder    the user holding the name, null for none
 * @return string
 */
function erp_accountant_access_invite_problem($name, $email, $email_valid, $email_holder, $name_holder)
{
    if (((string) $email === '') || !$email_valid || (strlen((string) $email) > 100)) {
        return 'email_invalid';
    }

    if (is_array($email_holder)) {
        return 'email_taken';
    }

    // The column counts characters: a name with Turkish letters takes more
    // bytes than characters.
    if (mb_strlen((string) $name, 'UTF-8') > 100) {
        return 'name_long';
    }

    if (((string) $name !== '') && is_array($name_holder)) {
        return 'name_taken';
    }

    return '';
}

/**
 * The fields pg_user_create() writes for an invited accountant: a user
 * (role 3) with the ERP and its read-only right and nothing else, named by
 * the name given or else by the address.
 *
 * @param string $name   trimmed
 * @param string $email  trimmed
 * @return array
 */
function erp_accountant_access_invite_fields($name, $email)
{
    return array(
        'username' => ((string) $name !== '') ? (string) $name : (string) $email,
        'email' => (string) $email,
        'role' => '3',
        'manage_erp' => '1',
        'manage_erp_readonly' => '1',
    );
}

/**
 * The fields the invitation sent again is mailed with: those of the first
 * invitation, so the mail's Login line names the Accountant screen
 * (pg_user_new_account_mail() asks erp_accountant_access_lands_on_screen()).
 *
 * @param array $row  user_username, user_email
 * @return array
 */
function erp_accountant_access_again_fields($row)
{
    return erp_accountant_access_invite_fields((string) ($row['user_username'] ?? ''), (string) ($row['user_email'] ?? ''));
}

/**
 * Whether a user row is one of the row's accountants: a user (role 3) with
 * the ERP and its read-only right. Only such an account is sent the
 * invitation again or loses the access, so the row never touches another.
 *
 * @param array|null $row  user_role, manage_erp, manage_erp_readonly
 * @return bool
 */
function erp_accountant_access_is_accountant($row)
{
    return is_array($row)
        && ((int) ($row['user_role'] ?? 0) === 3)
        && !empty($row['manage_erp'])
        && !empty($row['manage_erp_readonly']);
}

/**
 * A listed accountant's state: 'invited' while the set password link the
 * panel issued is not used yet, else 'access'.
 *
 * @param int $link_issued_at  pg_set_password_link_issued_at() of the account
 * @return string
 */
function erp_accountant_access_state($link_issued_at)
{
    return ((int) $link_issued_at > 0) ? 'invited' : 'access';
}

/**
 * The pill of a state: words and tone class. 'none' is the row with nobody.
 *
 * @param string $state  none, invited, access
 * @return array  array(words, tone)
 */
function erp_accountant_access_pill($state)
{
    if ($state === 'invited') {
        return array(lang('Invited'), 'pg-tone-amber');
    }

    if ($state === 'access') {
        return array(lang('Has access'), 'pg-tone-teal');
    }

    return array(lang('Not invited'), 'pg-tone-gray');
}

/**
 * The row's own state from its people's: nobody, 'none'; someone with access,
 * 'access'; else 'invited'.
 *
 * @param string[] $states
 * @return string
 */
function erp_accountant_access_row_state($states)
{
    $states = (array) $states;

    if (!$states) {
        return 'none';
    }

    return in_array('access', $states, true) ? 'access' : 'invited';
}

/**
 * The refusal of an invitation as HTML: an address or name a user already
 * has links to that user's Edit User screen.
 *
 * @param string     $problem  erp_accountant_access_invite_problem()
 * @param array|null $holder   id, username of the user holding it
 * @return string HTML
 */
function erp_accountant_access_problem_html($problem, $holder)
{
    if (($problem === 'email_taken') || ($problem === 'name_taken')) {
        $link = '';

        if (is_array($holder) && ((int) ($holder['id'] ?? 0) > 0)) {
            $link = ' <a href="' . h('edit_user.php?id=' . (int) $holder['id']) . '">' . h(lang(array('string' => 'Edit User: {var:1}', 'vars' => (string) ($holder['username'] ?? '')))) . '</a>';
        }

        return h(($problem === 'email_taken')
            ? lang('A user already has this e-mail address. Give that user the read-only right on Edit User instead.')
            : lang('A user already has this name. Choose another name, or leave it blank to use the e-mail address.')) . $link;
    }

    if ($problem === 'name_long') {
        return h(lang('The name can be at most 100 characters long.'));
    }

    return h(lang('Enter a valid e-mail address.'));
}

/**
 * Whether a user's first screen after the sign-in is the Accountant screen
 * instead of the dashboard: a user (role 3) whose only panel right is the
 * ERP's read-only one, the account an invitation creates. A right that is
 * switched off may be stored as false, 0, '' or 'no'.
 *
 * @param array|null $user          role and the rights, as validate_user() gives them
 * @param bool       $other_access  edit rights on folders, a walk-in desk or ad regions
 * @param bool       $erp_enabled   the ERP module is switched on
 * @return bool
 */
function erp_accountant_access_lands_on_screen($user, $other_access, $erp_enabled)
{
    if (!is_array($user) || !$erp_enabled || $other_access || !is_numeric($user['role'] ?? null) || ((int) $user['role'] !== 3)) {
        return false;
    }

    $on = function ($value) {
        return ($value === true) || ($value === 1) || ($value === '1') || ($value === 'yes');
    };

    if (!$on($user['manage_erp'] ?? 0) || !$on($user['manage_erp_readonly'] ?? 0)) {
        return false;
    }

    $other_rights = array('manage_calendars', 'manage_forms', 'manage_visitors', 'manage_contacts', 'manage_emails',
        'manage_ecommerce', 'manage_ecommerce_reports', 'manage_workspace', 'manage_packing');

    foreach ($other_rights as $right) {
        if ($on($user[$right] ?? 0)) {
            return false;
        }
    }

    return true;
}

/**
 * The Accountant screen's query for a period: the month when the period is
 * one whole month, else the two dates; the tab is Summary.
 *
 * @param string $from  Y-m-d
 * @param string $to    Y-m-d
 * @return string  without the leading '?'
 */
function erp_accountant_access_screen_query($from, $to)
{
    $from = (string) $from;
    $to = (string) $to;
    $start = strtotime($from);
    $whole_month = ($start !== false) && (substr($from, 8, 2) === '01') && ($to === date('Y-m-t', $start));

    return http_build_query($whole_month ? array('month' => substr($from, 0, 7)) : array('range' => 'dates', 'from' => $from, 'to' => $to));
}

/**
 * Whether a pack's e-mail goes to one of the row's accountants, who can open
 * the Accountant screen; anyone else has only the pack's link.
 *
 * @param string $to      the address the pack is sent to
 * @param array  $people  erp_accountant_access_people()
 * @return bool
 */
function erp_accountant_access_address_is_accountant($to, $people)
{
    $to = mb_strtolower(trim((string) $to));

    if ($to === '') {
        return false;
    }

    foreach ((array) $people as $person) {
        if (mb_strtolower(trim((string) ($person['email'] ?? ''))) === $to) {
            return true;
        }
    }

    return false;
}
