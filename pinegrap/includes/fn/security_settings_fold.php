<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Accounts and sign-in as folded rows
 * (includes/settings/fold.php): the rows' order, names and icons, and each
 * part's one line of state with its pill. The pg_security_fold_<part>()
 * lines are pure but for lang(); includes/settings/security.php reads the
 * facts they take.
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
 * The rows' keys in reading order. A key is its card's id without pgset-.
 *
 * @return string[]
 */
function pg_security_fold_order()
{
    return array('session', 'throttle', 'mfa', 'device', 'signin', 'captcha', 'membership', 'audit', 'deletion', 'encryption');
}

/**
 * A row's name, icon and tone.
 *
 * @param string $key one of pg_security_fold_order()
 * @return array name, icon, tone
 */
function pg_security_fold_face($key)
{
    switch ($key) {
        case 'session':
            return array('name' => lang('Passwords and sessions'), 'icon' => 'bi-key', 'tone' => 'pg-tone-violet');
        case 'throttle':
            return array('name' => lang('Sign-in attempts'), 'icon' => 'bi-speedometer2', 'tone' => 'pg-tone-amber');
        case 'mfa':
            return array('name' => lang('Two-step verification'), 'icon' => 'bi-shield-check', 'tone' => 'pg-tone-teal');
        case 'device':
            return array('name' => lang('Devices'), 'icon' => 'bi-laptop', 'tone' => 'pg-tone-system');
        case 'signin':
            return array('name' => lang('Sign in with Google, Microsoft and Apple'), 'icon' => 'bi-person-badge', 'tone' => 'pg-tone-blue');
        case 'captcha':
            return array('name' => lang('Forms and spam'), 'icon' => 'bi-envelope-exclamation', 'tone' => 'pg-tone-rose');
        case 'membership':
            return array('name' => lang('Registration and membership'), 'icon' => 'bi-person-vcard', 'tone' => 'pg-tone-blue');
        case 'audit':
            return array('name' => lang('Audit trail'), 'icon' => 'bi-clock-history', 'tone' => '');
        case 'deletion':
            return array('name' => lang('Deleting many at once'), 'icon' => 'bi-trash3', 'tone' => 'pg-tone-rose');
        default:
            return array('name' => lang('Encryption key'), 'icon' => 'bi-lock', 'tone' => '');
    }
}

/**
 * The On or Off pill of a part one switch turns on.
 *
 * @param bool $on
 * @return array words, tone class
 */
function pg_security_fold_switch_pill($on)
{
    return $on ? array(lang('On'), 'pg-tone-teal') : array(lang('Off'), 'pg-tone-gray');
}

/**
 * The Passwords and sessions row's line.
 *
 * @param bool $strong   Require a strong password
 * @param bool $remember Remember me
 * @return array line, pill, attention
 */
function pg_security_fold_session($strong, $remember)
{
    $line = ($strong ? lang('Strong passwords required') : lang('Any password accepted'))
        . ' · ' . ($remember ? lang('Remember me offered') : lang('no Remember me'));

    return array('line' => $line, 'pill' => null, 'attention' => false);
}

/**
 * The Sign-in attempts row's line: how many failures lock out, and for how
 * long.
 *
 * @param bool $ready    the throttle's columns exist
 * @param bool $on       Limit failed sign-ins
 * @param int  $attempts failed attempts
 * @param int  $minutes  counted over, in minutes
 * @param int  $lockout  locked out for, in minutes
 * @return array line, pill, attention
 */
function pg_security_fold_throttle($ready, $on, $attempts, $minutes, $lockout)
{
    if (!$ready) {
        return array('line' => lang('Waits for the database upgrade'), 'pill' => null, 'attention' => false);
    }

    $attempts = (int) $attempts;
    $minutes = (int) $minutes;
    $lockout = (int) $lockout;
    $line = $on
        ? lang(array(
            'string' => '{var:1} failure{suffix:1} in {var:2} minute{suffix:2} lock{suffix:3} out for {var:3} minute{suffix:4}',
            'vars'   => array($attempts, $minutes, $lockout),
            // One failure "locks" out; several "lock".
            'suffix' => array(($attempts === 1) ? '' : 's', ($minutes === 1) ? '' : 's', ($attempts === 1) ? 's' : '', ($lockout === 1) ? '' : 's'),
        ))
        : lang('Failed sign-ins are not limited');

    return array('line' => $line, 'pill' => pg_security_fold_switch_pill($on), 'attention' => false);
}

/**
 * The Two-step verification row's line: who must use it, and a passkey
 * alone.
 *
 * @param bool $available the site can offer it (tables, key, openssl)
 * @param int  $role      mfa_required_role: 99 nobody, 0 to 3 a role and up
 * @param bool $passkey   Sign in with a passkey alone
 * @return array line, pill, attention
 */
function pg_security_fold_mfa($available, $role, $passkey)
{
    if (!$available) {
        return array('line' => lang('Needs an encryption key'), 'pill' => null, 'attention' => true);
    }

    switch ((int) $role) {
        case 0:
            $line = lang('Required for administrators');
            break;
        case 1:
            $line = lang('Required for administrators and designers');
            break;
        case 2:
            $line = lang('Required for administrators, designers and managers');
            break;
        case 3:
            $line = lang('Required for everyone who signs in');
            break;
        default:
            $line = lang('Not required');
    }

    if ($passkey) {
        $line .= ' · ' . lang('passkey sign-in on');
    }

    return array('line' => $line, 'pill' => null, 'attention' => false);
}

/**
 * The Devices row's line.
 *
 * @param bool $on     Limit devices per account
 * @param int  $max    Max devices per account
 * @param bool $strict Refuse new sign-ins when the limit is full
 * @return array line, pill, attention
 */
function pg_security_fold_device($on, $max, $strict)
{
    if (!$on) {
        return array('line' => lang('Any number of devices'), 'pill' => pg_security_fold_switch_pill(false), 'attention' => false);
    }

    $max = max(1, (int) $max);
    $line = ($max === 1) ? lang('At most 1 device per account') : lang(array('string' => 'At most {var:1} devices per account', 'vars' => $max));
    $line .= ' · ' . ($strict ? lang('new sign-ins refused when full') : lang('the oldest can be signed out'));

    return array('line' => $line, 'pill' => pg_security_fold_switch_pill(true), 'attention' => false);
}

/**
 * The sign-in providers row's line: the buttons shown, and those switched on
 * that wait for their setup.
 *
 * @param string[] $shown  names of the buttons visitors see
 * @param string[] $hidden names switched on but hidden
 * @return array line, pill, attention
 */
function pg_security_fold_signin(array $shown, array $hidden)
{
    $line = $shown
        ? lang(array('string' => 'Shown: {var:1}', 'vars' => implode(', ', $shown)))
        : lang('No sign-in button shown');

    if ($hidden) {
        $line .= ' · ' . lang(array('string' => 'waiting for setup: {var:1}', 'vars' => implode(', ', $hidden)));
    }

    return array('line' => $line, 'pill' => null, 'attention' => (bool) $hidden);
}

/**
 * The Forms and spam row's line.
 *
 * @param bool $captcha       CAPTCHA
 * @param bool $stopforumspam Check visitors against StopForumSpam
 * @param int  $blocked       entries in Blocked e-mail addresses
 * @return array line, pill, attention
 */
function pg_security_fold_forms($captcha, $stopforumspam, $blocked)
{
    $line = $captcha ? lang('CAPTCHA on') : lang('No CAPTCHA');

    if ($stopforumspam) {
        $line .= ' · ' . lang('StopForumSpam checked');
    }

    $blocked = (int) $blocked;

    if ($blocked === 1) {
        $line .= ' · ' . lang('1 address blocked');
    } elseif ($blocked > 1) {
        $line .= ' · ' . lang(array('string' => '{var:1} addresses blocked', 'vars' => $blocked));
    }

    return array('line' => $line, 'pill' => pg_security_fold_switch_pill($captcha), 'attention' => false);
}

/**
 * The Registration and membership row's line: the expiration warning, and
 * that the site does not say who has an account.
 *
 * @param bool $warning Send an expiration warning to members
 * @param int  $days    days before expiration
 * @param bool $hidden  Do not say whether an address has an account
 * @return array line, pill, attention
 */
function pg_security_fold_membership($warning, $days, $hidden = false)
{
    $days = (int) $days;
    $line = $warning
        ? lang(array('string' => 'Expiration warning sent {var:1} day{suffix:1} before', 'vars' => $days, 'suffix' => array(($days === 1) ? '' : 's')))
        : lang('No expiration warning');

    if ($hidden) {
        // First, so a phone's cut line still names it.
        $line = lang('Accounts not disclosed') . ' · ' . $line;
    }

    return array('line' => $line, 'pill' => null, 'attention' => false);
}

/**
 * The Audit trail row's line.
 *
 * @param int $years Keep lines for; 0 keeps every line
 * @return array line, pill, attention
 */
function pg_security_fold_audit($years)
{
    $years = (int) $years;

    if ($years <= 0) {
        $line = lang('Every line kept');
    } else {
        $line = lang(array('string' => 'Lines kept {var:1} year{suffix:1}', 'vars' => $years, 'suffix' => array(($years === 1) ? '' : 's')));
    }

    return array('line' => $line, 'pill' => null, 'attention' => false);
}

/**
 * The Deleting many at once row's line. With both switches drawn it says each
 * one's state and carries no pill, as one On or Off would stand for two.
 *
 * @param bool      $on         mass deletion
 * @param bool|null $assistants the assistants may propose bulk deletes; null
 *                              where that switch is not drawn
 * @return array line, pill, attention
 */
function pg_security_fold_deletion($on, $assistants = null)
{
    $line = $on ? lang('Everything a filter matches can be deleted') : lang('Only selected items in lists');

    if ($assistants !== null) {
        $line .= ' · ' . ($assistants ? lang('assistants may propose bulk deletes') : lang('no bulk deletes by assistants'));
    }

    return array(
        'line'      => $line,
        'pill'      => ($assistants === null) ? pg_security_fold_switch_pill($on) : null,
        'attention' => false,
    );
}

/**
 * The rows only an administrator changes, each with the fields it posts; the
 * other rows (Forms and spam, Registration and membership) are changed by
 * everybody who may open the category. The screen draws these rows locked for
 * the others and security.save.php leaves their fields out. Pure.
 *
 * @return array row key => field names
 */
function pg_security_admin_fields()
{
    return array(
        'session'    => array('strong_password', 'password_hint', 'remember_me', 'forgot_password_link'),
        'throttle'   => array('login_throttle', 'login_throttle_attempts', 'login_throttle_minutes', 'login_throttle_lockout', 'login_throttle_captcha_after'),
        'mfa'        => array('mfa_required_role', 'passkey_signin'),
        'device'     => array('remember_me_device_limit_enabled', 'remember_me_device_limit', 'remember_me_device_limit_strict'),
        'signin'     => array('oauth_google_enabled', 'signin_microsoft', 'signin_apple'),
        'audit'      => array('audit_log_retention_years'),
        'deletion'   => array('mass_deletion_card', 'mass_deletion', 'ws_bulk_card', 'ws_bulk_delete'),
        'encryption' => array('ecommerce_reset_encryption_key', 'ecommerce_reset_encryption_key_confirm'),
    );
}

/**
 * Whether a person changes an administrator's rows. Pure.
 *
 * @param array $user the row validate_user() returned
 * @return bool
 */
function pg_security_admin_may($user)
{
    return isset($user['role']) && is_numeric($user['role']) && ((int) $user['role'] === 0);
}

/**
 * Which of an administrator's rows a post holds a field of. Their fields are
 * drawn disabled for anybody else and are not posted then, so from such a
 * person any row here was posted by hand. Pure.
 *
 * @param array $post the posted fields
 * @return array row keys
 */
function pg_security_admin_rows_posted($post)
{
    $rows = array();

    foreach (pg_security_admin_fields() as $row => $fields) {
        if (array_intersect_key(array_flip($fields), $post)) {
            $rows[] = $row;
        }
    }

    return $rows;
}

/**
 * What a save asks of one switch of Deleting many at once: null leaves the
 * stored value alone (somebody who may not change it, or a form the switch
 * was not drawn in to be changed), else the switch's new state. Pure.
 *
 * @param array  $user   the row validate_user() returned
 * @param array  $post   the posted fields
 * @param string $marker the hidden field drawn beside the switch
 * @param string $field  the switch
 * @return bool|null
 */
function pg_security_deletion_posted($user, $post, $marker, $field)
{
    if (!pg_security_admin_may($user) || !isset($post[$marker])) {
        return null;
    }

    return isset($post[$field]) && is_scalar($post[$field]) && ((string) $post[$field] === '1');
}

/**
 * Whether the assistants' switch has a place here: the Workspace is on,
 * installed and has what a bulk change needs. Loads the Workspace then.
 *
 * @return bool
 */
function pg_security_deletion_assistants_ready()
{
    if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED || !is_file(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    return ws_enabled() && ws_bulk_ready();
}

/**
 * The Encryption key row's line.
 *
 * @param bool $has_key config.php holds a key
 * @param bool $openssl the openssl extension is loaded
 * @return array line, pill, attention
 */
function pg_security_fold_encryption($has_key, $openssl)
{
    if (!$openssl) {
        return array('line' => lang('OpenSSL is disabled'), 'pill' => null, 'attention' => false);
    }

    return $has_key
        ? array('line' => lang('A key is set in config.php'), 'pill' => null, 'attention' => false)
        : array('line' => lang('No key yet'), 'pill' => null, 'attention' => true);
}
