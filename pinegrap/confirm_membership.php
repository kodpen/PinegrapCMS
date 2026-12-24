<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page behind the two links of a membership activation e-mail
 * (includes/fn/membership_activation.php): one opens the account with a
 * password chosen here, the other ends the request. Opening the page changes
 * nothing, as mail scanners open links; its button does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
pg_guest_page_language();
require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership_activation.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_landing.php');

// A personal answer: never kept by a cache, never indexed, and the link is
// not handed to another site as a referrer.
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$pg_ma_post = (isset($_SERVER['REQUEST_METHOD']) && ($_SERVER['REQUEST_METHOD'] === 'POST'));

if ($pg_ma_post) {
    validate_token_field();
    check_banned_ip_addresses('register as a member');
}

$pg_ma_token = pg_membership_activation_token_in($pg_ma_post ? $_POST : $_GET);
$pg_ma_row = pg_membership_activation_by_token($pg_ma_token);
$pg_ma_state = pg_membership_activation_link_state($pg_ma_row, $pg_ma_token, time());
$pg_ma_form = new liveform('membership_activation');
$pg_ma_optional = !empty($pg_ma_row['data']['vouched']);

if ($pg_ma_post && ($pg_ma_state === 'refuse')) {
    $pg_ma_state = pg_membership_activation_refuse($pg_ma_row, $pg_ma_token) ? 'refused' : 'invalid';
}

if ($pg_ma_post && ($pg_ma_state === 'confirm')) {
    $pg_ma_form->remove();
    $pg_ma_form->add_fields_to_session();

    if (pg_membership_activation_password_ok($pg_ma_form, $pg_ma_optional)) {
        $pg_ma_done = pg_membership_activation_confirm($pg_ma_row, $pg_ma_token, $pg_ma_form);
        $pg_ma_state = !$pg_ma_done['ok'] ? 'invalid' : ($pg_ma_done['waits'] ? 'waits' : 'active');

        if ($pg_ma_state === 'active') {
            header('Location: ' . URL_SCHEME . HOSTNAME . pg_membership_activation_done($pg_ma_done, new liveform('membership_entrance'), $pg_ma_row['data']));
            exit();
        }
    }
}

$pg_ma_title = lang('Your membership');
$pg_ma_content = '';
$pg_ma_hidden = '
    ' . get_token_field() . '
    <input type="hidden" name="t" value="' . h($pg_ma_token) . '">';
$pg_ma_action = h(pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/confirm_membership.php'));

switch ($pg_ma_state) {
    case 'confirm':
        $pg_ma_hint = pg_membership_activation_address_hint($pg_ma_row['email']);
        $pg_ma_same = (pg_membership_activation_mailbox($pg_ma_row['email']) === $pg_ma_row['sent_to']);
        $pg_ma_content = $pg_ma_form->get_messages() . '<p>' . h($pg_ma_same
            ? lang('Choose a password to open the account for your membership.')
            : lang(array('string' => 'An account with the e-mail address {var:1} is opened for your membership. Go on only if this is your address, and choose the password of the account.', 'vars' => array($pg_ma_hint)))) . '</p>
            <form action="' . $pg_ma_action . '" method="post">' . $pg_ma_hidden;

        foreach (array('password' => lang('Password'), 'password_verify' => lang('Confirm Password')) as $pg_ma_name => $pg_ma_label) {
            $pg_ma_form->assign_field_value($pg_ma_name, '');
            $pg_ma_content .= pg_secure_field_row(h($pg_ma_label), $pg_ma_name, $pg_ma_form->field(array(
                'type'         => 'password',
                'id'           => $pg_ma_name,
                'name'         => $pg_ma_name,
                'class'        => 'pg-input',
                'required'     => $pg_ma_optional ? '' : 'true',
                'autocomplete' => 'new-password',
                'spellcheck'   => 'false')), ($pg_ma_name === 'password')
                    ? ($pg_ma_optional ? h(lang('You may leave the password empty and sign in as you did before.')) . ' ' : '') . pg_secure_password_rules() : '');
        }

        if (PASSWORD_HINT == true) {
            $pg_ma_content .= pg_secure_field_row(h(lang('Password Hint')), 'password_hint', $pg_ma_form->field(array(
                'type'      => 'text',
                'id'        => 'password_hint',
                'name'      => 'password_hint',
                'maxlength' => '100',
                'class'     => 'pg-input')));
        }

        if (REMEMBER_ME == true) {
            $pg_ma_content .= pg_secure_check_row('remember_me', $pg_ma_form->field(array(
                'type'  => 'checkbox',
                'id'    => 'remember_me',
                'name'  => 'remember_me',
                'value' => '1',
                'class' => 'pg-checkbox')), h(lang('Remember Me')));
        }

        $pg_ma_content .= '
                <button type="submit" class="pg-button pg-button-fill w-100">' . h(lang('Open the account')) . '</button>
            </form>';
        break;

    case 'refuse':
        $pg_ma_content = '<p>' . h(lang('Somebody asked to open an account for your membership. If that was not you, end the request here.')) . '</p>
            <form action="' . $pg_ma_action . '" method="post">' . $pg_ma_hidden . '
                <button type="submit" class="pg-button pg-button-fill w-100">' . h(lang('This was not me')) . '</button>
            </form>';
        break;

    case 'refused':
        $pg_ma_content = '<p>' . h(lang('The request is ended. Nothing was changed.')) . '</p>' . pg_mail_link_way_on_html();
        break;

    case 'waits':
        $pg_ma_content = '<p>' . h(lang('Your account is open and you are signed in. We check your membership and tell you by e-mail when it belongs to the account.')) . '</p>' . pg_mail_link_way_on_html();
        break;

    // One sentence whatever the reason.
    default:
        $pg_ma_content = '<p>' . h(lang('This link cannot be used any more. Open the whole link from the newest e-mail, or fill in the membership form again.')) . '</p>' . pg_mail_link_way_on_html();
}

$pg_ma_form->remove();

print output_header_secure(array('title' => $pg_ma_title))
    . pg_secure_card('bi-person-vcard', $pg_ma_title, $pg_ma_content)
    . output_footer_secure();
