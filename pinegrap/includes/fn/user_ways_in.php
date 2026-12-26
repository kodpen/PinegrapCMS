<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ways in an account keeps beside its password when somebody else gives
 * it another e-mail address: its sign-in providers, its passkeys and its
 * second step. The save of Edit User, POST /users/{id} and the Workspace's
 * change (includes/workspace/user_ways_in_line.php) name them; nothing is
 * removed until the button of the notice is pressed.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');

/**
 * What an account can be signed in to with beside its password.
 *
 * @param int $user_id
 * @return array 'providers' => provider keys, 'passkeys' => how many,
 *               'two_step' => an authenticator app is set
 */
function pg_user_ways_in($user_id)
{
    return array(
        'providers' => pg_signin_other_identities($user_id, ''),
        'passkeys'  => pg_passkey_count($user_id),
        'two_step'  => pg_mfa_table_exists() && pg_mfa_enabled($user_id),
    );
}

/**
 * The names of those ways in: a provider by its label, the passkeys by their
 * number, the second step as set. The address of a connected account is never
 * among them.
 *
 * @param array $ways pg_user_ways_in()
 * @return array of plain text, empty when there are none
 */
function pg_user_ways_in_names(array $ways)
{
    $names = array_map('pg_signin_provider_label', array_values((array) ($ways['providers'] ?? array())));
    $passkeys = (int) ($ways['passkeys'] ?? 0);

    if ($passkeys > 0) {
        $names[] = lang(array(
            'string' => '{var:1} passkey{suffix:1}',
            'vars'   => (string) $passkeys,
            'suffix' => ($passkeys === 1) ? '' : 's'));
    }

    if (!empty($ways['two_step'])) {
        $names[] = lang('two-step sign-in');
    }

    return $names;
}

/**
 * Why an editor may not remove an account's ways in, '' when they may. The
 * rule of the buttons in the "Sign-in and Sessions" drawer for another
 * person's account: an administrator any account, others only one below
 * their own role, and never the last way in of an account without a
 * password. One's own account is changed with those buttons alone. Pure.
 *
 * @param array $editor        'id' and 'role' of the person who presses
 * @param int   $user_id
 * @param mixed $user_role
 * @param int   $password_algo pg_password_row_algo(), 3 for no password set
 * @return string '', 'own', 'rights' or 'no_password'
 */
function pg_user_ways_in_refusal(array $editor, $user_id, $user_role, $password_algo)
{
    if (pg_user_is_own_account($user_id, $editor['id'])) {
        return 'own';
    }

    if (((int) $editor['role'] > 0) && ((int) $editor['role'] >= (int) $user_role)) {
        return 'rights';
    }

    return ((int) $password_algo === 3) ? 'no_password' : '';
}

/**
 * The account as this module reads it, null when there is none.
 *
 * @param int $user_id
 * @return array|null
 */
function pg_user_ways_in_account($user_id)
{
    $row = db_item("SELECT user_username, user_role, " . pg_password_select_columns() . " FROM user WHERE user_id = '" . (int) $user_id . "'");

    return (is_array($row) && $row) ? $row : null;
}

/**
 * What a save that gave an account another e-mail address says about the
 * ways in it keeps; '' for one's own account, for an address that did not
 * change (pg_email_given()) and for an account that has none.
 *
 * @param int    $user_id
 * @param mixed  $editor_id the account that saved
 * @param string $old       the address before the save
 * @param string $new       the address saved
 * @param bool   $before    said before the save, of an address it will change
 * @return string plain text
 */
function pg_user_ways_in_text($user_id, $editor_id, $old, $new, $before = false)
{
    if (pg_user_is_own_account($user_id, $editor_id) || !pg_email_given($old, $new)) {
        return '';
    }

    $names = pg_user_ways_in_names(pg_user_ways_in($user_id));
    $account = $names ? pg_user_ways_in_account($user_id) : null;

    if ($account === null) {
        return '';
    }

    return lang(array(
        'string' => $before
            ? 'The account {var:1} keeps its other ways in when its e-mail address changes: {var:2}.'
            : 'The e-mail address of {var:1} was changed, and the account keeps its other ways in: {var:2}.',
        'vars'   => array((string) $account['user_username'], implode(', ', $names))));
}

/**
 * The same for the screen the editor lands on, with the button that removes
 * them for whoever may press it.
 *
 * @param int    $user_id
 * @param array  $editor 'id' and 'role' of the account that saved
 * @param string $old
 * @param string $new
 * @return string HTML, '' when there is nothing to say
 */
function pg_user_ways_in_notice($user_id, array $editor, $old, $new)
{
    $text = pg_user_ways_in_text($user_id, $editor['id'], $old, $new);

    if ($text === '') {
        return '';
    }

    $account = pg_user_ways_in_account($user_id);
    $refusal = pg_user_ways_in_refusal($editor, $user_id, $account['user_role'], pg_password_row_algo($account));

    if ($refusal === 'no_password') {
        return h($text . ' ' . lang('It has no password yet: once it has one, they can be removed in "Sign-in and Sessions" on Edit User.'));
    }

    if ($refusal !== '') {
        return h($text);
    }

    return h($text . ' ' . lang('Remove them if the account now belongs to somebody else.'))
        . '<form method="post" action="edit_user.php" class="disable_shortcut ms-3 mb-3">' . get_token_field()
        . '<input type="hidden" name="pg_remove_ways_in" value="1"/>'
        . '<input type="hidden" name="id" value="' . (int) $user_id . '"/>'
        . '<button type="submit" class="pg-button pg-button-danger" data-confirm-content="' . h(lang(array(
            'string' => 'Remove the sign-in providers, the passkeys and the two-step sign-in of {var:1}? The account is signed out everywhere and signs in with its password alone afterwards. This cannot be undone.',
            'vars'   => (string) $account['user_username']))) . '">' . h(lang('Remove the old ways in')) . '</button>'
        . '</form>';
}

/**
 * Carries out the button of that notice: checks the rights again, removes the
 * ways in with every session (pg_signin_ways_in_remove()) and writes who
 * pressed it to the activity log. The caller has checked the CSRF token.
 *
 * @param int    $user_id
 * @param array  $editor   'id' and 'role' of the person who presses
 * @param string $username the name the activity log keeps for them
 * @return array 'refusal' => pg_user_ways_in_refusal() or 'missing', '' when
 *               done; 'message' => plain text, '' for a refusal of rights
 */
function pg_user_ways_in_press($user_id, array $editor, $username)
{
    $account = pg_user_ways_in_account($user_id);

    if ($account === null) {
        return array('refusal' => 'missing', 'message' => '');
    }

    $refusal = pg_user_ways_in_refusal($editor, $user_id, $account['user_role'], pg_password_row_algo($account));

    if ($refusal === 'no_password') {
        return array('refusal' => $refusal, 'message' => lang('This account has no password. Give it one first, or removing its other ways in would lock it out.'));
    }

    if ($refusal !== '') {
        log_activity(pg_log_lang(array(
            'string' => 'access denied to remove the other ways in of user ({var:1})',
            'vars'   => array((string) $account['user_username']))), $username);

        return array('refusal' => $refusal, 'message' => '');
    }

    $names = implode(', ', pg_user_ways_in_names(pg_user_ways_in($user_id)));

    if ($names === '') {
        return array('refusal' => '', 'message' => lang('This account has no other ways in.'));
    }

    pg_signin_ways_in_remove($user_id, array('passkeys', 'two_step', 'other_providers', 'sessions'));

    log_activity(pg_log_lang(array(
        'string' => 'other ways in removed from user ({var:1}): {var:2}',
        'vars'   => array((string) $account['user_username'], $names))), $username);

    return array('refusal' => '', 'message' => lang(array(
        'string' => 'Removed from {var:1}: {var:2}. The account was signed out everywhere.',
        'vars'   => array((string) $account['user_username'], $names))));
}
