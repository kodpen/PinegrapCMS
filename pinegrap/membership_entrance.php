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

$liveform = new liveform('membership_entrance');

// Where a sign-in lands is one address; an array is no destination.
pg_request_single_values(array('send_to', 'return_to'));

require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership_link.php');

$pg_link_visitor = pg_membership_link_visitor();
$pg_link_submit = (($_POST['link_membership'] ?? '') === 'true');

// A signed-in member account links its membership on this screen; one whose
// membership runs, or that posts another form, goes to its login home. Staff
// and an account that may edit the page keep the screen, to edit it.
if ($pg_link_visitor && ((USER_MEMBER == true) || ($_POST && !$pg_link_submit))) {
    send_user_to_login_home();
}

// if the user has not submitted the form yet, then output form
if (!$_POST) {
    print get_membership_entrance_screen();
    $liveform->remove_form('membership_entrance');
    
// else user has completed membership form, so process form
} else {
    validate_token_field();
    
    require_cookies();
    
    $liveform->remove_form('membership_entrance');
    $liveform->add_fields_to_session();

    // Each credential field holds one value. One posted as an array (u[]=)
    // counts as not given: it reached escape() in validate_login() and
    // stopped the request with a TypeError on PHP 8.
    pg_liveform_single_values($liveform, array('u', 'p', 'login_remember_me'));

    $query_string = '';
    
    // if there is a send to, then add send to to query string
    if ((isset($_POST['send_to']) == true) && ($_POST['send_to'] != '')) {
        $query_string = '?send_to=' . urlencode($_POST['send_to']);
    }
    
    // if a signed-in account sent the member number form
    if ($pg_link_submit) {
        // Every answer goes back to the designed page the form was on, else
        // to this screen.
        $pg_link_page = pg_safe_redirect_path((string) ($_POST['return_to'] ?? ''), '/__none__');
        $pg_link_designed = ($pg_link_page !== '/__none__');

        if (!$pg_link_designed) {
            $pg_link_page = PATH . SOFTWARE_DIRECTORY . '/membership_entrance.php' . $query_string;
        }

        // Signed out since the form was drawn, or staff: the screen again.
        if (!$pg_link_visitor) {
            $liveform->remove_form('membership_entrance');
            header('Location: ' . URL_SCHEME . HOSTNAME . $pg_link_page);
            exit();
        }

        pg_liveform_single_values($liveform, array('member_id'));
        $liveform->validate_required_field('member_id', lang(array('string' => '{var:1} is required.', 'vars' => h(MEMBER_ID_LABEL))));

        if ($liveform->check_form_errors() == false) {
            $linked = pg_membership_link(USER_ID, (string) $liveform->get_field_value('member_id'));

            if ($linked['result'] === 'linked') {
                $liveform->remove_form('membership_entrance');

                // The designed page: where it leads on to, else itself with
                // the widget's confirmation message.
                if ($pg_link_designed) {
                    $pg_link_done = pg_safe_redirect_path((string) ($_POST['send_to'] ?? ''), '/__none__');

                    if ($pg_link_done === '/__none__') {
                        $contact = pg_membership_link_account(USER_ID);
                        $liveform->add_notice(pg_membership_activated_notice(
                            pg_member_widget_cfg((int) ($_POST['pg_widget_id'] ?? 0), 'membership'),
                            $contact['member_id'],
                            $contact['expiration_date'],
                            date('Y-m-d')));
                        $pg_link_done = $pg_link_page;
                    }

                    header('Location: ' . URL_SCHEME . HOSTNAME . $pg_link_done);
                    exit();
                }

                header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/membership_confirmation.php' . $query_string);
                exit();
            }

            if ($linked['result'] === 'limit') {
                $liveform->mark_error('member_id', lang('Too many tries. Please try again later.'));

                if (!$pg_link_designed) {
                    http_response_code(429);
                    header('Retry-After: ' . $linked['retry_after']);
                    print get_membership_entrance_screen();
                    exit();
                }
            }

            // An account that is not verified reads so on the screen itself.
            if ($linked['result'] === 'refused') {
                $liveform->mark_error('member_id', pg_membership_link_refused_message());
            }
        }

        header('Location: ' . URL_SCHEME . HOSTNAME . $pg_link_page);
        exit();
    }

    // if the login form was submitted
    if (($_POST['login'] ?? '') == 'true') {
        check_banned_ip_addresses('login');

        $username = $liveform->get_field_value('u');
        // Raw password now; validate_login() checks it against the stored hash.
        $password = $liveform->get_field_value('p');

        // Refuse straight away while this address or account is locked out, so a
        // password list never reaches the credential comparison.
        pg_login_throttle_guard($username);

        // From a few failures on, the attempt must also answer a question; see
        // pg_login_captcha_gate().
        $pg_login_screen = array(
            'action'     => PATH . SOFTWARE_DIRECTORY . '/membership_entrance.php',
            'identifier' => 'u',
            'password'   => 'p',
        );

        pg_login_captcha_gate($username, $liveform, $pg_login_screen);
        
        $liveform->validate_required_field('u', lang('Email or username is required.'));
        $liveform->validate_required_field('p', lang('Password is required.'));
        
        // if there is not already an error, validate login
        if ($liveform->check_form_errors() == false) {
            // if login is not valid, check which part of login is invalid
            $login_user_id = validate_login($username, $password);
            if ($login_user_id === false) {
                // A wrong password is counted before the visitor is told which half was
                // wrong, so the counter cannot be avoided by reading the message.
                pg_login_record_failure($username);

                // The site log records which half was wrong; the visitor gets one
                // message for both, so the screen does not tell which accounts exist.
                if (validate_username($username) == true) {
                    log_activity(pg_log_lang(array('string' => 'access denied (password invalid) (email or username: {var:1})', 'vars' => array($username))), 'UNKNOWN');
                } else {
                    log_activity(pg_log_lang(array('string' => 'access denied (email or username invalid: {var:1})', 'vars' => array($username))), 'UNKNOWN');
                }

                $liveform->mark_error('p', pg_login_refused_message(FORGOT_PASSWORD_LINK == true));
                $liveform->assign_field_value('p', '');
            }
        }
        
        // A refused password that brings the account or the address up to the
        // question threshold is answered with the question screen now.
        if (isset($login_user_id) && $login_user_id === false) {
            pg_login_captcha_after_failure($username, $liveform, $pg_login_screen);
        }

        // if an error does not exist, user has logged in successfully, so forward user to next screen
        if ($liveform->check_form_errors() == false) {
            // Signed in: forget this account's failures. Done before $username is
            // replaced below, because the counter was opened under whatever the
            // visitor typed, which may have been their email address.
            pg_login_throttle_pass($username);

            // Get the actual username for the user, because the user probably entered
            // an email address for the username field.  We need the actual username
            // because it is important that we store the actual username in the session and cookies.
            // We already have the verified user id; read the canonical username by id.
            $username = db_value(
                "SELECT user_username FROM user WHERE user_id = '" . (int) $login_user_id . "'");

            $pg_remember = (REMEMBER_ME == TRUE && $liveform->get_field_value('login_remember_me') == 1);

            // The posted fields, password included, were copied into the session
            // for the error path. Dropped here, before the gates below, because
            // either of them may end this request and the password must not wait
            // in the session.
            $liveform->remove_form('membership_entrance');

            // An account with a second factor (or a role that requires one)
            // continues on mfa.php; nothing is signed in until then.
            pg_mfa_gate($login_user_id, $username, ($_REQUEST['send_to'] ?? ''), $pg_remember, 'membership_entrance.php');

            // Sign the visitor in and, when the device limit is on, count this device.
            // The gate fires for every login (no-op when the limit is off); a remembered
            // login keeps a persistent cookie, a non-remembered one gets a session cookie
            // only while the limit is on.
            pg_device_limit_gate($login_user_id, $username, ($_REQUEST['send_to'] ?? ''), $pg_remember);
            pg_login_set_device_cookie($login_user_id, $pg_remember);

            if (REMEMBER_ME == TRUE) {
                setcookie('software[remember_me]', $pg_remember ? 'true' : 'false', time() + 315360000, '/');
            }

            pg_session_sign_in($login_user_id, $username);

            require_once(dirname(__FILE__) . '/connect_user_to_order.php');
            connect_user_to_order();
            
            // validation complete - we may now continue
            log_activity(pg_log_lang(array('string' => 'user logged into membership area')), $username);

            send_user_to_login_home();
            
        // else an error does exist
        } else {
            // send user back to previous form
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/membership_entrance.php' . $query_string);
        }
        
    // else if the register form was submitted
    } elseif (($_POST['register'] ?? '') == 'true') {
        check_banned_ip_addresses('register as a member');

        // A designed page (the membership widget) names itself in return_to
        // and its widget in pg_widget_id: the widget's contact-bound controls
        // become extra address-book columns, and every answer goes back to
        // that page. The legacy screen sends neither.
        $activate_opts = array();
        $return_to     = '';
        if (isset($_POST['return_to']) && is_scalar($_POST['return_to']) && (string) $_POST['return_to'] !== '') {
            $return_to = pg_safe_redirect_path((string) $_POST['return_to'], '/__none__');
            if ($return_to === '/__none__') {
                $return_to = '';
            }
        }
        if ($return_to !== '' && function_exists('pg_member_widget_register_opts')) {
            $activate_opts = pg_member_widget_register_opts((int) ($_POST['pg_widget_id'] ?? 0), $liveform, 'membership');
        }

        // Whether the marketing question was on the screen, so that only an
        // answer the visitor gave is recorded. A widget post asks the
        // widget's tree for the opt_in control. A post without one comes from
        // the legacy screen: its system layout and the shipped custom layouts
        // draw the box, but a custom layout edited to leave it out posts the
        // same as an unticked box, so it still counts as asked and its 0 is
        // recorded as a refusal.
        $activate_opts['opt_in_asked'] = isset($_POST['pg_widget_id'])
            ? pg_member_widget_asks_opt_in((int) $_POST['pg_widget_id'], 'membership')
            : true;

        // The SMS question is drawn only by a widget that asks for the mobile
        // number, while SMS is on; the legacy screen asks for no number.
        $activate_opts['sms_opt_in_asked'] = isset($_POST['pg_widget_id'])
            && pg_member_widget_asks_opt_in((int) $_POST['pg_widget_id'], 'membership', 'opt_in_sms');

        $kvkk = pg_legal_kvkk_settings();
        $activate_opts['kvkk_consent'] = pg_legal_kvkk_consent_given($_POST['legal_kvkk'] ?? null, $kvkk['consent']);

        $activated = pg_member_activate($liveform, $activate_opts);

        // if an error does not exist
        if ($activated['ok']) {

            // The welcome e-mail, when the membership widget names a page
            // for it (the posted widget, else the site's live one).
            pg_account_email_send_welcome($activated['user_id'], 'membership', ($return_to !== '') ? (int) ($_POST['pg_widget_id'] ?? 0) : 0);

            // The designed page: a send_to it chose (its next page), else
            // back to itself with the notice its Messages block prints: the
            // widget's confirmation message or the default sentence, and
            // that the membership has ended when it has. The legacy screen:
            // the membership confirmation page.
            if ($return_to !== '') {
                $done_url = pg_safe_redirect_path(($_POST['send_to'] ?? ''), '/__none__');
                if ($done_url === '/__none__') {
                    $contact = db_item("SELECT member_id, expiration_date FROM contacts WHERE id = '" . (int) $activated['contact_id'] . "'");
                    $liveform->add_notice(pg_membership_activated_notice(
                        pg_member_widget_cfg($_POST['pg_widget_id'] ?? 0, 'membership'),
                        $contact['member_id'] ?? '',
                        $contact['expiration_date'] ?? '',
                        date('Y-m-d')));
                    $done_url = $return_to;
                }
                header('Location: ' . URL_SCHEME . HOSTNAME . $done_url);
                exit();
            }

            // send user to membership confirmation page
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/membership_confirmation.php' . $query_string);

        // else an error does exist
        } else {
            if ($return_to !== '') {
                header('Location: ' . URL_SCHEME . HOSTNAME . $return_to);
                exit();
            }
            // send user back to previous form
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/membership_entrance.php' . $query_string);
        }
    }
}