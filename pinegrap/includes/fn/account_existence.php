<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The setting "Do not say whether an address has an account" (Site Settings
 * > Accounts and sign-in; the config_text row account_existence_hidden, 1 for
 * on, no row for off): the one function a sign-up, a form or an address change
 * asks, and what the settings row needs to draw and save the switch.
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
 * The doors the setting covers: the plan step that closes each, and whether
 * it is closed, that is, follows pg_account_existence_hidden(). The list in
 * docs/memory/core/account-existence-doors.md names the same doors.
 *
 * @return array[] step, closed; keyed by door
 */
function pg_account_existence_doors()
{
    return array(
        'sign_up'            => array('step' => 'AE2', 'closed' => true),
        'membership_sign_up' => array('step' => 'AE2', 'closed' => true),
        'username_address'   => array('step' => 'AE2', 'closed' => true),
        'storefront_sign_up' => array('step' => 'AE2', 'closed' => true),
        'sign_up_limit'      => array('step' => 'AE2', 'closed' => true),
        'sign_up_notices'    => array('step' => 'AE2', 'closed' => true),
        'form_account'       => array('step' => 'AE3', 'closed' => true),
        'checkout_account'   => array('step' => 'AE3', 'closed' => true),
        'receipt_membership' => array('step' => 'AE3', 'closed' => true),
        'address_change'     => array('step' => 'AE4', 'closed' => true),
        'affiliate_sign_up'  => array('step' => 'AE4', 'closed' => true),
        'provider_refusal'   => array('step' => 'AE4', 'closed' => true),
        'form_watchers'      => array('step' => 'AE4', 'closed' => true),
        'form_record'        => array('step' => 'AE4', 'closed' => true),
    );
}

/**
 * Whether this site does not say if an e-mail address has an account. Off
 * while the config_text table is missing (before the upgrade).
 *
 * @return bool
 */
function pg_account_existence_hidden()
{
    return pg_config_text('account_existence_hidden') === '1';
}

/**
 * What a sign-in with a provider that this site does not take answers. While
 * the setting is on it is one sentence, whether no account has the address or
 * one that is switched off, blocked or tied to another person there.
 *
 * @param string $label the provider's name
 * @param string $text  the reason, said while the setting is off
 * @return string
 */
function pg_account_existence_refusal($label, $text)
{
    return !pg_account_existence_hidden() ? $text : lang(array(
        'string' => 'You signed in to {var:1}, but this site cannot sign you in with it. If you have an account here, sign in with your password, or write to the site owner.',
        'vars'   => $label));
}

/**
 * Whether the setting is offered: Site Settings draws and saves its switch
 * only once every door is closed, so it never promises more than the site
 * keeps. Any other write of the setting asks this too.
 *
 * @param array[]|null $doors pg_account_existence_doors() when null
 * @return bool
 */
function pg_account_existence_offered($doors = null)
{
    foreach (($doors === null) ? pg_account_existence_doors() : $doors as $door) {
        if (!$door['closed']) {
            return false;
        }
    }

    return pg_schema_has('config_text');
}

/**
 * Stores the switch. The audit line of a settings save holds the config row
 * alone, so a change here gets a line of its own under the same category.
 *
 * @param bool $on
 * @return bool false when it could not be written
 */
function pg_account_existence_save($on)
{
    // Read past pg_config_text(), which would keep the old value for the rest
    // of the request.
    $was = (string) db_value("SELECT value FROM config_text WHERE name = 'account_existence_hidden'") === '1';

    if ($was === (bool) $on) {
        return true;
    }

    if (!pg_config_text_save('account_existence_hidden', $on ? '1' : '')) {
        return false;
    }

    pg_audit('update', 'settings', 0,
        array('account_existence_hidden' => $was ? '1' : '0'),
        array('account_existence_hidden' => $on ? '1' : '0'), 'security');

    return true;
}

/**
 * Whether the site cannot send system e-mail: How e-mail leaves names no
 * working way, or the newest message the queue tried failed because PHP
 * mail() cannot send, as Communication > Sends says.
 *
 * @return bool
 */
function pg_account_existence_mail_stopped()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_sending_rows.php');

    $way = pg_mail_way_read('system');

    if (!$way['ok']) {
        return true;
    }

    return pg_mail_queue_ready() && pg_mail_transport_warning_shown(db_item(
        "SELECT status, last_error
        FROM mail_outbox
        WHERE (status = 'sent') OR (attempts > 0)
        ORDER BY id DESC
        LIMIT 1"), $way['way']);
}
